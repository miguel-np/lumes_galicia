<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

/** Stable across JSON object-key ordering; preserves list order and exact scalar values. */
final class XuntaEvidenceFingerprint
{
    /** @param array<string,mixed> $payload */
    public static function hash(array $payload): string
    {
        return hash('sha256', json_encode(self::canonical($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function canonical(mixed $value): mixed
    {
        if (\is_array($value)) {
            if (!array_is_list($value)) {
                ksort($value, SORT_STRING);
            }
            foreach ($value as $key => $child) {
                $value[$key] = self::canonical($child);
            }

            return $value;
        }
        if (null === $value || \is_string($value) || \is_int($value) || \is_bool($value)) {
            return $value;
        }

        throw new \UnexpectedValueException('Unsupported Xunta evidence value.');
    }
}
