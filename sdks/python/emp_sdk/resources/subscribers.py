"""
GENERATED FILE — do not edit by hand.

Subscribers resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

from urllib.parse import quote


class Subscribers:
    """Subscribers — List subscribers and lifecycle actions."""

    def __init__(self, client):
        self.client = client

    def unsubscribe_everywhere(self, body, query=None):
        """Unsubscribe an email address from every list.

        POST /lists/subscribers/unsubscribe-by-email-from-all-lists (operationId: unsubscribeEverywhere)
        """
        return self.client.request("POST", "/lists/subscribers/unsubscribe-by-email-from-all-lists", query, body)

    def list_subscribers(self, uid, query=None):
        """List subscribers.

        GET /lists/{uid}/subscribers (operationId: listSubscribers)
        """
        return self.client.request("GET", f"/lists/{quote(str(uid), safe='')}/subscribers", query)

    def list_subscribers_all(self, uid, query=None, max_pages=0):
        """Every page of listSubscribers, merged into one list."""
        return self.client.paginate(f"/lists/{quote(str(uid), safe='')}/subscribers", query, max_pages)

    def create_subscriber(self, uid, body, query=None):
        """Create a subscriber.

        POST /lists/{uid}/subscribers (operationId: createSubscriber)
        """
        return self.client.request("POST", f"/lists/{quote(str(uid), safe='')}/subscribers", query, body)

    def bulk_subscribers(self, uid, body, query=None):
        """Bulk create/update subscribers.

        POST /lists/{uid}/subscribers/bulk (operationId: bulkSubscribers)
        """
        return self.client.request("POST", f"/lists/{quote(str(uid), safe='')}/subscribers/bulk", query, body)

    def search_subscriber_by_email(self, uid, query=None):
        """Find a subscriber by email.

        GET /lists/{uid}/subscribers/search-by-email (operationId: searchSubscriberByEmail)
        """
        return self.client.request("GET", f"/lists/{quote(str(uid), safe='')}/subscribers/search-by-email", query)

    def get_subscriber(self, uid, subscriber_uid, query=None):
        """Get a subscriber.

        GET /lists/{uid}/subscribers/{subscriberUid} (operationId: getSubscriber)
        """
        return self.client.request("GET", f"/lists/{quote(str(uid), safe='')}/subscribers/{quote(str(subscriber_uid), safe='')}", query)

    def update_subscriber(self, uid, subscriber_uid, body, query=None):
        """Update a subscriber.

        PUT /lists/{uid}/subscribers/{subscriberUid} (operationId: updateSubscriber)
        """
        return self.client.request("PUT", f"/lists/{quote(str(uid), safe='')}/subscribers/{quote(str(subscriber_uid), safe='')}", query, body)

    def delete_subscriber(self, uid, subscriber_uid, query=None):
        """Delete a subscriber.

        DELETE /lists/{uid}/subscribers/{subscriberUid} (operationId: deleteSubscriber)
        """
        return self.client.request("DELETE", f"/lists/{quote(str(uid), safe='')}/subscribers/{quote(str(subscriber_uid), safe='')}", query)

    def unsubscribe_subscriber(self, uid, subscriber_uid, query=None):
        """Unsubscribe a subscriber.

        PUT /lists/{uid}/subscribers/{subscriberUid}/unsubscribe (operationId: unsubscribeSubscriber)
        """
        return self.client.request("PUT", f"/lists/{quote(str(uid), safe='')}/subscribers/{quote(str(subscriber_uid), safe='')}/unsubscribe", query)
