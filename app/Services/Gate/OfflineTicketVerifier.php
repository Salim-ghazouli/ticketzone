<?php

declare(strict_types=1);

namespace App\Services\Gate;

use App\DTOs\Gate\OfflineVerificationResult;
use App\Enums\TicketStatus;
use App\Services\Ticket\TicketQrSigner;

// Reference implementation of UC-G03 offline scanner rules (<300ms local verification)
final readonly class OfflineTicketVerifier
{
    public function __construct(
        private TicketQrSigner $signer,
    ) {
    }

    /**
     * @param array{event_id: int, signing_keys: list<array{kid: string, public_key: string, status: string}>, tickets: list<array{ticket_id: string, version: int, status: string, assigned_gate: string, kid: string}>} $manifest
     * @param array<string, bool> $locallyScannedTicketIds
     */
    public function verify(
        string $qrPayload,
        string $qrSignatureBase64,
        array $manifest,
        array $locallyScannedTicketIds = [],
    ): OfflineVerificationResult {
        $parts = explode('|', $qrPayload);

        if (count($parts) !== 4) {
            return new OfflineVerificationResult(false, 'MALFORMED_QR_PAYLOAD');
        }

        [$ticketId, $versionRaw, $eventIdRaw, $kid] = $parts;
        $scannedVersion = (int) $versionRaw;
        $scannedEventId = (int) $eventIdRaw;

        if ($scannedEventId !== $manifest['event_id']) {
            return new OfflineVerificationResult(false, 'EVENT_MISMATCH');
        }

        $publicKey = $this->findPublicKey($manifest['signing_keys'], $kid);
        if ($publicKey === null || ! $this->signer->verifySignature($qrPayload, $qrSignatureBase64, $publicKey)) {
            return new OfflineVerificationResult(false, 'INVALID_SIGNATURE');
        }

        $entry = $this->findTicketEntry($manifest['tickets'], $ticketId);
        if ($entry === null) {
            return new OfflineVerificationResult(false, 'TICKET_NOT_IN_MANIFEST');
        }

        if ($entry['version'] !== $scannedVersion) {
            return new OfflineVerificationResult(false, 'STALE_TICKET_VERSION');
        }

        if ($entry['status'] !== TicketStatus::Valid->value) {
            return new OfflineVerificationResult(false, 'TICKET_NOT_VALID');
        }

        if (isset($locallyScannedTicketIds[$ticketId])) {
            return new OfflineVerificationResult(false, 'ALREADY_SCANNED_LOCALLY');
        }

        return new OfflineVerificationResult(true, 'ACCEPTED');
    }

    /**
     * @param list<array{kid: string, public_key: string, status: string}> $keys
     */
    private function findPublicKey(array $keys, string $kid): ?string
    {
        foreach ($keys as $key) {
            if ($key['kid'] === $kid) {
                return $key['public_key'];
            }
        }

        return null;
    }

    /**
     * @param list<array{ticket_id: string, version: int, status: string, assigned_gate: string, kid: string}> $tickets
     * @return array{ticket_id: string, version: int, status: string, assigned_gate: string, kid: string}|null
     */
    private function findTicketEntry(array $tickets, string $ticketId): ?array
    {
        foreach ($tickets as $ticket) {
            if ($ticket['ticket_id'] === $ticketId) {
                return $ticket;
            }
        }

        return null;
    }
}
