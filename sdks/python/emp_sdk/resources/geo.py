"""
GENERATED FILE — do not edit by hand.

Geo resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""


class Geo:
    """Geo — Countries and zones."""

    def __init__(self, client):
        self.client = client

    def list_countries(self, query=None):
        """List countries.

        GET /countries (operationId: listCountries)
        """
        return self.client.request("GET", "/countries", query)

    def list_zones(self, query=None):
        """List zones for a country.

        GET /zones (operationId: listZones)
        """
        return self.client.request("GET", "/zones", query)
