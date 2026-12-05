"""
GENERATED FILE — do not edit by hand.

Meta resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""


class Meta:
    """Meta — API metadata."""

    def __init__(self, client):
        self.client = client

    def open_api_document(self, query=None):
        """This OpenAPI 3.1 document.

        GET /openapi.json (operationId: openApiDocument)
        """
        return self.client.request("GET", "/openapi.json", query)
