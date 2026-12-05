<?php

declare(strict_types=1);

/*
 * WP-19 Part 5 — HMAC request-signature scheme (tested vectors).
 * Canonical string: METHOD \n PATH \n SORTED-QUERY \n BODY-SHA256.
 */

use App\Services\Api\HmacSigner;
use Illuminate\Http\Request;

it('builds the documented canonical string with bytewise-sorted encoded query (Part 5 auth)', function (): void {
    $signer = new HmacSigner;

    $canonical = $signer->canonicalString(
        'post',
        '/api/v1/lists',
        ['page' => ['size' => '10'], 'b' => '2', 'a' => '1'],
        '{"x":1}',
    );

    expect($canonical)->toBe(
        "POST\n/api/v1/lists\na=1&b=2&page%5Bsize%5D=10\n"
        .'5041bf1f713df204784353e82f6a4a535931cb64f1f4b4a5aeaffcb720918b22',
    );
});

it('produces the fixed signature vector for a signed POST (Part 5 auth)', function (): void {
    $signature = (new HmacSigner)->sign(
        'POST',
        '/api/v1/lists',
        ['page' => ['size' => '10'], 'b' => '2', 'a' => '1'],
        '{"x":1}',
        'topsecret',
    );

    expect($signature)->toBe('d49964134f0d47555590be825d72ffe7d9d686c460877e7a6b5780de1af27135');
});

it('hashes the empty body to the well-known empty-string digest (Part 5 auth)', function (): void {
    $signature = (new HmacSigner)->sign('GET', '/api/v1/lists', [], '', 'topsecret');

    expect($signature)->toBe('25eed6162e16f1156eafbb94942c5546f206fe6b840762b2d3ab3a8dcee0494b');
});

it('verifies a correctly signed request and rejects tampered ones (Part 5 auth)', function (): void {
    $signer = new HmacSigner;

    $request = Request::create('/api/v1/lists?b=2&a=1', 'GET');
    $request->headers->set(HmacSigner::HEADER, $signer->signRequest($request, 'topsecret'));

    expect($signer->verify($request, 'topsecret'))->toBeTrue()
        ->and($signer->verify($request, 'other-secret'))->toBeFalse();

    $request->headers->set(HmacSigner::HEADER, 'deadbeef');
    expect($signer->verify($request, 'topsecret'))->toBeFalse();

    $request->headers->remove(HmacSigner::HEADER);
    expect($signer->verify($request, 'topsecret'))->toBeFalse();
});

it('accepts uppercase hex signatures case-insensitively (Part 5 auth)', function (): void {
    $signer = new HmacSigner;

    $request = Request::create('/api/v1/lists', 'GET');
    $request->headers->set(HmacSigner::HEADER, strtoupper($signer->signRequest($request, 'topsecret')));

    expect($signer->verify($request, 'topsecret'))->toBeTrue();
});
