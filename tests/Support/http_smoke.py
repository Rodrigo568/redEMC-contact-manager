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


def send_request(port, method, path, *, body=None, headers=None, chunked=False):
    headers = {"X-Request-ID": CLIENT_REQUEST_ID, **(headers or {})}
    with closing(HTTPConnection("127.0.0.1", port, timeout=15)) as connection:
        connection.request(method, path, body=body, headers=headers, encode_chunked=chunked)
        response = connection.getresponse()
        return response.status, response.headers, response.read()


def check_response(port, method, path, status, content_type, **request):
    actual_status, headers, body = send_request(port, method, path, **request)
    label = f"{method} {path}"
    assert actual_status == status, f"{label}: expected {status}, got {actual_status}"
    for header, value in {**SECURITY_HEADERS, "Content-Type": content_type}.items():
        actual = headers.get_all(header, [])
        assert actual == [value], f"{label}: unexpected {header}: {actual!r}"

    ids = headers.get_all("X-Request-ID", [])
    assert len(ids) == 1 and re.fullmatch(r"[a-f0-9]{32}", ids[0]), f"{label}: invalid Request ID"
    assert ids[0] != CLIENT_REQUEST_ID, f"{label}: client Request ID was reused"
    return body, ids[0], headers


def check_apache(port):
    status, headers, _ = send_request(port, "GET", "/assets/css/contacts.css")
    assert status == 200 and headers.get_content_type() == "text/css"
    assert headers.get_all("X-Content-Type-Options", []) == ["nosniff"]
    assert headers.get_all("Server", []) == ["Apache"]
    assert headers.get("X-Request-ID") is None

    status, headers, _ = send_request(port, "TRACE", "/api/contacts")
    assert status == 405 and headers.get("X-Request-ID") is None, "Apache must reject TRACE"
    for path in ("/.env", "/.git/config", "/composer.lock", "/docker/apache.conf",
                 "/src/View/contacts.html", "/vendor/autoload.php", "/server-status"):
        check_response(port, "GET", path, 404, "application/json; charset=utf-8")


def check_body_limits(port):
    # Use a non-persistable body so this check never creates or edits a contact.
    for method, path in (("POST", "/api/contacts"), ("PUT", "/api/contacts/1")):
        headers = {"Content-Type": "application/json"}
        if method == "PUT":
            headers["If-Match"] = '"' + "a" * 64 + '"'

        for chunked in (False, True):
            for size in (16384, 16385):
                payload = b"{}".ljust(size)
                body = (payload[i:i + 1024] for i in range(0, size, 1024)) if chunked else payload
                if size == 16384:
                    reply, request_id, _ = check_response(
                        port, method, path, 413, "application/json; charset=utf-8",
                        body=body, headers=headers, chunked=chunked,
                    )
                    assert json.loads(reply) == {
                        "message": "El cuerpo de la solicitud supera el límite de 8 KiB.",
                        "request_id": request_id,
                    }
                else:
                    status, response_headers, _ = send_request(
                        port, method, path, body=body, headers=headers, chunked=chunked,
                    )
                    assert status == 413, f"{method}: expected an Apache 413 for {size} bytes"
                    assert response_headers.get_content_type() == "text/html"
                    assert response_headers.get("X-Request-ID") is None
                    assert response_headers.get_all("X-Content-Type-Options", []) == ["nosniff"]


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
    assert headers.get("X-Powered-By") is None
    check_apache(port)
    check_body_limits(port)
    print("Apache smoke passed: protected paths, TRACE, static nosniff and both request-size limits.")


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
