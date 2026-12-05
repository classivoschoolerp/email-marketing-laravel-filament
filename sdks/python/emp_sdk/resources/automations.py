"""
GENERATED FILE — do not edit by hand.

Automations resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

from urllib.parse import quote


class Automations:
    """Automations — Automation enrollment."""

    def __init__(self, client):
        self.client = client

    def enroll_in_automation(self, uid, body, query=None):
        """Enroll a subscriber into an automation.

        POST /automations/{uid}/enroll (operationId: enrollInAutomation)
        """
        return self.client.request("POST", f"/automations/{quote(str(uid), safe='')}/enroll", query, body)
