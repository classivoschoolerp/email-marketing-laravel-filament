<?php

declare(strict_types=1);

/*
 * Outgoing webhooks (WP-32 — spec §2.14.2).
 */
return [
    'nav_group' => 'API',

    'resource' => [
        'label' => 'Webhook',
        'plural_label' => 'Webhooks',
        'navigation_label' => 'Webhooks',
        'create' => 'New webhook',
    ],

    'fields' => [
        'name' => 'Name',
        'url' => 'Endpoint URL',
        'url_help' => 'We POST a JSON body to this URL and expect a 2xx response.',
        'secret' => 'Signing secret',
        'secret_help' => 'HMAC-SHA-256 key. Verify X-EMP-Signature as sha256=hex_hmac(secret, timestamp + "." + rawBody).',
        'events' => 'Events',
        'events_help' => 'Only the selected events are delivered to this endpoint.',
        'is_active' => 'Enabled',
        'consecutive_failures' => 'Consecutive failures',
        'last_delivery_at' => 'Last delivery',
        'created_at' => 'Created',
    ],

    'event_group' => [
        'subscriber' => 'Subscribers',
        'campaign' => 'Campaigns',
        'transactional' => 'Transactional email',
        'other' => 'Other',
    ],

    'events' => [
        'subscriber_created' => 'Subscriber created',
        'subscriber_updated' => 'Subscriber updated',
        'subscriber_unsubscribed' => 'Subscriber unsubscribed',
        'subscriber_bounced' => 'Subscriber bounced',
        'subscriber_complained' => 'Subscriber complained (spam report)',
        'campaign_sent' => 'Campaign finished sending',
        'campaign_opened' => 'Campaign opened',
        'campaign_clicked' => 'Campaign link clicked',
        'form_submitted' => 'Form submitted',
        'automation_completed' => 'Automation completed',
        'order_placed' => 'Order placed',
        'transactional_delivered' => 'Transactional email delivered',
        'transactional_opened' => 'Transactional email opened',
        'transactional_clicked' => 'Transactional email link clicked',
        'transactional_bounced' => 'Transactional email bounced',
        'transactional_complained' => 'Transactional email complaint',
        'transactional_unsubscribed' => 'Transactional email unsubscribe',
        'transactional_deferred' => 'Transactional email deferred',
    ],

    'pending_notice' => 'These events are published but not emitted yet — the module that produces them is not installed: :events',

    'deliveries' => [
        'title' => 'Delivery log',
        'heading' => 'Deliveries for :name',
        'event' => 'Event',
        'status' => 'Status',
        'attempts' => 'Attempts',
        'response_status' => 'HTTP status',
        'duration' => 'Duration (ms)',
        'next_attempt_at' => 'Next attempt',
        'delivered_at' => 'Delivered',
        'created_at' => 'Created',
        'request_body' => 'Request body',
        'request_headers' => 'Request headers',
        'response_body' => 'Response body',
        'response_headers' => 'Response headers',
        'error' => 'Error',
        'view' => 'View request/response',
        'replay' => 'Replay',
        'replay_queued' => 'Delivery re-queued.',
        'empty' => 'No deliveries yet.',
    ],

    'status' => [
        'pending' => 'Pending',
        'success' => 'Delivered',
        'failed' => 'Failed',
    ],

    'actions' => [
        'enable' => 'Enable',
        'disable' => 'Disable',
        'enabled' => 'Webhook enabled.',
        'disabled' => 'Webhook disabled.',
        'reveal_secret' => 'Show signing secret',
        'rotate_secret' => 'Rotate signing secret',
        'secret_rotated' => 'A new signing secret was generated.',
        'secret_modal_title' => 'Signing secret',
        'secret_modal_body' => 'Use this key to verify the X-EMP-Signature header on every delivery.',
    ],

    'errors' => [
        'disabled' => 'The webhook is disabled.',
        'missing_endpoint' => 'The webhook endpoint no longer exists.',
        'http_status' => 'Endpoint returned HTTP :status.',
        'no_events' => 'Select at least one event.',
    ],
];
