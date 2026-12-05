"""
GENERATED FILE — do not edit by hand.

DeliveryServers resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

from urllib.parse import quote


class DeliveryServers:
    """Delivery servers — Sending (delivery) servers. Secrets are write-only."""

    def __init__(self, client):
        self.client = client

    def list_delivery_servers(self, query=None):
        """List delivery servers.

        GET /delivery-servers (operationId: listDeliveryServers)
        """
        return self.client.request("GET", "/delivery-servers", query)

    def list_delivery_servers_all(self, query=None, max_pages=0):
        """Every page of listDeliveryServers, merged into one list."""
        return self.client.paginate("/delivery-servers", query, max_pages)

    def create_delivery_server(self, body, query=None):
        """Create a delivery server.

        POST /delivery-servers (operationId: createDeliveryServer)
        """
        return self.client.request("POST", "/delivery-servers", query, body)

    def get_delivery_server(self, uid, query=None):
        """Get a delivery server.

        GET /delivery-servers/{uid} (operationId: getDeliveryServer)
        """
        return self.client.request("GET", f"/delivery-servers/{quote(str(uid), safe='')}", query)

    def update_delivery_server(self, uid, body, query=None):
        """Update a delivery server.

        PUT /delivery-servers/{uid} (operationId: updateDeliveryServer)
        """
        return self.client.request("PUT", f"/delivery-servers/{quote(str(uid), safe='')}", query, body)

    def delete_delivery_server(self, uid, query=None):
        """Delete a delivery server.

        DELETE /delivery-servers/{uid} (operationId: deleteDeliveryServer)
        """
        return self.client.request("DELETE", f"/delivery-servers/{quote(str(uid), safe='')}", query)
