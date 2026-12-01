import argparse
from contextlib import closing
from http.client import HTTPConnection
import json
import re


CLIENT_REQUEST_ID = "a" * 32
SECURITY_HEADERS = {
    "Cache-Control": "no-store",
    "X-Content-Type-Options": "nosniff",
    "Referrer-Policy": "no-referrer",
    "X-Frame-Options": "DENY",
    "Content-Security-Policy": (
        "default-src 'self'; base-uri 'none'; object-src 'none'; "
        "frame-ancestors 'none'; form-action 'self'"
    ),
}


def check_response(port, method, path, status, content_type):
    with closing(HTTPConnection("127.0.0.1", port, timeout=15)) as connection:
        connection.request(method, path, headers={"X-Request-ID": CLIENT_REQUEST_ID})
        response = connection.getresponse()
        body = response.read()

    label = f"{method} {path}"
    assert response.status == status, f"{label}: expected {status}, got {response.status}"
    for header, value in {**SECURITY_HEADERS, "Content-Type": content_type}.items():
        actual = response.headers.get_all(header, [])
        assert actual == [value], f"{label}: unexpected {header}: {actual!r}"

    ids = response.headers.get_all("X-Request-ID", [])
    assert len(ids) == 1 and re.fullmatch(r"[a-f0-9]{32}", ids[0]), f"{label}: invalid Request ID"
    assert ids[0] != CLIENT_REQUEST_ID, f"{label}: client Request ID was reused"
    return body, ids[0], response.headers


def check_ready(port):
    json_type = "application/json; charset=utf-8"
    health, health_id, _ = check_response(port, "GET", "/health", 200, json_type)
    assert health == b'{"status":"healthy","database":"connected"}', "Unexpected readiness payload"

    _, home_id, _ = check_response(port, "GET", "/", 200, "text/html; charset=utf-8")
    missing, missing_id, _ = check_response(port, "GET", "/no-route", 404, json_type)
    assert json.loads(missing) == {"message": "Recurso no encontrado.", "request_id": missing_id}

    denied, denied_id, headers = check_response(port, "POST", "/health", 405, json_type)
    assert headers.get_all("Allow", []) == ["GET"]
    assert json.loads(denied) == {"message": "Método no permitido.", "request_id": denied_id}
    assert len({health_id, home_id, missing_id, denied_id}) == 4, "A server Request ID was reused"
    print("HTTP smoke passed: GET /health 200, GET / 200, GET /no-route 404, POST /health 405.")


def check_unavailable(port):
    body, _, _ = check_response(port, "GET", "/health", 503, "application/json; charset=utf-8")
    assert body == b'{"status":"unavailable","database":"unavailable"}', "Unexpected outage payload"
    print("HTTP smoke passed: GET /health 503 with MySQL stopped.")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Check the HTTP contract against the local Apache container.")
    parser.add_argument("state", choices=["ready", "unavailable"])
    parser.add_argument("--port", type=int, default=8080)
    args = parser.parse_args()

    if args.state == "ready":
        check_ready(args.port)
    else:
        check_unavailable(args.port)
