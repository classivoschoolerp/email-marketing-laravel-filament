"""
GENERATED FILE — do not edit by hand.

Sms resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

from urllib.parse import quote


class Sms:
    """SMS — Transactional SMS."""

    def __init__(self, client):
        self.client = client

    def send_transactional_sms(self, body, query=None):
        """Send a transactional SMS.

        POST /sms/send (operationId: sendTransactionalSms)
        """
        return self.client.request("POST", "/sms/send", query, body)

    def get_sms(self, id, query=None):
        """Get the status of an SMS.

        GET /sms/{id} (operationId: getSms)
        """
        return self.client.request("GET", f"/sms/{quote(str(id), safe='')}", query)
