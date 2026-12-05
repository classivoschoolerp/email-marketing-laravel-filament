<?php

declare(strict_types=1);

namespace App\Services\Api;

use Illuminate\Support\Facades\Route;

/**
 * Hand-authored OpenAPI 3.1 document for API v1 (F-Endpoints-to-impleme-027).
 * No generator package — this class IS the spec source; a Pest test asserts
 * every registered /api/v1 route appears in paths(), so the document cannot
 * silently drift from the router. Serves /api/v1/openapi.json and feeds the
 * customer-panel docs page (§2.14.3) including its generated code samples.
 * Operation summaries are API documentation content (single-language, like the
 * spec itself); all UI chrome around them is translated in the Blade view.
 */
final class OpenApiSpec
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return $this->withoutUnregisteredPaths($this->document());
    }

    /**
     * Optional modules add their own endpoints. The document only describes
     * paths whose route is registered on this install, and only the tags
     * those paths still use.
     *
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function withoutUnregisteredPaths(array $spec): array
    {
        $registered = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = '/'.ltrim($route->uri(), '/');

            if (str_starts_with($uri, '/api/v1/')) {
                $registered[preg_replace('/\{[^}]+\}/', '{}', substr($uri, 7))] = true;
            }
        }

        if ($registered === []) {
            return $spec;
        }

        $usedTags = [];

        foreach ($spec['paths'] as $path => $operations) {
            if (! isset($registered[preg_replace('/\{[^}]+\}/', '{}', $path)])) {
                unset($spec['paths'][$path]);

                continue;
            }

            foreach ((array) $operations as $operation) {
                foreach ((array) ($operation['tags'] ?? []) as $tag) {
                    $usedTags[$tag] = true;
                }
            }
        }

        $spec['tags'] = array_values(array_filter(
            $spec['tags'],
            static fn (array $tag): bool => isset($usedTags[$tag['name']]),
        ));

        return $spec;
    }

    /**
     * @return array<string, mixed>
     */
    private function document(): array
    {
        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => config('app.name').' API',
                'version' => '1.0.0',
                'description' => 'REST API v1 — JSON over HTTPS. Successful responses use `{"data": ..., "meta": {...}}`; errors use `{"error": {"code", "message", "details"}}`. Collections support `page[number]`, `page[size]`, `filter[...]`, `sort` and sparse `fields`.',
            ],
            'servers' => [
                ['url' => rtrim((string) config('app.url'), '/').'/api/v1'],
            ],
            'security' => [
                ['ApiKeyPair' => []],
                ['BearerToken' => []],
            ],
            'tags' => [
                ['name' => 'Lists', 'description' => 'Email lists (audiences).'],
                ['name' => 'Subscribers', 'description' => 'List subscribers and lifecycle actions.'],
                ['name' => 'Fields', 'description' => 'Per-list custom fields.'],
                ['name' => 'Segments', 'description' => 'Condition-based list segments.'],
                ['name' => 'Campaigns', 'description' => 'Campaigns, lifecycle and statistics.'],
                ['name' => 'Templates', 'description' => 'Email templates.'],
                // WP-42 (Part 5 F-Endpoints-to-impleme-015/020/021/022).
                ['name' => 'Delivery servers', 'description' => 'Sending (delivery) servers. Secrets are write-only.'],
                ['name' => 'Automations', 'description' => 'Automation enrollment.'],
                ['name' => 'Events', 'description' => 'Custom event ingestion for automation triggers.'],
                ['name' => 'Customers', 'description' => 'Platform customers — requires an API key carrying the `admin` scope.'],
                ['name' => 'Transactional', 'description' => 'Transactional email: send, send-template, batch and per-message status.'],
                ['name' => 'SMS', 'description' => 'Transactional SMS.'],
                ['name' => 'Suppression', 'description' => 'Blacklist and suppression lists.'],
                ['name' => 'Geo', 'description' => 'Countries and zones.'],
                // WP-38 (spec §6.7 F-6.7-001).
                ['name' => 'SSO', 'description' => 'One-time login tokens for external portals.'],
                // WP-41 (spec §6.8 F-6.8-001/002).
                ['name' => 'Zapier', 'description' => 'Zapier app: REST hook subscriptions, trigger samples and actions.'],
                ['name' => 'WordPress', 'description' => 'WordPress / WooCommerce contact synchronisation.'],
                ['name' => 'Meta', 'description' => 'API metadata.'],
            ],
            'paths' => $this->paths(),
            'components' => [
                'securitySchemes' => [
                    'ApiKeyPair' => [
                        'type' => 'apiKey',
                        'in' => 'header',
                        'name' => 'X-API-KEY',
                        'description' => 'Public key in X-API-KEY plus the secret in X-API-SECRET. When the server requires signed requests, replace X-API-SECRET with X-API-SIGNATURE: a lowercase hex HMAC-SHA-256 over "METHOD\nPATH\nSORTED-QUERY\nBODY-SHA256" keyed with your secret.',
                    ],
                    'BearerToken' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'description' => 'Authorization: Bearer {public}:{secret}.',
                    ],
                ],
                'parameters' => $this->sharedParameters(),
                'schemas' => $this->schemas(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paths(): array
    {
        $collectionParams = [
            ['$ref' => '#/components/parameters/PageNumber'],
            ['$ref' => '#/components/parameters/PageSize'],
            ['$ref' => '#/components/parameters/Sort'],
            ['$ref' => '#/components/parameters/Fields'],
        ];
        $uid = fn (string $name, string $description): array => [
            'name' => $name, 'in' => 'path', 'required' => true,
            'schema' => ['type' => 'string'], 'description' => $description,
        ];
        $listUid = $uid('uid', 'List uid.');

        return [
            '/lists' => [
                'get' => $this->op('Lists', 'listLists', 'List email lists', [
                    'parameters' => [...$collectionParams, $this->filterParam('status, name, opt_in, opt_out')],
                    'responses' => $this->collectionResponses('EmailList'),
                ]),
                'post' => $this->op('Lists', 'createList', 'Create an email list', [
                    'requestBody' => $this->body('ListInput'),
                    'responses' => $this->itemResponses('EmailList', created: true),
                ]),
            ],
            '/lists/{uid}' => [
                'get' => $this->op('Lists', 'getList', 'Get a list with counters', [
                    'parameters' => [$listUid],
                    'responses' => $this->itemResponses('EmailList'),
                ]),
                'put' => $this->op('Lists', 'updateList', 'Update a list', [
                    'parameters' => [$listUid],
                    'requestBody' => $this->body('ListInput'),
                    'responses' => $this->itemResponses('EmailList'),
                ]),
                'delete' => $this->op('Lists', 'deleteList', 'Delete a list', [
                    'parameters' => [$listUid],
                    'responses' => $this->deleteResponses(),
                ]),
            ],
            '/lists/subscribers/unsubscribe-by-email-from-all-lists' => [
                'post' => $this->op('Subscribers', 'unsubscribeEverywhere', 'Unsubscribe an email address from every list', [
                    'requestBody' => $this->body('EmailInput'),
                    'responses' => $this->itemResponses('UnsubscribeAllResult'),
                ]),
            ],
            '/lists/{uid}/subscribers' => [
                'get' => $this->op('Subscribers', 'listSubscribers', 'List subscribers', [
                    'parameters' => [$listUid, ...$collectionParams, $this->filterParam('status, source, email')],
                    'responses' => $this->collectionResponses('Subscriber'),
                ]),
                'post' => $this->op('Subscribers', 'createSubscriber', 'Create a subscriber', [
                    'description' => 'Runs the blacklist import guard and real-time verification gate. Duplicates return 409 unless `on_duplicate=update`.',
                    'parameters' => [$listUid],
                    'requestBody' => $this->body('SubscriberInput'),
                    'responses' => $this->itemResponses('Subscriber', created: true) + [
                        '409' => $this->errorResponse('Duplicate subscriber.'),
                    ],
                ]),
            ],
            '/lists/{uid}/subscribers/bulk' => [
                'post' => $this->op('Subscribers', 'bulkSubscribers', 'Bulk create/update subscribers', [
                    'description' => 'Payloads above the sync threshold are queued in chunks (202); smaller payloads return per-item results.',
                    'parameters' => [$listUid],
                    'requestBody' => $this->body('SubscriberBulkInput'),
                    'responses' => [
                        '200' => $this->jsonResponse('Processed synchronously.', ['$ref' => '#/components/schemas/BulkResult']),
                        '202' => $this->jsonResponse('Queued for processing.', ['$ref' => '#/components/schemas/BulkQueued']),
                        '422' => $this->errorResponse('Validation failed or payload too large.'),
                    ] + $this->authResponses(),
                ]),
            ],
            '/lists/{uid}/subscribers/search-by-email' => [
                'get' => $this->op('Subscribers', 'searchSubscriberByEmail', 'Find a subscriber by email', [
                    'parameters' => [$listUid, [
                        'name' => 'email', 'in' => 'query', 'required' => true,
                        'schema' => ['type' => 'string', 'format' => 'email'],
                        'description' => 'Email address to look up.',
                    ]],
                    'responses' => $this->itemResponses('Subscriber'),
                ]),
            ],
            '/lists/{uid}/subscribers/{subscriberUid}' => [
                'get' => $this->op('Subscribers', 'getSubscriber', 'Get a subscriber', [
                    'parameters' => [$listUid, $uid('subscriberUid', 'Subscriber uid.')],
                    'responses' => $this->itemResponses('Subscriber'),
                ]),
                'put' => $this->op('Subscribers', 'updateSubscriber', 'Update a subscriber', [
                    'parameters' => [$listUid, $uid('subscriberUid', 'Subscriber uid.')],
                    'requestBody' => $this->body('SubscriberInput'),
                    'responses' => $this->itemResponses('Subscriber') + [
                        '409' => $this->errorResponse('Duplicate subscriber.'),
                    ],
                ]),
                'delete' => $this->op('Subscribers', 'deleteSubscriber', 'Delete a subscriber', [
                    'parameters' => [$listUid, $uid('subscriberUid', 'Subscriber uid.')],
                    'responses' => $this->deleteResponses(),
                ]),
            ],
            '/lists/{uid}/subscribers/{subscriberUid}/unsubscribe' => [
                'put' => $this->op('Subscribers', 'unsubscribeSubscriber', 'Unsubscribe a subscriber', [
                    'description' => 'Idempotent — the status moves to `unsubscribed` through the model so lifecycle cascades fire.',
                    'parameters' => [$listUid, $uid('subscriberUid', 'Subscriber uid.')],
                    'responses' => $this->itemResponses('Subscriber'),
                ]),
            ],
            '/lists/{uid}/fields' => [
                'get' => $this->op('Fields', 'listFields', 'List custom fields', [
                    'parameters' => [$listUid, ['$ref' => '#/components/parameters/Fields']],
                    'responses' => $this->itemResponses('ListFieldCollection'),
                ]),
                'post' => $this->op('Fields', 'createField', 'Create a custom field', [
                    'parameters' => [$listUid],
                    'requestBody' => $this->body('ListFieldInput'),
                    'responses' => $this->itemResponses('ListField', created: true),
                ]),
            ],
            '/lists/{uid}/fields/{fieldId}' => [
                'get' => $this->op('Fields', 'getField', 'Get a custom field', [
                    'parameters' => [$listUid, $this->idParam('fieldId', 'Field id.')],
                    'responses' => $this->itemResponses('ListField'),
                ]),
                'put' => $this->op('Fields', 'updateField', 'Update a custom field', [
                    'parameters' => [$listUid, $this->idParam('fieldId', 'Field id.')],
                    'requestBody' => $this->body('ListFieldInput'),
                    'responses' => $this->itemResponses('ListField'),
                ]),
                'delete' => $this->op('Fields', 'deleteField', 'Delete a custom field', [
                    'parameters' => [$listUid, $this->idParam('fieldId', 'Field id.')],
                    'responses' => $this->deleteResponses(),
                ]),
            ],
            '/lists/{uid}/segments' => [
                'get' => $this->op('Segments', 'listSegments', 'List segments', [
                    'parameters' => [$listUid, ['$ref' => '#/components/parameters/Fields']],
                    'responses' => $this->itemResponses('SegmentCollection'),
                ]),
                'post' => $this->op('Segments', 'createSegment', 'Create a segment', [
                    'description' => 'Conditions are validated against the segment vocabulary: condition types field/date/status/campaign with their operator families.',
                    'parameters' => [$listUid],
                    'requestBody' => $this->body('SegmentInput'),
                    'responses' => $this->itemResponses('Segment', created: true),
                ]),
            ],
            '/lists/{uid}/segments/{segmentUid}' => [
                'get' => $this->op('Segments', 'getSegment', 'Get a segment', [
                    'parameters' => [$listUid, $uid('segmentUid', 'Segment uid.')],
                    'responses' => $this->itemResponses('Segment'),
                ]),
                'put' => $this->op('Segments', 'updateSegment', 'Update a segment', [
                    'parameters' => [$listUid, $uid('segmentUid', 'Segment uid.')],
                    'requestBody' => $this->body('SegmentInput'),
                    'responses' => $this->itemResponses('Segment'),
                ]),
                'delete' => $this->op('Segments', 'deleteSegment', 'Delete a segment', [
                    'parameters' => [$listUid, $uid('segmentUid', 'Segment uid.')],
                    'responses' => $this->deleteResponses(),
                ]),
            ],
            '/campaigns' => [
                'get' => $this->op('Campaigns', 'listCampaigns', 'List campaigns', [
                    'parameters' => [...$collectionParams, $this->filterParam('status, type, name')],
                    'responses' => $this->collectionResponses('Campaign'),
                ]),
                'post' => $this->op('Campaigns', 'createCampaign', 'Create a draft campaign', [
                    'description' => 'Creates a DRAFT. Scheduling/sending stay panel actions; quota and type permissions are enforced.',
                    'requestBody' => $this->body('CampaignInput'),
                    'responses' => $this->itemResponses('Campaign', created: true),
                ]),
            ],
            '/campaigns/{uid}' => [
                'get' => $this->op('Campaigns', 'getCampaign', 'Get a campaign', [
                    'parameters' => [$uid('uid', 'Campaign uid.')],
                    'responses' => $this->itemResponses('Campaign'),
                ]),
                'put' => $this->op('Campaigns', 'updateCampaign', 'Update a campaign', [
                    'parameters' => [$uid('uid', 'Campaign uid.')],
                    'requestBody' => $this->body('CampaignInput'),
                    'responses' => $this->itemResponses('Campaign'),
                ]),
                'delete' => $this->op('Campaigns', 'deleteCampaign', 'Delete a campaign', [
                    'parameters' => [$uid('uid', 'Campaign uid.')],
                    'responses' => $this->deleteResponses(),
                ]),
            ],
            '/campaigns/{uid}/pause-unpause' => [
                'put' => $this->op('Campaigns', 'pauseUnpauseCampaign', 'Pause or resume a campaign', [
                    'description' => 'Toggles through the campaign status machine: sending/scheduled → paused, paused → sending or scheduled.',
                    'parameters' => [$uid('uid', 'Campaign uid.')],
                    'responses' => $this->itemResponses('CampaignStatusResult'),
                ]),
            ],
            '/campaigns/{uid}/stats' => [
                'get' => $this->op('Campaigns', 'campaignStats', 'Campaign statistics', [
                    'parameters' => [$uid('uid', 'Campaign uid.')],
                    'responses' => $this->itemResponses('CampaignStats'),
                ]),
            ],
            '/campaigns/{uid}/bounces' => [
                'get' => $this->op('Campaigns', 'campaignBounces', 'Campaign bounce log', [
                    'parameters' => [$uid('uid', 'Campaign uid.'), ...$collectionParams],
                    'responses' => $this->collectionResponses('BounceRow'),
                ]),
            ],
            '/campaigns/{uid}/opens' => [
                'get' => $this->op('Campaigns', 'campaignOpens', 'Campaign open log', [
                    'parameters' => [$uid('uid', 'Campaign uid.'), ...$collectionParams],
                    'responses' => $this->collectionResponses('TrackRow'),
                ]),
            ],
            '/campaigns/{uid}/clicks' => [
                'get' => $this->op('Campaigns', 'campaignClicks', 'Campaign click log', [
                    'parameters' => [$uid('uid', 'Campaign uid.'), ...$collectionParams],
                    'responses' => $this->collectionResponses('TrackRow'),
                ]),
            ],
            '/campaigns/{uid}/unsubscribes' => [
                'get' => $this->op('Campaigns', 'campaignUnsubscribes', 'Campaign unsubscribe log', [
                    'parameters' => [$uid('uid', 'Campaign uid.'), ...$collectionParams],
                    'responses' => $this->collectionResponses('TrackRow'),
                ]),
            ],
            '/campaigns/{uid}/delivery-logs' => [
                'get' => $this->op('Campaigns', 'campaignDeliveryLogs', 'Campaign delivery log', [
                    'parameters' => [$uid('uid', 'Campaign uid.'), ...$collectionParams],
                    'responses' => $this->collectionResponses('DeliveryRow'),
                ]),
            ],
            '/templates' => [
                'get' => $this->op('Templates', 'listTemplates', 'List templates', [
                    'parameters' => [...$collectionParams, $this->filterParam('name, builder')],
                    'responses' => $this->collectionResponses('Template'),
                ]),
                'post' => $this->op('Templates', 'createTemplate', 'Create a template', [
                    'requestBody' => $this->body('TemplateInput'),
                    'responses' => $this->itemResponses('Template', created: true),
                ]),
            ],
            '/templates/{uid}' => [
                'get' => $this->op('Templates', 'getTemplate', 'Get a template', [
                    'parameters' => [$uid('uid', 'Template uid.')],
                    'responses' => $this->itemResponses('Template'),
                ]),
                'put' => $this->op('Templates', 'updateTemplate', 'Update a template', [
                    'parameters' => [$uid('uid', 'Template uid.')],
                    'requestBody' => $this->body('TemplateInput'),
                    'responses' => $this->itemResponses('Template'),
                ]),
                'delete' => $this->op('Templates', 'deleteTemplate', 'Delete a template', [
                    'parameters' => [$uid('uid', 'Template uid.')],
                    'responses' => $this->deleteResponses(),
                ]),
            ],
            '/transactional-emails' => [
                'post' => $this->op('Transactional', 'sendTransactionalEmail', 'Send a transactional email', [
                    'description' => 'Accepts the message and queues it on the transactional queue. Send inline content (subject + html/text) or reference a template by slug. Enforces the separate `transactional_monthly_quota`, the `transactional.enabled` permission and the blacklist.',
                    'requestBody' => $this->body('TransactionalSendInput'),
                    'responses' => [
                        '202' => $this->jsonResponse('Accepted and queued.', [
                            'type' => 'object',
                            'properties' => ['data' => ['$ref' => '#/components/schemas/TransactionalAccepted']],
                        ]),
                        '403' => $this->errorResponse('Transactional email is disabled for this account.'),
                        '404' => $this->errorResponse('Template not found.'),
                        '422' => $this->errorResponse('Validation failed, quota exceeded, or the address is blacklisted.'),
                    ] + $this->authResponses(),
                ]),
            ],
            '/transactional-emails/send-template' => [
                'post' => $this->op('Transactional', 'sendTransactionalTemplate', 'Send a transactional email from a template', [
                    'description' => 'Same as POST /transactional-emails but `template` is required; subject, bodies and sender identity default to the template.',
                    'requestBody' => $this->body('TransactionalTemplateInput'),
                    'responses' => [
                        '202' => $this->jsonResponse('Accepted and queued.', [
                            'type' => 'object',
                            'properties' => ['data' => ['$ref' => '#/components/schemas/TransactionalAccepted']],
                        ]),
                        '403' => $this->errorResponse('Transactional email is disabled for this account.'),
                        '404' => $this->errorResponse('Template not found.'),
                        '422' => $this->errorResponse('Validation failed, quota exceeded, or the address is blacklisted.'),
                    ] + $this->authResponses(),
                ]),
            ],
            '/transactional-emails/batch' => [
                'post' => $this->op('Transactional', 'batchTransactionalEmails', 'Send a batch of transactional emails', [
                    'description' => 'Envelope-level template/subject/body/sender values apply to every message that does not override them. Partial success is reported per message: 202 when at least one was accepted, 422 when none were.',
                    'requestBody' => $this->body('TransactionalBatchInput'),
                    'responses' => [
                        '202' => $this->jsonResponse('At least one message accepted.', [
                            'type' => 'object',
                            'properties' => ['data' => ['$ref' => '#/components/schemas/TransactionalBatchResult']],
                        ]),
                        '422' => $this->jsonResponse('No message could be accepted.', [
                            'type' => 'object',
                            'properties' => ['data' => ['$ref' => '#/components/schemas/TransactionalBatchResult']],
                        ]),
                    ] + $this->authResponses(),
                ]),
            ],
            '/transactional-emails/{id}' => [
                'get' => $this->op('Transactional', 'getTransactionalEmail', 'Get the status of a transactional email', [
                    'description' => 'The `id` is the value returned when the message was accepted. Includes open/click counters, bounce/complaint timestamps, delivery time and the rendered body.',
                    'parameters' => [$uid('id', 'Transactional message id.')],
                    'responses' => $this->itemResponses('TransactionalEmail'),
                ]),
            ],
            '/sms/send' => [
                'post' => $this->op('SMS', 'sendTransactionalSms', 'Send a transactional SMS', [
                    'description' => 'Queues one SMS through the account gateway. Enforces the `sms.enabled` permission, the `sms_credits` balance and the STOP/opt-out register.',
                    'requestBody' => $this->body('SmsSendInput'),
                    'responses' => [
                        '202' => $this->jsonResponse('Accepted and queued.', [
                            'type' => 'object',
                            'properties' => ['data' => ['$ref' => '#/components/schemas/SmsAccepted']],
                        ]),
                        '403' => $this->errorResponse('SMS is disabled for this account.'),
                        '422' => $this->errorResponse('Validation failed, no credits, no gateway, or the number opted out.'),
                    ] + $this->authResponses(),
                ]),
            ],
            '/sms/{id}' => [
                'get' => $this->op('SMS', 'getSms', 'Get the status of an SMS', [
                    'parameters' => [$uid('id', 'SMS message id.')],
                    'responses' => $this->itemResponses('SmsMessage'),
                ]),
            ],
            // WP-42 F-Endpoints-to-impleme-015 — delivery servers.
            '/delivery-servers' => [
                'get' => $this->op('Delivery servers', 'listDeliveryServers', 'List delivery servers', [
                    'description' => 'Your own servers plus any system servers an admin assigned to your customer group. '
                        .'System rows report `is_system: true` and `editable: false` — writing to them answers 403.',
                    'parameters' => [...$collectionParams, $this->filterParam('type, status, name, hostname')],
                    'responses' => $this->collectionResponses('DeliveryServer'),
                ]),
                'post' => $this->op('Delivery servers', 'createDeliveryServer', 'Create a delivery server', [
                    'description' => 'Requires the `servers.delivery.add` permission, spare `max_delivery_servers` quota '
                        .'and a driver type your account is whitelisted for; otherwise 403.',
                    'requestBody' => $this->body('DeliveryServerInput'),
                    'responses' => $this->itemResponses('DeliveryServer', created: true),
                ]),
            ],
            '/delivery-servers/{uid}' => [
                'get' => $this->op('Delivery servers', 'getDeliveryServer', 'Get a delivery server', [
                    'parameters' => [$uid('uid', 'Delivery server uid.')],
                    'responses' => $this->itemResponses('DeliveryServer'),
                ]),
                'put' => $this->op('Delivery servers', 'updateDeliveryServer', 'Update a delivery server', [
                    'description' => 'The `type` cannot be changed. System and admin-locked servers are read-only (403).',
                    'parameters' => [$uid('uid', 'Delivery server uid.')],
                    'requestBody' => $this->body('DeliveryServerUpdateInput'),
                    'responses' => $this->itemResponses('DeliveryServer'),
                ]),
                'delete' => $this->op('Delivery servers', 'deleteDeliveryServer', 'Delete a delivery server', [
                    'parameters' => [$uid('uid', 'Delivery server uid.')],
                    'responses' => $this->deleteResponses(),
                ]),
            ],
            // WP-42 F-Endpoints-to-impleme-020 — automation enrollment.
            '/automations/{uid}/enroll' => [
                'post' => $this->op('Automations', 'enrollInAutomation', 'Enroll a subscriber into an automation', [
                    'description' => 'Runs the same enrollment service as the UI, so the automation\'s re-entry rules apply: '
                        .'an active run always blocks a second entry. Repeat calls are therefore safe and answer 200 with '
                        .'`enrolled: false`. A successful entry answers 201.',
                    'parameters' => [$uid('uid', 'Automation uid.')],
                    'requestBody' => $this->body('AutomationEnrollInput'),
                    'responses' => [
                        '201' => $this->jsonResponse('Enrolled.', [
                            'type' => 'object',
                            'properties' => ['data' => ['$ref' => '#/components/schemas/AutomationEnrollResult']],
                        ]),
                        '200' => $this->jsonResponse('Not enrolled — the automation\'s re-entry rules refused.', [
                            'type' => 'object',
                            'properties' => ['data' => ['$ref' => '#/components/schemas/AutomationEnrollResult']],
                        ]),
                        '409' => $this->errorResponse('The automation is not active and published.'),
                        '404' => $this->errorResponse('Unknown automation, subscriber or list.'),
                        '422' => $this->errorResponse('Validation failed.'),
                    ] + $this->authResponses(),
                ]),
            ],
            // WP-42 F-Endpoints-to-impleme-021 — custom event ingestion.
            '/events' => [
                'post' => $this->op('Events', 'ingestEvent', 'Raise a custom event for a subscriber', [
                    'description' => 'Feeds the automation event bus: enrolls automations triggered by the event and wakes '
                        .'runs parked on it. Only `form_submitted` and `survey_completed` are accepted as canonical names; '
                        .'every other name — including `subscribed`/`unsubscribed` — is namespaced to `custom:<name>` and '
                        .'can therefore never fire a lifecycle trigger. The response echoes the name actually raised.',
                    'requestBody' => $this->body('EventInput'),
                    'responses' => [
                        '202' => $this->jsonResponse('Accepted and queued.', [
                            'type' => 'object',
                            'properties' => ['data' => ['$ref' => '#/components/schemas/EventResult']],
                        ]),
                        '404' => $this->errorResponse('Unknown subscriber or list.'),
                        '422' => $this->errorResponse('Validation failed.'),
                    ] + $this->authResponses(),
                ]),
            ],
            // WP-42 F-Endpoints-to-impleme-022 — admin-scoped customer CRUD.
            '/customers' => [
                'get' => $this->op('Customers', 'listCustomers', 'List platform customers', [
                    'description' => 'Requires an API key carrying the `admin` scope; any other key answers 403 '
                        .'`insufficient_scope`. Passwords and 2FA secrets are never returned.',
                    'parameters' => [...$collectionParams, $this->filterParam('status, email, country, customer_group_id')],
                    'responses' => $this->collectionResponses('Customer'),
                ]),
                'post' => $this->op('Customers', 'createCustomer', 'Create a customer', [
                    'requestBody' => $this->body('CustomerInput'),
                    'responses' => $this->itemResponses('Customer', created: true),
                ]),
            ],
            '/customers/{uid}' => [
                'get' => $this->op('Customers', 'getCustomer', 'Get a customer', [
                    'parameters' => [$uid('uid', 'Customer uid.')],
                    'responses' => $this->itemResponses('Customer'),
                ]),
                'put' => $this->op('Customers', 'updateCustomer', 'Update a customer', [
                    'parameters' => [$uid('uid', 'Customer uid.')],
                    'requestBody' => $this->body('CustomerUpdateInput'),
                    'responses' => $this->itemResponses('Customer'),
                ]),
                'delete' => $this->op('Customers', 'deleteCustomer', 'Delete a customer', [
                    'description' => 'The account that owns the calling key cannot be deleted (403).',
                    'parameters' => [$uid('uid', 'Customer uid.')],
                    'responses' => $this->deleteResponses(),
                ]),
            ],
            '/blacklist' => [
                'get' => $this->op('Suppression', 'listBlacklist', 'List blacklist entries', [
                    'parameters' => [...$collectionParams, $this->filterParam('email, source, is_domain')],
                    'responses' => $this->collectionResponses('BlacklistEntry'),
                ]),
                'post' => $this->op('Suppression', 'createBlacklistEntry', 'Blacklist an email or domain', [
                    'requestBody' => $this->body('BlacklistInput'),
                    'responses' => $this->itemResponses('BlacklistEntry', created: true),
                ]),
            ],
            '/blacklist/{email}' => [
                'delete' => $this->op('Suppression', 'deleteBlacklistEntry', 'Remove one of your own blacklist entries', [
                    'parameters' => [[
                        'name' => 'email', 'in' => 'path', 'required' => true,
                        'schema' => ['type' => 'string'],
                        'description' => 'URL-encoded email address or domain. Only rows your account created can be removed.',
                    ]],
                    'responses' => $this->deleteResponses(),
                ]),
            ],
            '/suppression-lists' => [
                'get' => $this->op('Suppression', 'listSuppressionLists', 'List suppression lists', [
                    'parameters' => [...$collectionParams, $this->filterParam('name')],
                    'responses' => $this->collectionResponses('SuppressionList'),
                ]),
                'post' => $this->op('Suppression', 'createSuppressionList', 'Create a suppression list', [
                    'requestBody' => $this->body('SuppressionListInput'),
                    'responses' => $this->itemResponses('SuppressionList', created: true),
                ]),
            ],
            '/suppression-lists/{uid}/emails' => [
                'post' => $this->op('Suppression', 'addSuppressionEmails', 'Add emails to a suppression list', [
                    'parameters' => [$uid('uid', 'Suppression list uid.')],
                    'requestBody' => $this->body('SuppressionEmailsInput'),
                    'responses' => $this->itemResponses('SuppressionAddResult'),
                ]),
            ],
            '/countries' => [
                'get' => $this->op('Geo', 'listCountries', 'List countries', [
                    'responses' => $this->itemResponses('CountryCollection'),
                ]),
            ],
            '/zones' => [
                'get' => $this->op('Geo', 'listZones', 'List zones for a country', [
                    'description' => 'Zone (state/subdivision) data is not installed yet — returns an empty, stable-shaped collection.',
                    'parameters' => [[
                        'name' => 'country', 'in' => 'query', 'required' => false,
                        'schema' => ['type' => 'string'],
                        'description' => 'ISO 3166-1 alpha-2 country code.',
                    ]],
                    'responses' => $this->itemResponses('ZoneCollection'),
                ]),
            ],
            // WP-38 (spec §6.7 F-6.7-001): mint a short-lived, single-use
            // token that logs the CALLING KEY'S OWN tenant straight in. There
            // is deliberately no "for customer X" parameter — that would make
            // any leaked key a master key for the whole installation.
            '/sso/login-tokens' => [
                'post' => $this->op('SSO', 'createLoginToken', 'Create a one-time login token', [
                    'description' => 'Returns the plaintext token exactly once; only its SHA-256 is stored. '
                        .'The token is single-use and expires within seconds. `redirect_to` must be a '
                        .'same-origin path beginning with "/" — an absolute URL is rejected with 422.',
                    'requestBody' => [
                        'required' => false,
                        'content' => ['application/json' => ['schema' => [
                            'type' => 'object',
                            'properties' => [
                                'ttl' => [
                                    'type' => 'integer',
                                    'description' => 'Lifetime in seconds; clamped by server configuration.',
                                ],
                                'redirect_to' => [
                                    'type' => 'string',
                                    'description' => 'Same-origin path to land on after redemption.',
                                ],
                            ],
                        ]]],
                    ],
                    'responses' => [
                        '201' => [
                            'description' => 'Token created.',
                            'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => [
                                'data' => ['type' => 'object', 'properties' => [
                                    'token' => ['type' => 'string'],
                                    'login_url' => ['type' => 'string'],
                                    'expires_at' => ['type' => 'string', 'format' => 'date-time'],
                                    'redirect_to' => ['type' => 'string', 'nullable' => true],
                                    'customer_uid' => ['type' => 'string'],
                                ]],
                            ]]]],
                        ],
                        '403' => ['description' => 'The one-time login token API is disabled.'],
                        '422' => ['description' => 'Invalid ttl or redirect_to.'],
                    ],
                ]),
            ],
            // ---------------------------------------------------------------
            // WP-41 (spec §6.8 F-6.8-001): the Zapier app. REST hooks —
            // subscribe/unsubscribe/deliver — on top of the §2.14.2 webhook
            // machinery, plus the four triggers and four actions the row
            // names. App definition: docs/zapier.md.
            // ---------------------------------------------------------------
            '/zapier/me' => [
                'get' => $this->op('Zapier', 'zapierAuthTest', 'Zapier connection test', [
                    'description' => 'Zapier `authentication.test`. Confirms the key pair and identifies the connected account.',
                    'responses' => $this->itemResponses('ZapierIdentity'),
                ]),
            ],
            '/zapier/triggers' => [
                'get' => $this->op('Zapier', 'zapierCatalogue', 'List Zapier triggers and actions', [
                    'description' => 'The trigger event names a Zap may subscribe to, and the action endpoints. Every trigger is an event the platform actually produces.',
                    'responses' => $this->itemResponses('ZapierCatalogue'),
                ]),
            ],
            '/zapier/triggers/{event}/samples' => [
                'get' => $this->op('Zapier', 'zapierTriggerSamples', 'Sample payloads for a trigger', [
                    'description' => 'Zapier `performList`. Returns recent real records in the exact shape the webhook delivers, so the Zap editor can map fields. Falls back to one clearly-marked synthetic row (`_sample: true`) on an empty account.',
                    'parameters' => [[
                        'name' => 'event', 'in' => 'path', 'required' => true,
                        'schema' => ['type' => 'string'],
                        'description' => 'Trigger key (`new_subscriber`, `campaign_sent`, `unsubscribe`, `bounce`) or the platform event name.',
                    ]],
                    'responses' => $this->itemResponses('ZapierSampleCollection'),
                ]),
            ],
            '/zapier/subscriptions' => [
                'get' => $this->op('Zapier', 'listZapierSubscriptions', 'List REST hook subscriptions', [
                    'responses' => $this->itemResponses('ZapierSubscriptionCollection'),
                ]),
                'post' => $this->op('Zapier', 'createZapierSubscription', 'Subscribe to a trigger (REST hook)', [
                    'description' => 'Zapier `performSubscribe`. Creates a signed outgoing webhook bound to one event. Re-subscribing the same URL to the same event returns the existing subscription rather than duplicating deliveries.',
                    'requestBody' => $this->body('ZapierSubscribeInput'),
                    'responses' => $this->itemResponses('ZapierSubscription', created: true),
                ]),
            ],
            '/zapier/subscriptions/{uid}' => [
                'delete' => $this->op('Zapier', 'deleteZapierSubscription', 'Unsubscribe (REST hook)', [
                    'description' => 'Zapier `performUnsubscribe`. Only removes subscriptions this integration created — webhooks the customer configured by hand are untouchable through this route.',
                    'parameters' => [$uid('uid', 'Subscription id returned by the subscribe call.')],
                    'responses' => $this->deleteResponses(),
                ]),
            ],
            '/zapier/automations' => [
                'get' => $this->op('Zapier', 'listZapierAutomations', 'List automations (dropdown source)', [
                    'responses' => $this->itemResponses('ZapierAutomationCollection'),
                ]),
            ],
            '/zapier/actions/add-subscriber' => [
                'post' => $this->op('Zapier', 'zapierAddSubscriber', 'Action: add a subscriber', [
                    'description' => 'Writes through the same path as POST /lists/{uid}/subscribers — blacklist guard, real-time verification and typed custom fields all apply. Duplicates update by default.',
                    'requestBody' => $this->body('ZapierAddSubscriberInput'),
                    'responses' => $this->itemResponses('ZapierSubscriberResult', created: true),
                ]),
            ],
            '/zapier/actions/remove-subscriber' => [
                'post' => $this->op('Zapier', 'zapierRemoveSubscriber', 'Action: remove a subscriber', [
                    'description' => 'Unsubscribes by default (consent history and statistics are preserved). `mode=delete` erases the record instead.',
                    'requestBody' => $this->body('ZapierRemoveSubscriberInput'),
                    'responses' => $this->itemResponses('ZapierRemoveResult'),
                ]),
            ],
            '/zapier/actions/send-campaign' => [
                'post' => $this->op('Zapier', 'zapierSendCampaign', 'Action: send a campaign', [
                    'description' => 'Sends a DRAFT campaign immediately through the normal scheduler: pre-flight, recipient cap and the approval switch all apply, so the result can legitimately be `pending-approval`.',
                    'requestBody' => $this->body('ZapierSendCampaignInput'),
                    'responses' => $this->itemResponses('ZapierCampaignResult'),
                ]),
            ],
            '/zapier/actions/trigger-automation' => [
                'post' => $this->op('Zapier', 'zapierTriggerAutomation', 'Action: enter a subscriber into an automation', [
                    'description' => 'Enrols a subscriber, honouring the automation’s re-entry rules. An optional `event` is normalised per D-92: only `form_submitted` and `survey_completed` pass through as canonical names, everything else is namespaced `custom:` so a caller can never forge a lifecycle event.',
                    'requestBody' => $this->body('ZapierTriggerAutomationInput'),
                    'responses' => $this->itemResponses('ZapierAutomationResult'),
                ]),
            ],

            // ---------------------------------------------------------------
            // WP-41 (spec §6.8 F-6.8-002): endpoints the shipped WordPress
            // plugin calls. Plugin source: integrations/wordpress/.
            // ---------------------------------------------------------------
            '/wordpress/connection' => [
                'get' => $this->op('WordPress', 'wordpressConnection', 'Test the WordPress connection', [
                    'description' => 'Backs the plugin’s "Test connection" button: validates the key and returns the account’s lists plus the accepted source vocabulary.',
                    'responses' => $this->itemResponses('WordPressConnection'),
                ]),
            ],
            '/wordpress/sync' => [
                'post' => $this->op('WordPress', 'wordpressSync', 'Sync WordPress contacts into a segmented list', [
                    'description' => 'Batch upsert. Each contact is stamped with its WordPress origin into the list’s `WP_SOURCE` field and a dynamic segment is provisioned per source, so WP users, WooCommerce customers, blog subscribers and form submissions become separately targetable.',
                    'requestBody' => $this->body('WordPressSyncInput'),
                    'responses' => $this->itemResponses('WordPressSyncResult'),
                ]),
            ],
            '/wordpress/unsubscribe' => [
                'post' => $this->op('WordPress', 'wordpressUnsubscribe', 'Unsubscribe a WordPress contact', [
                    'description' => 'Used when a user is deleted in WordPress or a WooCommerce customer opts out. Status changes go through the model so lifecycle cascades fire.',
                    'requestBody' => $this->body('WordPressUnsubscribeInput'),
                    'responses' => $this->itemResponses('UnsubscribeAllResult'),
                ]),
            ],
            '/openapi.json' => [
                'get' => [
                    'tags' => ['Meta'],
                    'operationId' => 'openApiDocument',
                    'summary' => 'This OpenAPI 3.1 document',
                    'security' => [],
                    'responses' => [
                        '200' => ['description' => 'The OpenAPI document.'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function op(string $tag, string $operationId, string $summary, array $operation): array
    {
        return array_merge([
            'tags' => [$tag],
            'operationId' => $operationId,
            'summary' => $summary,
        ], $operation);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(string $schema): array
    {
        return [
            'required' => true,
            'content' => [
                'application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$schema]],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function jsonResponse(string $description, array $schema): array
    {
        return [
            'description' => $description,
            'content' => ['application/json' => ['schema' => $schema]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function errorResponse(string $description): array
    {
        return $this->jsonResponse($description, ['$ref' => '#/components/schemas/ErrorEnvelope']);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function authResponses(): array
    {
        return [
            '401' => $this->errorResponse('Missing or invalid credentials / signature.'),
            '403' => $this->errorResponse('API disabled for this account, or IP not allowed.'),
            '429' => $this->errorResponse('Rate limited — see Retry-After and X-RateLimit-* headers.'),
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function collectionResponses(string $schema): array
    {
        return [
            '200' => $this->jsonResponse('Paginated collection.', [
                'type' => 'object',
                'properties' => [
                    'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/'.$schema]],
                    'meta' => ['$ref' => '#/components/schemas/PaginationMeta'],
                ],
            ]),
        ] + $this->authResponses();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function itemResponses(string $schema, bool $created = false): array
    {
        $ok = $this->jsonResponse('The resource.', [
            'type' => 'object',
            'properties' => ['data' => ['$ref' => '#/components/schemas/'.$schema]],
        ]);

        $responses = $created ? ['201' => $ok] : ['200' => $ok];

        return $responses + [
            '404' => $this->errorResponse('Not found.'),
            '422' => $this->errorResponse('Validation failed.'),
        ] + $this->authResponses();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function deleteResponses(): array
    {
        return [
            '200' => $this->jsonResponse('Deleted.', [
                'type' => 'object',
                'properties' => ['data' => ['type' => 'object', 'properties' => ['deleted' => ['type' => 'boolean']]]],
            ]),
            '404' => $this->errorResponse('Not found.'),
        ] + $this->authResponses();
    }

    /**
     * @return array<string, mixed>
     */
    private function filterParam(string $columns): array
    {
        return [
            'name' => 'filter',
            'in' => 'query',
            'required' => false,
            'style' => 'deepObject',
            'explode' => true,
            'schema' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
            'description' => 'Exact-match filters. Allowed keys: '.$columns.'.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function idParam(string $name, string $description): array
    {
        return [
            'name' => $name, 'in' => 'path', 'required' => true,
            'schema' => ['type' => 'integer'], 'description' => $description,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sharedParameters(): array
    {
        return [
            'PageNumber' => [
                'name' => 'page[number]', 'in' => 'query', 'required' => false,
                'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                'description' => 'Page number.',
            ],
            'PageSize' => [
                'name' => 'page[size]', 'in' => 'query', 'required' => false,
                'schema' => ['type' => 'integer', 'minimum' => 1],
                'description' => 'Page size — capped by the server-wide max records per page.',
            ],
            'Sort' => [
                'name' => 'sort', 'in' => 'query', 'required' => false,
                'schema' => ['type' => 'string'],
                'description' => 'Comma-separated sort columns; prefix with "-" for descending (e.g. `-created_at,name`).',
            ],
            'Fields' => [
                'name' => 'fields', 'in' => 'query', 'required' => false,
                'schema' => ['type' => 'string'],
                'description' => 'Sparse fieldsets — comma-separated attribute names to include.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function schemas(): array
    {
        $str = ['type' => ['string', 'null']];
        $ts = ['type' => ['string', 'null'], 'format' => 'date-time'];

        return [
            'ErrorEnvelope' => [
                'type' => 'object',
                'properties' => [
                    'error' => [
                        'type' => 'object',
                        'required' => ['code', 'message'],
                        'properties' => [
                            'code' => ['type' => 'string'],
                            'message' => ['type' => 'string'],
                            'details' => ['type' => 'object'],
                        ],
                    ],
                ],
            ],
            'PaginationMeta' => [
                'type' => 'object',
                'properties' => [
                    'pagination' => [
                        'type' => 'object',
                        'properties' => [
                            'page' => ['type' => 'integer'],
                            'per_page' => ['type' => 'integer'],
                            'total' => ['type' => 'integer'],
                            'total_pages' => ['type' => 'integer'],
                        ],
                    ],
                ],
            ],
            'EmailList' => [
                'type' => 'object',
                'properties' => [
                    'uid' => ['type' => 'string'], 'name' => ['type' => 'string'],
                    'description' => $str, 'opt_in' => ['type' => 'string', 'enum' => ['single', 'double']],
                    'opt_out' => ['type' => 'string', 'enum' => ['single', 'double']],
                    'from_name' => $str, 'from_email' => $str, 'reply_to' => $str,
                    'default_subject' => $str, 'status' => ['type' => 'string'],
                    'counters' => ['type' => 'object', 'description' => 'Present on single-resource responses.'],
                    'created_at' => $ts, 'updated_at' => $ts,
                ],
            ],
            'ListInput' => [
                'type' => 'object',
                'required' => ['name', 'from_name', 'from_email'],
                'properties' => [
                    'name' => ['type' => 'string'], 'description' => $str,
                    'opt_in' => ['type' => 'string', 'enum' => ['single', 'double']],
                    'opt_out' => ['type' => 'string', 'enum' => ['single', 'double']],
                    'from_name' => ['type' => 'string'], 'from_email' => ['type' => 'string', 'format' => 'email'],
                    'reply_to' => $str, 'default_subject' => $str,
                    'company_name' => $str, 'company_address_1' => $str,
                    'company_city' => $str, 'company_country' => $str, 'company_zip' => $str,
                ],
                'example' => ['name' => 'Newsletter', 'from_name' => 'Acme', 'from_email' => 'news@acme.test'],
            ],
            'Subscriber' => [
                'type' => 'object',
                'properties' => [
                    'uid' => ['type' => 'string'], 'email' => ['type' => 'string', 'format' => 'email'],
                    'status' => ['type' => 'string', 'enum' => ['confirmed', 'unconfirmed', 'unsubscribed', 'blacklisted', 'disabled', 'moved', 'bounced']],
                    'source' => ['type' => 'string'], 'ip' => $str,
                    'subscribed_at' => $ts, 'confirmed_at' => $ts, 'unsubscribed_at' => $ts,
                    'created_at' => $ts, 'updated_at' => $ts,
                    'fields' => ['type' => 'object', 'description' => 'Custom field values keyed by merge tag.'],
                ],
            ],
            'SubscriberInput' => [
                'type' => 'object',
                'required' => ['email'],
                'properties' => [
                    'email' => ['type' => 'string', 'format' => 'email'],
                    'status' => ['type' => 'string', 'enum' => ['confirmed', 'unconfirmed', 'unsubscribed', 'blacklisted', 'disabled', 'moved', 'bounced'], 'description' => 'Defaults to confirmed.'],
                    'ip' => $str,
                    'fields' => ['type' => 'object', 'description' => 'Custom field values keyed by merge tag, e.g. {"FNAME": "Jane"}.'],
                    'on_duplicate' => ['type' => 'string', 'enum' => ['update', 'error'], 'description' => 'Create only: what to do when the email already exists (default error → 409).'],
                ],
                'example' => ['email' => 'jane@example.com', 'fields' => ['FNAME' => 'Jane']],
            ],
            'SubscriberBulkInput' => [
                'type' => 'object',
                'required' => ['subscribers'],
                'properties' => [
                    'subscribers' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'required' => ['email'],
                            'properties' => [
                                'email' => ['type' => 'string', 'format' => 'email'],
                                'status' => ['type' => 'string'],
                                'fields' => ['type' => 'object'],
                            ],
                        ],
                    ],
                    'on_duplicate' => ['type' => 'string', 'enum' => ['update', 'skip'], 'description' => 'Default update.'],
                ],
                'example' => ['subscribers' => [['email' => 'a@example.com'], ['email' => 'b@example.com']]],
            ],
            'BulkResult' => [
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'properties' => [
                            'queued' => ['type' => 'boolean'],
                            'total' => ['type' => 'integer'],
                            'summary' => ['type' => 'object'],
                            'items' => ['type' => 'array', 'items' => ['type' => 'object']],
                        ],
                    ],
                ],
            ],
            'BulkQueued' => [
                'type' => 'object',
                'properties' => [
                    'data' => [
                        'type' => 'object',
                        'properties' => ['queued' => ['type' => 'boolean'], 'total' => ['type' => 'integer']],
                    ],
                ],
            ],
            'EmailInput' => [
                'type' => 'object',
                'required' => ['email'],
                'properties' => ['email' => ['type' => 'string', 'format' => 'email']],
                'example' => ['email' => 'jane@example.com'],
            ],
            'UnsubscribeAllResult' => [
                'type' => 'object',
                'properties' => ['email' => ['type' => 'string'], 'unsubscribed' => ['type' => 'integer']],
            ],
            'ListField' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'], 'label' => ['type' => 'string'], 'tag' => ['type' => 'string'],
                    'type' => ['type' => 'string'], 'required' => ['type' => 'boolean'],
                    'visible_on_form' => ['type' => 'boolean'], 'visible_on_profile' => ['type' => 'boolean'],
                    'default_value' => $str, 'help_text' => $str, 'sort_order' => ['type' => 'integer'],
                    'validation' => ['type' => ['object', 'null']],
                    'options' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'created_at' => $ts, 'updated_at' => $ts,
                ],
            ],
            'ListFieldCollection' => [
                'type' => 'array',
                'items' => ['$ref' => '#/components/schemas/ListField'],
            ],
            'ListFieldInput' => [
                'type' => 'object',
                'required' => ['label', 'tag', 'type'],
                'properties' => [
                    'label' => ['type' => 'string'], 'tag' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => ['text', 'textarea', 'dropdown', 'multiselect', 'checkbox', 'checkbox_list', 'radio', 'date', 'datetime', 'country', 'zone', 'phone', 'number', 'url', 'email', 'consent', 'rating', 'hidden']],
                    'required' => ['type' => 'boolean'], 'visible_on_form' => ['type' => 'boolean'],
                    'visible_on_profile' => ['type' => 'boolean'], 'default_value' => $str,
                    'help_text' => $str, 'sort_order' => ['type' => 'integer'],
                    'options' => [
                        'type' => 'array',
                        'description' => 'Required for option-backed types (dropdown, multiselect, checkbox_list, radio).',
                        'items' => [
                            'type' => 'object',
                            'required' => ['label', 'value'],
                            'properties' => ['label' => ['type' => 'string'], 'value' => ['type' => 'string'], 'sort_order' => ['type' => 'integer']],
                        ],
                    ],
                ],
                'example' => ['label' => 'First name', 'tag' => 'FNAME', 'type' => 'text'],
            ],
            'Segment' => [
                'type' => 'object',
                'properties' => [
                    'uid' => ['type' => 'string'], 'name' => ['type' => 'string'],
                    'match_type' => ['type' => 'string', 'enum' => ['all', 'any']],
                    'conditions' => ['type' => 'array', 'items' => ['type' => 'object']],
                    'created_at' => $ts, 'updated_at' => $ts,
                ],
            ],
            'SegmentCollection' => [
                'type' => 'array',
                'items' => ['$ref' => '#/components/schemas/Segment'],
            ],
            'SegmentInput' => [
                'type' => 'object',
                'required' => ['name', 'match_type'],
                'properties' => [
                    'name' => ['type' => 'string'],
                    'match_type' => ['type' => 'string', 'enum' => ['all', 'any']],
                    'conditions' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'required' => ['type', 'operator'],
                            'properties' => [
                                'type' => ['type' => 'string', 'enum' => ['field', 'date', 'status', 'campaign']],
                                'field_key' => ['type' => ['string', 'null'], 'enum' => ['email', 'subscribed', 'last_activity', null]],
                                'list_field_id' => ['type' => ['integer', 'null']],
                                'operator' => ['type' => 'string', 'enum' => ['is', 'is_not', 'contains', 'not_contains', 'starts_with', 'ends_with', 'greater_than', 'less_than', 'between', 'is_empty', 'not_empty', 'before', 'after', 'opened', 'not_opened', 'clicked_any', 'clicked_link', 'not_clicked']],
                                'value' => $str, 'value2' => $str,
                            ],
                        ],
                    ],
                ],
                'example' => ['name' => 'Gmail users', 'match_type' => 'all', 'conditions' => [['type' => 'field', 'field_key' => 'email', 'operator' => 'contains', 'value' => '@gmail.']]],
            ],
            'Campaign' => [
                'type' => 'object',
                'properties' => [
                    'uid' => ['type' => 'string'], 'name' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => ['regular', 'autoresponder', 'recurring']],
                    'status' => ['type' => 'string', 'enum' => ['draft', 'scheduled', 'pending-approval', 'sending', 'sent', 'paused', 'blocked', 'cancelled']],
                    'subject' => $str, 'preheader' => $str, 'from_name' => $str, 'from_email' => $str,
                    'reply_to' => $str, 'list_uid' => $str, 'segment_uid' => $str, 'template_uid' => $str,
                    'send_at' => $ts, 'timezone' => $str,
                    'delivery' => ['type' => 'object', 'properties' => ['total' => ['type' => 'integer'], 'sent' => ['type' => 'integer'], 'failed' => ['type' => 'integer']]],
                    'content_html' => ['type' => ['string', 'null'], 'description' => 'Single-resource responses only.'],
                    'plain_text' => ['type' => ['string', 'null'], 'description' => 'Single-resource responses only.'],
                    'created_at' => $ts, 'updated_at' => $ts,
                ],
            ],
            'CampaignInput' => [
                'type' => 'object',
                'required' => ['name', 'list_uid', 'subject', 'from_name', 'from_email'],
                'properties' => [
                    'name' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => ['regular', 'autoresponder', 'recurring'], 'description' => 'Defaults to regular.'],
                    'list_uid' => ['type' => 'string'], 'segment_uid' => $str, 'template_uid' => $str,
                    'subject' => ['type' => 'string'], 'preheader' => $str,
                    'from_name' => ['type' => 'string'], 'from_email' => ['type' => 'string', 'format' => 'email'],
                    'reply_to' => $str, 'content_html' => $str, 'plain_text' => $str,
                    'send_at' => $ts, 'timezone' => $str,
                ],
                'example' => ['name' => 'August news', 'list_uid' => 'LIST-UID', 'subject' => 'News', 'from_name' => 'Acme', 'from_email' => 'news@acme.test'],
            ],
            'CampaignStatusResult' => [
                'type' => 'object',
                'properties' => ['uid' => ['type' => 'string'], 'status' => ['type' => 'string']],
            ],
            'CampaignStats' => [
                'type' => 'object',
                'properties' => [
                    'uid' => ['type' => 'string'], 'status' => ['type' => 'string'],
                    'recipients' => ['type' => 'integer'],
                    'delivery' => ['type' => 'object', 'properties' => ['sent' => ['type' => 'integer'], 'failed' => ['type' => 'integer'], 'skipped' => ['type' => 'integer']]],
                    'opens' => ['type' => 'object', 'properties' => ['total' => ['type' => 'integer'], 'unique' => ['type' => 'integer']]],
                    'clicks' => ['type' => 'object', 'properties' => ['total' => ['type' => 'integer'], 'unique' => ['type' => 'integer']]],
                    'unsubscribes' => ['type' => 'integer'],
                    'bounces' => ['type' => 'object', 'properties' => ['total' => ['type' => 'integer'], 'hard' => ['type' => 'integer'], 'soft' => ['type' => 'integer'], 'internal' => ['type' => 'integer']]],
                    'complaints' => ['type' => 'integer'],
                ],
            ],
            'BounceRow' => [
                'type' => 'object',
                'properties' => ['email' => $str, 'bounce_type' => $str, 'message' => $str, 'created_at' => $ts],
            ],
            'TrackRow' => [
                'type' => 'object',
                'properties' => ['subscriber_uid' => $str, 'url' => $str, 'ip' => $str, 'user_agent' => $str, 'created_at' => $ts],
            ],
            'DeliveryRow' => [
                'type' => 'object',
                'properties' => ['subscriber_uid' => $str, 'email' => $str, 'status' => ['type' => 'string'], 'message_id' => $str, 'response' => $str, 'retries' => ['type' => 'integer'], 'created_at' => $ts],
            ],
            'Template' => [
                'type' => 'object',
                'properties' => [
                    'uid' => ['type' => 'string'], 'name' => ['type' => 'string'],
                    'builder' => ['type' => 'string'], 'category_uid' => $str, 'is_gallery' => ['type' => 'boolean'],
                    'content_html' => ['type' => ['string', 'null'], 'description' => 'Single-resource responses only.'],
                    'created_at' => $ts, 'updated_at' => $ts,
                ],
            ],
            'TemplateInput' => [
                'type' => 'object',
                'required' => ['name'],
                'properties' => [
                    'name' => ['type' => 'string'],
                    'builder' => ['type' => 'string', 'enum' => ['grapesjs', 'html', 'richtext', 'stripo', 'unlayer'], 'description' => 'Defaults to html.'],
                    'content_html' => $str,
                ],
                'example' => ['name' => 'Welcome', 'content_html' => '<html><body>Hi [UNSUBSCRIBE_URL]</body></html>'],
            ],
            'TransactionalSendInput' => [
                'type' => 'object',
                'required' => ['to'],
                'properties' => [
                    'to' => ['type' => 'string', 'format' => 'email'],
                    'to_name' => $str,
                    'template' => ['type' => ['string', 'null'], 'description' => 'Transactional template slug. When given, subject/bodies/sender default to the template.'],
                    'subject' => ['type' => ['string', 'null'], 'description' => 'Required unless a template is given.'],
                    'html' => ['type' => ['string', 'null'], 'description' => 'Required (or `text`) unless a template is given.'],
                    'text' => $str,
                    'from_email' => $str, 'from_name' => $str, 'reply_to' => $str,
                    'variables' => ['type' => 'object', 'description' => 'Placeholder values for {TAG} merge tags, e.g. {"FIRST_NAME": "Jane"}. Keys are case-insensitive.'],
                    'track_opens' => ['type' => 'boolean'],
                    'track_clicks' => ['type' => 'boolean'],
                ],
                'example' => ['to' => 'jane@example.com', 'subject' => 'Your receipt', 'html' => '<p>Hi {FIRST_NAME|there}</p>', 'variables' => ['FIRST_NAME' => 'Jane']],
            ],
            'TransactionalTemplateInput' => [
                'type' => 'object',
                'required' => ['to', 'template'],
                'properties' => [
                    'to' => ['type' => 'string', 'format' => 'email'],
                    'to_name' => $str,
                    'template' => ['type' => 'string', 'description' => 'Transactional template slug.'],
                    'subject' => ['type' => ['string', 'null'], 'description' => 'Overrides the template subject.'],
                    'from_email' => $str, 'from_name' => $str, 'reply_to' => $str,
                    'variables' => ['type' => 'object'],
                    'track_opens' => ['type' => 'boolean'],
                    'track_clicks' => ['type' => 'boolean'],
                ],
                'example' => ['to' => 'jane@example.com', 'template' => 'password-reset', 'variables' => ['RESET_URL' => 'https://app.test/r/abc']],
            ],
            'TransactionalBatchInput' => [
                'type' => 'object',
                'required' => ['messages'],
                'properties' => [
                    'template' => $str, 'subject' => $str, 'html' => $str, 'text' => $str,
                    'from_email' => $str, 'from_name' => $str, 'reply_to' => $str,
                    'track_opens' => ['type' => 'boolean'], 'track_clicks' => ['type' => 'boolean'],
                    'messages' => [
                        'type' => 'array',
                        'description' => 'Per-message overrides of the envelope defaults above.',
                        'items' => [
                            'type' => 'object',
                            'required' => ['to'],
                            'properties' => [
                                'to' => ['type' => 'string', 'format' => 'email'],
                                'to_name' => $str, 'subject' => $str, 'html' => $str, 'text' => $str,
                                'template' => $str,
                                'variables' => ['type' => 'object'],
                            ],
                        ],
                    ],
                ],
                'example' => ['template' => 'receipt', 'messages' => [['to' => 'a@example.com', 'variables' => ['TOTAL' => '12.00']], ['to' => 'b@example.com', 'variables' => ['TOTAL' => '9.50']]]],
            ],
            'TransactionalAccepted' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Pass to GET /transactional-emails/{id}.'],
                    'to' => ['type' => 'string'], 'subject' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => ['queued']],
                ],
            ],
            'TransactionalBatchResult' => [
                'type' => 'object',
                'properties' => [
                    'accepted' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/TransactionalAccepted']],
                    'rejected' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'index' => ['type' => 'integer'], 'to' => ['type' => 'string'],
                                'code' => ['type' => 'string'], 'message' => ['type' => 'string'],
                            ],
                        ],
                    ],
                    'accepted_count' => ['type' => 'integer'],
                    'rejected_count' => ['type' => 'integer'],
                ],
            ],
            'TransactionalEmail' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'], 'to' => ['type' => 'string'], 'to_name' => $str,
                    'from_email' => $str, 'from_name' => $str, 'reply_to' => $str,
                    'subject' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => ['queued', 'sent', 'failed', 'deferred', 'bounced', 'complained']],
                    'message_id' => $str, 'template' => $str,
                    'opens' => ['type' => 'integer'], 'clicks' => ['type' => 'integer'],
                    'bounce_type' => $str, 'error' => $str,
                    'delivery_time_ms' => ['type' => ['integer', 'null']],
                    'queued_at' => $ts, 'sent_at' => $ts,
                    'first_opened_at' => $ts, 'first_clicked_at' => $ts,
                    'bounced_at' => $ts, 'complained_at' => $ts, 'unsubscribed_at' => $ts,
                    'created_at' => $ts,
                    'html' => $str, 'text' => $str,
                    'variables' => ['type' => 'object'],
                ],
            ],
            'SmsSendInput' => [
                'type' => 'object',
                'required' => ['to', 'body'],
                'properties' => [
                    'to' => ['type' => 'string', 'description' => 'Destination number in E.164 form, e.g. +15550100.'],
                    'body' => ['type' => 'string', 'description' => 'Message text; {TAG} merge tags are rendered against `variables`.'],
                    'sender_id' => $str,
                    'gateway' => ['type' => ['string', 'null'], 'description' => 'Gateway uid; defaults to the account default gateway.'],
                    'variables' => ['type' => 'object'],
                ],
                'example' => ['to' => '+15550100', 'body' => 'Your code is {CODE}', 'variables' => ['CODE' => '482913']],
            ],
            'SmsAccepted' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'], 'to' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => ['queued']],
                    'segments' => ['type' => 'integer'],
                    'encoding' => ['type' => 'string', 'enum' => ['gsm7', 'ucs2']],
                    'credits' => ['type' => 'integer'],
                ],
            ],
            'SmsMessage' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'], 'to' => ['type' => 'string'], 'body' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => ['queued', 'sent', 'delivered', 'failed', 'undelivered']],
                    'sender_id' => $str, 'driver' => $str, 'gateway_message_id' => $str, 'error' => $str,
                    'segments' => ['type' => 'integer'],
                    'encoding' => ['type' => 'string'],
                    'credits' => ['type' => 'integer'],
                    'clicks' => ['type' => 'integer'],
                    'sent_at' => $ts, 'delivered_at' => $ts, 'created_at' => $ts,
                ],
            ],
            'BlacklistEntry' => [
                'type' => 'object',
                'properties' => [
                    'email' => ['type' => 'string'], 'reason' => $str, 'source' => ['type' => 'string'],
                    'is_domain' => ['type' => 'boolean'],
                    'scope' => ['type' => 'string', 'enum' => ['global', 'customer']],
                    'created_at' => $ts,
                ],
            ],
            'BlacklistInput' => [
                'type' => 'object',
                'required' => ['email'],
                'properties' => [
                    'email' => ['type' => 'string', 'description' => 'Email address, or a bare domain when is_domain=true.'],
                    'reason' => $str,
                    'is_domain' => ['type' => 'boolean'],
                ],
                'example' => ['email' => 'spam@trap.test', 'reason' => 'Spam trap'],
            ],
            'SuppressionList' => [
                'type' => 'object',
                'properties' => [
                    'uid' => ['type' => 'string'], 'name' => ['type' => 'string'], 'description' => $str,
                    'emails_count' => ['type' => 'integer'], 'created_at' => $ts, 'updated_at' => $ts,
                ],
            ],
            'SuppressionListInput' => [
                'type' => 'object',
                'required' => ['name'],
                'properties' => ['name' => ['type' => 'string'], 'description' => $str],
                'example' => ['name' => 'Do not contact'],
            ],
            'SuppressionEmailsInput' => [
                'type' => 'object',
                'required' => ['emails'],
                'properties' => [
                    'emails' => [
                        'description' => 'Array of addresses, or one string with whitespace/comma/semicolon separators.',
                        'oneOf' => [
                            ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'email']],
                            ['type' => 'string'],
                        ],
                    ],
                ],
                'example' => ['emails' => ['a@example.com', 'b@example.com']],
            ],
            'SuppressionAddResult' => [
                'type' => 'object',
                'properties' => ['uid' => ['type' => 'string'], 'added' => ['type' => 'integer'], 'emails_count' => ['type' => 'integer']],
            ],
            // WP-42 F-Endpoints-to-impleme-015 — delivery servers. Note there
            // is deliberately NO password / api_key / dkim_private_key property
            // on the output schema (D-48): only the has_* presence booleans.
            'DeliveryServer' => [
                'type' => 'object',
                'properties' => [
                    'uid' => ['type' => 'string'], 'type' => ['type' => 'string'], 'name' => ['type' => 'string'],
                    'hostname' => $str, 'port' => ['type' => ['integer', 'null']],
                    'protocol' => ['type' => 'string', 'enum' => ['none', 'tcp', 'ssl', 'tls']],
                    'username' => $str, 'region' => $str,
                    'from_email' => $str, 'from_name' => $str, 'reply_to_email' => $str,
                    'force_from' => ['type' => 'boolean'], 'force_reply_to' => ['type' => 'boolean'],
                    'probability' => ['type' => 'integer'],
                    'hourly_quota' => ['type' => 'integer'], 'daily_quota' => ['type' => 'integer'],
                    'monthly_quota' => ['type' => 'integer'],
                    'quota_exceeded_action' => ['type' => 'string', 'enum' => ['pause', 'next']],
                    'max_connection_messages' => ['type' => 'integer'],
                    'connection_timeout' => ['type' => 'integer'], 'keep_alive' => ['type' => 'boolean'],
                    'custom_headers' => ['type' => ['object', 'array', 'null']],
                    'dkim_signing_enabled' => ['type' => 'boolean'], 'dkim_selector' => $str,
                    'status' => ['type' => 'string', 'enum' => ['active', 'inactive', 'in-progress', 'disabled', 'hourly-quota-reached']],
                    'config' => ['type' => ['object', 'null']],
                    'locked' => ['type' => 'boolean'],
                    'is_system' => ['type' => 'boolean', 'description' => 'Admin-owned row — read-only for you.'],
                    'editable' => ['type' => 'boolean'],
                    'has_password' => ['type' => 'boolean', 'description' => 'Whether a secret is stored. The secret itself is never returned.'],
                    'has_api_key' => ['type' => 'boolean'],
                    'has_dkim_private_key' => ['type' => 'boolean'],
                    'validated_at' => $ts, 'last_used_at' => $ts,
                    'created_at' => $ts, 'updated_at' => $ts,
                ],
            ],
            'DeliveryServerInput' => [
                'type' => 'object',
                'required' => ['type', 'name'],
                'properties' => [
                    'type' => ['type' => 'string', 'description' => 'Driver key, e.g. `smtp`. Must be installed AND whitelisted for your account.'],
                    'name' => ['type' => 'string'],
                    'hostname' => $str, 'port' => ['type' => ['integer', 'null']],
                    'protocol' => ['type' => 'string', 'enum' => ['none', 'tcp', 'ssl', 'tls']],
                    'username' => $str,
                    'password' => ['type' => ['string', 'null'], 'description' => 'Write-only — stored encrypted, never returned.'],
                    'api_key' => ['type' => ['string', 'null'], 'description' => 'Write-only — stored encrypted, never returned.'],
                    'region' => $str,
                    'from_email' => $str, 'from_name' => $str, 'reply_to_email' => $str,
                    'force_from' => ['type' => 'boolean'], 'force_reply_to' => ['type' => 'boolean'],
                    'probability' => ['type' => 'integer'],
                    'hourly_quota' => ['type' => 'integer'], 'daily_quota' => ['type' => 'integer'],
                    'monthly_quota' => ['type' => 'integer'],
                    'quota_exceeded_action' => ['type' => 'string', 'enum' => ['pause', 'next']],
                    'max_connection_messages' => ['type' => 'integer'],
                    'connection_timeout' => ['type' => 'integer'], 'keep_alive' => ['type' => 'boolean'],
                    'custom_headers' => ['type' => 'object'],
                    'dkim_signing_enabled' => ['type' => 'boolean'],
                    'dkim_private_key' => ['type' => ['string', 'null'], 'description' => 'Write-only — stored encrypted, never returned.'],
                    'dkim_selector' => $str,
                    'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                    'config' => ['type' => 'object', 'description' => 'Per-driver extras. Never put secrets here.'],
                ],
                'example' => [
                    'type' => 'smtp', 'name' => 'Primary SMTP', 'hostname' => 'smtp.acme.test',
                    'port' => 587, 'protocol' => 'tls', 'username' => 'acme',
                    'password' => 's3cret', 'from_email' => 'news@acme.test', 'status' => 'active',
                ],
            ],
            'DeliveryServerUpdateInput' => [
                'type' => 'object',
                'description' => 'Same properties as DeliveryServerInput minus `type`, which is immutable. Omitted secrets keep their stored value.',
                'properties' => ['name' => ['type' => 'string']],
            ],
            // WP-42 F-Endpoints-to-impleme-020/021.
            'AutomationEnrollInput' => [
                'type' => 'object',
                'properties' => [
                    'subscriber_uid' => ['type' => ['string', 'null'], 'description' => 'Required unless `email` is given.'],
                    'email' => ['type' => ['string', 'null'], 'format' => 'email', 'description' => 'Required unless `subscriber_uid` is given.'],
                    'list_uid' => ['type' => ['string', 'null'], 'description' => 'Narrows an email lookup to one list.'],
                    'payload' => ['type' => 'object', 'description' => 'Arbitrary data attached to the run.'],
                ],
                'example' => ['email' => 'jane@example.com', 'payload' => ['plan' => 'pro']],
            ],
            'AutomationEnrollResult' => [
                'type' => 'object',
                'properties' => [
                    'enrolled' => ['type' => 'boolean'],
                    'reason' => ['type' => ['string', 'null'], 'enum' => ['reentry_blocked', null]],
                    'automation_uid' => ['type' => 'string'],
                    'subscriber_uid' => ['type' => 'string'],
                    'run_uid' => ['type' => ['string', 'null']],
                ],
            ],
            'EventInput' => [
                'type' => 'object',
                'required' => ['event'],
                'properties' => [
                    'event' => ['type' => 'string', 'description' => 'Event name. Anything other than `form_submitted` / `survey_completed` is raised as `custom:<name>`.'],
                    'subscriber_uid' => ['type' => ['string', 'null'], 'description' => 'Required unless `email` is given.'],
                    'email' => ['type' => ['string', 'null'], 'format' => 'email', 'description' => 'Required unless `subscriber_uid` is given.'],
                    'list_uid' => ['type' => ['string', 'null']],
                    'properties' => ['type' => 'object', 'description' => 'Event payload, available to trigger filters.'],
                ],
                'example' => ['event' => 'cart_abandoned', 'email' => 'jane@example.com', 'properties' => ['cart_total' => 4200]],
            ],
            'EventResult' => [
                'type' => 'object',
                'properties' => [
                    'event' => ['type' => 'string', 'description' => 'The name actually raised on the bus.'],
                    'canonical' => ['type' => 'boolean', 'description' => 'False when the name was namespaced under `custom:`.'],
                    'subscriber_uid' => ['type' => 'string'],
                    'queued' => ['type' => 'boolean'],
                ],
            ],
            // WP-42 F-Endpoints-to-impleme-022. No password / twofa_secret
            // property exists on this schema, by design.
            'Customer' => [
                'type' => 'object',
                'properties' => [
                    'uid' => ['type' => 'string'],
                    'first_name' => ['type' => 'string'], 'last_name' => ['type' => 'string'],
                    'email' => ['type' => 'string', 'format' => 'email'],
                    'company' => $str, 'phone' => $str, 'country' => $str,
                    'timezone' => ['type' => 'string'], 'locale' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => ['active', 'pending-confirm', 'pending-approve', 'blocked', 'inactive']],
                    'customer_group_id' => ['type' => ['integer', 'null']],
                    'twofa_enabled' => ['type' => 'boolean'],
                    'email_verified_at' => $ts, 'approved_at' => $ts, 'last_login_at' => $ts,
                    'created_at' => $ts, 'updated_at' => $ts,
                ],
            ],
            'CustomerInput' => [
                'type' => 'object',
                'required' => ['first_name', 'last_name', 'email', 'password'],
                'properties' => [
                    'first_name' => ['type' => 'string'], 'last_name' => ['type' => 'string'],
                    'email' => ['type' => 'string', 'format' => 'email'],
                    'password' => ['type' => 'string', 'minLength' => 8, 'description' => 'Write-only — stored hashed, never returned.'],
                    'company' => $str, 'phone' => $str, 'country' => $str,
                    'timezone' => $str, 'locale' => $str,
                    'status' => ['type' => 'string', 'enum' => ['active', 'pending-confirm', 'pending-approve', 'blocked', 'inactive'], 'description' => 'Defaults to active.'],
                    'customer_group_id' => ['type' => ['integer', 'null']],
                ],
                'example' => ['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@acme.test', 'password' => 'sup3rsecret'],
            ],
            'CustomerUpdateInput' => [
                'type' => 'object',
                'description' => 'Same properties as CustomerInput, all optional.',
                'properties' => ['email' => ['type' => 'string', 'format' => 'email']],
            ],
            'CountryCollection' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => ['code' => ['type' => 'string'], 'name' => ['type' => 'string']],
                ],
            ],
            'ZoneCollection' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => ['code' => ['type' => 'string'], 'name' => ['type' => 'string'], 'country' => ['type' => 'string']],
                ],
            ],

            // ------------------------------------------- WP-41 §6.8 Zapier
            'ZapierIdentity' => [
                'type' => 'object',
                'properties' => [
                    'customer_uid' => $str, 'name' => $str, 'email' => $str,
                    'platform' => ['type' => 'string'], 'core_version' => ['type' => 'string'],
                ],
            ],
            'ZapierCatalogue' => [
                'type' => 'object',
                'properties' => [
                    'triggers' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'key' => ['type' => 'string', 'enum' => ['new_subscriber', 'campaign_sent', 'unsubscribe', 'bounce']],
                                'event' => ['type' => 'string'],
                                'label' => ['type' => 'string'],
                            ],
                        ],
                    ],
                    'actions' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'key' => ['type' => 'string'], 'label' => ['type' => 'string'], 'endpoint' => ['type' => 'string'],
                            ],
                        ],
                    ],
                ],
            ],
            'ZapierSampleCollection' => [
                'type' => 'array',
                'description' => 'Records in the exact shape the webhook delivers. `_sample: true` marks a synthetic placeholder.',
                'items' => ['type' => 'object'],
            ],
            'ZapierSubscribeInput' => [
                'type' => 'object',
                'required' => ['event', 'hookUrl'],
                'properties' => [
                    'event' => [
                        'type' => 'string',
                        'description' => 'Trigger key or platform event name.',
                        'enum' => ['new_subscriber', 'campaign_sent', 'unsubscribe', 'bounce'],
                    ],
                    'hookUrl' => ['type' => 'string', 'description' => 'Absolute https callback URL. `target_url` is accepted as an alias for Make/n8n.'],
                    'reference' => $str,
                ],
                'example' => ['event' => 'new_subscriber', 'hookUrl' => 'https://hooks.zapier.com/hooks/standard/1/abc'],
            ],
            'ZapierSubscription' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Pass to DELETE /zapier/subscriptions/{uid}.'],
                    'event' => ['type' => 'string'],
                    'target_url' => ['type' => 'string'],
                ],
            ],
            'ZapierSubscriptionCollection' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'string'], 'event' => $str, 'target_url' => ['type' => 'string'],
                        'active' => ['type' => 'boolean'], 'reference' => $str, 'created_at' => $ts,
                    ],
                ],
            ],
            'ZapierAutomationCollection' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'uid' => ['type' => 'string'], 'name' => ['type' => 'string'],
                        'status' => $str, 'active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            'ZapierAddSubscriberInput' => [
                'type' => 'object',
                'required' => ['list_uid', 'email'],
                'properties' => [
                    'list_uid' => ['type' => 'string'], 'email' => ['type' => 'string', 'format' => 'email'],
                    'status' => $str,
                    'fields' => ['type' => 'object', 'description' => 'Custom field values keyed by merge tag.'],
                    'on_duplicate' => ['type' => 'string', 'enum' => ['update', 'skip', 'error'], 'description' => 'Default update.'],
                ],
                'example' => ['list_uid' => 'LIST-UID', 'email' => 'jane@example.com', 'fields' => ['FNAME' => 'Jane']],
            ],
            'ZapierSubscriberResult' => [
                'type' => 'object',
                'properties' => [
                    'result' => ['type' => 'string', 'enum' => ['created', 'updated', 'skipped']],
                    'uid' => ['type' => 'string'], 'email' => ['type' => 'string'], 'status' => ['type' => 'string'],
                ],
            ],
            'ZapierRemoveSubscriberInput' => [
                'type' => 'object',
                'properties' => [
                    'subscriber_uid' => $str,
                    'email' => ['type' => ['string', 'null'], 'format' => 'email', 'description' => 'Used when subscriber_uid is absent.'],
                    'list_uid' => ['type' => ['string', 'null'], 'description' => 'Narrows an email lookup to one list.'],
                    'mode' => ['type' => 'string', 'enum' => ['unsubscribe', 'delete'], 'description' => 'Default unsubscribe.'],
                ],
                'example' => ['email' => 'jane@example.com'],
            ],
            'ZapierRemoveResult' => [
                'type' => 'object',
                'properties' => [
                    'result' => ['type' => 'string', 'enum' => ['unsubscribed', 'already_unsubscribed', 'deleted']],
                    'uid' => ['type' => 'string'], 'status' => $str,
                ],
            ],
            'ZapierSendCampaignInput' => [
                'type' => 'object',
                'required' => ['campaign_uid'],
                'properties' => ['campaign_uid' => ['type' => 'string']],
                'example' => ['campaign_uid' => 'CAMPAIGN-UID'],
            ],
            'ZapierCampaignResult' => [
                'type' => 'object',
                'properties' => ['uid' => ['type' => 'string'], 'status' => ['type' => 'string']],
            ],
            'ZapierTriggerAutomationInput' => [
                'type' => 'object',
                'required' => ['automation_uid'],
                'properties' => [
                    'automation_uid' => ['type' => 'string'],
                    'subscriber_uid' => $str,
                    'email' => ['type' => ['string', 'null'], 'format' => 'email'],
                    'list_uid' => $str,
                    'create_if_missing' => ['type' => 'boolean', 'description' => 'Create the subscriber on `list_uid` when the address is unknown.'],
                    'event' => ['type' => ['string', 'null'], 'description' => 'Optional automation event to raise alongside the enrolment.'],
                    'payload' => ['type' => 'object'],
                ],
                'example' => ['automation_uid' => 'AUTOMATION-UID', 'email' => 'jane@example.com'],
            ],
            'ZapierAutomationResult' => [
                'type' => 'object',
                'properties' => [
                    'entered' => ['type' => 'boolean'],
                    'run_uid' => $str,
                    'event' => $str,
                ],
            ],

            // ---------------------------------------- WP-41 §6.8 WordPress
            'WordPressConnection' => [
                'type' => 'object',
                'properties' => [
                    'connected' => ['type' => 'boolean'],
                    'platform' => ['type' => 'string'], 'core_version' => ['type' => 'string'],
                    'customer_uid' => $str,
                    'sources' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'source_field' => ['type' => 'string'],
                    'max_batch' => ['type' => 'integer'],
                    'lists' => [
                        'type' => 'array',
                        'items' => ['type' => 'object', 'properties' => ['uid' => ['type' => 'string'], 'name' => ['type' => 'string']]],
                    ],
                ],
            ],
            'WordPressSyncInput' => [
                'type' => 'object',
                'required' => ['list_uid', 'contacts'],
                'properties' => [
                    'list_uid' => ['type' => 'string'],
                    'site_url' => $str,
                    'contacts' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'required' => ['email', 'source'],
                            'properties' => [
                                'email' => ['type' => 'string', 'format' => 'email'],
                                'source' => ['type' => 'string', 'enum' => ['wp_user', 'woo_customer', 'blog_subscriber', 'form_submission']],
                                'status' => $str,
                                'ip' => $str,
                                'fields' => ['type' => 'object'],
                            ],
                        ],
                    ],
                ],
                'example' => [
                    'list_uid' => 'LIST-UID',
                    'site_url' => 'https://shop.example.com',
                    'contacts' => [
                        ['email' => 'jane@example.com', 'source' => 'woo_customer', 'fields' => ['FNAME' => 'Jane']],
                    ],
                ],
            ],
            'WordPressSyncResult' => [
                'type' => 'object',
                'properties' => [
                    'synced' => ['type' => 'integer'], 'created' => ['type' => 'integer'],
                    'updated' => ['type' => 'integer'], 'skipped' => ['type' => 'integer'],
                    'failed' => ['type' => 'integer'],
                    'results' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'index' => ['type' => 'integer'],
                                'email' => $str,
                                'result' => ['type' => 'string', 'enum' => ['created', 'updated', 'skipped', 'duplicate', 'blacklisted', 'rejected', 'invalid', 'invalid_source']],
                                'uid' => $str,
                                'errors' => ['type' => ['object', 'null']],
                                'ignored_fields' => [
                                    'type' => ['array', 'null'],
                                    'description' => 'Merge tags dropped because the destination list does not define them.',
                                    'items' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                    'segments' => [
                        'type' => 'object',
                        'description' => 'source => segment uid provisioned for it.',
                        'additionalProperties' => ['type' => 'string'],
                    ],
                ],
            ],
            'WordPressUnsubscribeInput' => [
                'type' => 'object',
                'required' => ['email'],
                'properties' => [
                    'email' => ['type' => 'string', 'format' => 'email'],
                    'list_uid' => ['type' => ['string', 'null'], 'description' => 'Restrict to one list; omit to unsubscribe everywhere.'],
                ],
                'example' => ['email' => 'jane@example.com'],
            ],
        ];
    }
}
