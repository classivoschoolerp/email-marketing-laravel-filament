"""
GENERATED FILE — do not edit by hand.

Segments resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

from urllib.parse import quote


class Segments:
    """Segments — Condition-based list segments."""

    def __init__(self, client):
        self.client = client

    def list_segments(self, uid, query=None):
        """List segments.

        GET /lists/{uid}/segments (operationId: listSegments)
        """
        return self.client.request("GET", f"/lists/{quote(str(uid), safe='')}/segments", query)

    def create_segment(self, uid, body, query=None):
        """Create a segment.

        POST /lists/{uid}/segments (operationId: createSegment)
        """
        return self.client.request("POST", f"/lists/{quote(str(uid), safe='')}/segments", query, body)

    def get_segment(self, uid, segment_uid, query=None):
        """Get a segment.

        GET /lists/{uid}/segments/{segmentUid} (operationId: getSegment)
        """
        return self.client.request("GET", f"/lists/{quote(str(uid), safe='')}/segments/{quote(str(segment_uid), safe='')}", query)

    def update_segment(self, uid, segment_uid, body, query=None):
        """Update a segment.

        PUT /lists/{uid}/segments/{segmentUid} (operationId: updateSegment)
        """
        return self.client.request("PUT", f"/lists/{quote(str(uid), safe='')}/segments/{quote(str(segment_uid), safe='')}", query, body)

    def delete_segment(self, uid, segment_uid, query=None):
        """Delete a segment.

        DELETE /lists/{uid}/segments/{segmentUid} (operationId: deleteSegment)
        """
        return self.client.request("DELETE", f"/lists/{quote(str(uid), safe='')}/segments/{quote(str(segment_uid), safe='')}", query)
