<?php

declare(strict_types=1);

use App\Sms\Gateways\GenericHttpGateway;
use App\Sms\Gateways\Msg91Gateway;
use App\Sms\Gateways\PlivoGateway;
use App\Sms\Gateways\TextlocalGateway;
use App\Sms\Gateways\TwilioGateway;
use App\Sms\Gateways\VonageGateway;

/*
 * SMS / multichannel module (WP-32 — spec §2.10).
 *
 * `gateways` seeds SmsGatewayRegistry exactly the way emp-sending.drivers
 * seeds DriverRegistry: a plugin adds a vendor by merging one key => class
 * entry here from its service provider, with no core change (§6.1).
 */
return [
    'gateways' => [
        TwilioGateway::KEY => TwilioGateway::class,
        VonageGateway::KEY => VonageGateway::class,
        Msg91Gateway::KEY => Msg91Gateway::class,
        PlivoGateway::KEY => PlivoGateway::class,
        TextlocalGateway::KEY => TextlocalGateway::class,
        GenericHttpGateway::KEY => GenericHttpGateway::class,
    ],

    'timeout_seconds' => 15,

    // Recipients dispatched per campaign send wave.
    'campaign_batch_size' => 500,

    /*
     * STOP-keyword handling (F-2.10-005). Matching is case-insensitive on the
     * FIRST word of an inbound message, which is what carriers require and
     * what every gateway forwards verbatim.
     */
    'stop_keywords' => ['stop', 'stopall', 'unsubscribe', 'cancel', 'end', 'quit', 'optout', 'opt-out'],

    'start_keywords' => ['start', 'unstop', 'yes', 'subscribe', 'optin', 'opt-in'],

    // Short-link code length (F-2.10-007). 7 base-62 chars ≈ 3.5e12 codes.
    'short_code_length' => 7,

    // Path prefix for the shortener redirect route.
    'short_link_prefix' => 's',
];
