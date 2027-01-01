<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

use App\Repository\IgeHistoricalYearView;

/**
 * Selects published comparable regional/province rows, never totals mixed administrative levels.
 *
 * @phpstan-import-type HistoryView from IgeHistoricalYearView
 */
final readonly class IgeHistoricalSeriesView
{
    private const REGIONS = ['12' => 'Galicia', '15' => 'A Coruña', '27' => 'Lugo', '32' => 'Ourense', '36' => 'Pontevedra'];

    public function __construct(private IgeHistoricalYearView $history)
    {
    }

    public static function supportsRegion(string $code): bool
    {
        return isset(self::REGIONS[$code]);
    }

    /** @return array{status:string,region_code:string,region_label:string,from:int,to:int,source_break_year:int,attribution:string,years:list<array<string,mixed>>} */
    public function series(int $from, int $to, string $region, \DateTimeImmutable $now): array
    {
        if (!self::supportsRegion($region)) {
            throw new \InvalidArgumentException('Unsupported comparable IGE region.');
        }
        $years = [];
        $available = 0;
        foreach ($this->history->range($from, $to, $now) as $view) {
            $original = $view['data'];
            $selected = null;
            if ('available' === $view['status'] && null !== $original) {
                $key = 238 === $view['table'] ? $region : self::REGIONS[$region];
                $selected = array_values(array_filter($original['datos'], static fn (array $row): bool => rtrim((string) $row[3], ' ') === $key));
                if (\count($selected) !== (238 === $view['table'] ? 3 : 4)) {
                    $view = $this->history->emptyView($view['year'], $now, 'unavailable');
                    $selected = null;
                } else {
                    $view['data'] = ['variables' => $original['variables'], 'datos' => $selected];
                    ++$available;
                }
            }
            $years[] = $view + ['selected_row_count' => null === $selected ? null : \count($selected)];
        }

        return ['status' => 0 === $available ? 'unavailable' : ($available === \count($years) ? 'available' : 'partial'), 'region_code' => $region, 'region_label' => self::REGIONS[$region], 'from' => $from, 'to' => $to, 'source_break_year' => 2007, 'attribution' => IgeHistoricalYearReader::ATTRIBUTION, 'years' => $years];
    }
}
