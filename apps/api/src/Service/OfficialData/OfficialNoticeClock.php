<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

/**
 * Resolves a normalized local minute relative to a notice's explicitly stated date.
 * Does not parse a notice, authenticate its source or establish its current status.
 */
final class OfficialNoticeClock
{
    /** @return array{instant:string,precision:'minute'} */
    public function resolve(string $publicationDate, string $sourceDay, string $localTime): array
    {
        if (1 !== preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $publicationDate) || str_starts_with($publicationDate, '0000-') || !\in_array($sourceDay, ['today', 'yesterday'], true) || 1 !== preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $localTime)) {
            throw new \UnexpectedValueException('Unrecognized official-notice date or time.');
        }
        $utc = new \DateTimeZone('UTC');
        $local = new \DateTimeZone('Europe/Madrid');
        // Calendar arithmetic before timezone conversion preserves yesterday's
        // actual offset across a summer/winter transition and midnight.
        $calendar = \DateTimeImmutable::createFromFormat('!Y-m-d', $publicationDate, $utc);
        if (false === $calendar || $calendar->format('Y-m-d') !== $publicationDate) {
            throw new \UnexpectedValueException('Invalid official-notice calendar date.');
        }
        if ('yesterday' === $sourceDay) {
            $calendar = $calendar->modify('-1 day');
        }
        if ('0000' === $calendar->format('Y')) {
            throw new \UnexpectedValueException('Invalid official-notice observation date.');
        }
        $wallTime = $calendar->format('Y-m-d').' '.$localTime.':00';
        $naive = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $wallTime, $utc);
        if (false === $naive || $naive->format('Y-m-d H:i:s') !== $wallTime) {
            throw new \UnexpectedValueException('Invalid official-notice wall time.');
        }

        // Treat the stated wall time provisionally as UTC, then enumerate the
        // timezone's offsets around it. A spring gap has zero matches, a fall
        // overlap has two. Both require source clarification rather than an
        // implicit PHP timezone choice.
        $seconds = $naive->getTimestamp();
        $transitions = $local->getTransitions($seconds - 172800, $seconds + 172800);
        $matches = [];
        foreach (array_unique(array_column($transitions, 'offset')) as $offset) {
            $candidate = $naive->setTimestamp($seconds - $offset);
            if ($candidate->setTimezone($local)->format('Y-m-d H:i:s') === $wallTime) {
                $matches[] = $candidate;
            }
        }
        if (1 !== \count($matches) || '0000' === $matches[0]->format('Y')) {
            throw new \UnexpectedValueException('Ambiguous or nonexistent official-notice local time.');
        }

        return ['instant' => $matches[0]->format(DATE_ATOM), 'precision' => 'minute'];
    }
}
