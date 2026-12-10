"""
GENERATED FILE — do not edit by hand.

Client, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

import json
from urllib.error import HTTPError
from urllib.parse import urlparse
from urllib.request import Request, urlopen

from . import signer
from .errors import ApiError
from .resources.lists import Lists
from .resources.subscribers import Subscribers
from .resources.fields import Fields
from .resources.segments import Segments
from .resources.campaigns import Campaigns
from .resources.templates import Templates
from .resources.sms import Sms
from .resources.delivery_servers import DeliveryServers
from .resources.automations import Automations
from .resources.events import Events
from .resources.suppression import Suppression
from .resources.geo import Geo
from .resources.meta import Meta

AUTH_PAIR = "pair"
AUTH_BEARER = "bearer"
AUTH_HMAC = "hmac"


class Client:
    """Transport for the Laravel API v1 REST API.

    Three credential modes, all three of which the server accepts:

        "pair"    X-API-KEY + X-API-SECRET
        "bearer"  Authorization: Bearer {public}:{secret}
        "hmac"    X-API-KEY + X-API-SIGNATURE — the secret never leaves
                  this process

    Every method returns the decoded envelope ({"data": ..., "meta": ...})
    and raises ApiError outside 2xx.

    Pass ``transport`` to replace the HTTP layer; it receives
    (method, url, headers, body) and must return (status, text).
    """

    def __init__(
        self,
        base_url="http://localhost/api/v1",
        public_key="",
        secret_key="",
        auth=AUTH_PAIR,
        timeout=30,
        transport=None,
    ):
        if auth not in (AUTH_PAIR, AUTH_BEARER, AUTH_HMAC):
            raise ValueError("Unknown auth mode: {}".format(auth))

        self.base_url = str(base_url).rstrip("/")
        self.public_key = public_key or ""
        self.secret_key = secret_key or ""
        self.auth = auth
        self.timeout = timeout
        self.transport = transport

        self.lists = Lists(self)
        self.subscribers = Subscribers(self)
        self.fields = Fields(self)
        self.segments = Segments(self)
        self.campaigns = Campaigns(self)
        self.templates = Templates(self)
        self.sms = Sms(self)
        self.deliveryServers = DeliveryServers(self)
        self.automations = Automations(self)
        self.events = Events(self)
        self.suppression = Suppression(self)
        self.geo = Geo(self)
        self.meta = Meta(self)

    def query_string(self, query):
        pairs = []
        _append_pair(pairs, "", query or {})

        return "&".join(pairs)

    def auth_headers(self, method, path, query, body):
        if self.auth == AUTH_BEARER:
            return {"Authorization": "Bearer {}:{}".format(self.public_key, self.secret_key)}

        if self.auth == AUTH_HMAC:
            # The server signs its ABSOLUTE path, so the base URL's own
            # prefix (/api/v1) belongs in the canonical string.
            prefix = urlparse(self.base_url).path.rstrip("/")

            return {
                "X-API-KEY": self.public_key,
                signer.HEADER: signer.sign(
                    method, prefix + path, query, body, self.secret_key
                ),
            }

        return {"X-API-KEY": self.public_key, "X-API-SECRET": self.secret_key}

    def request(self, method, path, query=None, body=None):
        verb = str(method).upper()
        route = "/" + str(path).lstrip("/")
        payload = None if body is None else json.dumps(body)
        encoded = self.query_string(query or {})
        url = self.base_url + route + ("" if encoded == "" else "?" + encoded)

        headers = {"Accept": "application/json", "User-Agent": "emp-python-sdk"}

        if payload is not None:
            headers["Content-Type"] = "application/json"

        headers.update(self.auth_headers(verb, route, query or {}, payload or ""))

        status, text = self._send(verb, url, headers, payload)

        try:
            decoded = json.loads(text) if text else {}
        except ValueError:
            decoded = {}

        if not isinstance(decoded, dict):
            decoded = {"data": decoded}

        if status < 200 or status >= 300:
            raise ApiError.from_envelope(status, decoded)

        return decoded

    def paginate(self, path, query=None, max_pages=0):
        """Walk every page of a collection endpoint and return the merged
        ``data`` items.

        The stop condition is the server's own PaginationMeta:
        ``meta.pagination.total_pages``.
        """
        query = dict(query or {})
        items = []
        page = max(1, int((query.get("page") or {}).get("number", 1)))
        walked = 0

        while True:
            scoped = dict(query)
            scoped["page"] = dict(scoped.get("page") or {})
            scoped["page"]["number"] = page

            response = self.request("GET", path, scoped)
            items.extend(response.get("data") or [])

            walked += 1
            pagination = (response.get("meta") or {}).get("pagination") or {}
            total_pages = int(pagination.get("total_pages") or 0)

            if total_pages <= page or (max_pages > 0 and walked >= max_pages):
                return items

            page += 1

    def _send(self, method, url, headers, body):
        if self.transport is not None:
            return self.transport(method, url, headers, body)

        request = Request(
            url,
            data=None if body is None else body.encode("utf-8"),
            headers=headers,
            method=method,
        )

        try:
            with urlopen(request, timeout=self.timeout) as response:
                return response.getcode(), response.read().decode("utf-8")
        except HTTPError as error:
            # A 4xx/5xx is a normal API answer, not a transport failure.
            return error.code, error.read().decode("utf-8")


def _append_pair(pairs, name, value):
    """Bracket notation for nested query dicts, RFC 3986 encoded."""
    if isinstance(value, dict):
        for key, nested in value.items():
            child = str(key) if name == "" else "{}[{}]".format(name, key)
            _append_pair(pairs, child, nested)
        return

    if value is None:
        return

    pairs.append("{}={}".format(signer.rfc3986(name), signer.rfc3986(value)))
