"""
GENERATED FILE — do not edit by hand.

Campaigns resource, emitted by App\\Services\\Api\\Sdk\\SdkGenerator from the
OpenAPI 3.1 document served at GET /api/v1/openapi.json.
Re-generate with: php artisan emp:sdk-generate python
"""

from urllib.parse import quote


class Campaigns:
    """Campaigns — Campaigns, lifecycle and statistics."""

    def __init__(self, client):
        self.client = client

    def list_campaigns(self, query=None):
        """List campaigns.

        GET /campaigns (operationId: listCampaigns)
        """
        return self.client.request("GET", "/campaigns", query)

    def list_campaigns_all(self, query=None, max_pages=0):
        """Every page of listCampaigns, merged into one list."""
        return self.client.paginate("/campaigns", query, max_pages)

    def create_campaign(self, body, query=None):
        """Create a draft campaign.

        POST /campaigns (operationId: createCampaign)
        """
        return self.client.request("POST", "/campaigns", query, body)

    def get_campaign(self, uid, query=None):
        """Get a campaign.

        GET /campaigns/{uid} (operationId: getCampaign)
        """
        return self.client.request("GET", f"/campaigns/{quote(str(uid), safe='')}", query)

    def update_campaign(self, uid, body, query=None):
        """Update a campaign.

        PUT /campaigns/{uid} (operationId: updateCampaign)
        """
        return self.client.request("PUT", f"/campaigns/{quote(str(uid), safe='')}", query, body)

    def delete_campaign(self, uid, query=None):
        """Delete a campaign.

        DELETE /campaigns/{uid} (operationId: deleteCampaign)
        """
        return self.client.request("DELETE", f"/campaigns/{quote(str(uid), safe='')}", query)

    def pause_unpause_campaign(self, uid, query=None):
        """Pause or resume a campaign.

        PUT /campaigns/{uid}/pause-unpause (operationId: pauseUnpauseCampaign)
        """
        return self.client.request("PUT", f"/campaigns/{quote(str(uid), safe='')}/pause-unpause", query)

    def campaign_stats(self, uid, query=None):
        """Campaign statistics.

        GET /campaigns/{uid}/stats (operationId: campaignStats)
        """
        return self.client.request("GET", f"/campaigns/{quote(str(uid), safe='')}/stats", query)

    def campaign_bounces(self, uid, query=None):
        """Campaign bounce log.

        GET /campaigns/{uid}/bounces (operationId: campaignBounces)
        """
        return self.client.request("GET", f"/campaigns/{quote(str(uid), safe='')}/bounces", query)

    def campaign_bounces_all(self, uid, query=None, max_pages=0):
        """Every page of campaignBounces, merged into one list."""
        return self.client.paginate(f"/campaigns/{quote(str(uid), safe='')}/bounces", query, max_pages)

    def campaign_opens(self, uid, query=None):
        """Campaign open log.

        GET /campaigns/{uid}/opens (operationId: campaignOpens)
        """
        return self.client.request("GET", f"/campaigns/{quote(str(uid), safe='')}/opens", query)

    def campaign_opens_all(self, uid, query=None, max_pages=0):
        """Every page of campaignOpens, merged into one list."""
        return self.client.paginate(f"/campaigns/{quote(str(uid), safe='')}/opens", query, max_pages)

    def campaign_clicks(self, uid, query=None):
        """Campaign click log.

        GET /campaigns/{uid}/clicks (operationId: campaignClicks)
        """
        return self.client.request("GET", f"/campaigns/{quote(str(uid), safe='')}/clicks", query)

    def campaign_clicks_all(self, uid, query=None, max_pages=0):
        """Every page of campaignClicks, merged into one list."""
        return self.client.paginate(f"/campaigns/{quote(str(uid), safe='')}/clicks", query, max_pages)

    def campaign_unsubscribes(self, uid, query=None):
        """Campaign unsubscribe log.

        GET /campaigns/{uid}/unsubscribes (operationId: campaignUnsubscribes)
        """
        return self.client.request("GET", f"/campaigns/{quote(str(uid), safe='')}/unsubscribes", query)

    def campaign_unsubscribes_all(self, uid, query=None, max_pages=0):
        """Every page of campaignUnsubscribes, merged into one list."""
        return self.client.paginate(f"/campaigns/{quote(str(uid), safe='')}/unsubscribes", query, max_pages)

    def campaign_delivery_logs(self, uid, query=None):
        """Campaign delivery log.

        GET /campaigns/{uid}/delivery-logs (operationId: campaignDeliveryLogs)
        """
        return self.client.request("GET", f"/campaigns/{quote(str(uid), safe='')}/delivery-logs", query)

    def campaign_delivery_logs_all(self, uid, query=None, max_pages=0):
        """Every page of campaignDeliveryLogs, merged into one list."""
        return self.client.paginate(f"/campaigns/{quote(str(uid), safe='')}/delivery-logs", query, max_pages)
