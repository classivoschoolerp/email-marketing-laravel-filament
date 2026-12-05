<?php

declare(strict_types=1);

/*
 * WP-19 §3.25.7 / §2.14.1 — IP allow/block matching (single IPs + CIDR).
 */

use App\Support\Api\IpMatcher;

it('matches exact IPv4 and IPv6 addresses (F-3.25.7-003)', function (): void {
    expect(IpMatcher::matches('203.0.113.7', ['203.0.113.7']))->toBeTrue()
        ->and(IpMatcher::matches('203.0.113.8', ['203.0.113.7']))->toBeFalse()
        ->and(IpMatcher::matches('2001:db8::1', ['2001:db8::1']))->toBeTrue()
        ->and(IpMatcher::matches('2001:db8::2', ['2001:db8::1']))->toBeFalse();
});

it('matches IPv4 CIDR ranges including non-octet boundaries (F-3.25.7-003)', function (): void {
    expect(IpMatcher::matches('10.1.2.3', ['10.0.0.0/8']))->toBeTrue()
        ->and(IpMatcher::matches('11.0.0.1', ['10.0.0.0/8']))->toBeFalse()
        ->and(IpMatcher::matches('192.168.1.130', ['192.168.1.128/25']))->toBeTrue()
        ->and(IpMatcher::matches('192.168.1.127', ['192.168.1.128/25']))->toBeFalse()
        ->and(IpMatcher::matches('8.8.8.8', ['0.0.0.0/0']))->toBeTrue();
});

it('matches IPv6 CIDR ranges (F-3.25.7-003)', function (): void {
    expect(IpMatcher::matches('2001:db8:abcd::42', ['2001:db8::/32']))->toBeTrue()
        ->and(IpMatcher::matches('2001:db9::1', ['2001:db8::/32']))->toBeFalse();
});

it('never matches malformed entries or cross-family comparisons', function (): void {
    expect(IpMatcher::matches('203.0.113.7', ['not-an-ip']))->toBeFalse()
        ->and(IpMatcher::matches('203.0.113.7', ['10.0.0.0/notbits']))->toBeFalse()
        ->and(IpMatcher::matches('203.0.113.7', ['2001:db8::/32']))->toBeFalse()
        ->and(IpMatcher::matches('203.0.113.7', ['']))->toBeFalse()
        ->and(IpMatcher::matches('203.0.113.7', []))->toBeFalse();
});
