<?php

declare(strict_types=1);

use App\Services\Gate\OfflineTicketVerifier;
use App\Services\Ticket\TicketQrSigner;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Support\Str;

it('verifies valid offline QR and rejects tampered signatures or stale versions after resale', function (): void {
    $kp = sodium_crypto_sign_keypair();
    $pubB64 = base64_encode(sodium_crypto_sign_publickey($kp));

    $config = new ConfigRepository([
        'ticketzone' => [
            'signing' => [
                'active_kid' => 'tz-offline-v1',
                'private_key_base64' => base64_encode(sodium_crypto_sign_secretkey($kp)),
                'public_key_base64' => $pubB64,
            ],
        ],
    ]);

    $signer = new TicketQrSigner($config);
    $verifier = new OfflineTicketVerifier($signer);

    $ticketId = (string) Str::uuid();
    $v1Payload = $signer->buildCanonicalPayload($ticketId, 1, 10, 'tz-offline-v1');
    $v1Sig = $signer->signPayload($v1Payload);

    $manifest = [
        'event_id' => 10,
        'signing_keys' => [['kid' => 'tz-offline-v1', 'public_key' => $pubB64, 'status' => 'active']],
        'tickets' => [[
            'ticket_id' => $ticketId,
            'version' => 1,
            'status' => 'valid',
            'assigned_gate' => 'Gate-A',
            'kid' => 'tz-offline-v1',
        ]],
    ];

    expect($verifier->verify($v1Payload, $v1Sig, $manifest)->accepted)->toBeTrue();

    $dup = $verifier->verify($v1Payload, $v1Sig, $manifest, [$ticketId => true]);
    expect($dup->accepted)->toBeFalse()->and($dup->reasonCode)->toBe('ALREADY_SCANNED_LOCALLY');

    $manifest['tickets'][0]['version'] = 2;
    $stale = $verifier->verify($v1Payload, $v1Sig, $manifest);
    expect($stale->accepted)->toBeFalse()->and($stale->reasonCode)->toBe('STALE_TICKET_VERSION');

    $bad = $verifier->verify($v1Payload, base64_encode(str_repeat('x', 64)), $manifest);
    expect($bad->accepted)->toBeFalse()->and($bad->reasonCode)->toBe('INVALID_SIGNATURE');
});
