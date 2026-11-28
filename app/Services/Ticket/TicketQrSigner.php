<?php

declare(strict_types=1);

namespace App\Services\Ticket;

use App\Exceptions\Domain\BusinessRuleViolationException;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class TicketQrSigner
{
    public function __construct(
        private ConfigRepository $config,
    ) {
    }

    public function activeKid(): string
    {
        return (string) $this->config->get('ticketzone.signing.active_kid', 'tz-key-2026-v1');
    }

    public function activePublicKeyBase64(): string
    {
        $publicKey = (string) $this->config->get('ticketzone.signing.public_key_base64', '');

        if ($publicKey === '') {
            throw BusinessRuleViolationException::withCode(
                'SIGNING_KEY_MISCONFIGURED',
                'Ed25519 public signing key is not configured.',
            );
        }

        return $publicKey;
    }

    public function buildCanonicalPayload(string $ticketId, int $version, int $eventId, string $kid): string
    {
        return sprintf('%s|%d|%d|%s', $ticketId, $version, $eventId, $kid);
    }

    public function signPayload(string $canonicalPayload): string
    {
        $privateKeyB64 = (string) $this->config->get('ticketzone.signing.private_key_base64', '');
        $secretKey = base64_decode($privateKeyB64, true);

        if ($secretKey === false || strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw BusinessRuleViolationException::withCode(
                'SIGNING_KEY_MISCONFIGURED',
                'Ed25519 private signing key is invalid or missing from environment.',
            );
        }

        return base64_encode(sodium_crypto_sign_detached($canonicalPayload, $secretKey));
    }

    public function verifySignature(string $canonicalPayload, string $signatureBase64, string $publicKeyBase64): bool
    {
        $sig = base64_decode($signatureBase64, true);
        $pub = base64_decode($publicKeyBase64, true);

        if (
            $sig === false
            || $pub === false
            || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES
            || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
        ) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($sig, $canonicalPayload, $pub);
    }
}
