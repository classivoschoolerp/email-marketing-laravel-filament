"""
GENERATED FILE — do not edit by hand.

Lists resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

from urllib.parse import quote


class Lists:
    """Lists — Email lists (audiences)."""

    def __init__(self, client):
        self.client = client

    def list_lists(self, query=None):
        """List email lists.

        GET /lists (operationId: listLists)
        """
        return self.client.request("GET", "/lists", query)

    def list_lists_all(self, query=None, max_pages=0):
        """Every page of listLists, merged into one list."""
        return self.client.paginate("/lists", query, max_pages)

    def create_list(self, body, query=None):
        """Create an email list.

        POST /lists (operationId: createList)
        """
        return self.client.request("POST", "/lists", query, body)

    def get_list(self, uid, query=None):
        """Get a list with counters.

        GET /lists/{uid} (operationId: getList)
        """
        return self.client.request("GET", f"/lists/{quote(str(uid), safe='')}", query)

    def update_list(self, uid, body, query=None):
        """Update a list.

        PUT /lists/{uid} (operationId: updateList)
        """
        return self.client.request("PUT", f"/lists/{quote(str(uid), safe='')}", query, body)

    def delete_list(self, uid, query=None):
        """Delete a list.

        DELETE /lists/{uid} (operationId: deleteList)
        """
        return self.client.request("DELETE", f"/lists/{quote(str(uid), safe='')}", query)
