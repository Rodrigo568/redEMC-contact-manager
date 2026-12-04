"""Measure the contacts read paths against a disposable Compose project."""

import argparse
import http.client
import json
import math
import os
from pathlib import Path
from statistics import median
import subprocess
from time import perf_counter_ns
from urllib.parse import urlencode
from uuid import uuid4


ROOT = Path(__file__).resolve().parents[2]
SEARCHES = {"name": "PENA", "email": "grupo.demo+", "phone": "09733"}
COLUMNS = "id, name, email, phone, created_at"
COUNT = "SELECT COUNT(*) FROM contacts"


def seed_sql(size):
    return f"""
        SET SESSION time_zone = '+00:00';
        SET SESSION cte_max_recursion_depth = {size};
        TRUNCATE TABLE contacts;
        INSERT INTO contacts (id, name, email, phone, created_at)
        WITH RECURSIVE numbers (n) AS (
            SELECT 1 UNION ALL SELECT n + 1 FROM numbers WHERE n < {size}
        )
        SELECT n,
            IF(n % 10 = 0, 'Lucía Peña', 'Ana Ficticia'),
            CONCAT(IF(n % 10 = 2, 'grupo.demo+', 'contacto+'), n, '@example.invalid'),
            CASE WHEN n % 8 = 0 THEN NULL
                 WHEN n % 10 = 1 THEN CONCAT('09733', LPAD(n DIV 10, 4, '0'))
                 ELSE CONCAT('091', LPAD(n, 6, '0')) END,
            DATE_ADD('2025-01-01 00:00:00', INTERVAL ((n - 1) DIV 4) SECOND)
        FROM numbers;
        ANALYZE TABLE contacts;
    """


def list_sql(where="", offset=0):
    return (
        f"SELECT {COLUMNS} FROM contacts{where} "
        f"ORDER BY created_at DESC, id DESC LIMIT 8 OFFSET {offset}"
    )


def workloads(size):
    queries = {
        "list.count": COUNT,
        "list.first": list_sql(),
        "list.deep": list_sql(offset=size - 8),
    }
    endpoints = {"list.first": "/api/contacts", "list.deep": f"/api/contacts?page={size // 8}"}

    for field, term in SEARCHES.items():
        pattern = f"'%{term}%'"
        where = (
            f" WHERE name COLLATE utf8mb4_0900_ai_ci LIKE {pattern} ESCAPE '!'"
            f" OR email LIKE {pattern} ESCAPE '!' OR phone LIKE {pattern} ESCAPE '!'"
        )
        queries[f"{field}.count"] = COUNT + where
        queries[f"{field}.first"] = list_sql(where)
        endpoints[field] = "/api/contacts?" + urlencode({"search": term})

    queries["detail"] = f"SELECT {COLUMNS} FROM contacts WHERE id = {size // 2}"
    endpoints["detail"] = f"/api/contacts/{size // 2}"
    return queries, endpoints


def sql_measurements(mysql, queries, warmup, samples):
    # The timing SELECT reads the immediately preceding completed statement in this session.
    timing = (
        "SELECT '_sample', '{label}', TIMER_WAIT / 1000000000 "
        "FROM performance_schema.events_statements_history "
        "WHERE THREAD_ID = PS_CURRENT_THREAD_ID() ORDER BY EVENT_ID DESC LIMIT 1;"
    )
    statements = ["SET SESSION time_zone = '+00:00';"]
    for run in range(warmup + samples):
        for label, sql in queries.items():
            statements.append(sql + ";")
            if run >= warmup:
                statements.append(timing.format(label=label))
    for label, sql in queries.items():
        statements.extend((f"SELECT '_plan', '{label}';", f"EXPLAIN ANALYZE {sql};"))
    statements.extend(("SELECT '_plan', 'detail.index';", f"EXPLAIN FORMAT=TRADITIONAL {queries['detail']};"))

    values = {label: [] for label in queries}
    plans = []
    for line in mysql("\n".join(statements)).splitlines():
        if line.startswith("_sample\t"):
            _, label, value = line.split("\t")
            values[label].append(float(value))
        elif line.startswith("_plan\t") or plans:
            plans.append(line.replace("_plan\t", "[plan] "))
    if any(len(series) != samples for series in values.values()):
        raise RuntimeError("MySQL statement history did not contain all measurements.")

    return values, plans


def http_measurements(port, endpoints, warmup, samples):
    values = {label: [] for label in endpoints}
    connection = http.client.HTTPConnection("127.0.0.1", port, timeout=15)
    try:
        for run in range(warmup + samples):
            for label, path in endpoints.items():
                start = perf_counter_ns()
                connection.request("GET", path)
                response = connection.getresponse()
                data = response.read()
                duration_ms = (perf_counter_ns() - start) / 1_000_000
                if response.status != 200:
                    raise RuntimeError(f"{path} returned HTTP {response.status}.")
                if run == 0 and label != "detail":
                    pagination = json.loads(data)["pagination"]
                    print(f"HTTP {label}: page={pagination['page']}, total={pagination['total']}")
                if run >= warmup:
                    values[label].append(duration_ms)
    finally:
        connection.close()
    return values


def report(label, measurements):
    for operation, values in measurements.items():
        p95 = sorted(values)[math.ceil(.95 * len(values)) - 1]
        print(f"{label:4} {operation:12} n={len(values):3d} p50={median(values):8.3f} ms p95={p95:8.3f} ms")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--size", type=int, action="append", choices=(1000, 20000, 100000))
    parser.add_argument("--samples", type=int, default=50)
    parser.add_argument("--warmup", type=int, default=10)
    parser.add_argument("--port", type=int, default=18126)
    args = parser.parse_args()
    if args.samples < 1 or args.warmup < 1 or not 1024 <= args.port <= 65535:
        parser.error("Use positive sample and warmup counts and a port between 1024 and 65535.")

    project = f"contact-perf-{uuid4().hex[:12]}"
    env = {**os.environ, "CONTACT_E2E_PORT": str(args.port)}
    compose = [
        "docker", "compose", "--env-file", "/dev/null", "-f", str(ROOT / "compose.test.yaml"),
        "-p", project, "--profile", "e2e",
    ]

    def mysql(statements):
        return subprocess.run(
            [*compose, "exec", "-T", "mysql-test", "sh", "-ec",
             'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql --user=root --database=contacts_test '
             '--default-character-set=utf8mb4 --batch --raw --skip-column-names'],
            env=env, input=statements, text=True, stdout=subprocess.PIPE, check=True,
        ).stdout

    try:
        subprocess.run(
            [*compose, "up", "-d", "--build", "--wait", "--wait-timeout", "180", "ui-app"],
            env=env, check=True,
        )
        print("MySQL " + mysql("SELECT VERSION();").strip())
        mysql("""
            UPDATE performance_schema.setup_consumers SET ENABLED = 'YES'
            WHERE NAME IN ('events_statements_current', 'events_statements_history');
        """)
        for size in args.size or [1000, 20000]:
            mysql(seed_sql(size))
            print(f"\n{size} synthetic contacts, {args.warmup} warmups per operation")
            queries, endpoints = workloads(size)
            measurements, plans = sql_measurements(mysql, queries, args.warmup, args.samples)
            report("SQL", measurements)
            report("HTTP", http_measurements(args.port, endpoints, args.warmup, args.samples))
            print("\n".join(plans), flush=True)
    finally:
        subprocess.run([*compose, "down", "--volumes"], env=env, check=True)


if __name__ == "__main__":
    main()
