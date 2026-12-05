"""
GENERATED FILE — do not edit by hand.

Templates resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

from urllib.parse import quote


class Templates:
    """Templates — Email templates."""

    def __init__(self, client):
        self.client = client

    def list_templates(self, query=None):
        """List templates.

        GET /templates (operationId: listTemplates)
        """
        return self.client.request("GET", "/templates", query)

    def list_templates_all(self, query=None, max_pages=0):
        """Every page of listTemplates, merged into one list."""
        return self.client.paginate("/templates", query, max_pages)

    def create_template(self, body, query=None):
        """Create a template.

        POST /templates (operationId: createTemplate)
        """
        return self.client.request("POST", "/templates", query, body)

    def get_template(self, uid, query=None):
        """Get a template.

        GET /templates/{uid} (operationId: getTemplate)
        """
        return self.client.request("GET", f"/templates/{quote(str(uid), safe='')}", query)

    def update_template(self, uid, body, query=None):
        """Update a template.

        PUT /templates/{uid} (operationId: updateTemplate)
        """
        return self.client.request("PUT", f"/templates/{quote(str(uid), safe='')}", query, body)

    def delete_template(self, uid, query=None):
        """Delete a template.

        DELETE /templates/{uid} (operationId: deleteTemplate)
        """
        return self.client.request("DELETE", f"/templates/{quote(str(uid), safe='')}", query)
