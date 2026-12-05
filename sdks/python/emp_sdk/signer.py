"""
GENERATED FILE — do not edit by hand.

HMAC request signer, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

import hashlib
import hmac
from urllib.parse import quote

HEADER = "X-API-SIGNATURE"


def rfc3986(value):
    """Percent-encode everything outside the unreserved set, which is what
    the server's encoder does."""
    return quote(str(value), safe="")


def _flatten(query, prefix, pairs):
    """Nested dicts use bracket notation: page[size]=10."""
    for key, value in (query or {}).items():
        name = str(key) if prefix == "" else "{}[{}]".format(prefix, key)

        if isinstance(value, dict):
            _flatten(value, name, pairs)
            continue

        pairs.append((rfc3986(name), rfc3986("" if value is None else value)))


def sorted_query(query):
    """Pairs sorted bytewise by key then value.

    Every pair is already percent-encoded to ASCII, so Python's ordering
    is the same one the server's bytewise comparison produces.
    """
    pairs = []
    _flatten(query or {}, "", pairs)
    pairs.sort()

    return "&".join("{}={}".format(key, value) for key, value in pairs)


def canonical_string(method, path, query, body):
    """METHOD \\n PATH \\n SORTED-QUERY \\n BODY-SHA256, exactly as the
    server rebuilds it before comparing signatures."""
    raw = body.encode("utf-8") if isinstance(body, str) else (body or b"")

    return "\n".join([
        str(method).upper(),
        "/" + str(path).lstrip("/"),
        sorted_query(query),
        hashlib.sha256(raw).hexdigest(),
    ])


def sign(method, path, query, body, secret):
    return hmac.new(
        secret.encode("utf-8"),
        canonical_string(method, path, query, body).encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()
