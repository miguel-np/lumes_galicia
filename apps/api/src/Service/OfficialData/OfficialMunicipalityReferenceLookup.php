<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

use App\Service\Geocoding\MunicipalBoundaryImporter;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

/**
 * Read-only exact crosswalk to the validated local IET municipality catalogue.
 * A municipality reference is not an incident coordinate or perimeter.
 */
final readonly class OfficialMunicipalityReferenceLookup
{
    /** @var array<string,string> */
    private const PROVINCE_PREFIX = ['A Coruña' => '15', 'Lugo' => '27', 'Ourense' => '32', 'Pontevedra' => '36'];

    public function __construct(private Connection $connection)
    {
    }

    /**
     * Missing, incomplete, conflicting or unavailable evidence yields null;
     * it does not establish that the mentioned municipality does not exist.
     *
     * @return array{code:string,municipality:string,province:string,source_version:string,territorial_precision:'municipality'}|null
     */
    public function resolve(string $municipality, string $province): ?array
    {
        if ('' === $municipality || trim($municipality) !== $municipality
            || !mb_check_encoding($municipality, 'UTF-8') || mb_strlen($municipality) > 150
            || !isset(self::PROVINCE_PREFIX[$province])) {
            return null;
        }

        try {
            // One statement observes one catalogue version. Exact matching
            // deliberately avoids fuzzy province, parish or spelling guesses.
            $rows = $this->connection->fetchAllAssociative(<<<'SQL'
                WITH coverage AS (
                    SELECT COUNT(*) AS total,
                           COUNT(*) FILTER (WHERE LEFT(code,2) = '15' AND province = 'A Coruña') AS coruna,
                           COUNT(*) FILTER (WHERE LEFT(code,2) = '27' AND province = 'Lugo') AS lugo,
                           COUNT(*) FILTER (WHERE LEFT(code,2) = '32' AND province = 'Ourense') AS ourense,
                           COUNT(*) FILTER (WHERE LEFT(code,2) = '36' AND province = 'Pontevedra') AS pontevedra,
                           COUNT(DISTINCT source_version) AS versions
                    FROM municipal_boundaries
                )
                SELECT m.code, m.name, m.province, m.source_version
                FROM municipal_boundaries m CROSS JOIN coverage c
                WHERE c.total = :expected AND c.coruna = 93 AND c.lugo = 67
                      AND c.ourense = 92 AND c.pontevedra = 61 AND c.versions = 1
                      AND m.name = :municipality AND m.province = :province
                LIMIT 2
                SQL, ['expected' => MunicipalBoundaryImporter::EXPECTED_COUNT, 'municipality' => $municipality, 'province' => $province]);
        } catch (Exception) {
            return null;
        }
        if (1 !== \count($rows)) {
            return null;
        }
        $row = $rows[0];
        $code = $row['code'];
        $version = $row['source_version'];
        if (!\is_string($code) || 1 !== preg_match('/\A'.self::PROVINCE_PREFIX[$province].'[0-9]{3}\z/D', $code)
            || !\is_string($version) || 1 !== preg_match('/\A'.preg_quote(MunicipalBoundaryImporter::SOURCE, '/').':[a-f0-9]{64}\z/D', $version)
            || $municipality !== $row['name'] || $province !== $row['province']) {
            return null;
        }

        return ['code' => $code, 'municipality' => $municipality, 'province' => $province, 'source_version' => $version, 'territorial_precision' => 'municipality'];
    }
}
