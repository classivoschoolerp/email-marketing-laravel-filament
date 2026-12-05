"""
GENERATED FILE — do not edit by hand.

Fields resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

from urllib.parse import quote


class Fields:
    """Fields — Per-list custom fields."""

    def __init__(self, client):
        self.client = client

    def list_fields(self, uid, query=None):
        """List custom fields.

        GET /lists/{uid}/fields (operationId: listFields)
        """
        return self.client.request("GET", f"/lists/{quote(str(uid), safe='')}/fields", query)

    def create_field(self, uid, body, query=None):
        """Create a custom field.

        POST /lists/{uid}/fields (operationId: createField)
        """
        return self.client.request("POST", f"/lists/{quote(str(uid), safe='')}/fields", query, body)

    def get_field(self, uid, field_id, query=None):
        """Get a custom field.

        GET /lists/{uid}/fields/{fieldId} (operationId: getField)
        """
        return self.client.request("GET", f"/lists/{quote(str(uid), safe='')}/fields/{quote(str(field_id), safe='')}", query)

    def update_field(self, uid, field_id, body, query=None):
        """Update a custom field.

        PUT /lists/{uid}/fields/{fieldId} (operationId: updateField)
        """
        return self.client.request("PUT", f"/lists/{quote(str(uid), safe='')}/fields/{quote(str(field_id), safe='')}", query, body)

    def delete_field(self, uid, field_id, query=None):
        """Delete a custom field.

        DELETE /lists/{uid}/fields/{fieldId} (operationId: deleteField)
        """
        return self.client.request("DELETE", f"/lists/{quote(str(uid), safe='')}/fields/{quote(str(field_id), safe='')}", query)
