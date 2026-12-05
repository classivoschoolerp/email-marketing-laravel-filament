"""
GENERATED FILE — do not edit by hand.

Events resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""


class Events:
    """Events — Custom event ingestion for automation triggers."""

    def __init__(self, client):
        self.client = client

    def ingest_event(self, body, query=None):
        """Raise a custom event for a subscriber.

        POST /events (operationId: ingestEvent)
        """
        return self.client.request("POST", "/events", query, body)
