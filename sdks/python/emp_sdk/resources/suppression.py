"""
GENERATED FILE — do not edit by hand.

Suppression resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

from urllib.parse import quote


class Suppression:
    """Suppression — Blacklist and suppression lists."""

    def __init__(self, client):
        self.client = client

    def list_blacklist(self, query=None):
        """List blacklist entries.

        GET /blacklist (operationId: listBlacklist)
        """
        return self.client.request("GET", "/blacklist", query)

    def list_blacklist_all(self, query=None, max_pages=0):
        """Every page of listBlacklist, merged into one list."""
        return self.client.paginate("/blacklist", query, max_pages)

    def create_blacklist_entry(self, body, query=None):
        """Blacklist an email or domain.

        POST /blacklist (operationId: createBlacklistEntry)
        """
        return self.client.request("POST", "/blacklist", query, body)

    def delete_blacklist_entry(self, email, query=None):
        """Remove one of your own blacklist entries.

        DELETE /blacklist/{email} (operationId: deleteBlacklistEntry)
        """
        return self.client.request("DELETE", f"/blacklist/{quote(str(email), safe='')}", query)

    def list_suppression_lists(self, query=None):
        """List suppression lists.

        GET /suppression-lists (operationId: listSuppressionLists)
        """
        return self.client.request("GET", "/suppression-lists", query)

    def list_suppression_lists_all(self, query=None, max_pages=0):
        """Every page of listSuppressionLists, merged into one list."""
        return self.client.paginate("/suppression-lists", query, max_pages)

    def create_suppression_list(self, body, query=None):
        """Create a suppression list.

        POST /suppression-lists (operationId: createSuppressionList)
        """
        return self.client.request("POST", "/suppression-lists", query, body)

    def add_suppression_emails(self, uid, body, query=None):
        """Add emails to a suppression list.

        POST /suppression-lists/{uid}/emails (operationId: addSuppressionEmails)
        """
        return self.client.request("POST", f"/suppression-lists/{quote(str(uid), safe='')}/emails", query, body)
