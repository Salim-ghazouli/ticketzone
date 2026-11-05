<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as MonologLogger;
use Monolog\LogRecord;

final class RedactSensitiveDataTap
{
    private const REDACTED_KEYS = [
        'password',
        'password_hash',
        'otp',
        'code',
        'token',
        'hold_token',
        'authorization',
        'private_key',
        'qr_signature',
    ];

    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof MonologLogger) {
            $monolog->pushProcessor(function (LogRecord $record): LogRecord {
                return $record->with(context: $this->scrubArray($record->context));
            });
        }
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function scrubArray(array $data): array
    {
        foreach ($data as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if (in_array($normalizedKey, self::REDACTED_KEYS, true)) {
                $data[$key] = '[REDACTED]';
                continue;
            }

            if ($normalizedKey === 'phone' && is_string($value)) {
                $data[$key] = $this->maskPhone($value);
                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->scrubArray($value);
            }
        }

        return $data;
    }

    private function maskPhone(string $phone): string
    {
        $length = strlen($phone);

        if ($length <= 4) {
            return '****';
        }

        return substr($phone, 0, 3) . str_repeat('*', $length - 5) . substr($phone, -2);
    }
}
