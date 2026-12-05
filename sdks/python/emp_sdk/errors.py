"""
GENERATED FILE — do not edit by hand.

Error type, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

class ApiError(Exception):
    """A non-2xx response, unpacked from the API's ErrorEnvelope schema:

    {"error": {"code": "...", "message": "...", "details": {...}}}
    """

    def __init__(self, status, code, message, details=None):
        super().__init__(message)
        self.status = status
        self.code = code
        self.message = message
        self.details = details or {}

    @classmethod
    def from_envelope(cls, status, decoded):
        error = (decoded or {}).get("error") or {}

        return cls(
            status,
            error.get("code", "http_error"),
            error.get("message", "HTTP {}".format(status)),
            error.get("details") or {},
        )
