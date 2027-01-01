<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Service\OfficialData\OfficialMunicipalityReferenceLookup;

final class OfficialMunicipalityReferenceTest extends IsolatedWebTestCase
{
    private const SOURCE_VERSION = 'IET-IDEG-2026-02:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testExactMunicipalityAndProvinceMatchReturnsReferenceNotIncidentCoordinates(): void
    {
        static::createClient();
        $this->loadSyntheticCompleteCatalogue();

        self::assertSame([
            'code' => '15001',
            'municipality' => 'Concello Ficticio',
            'province' => 'A Coruña',
            'source_version' => self::SOURCE_VERSION,
            'territorial_precision' => 'municipality',
        ], $this->lookup()->resolve('Concello Ficticio', 'A Coruña'));
        self::assertNull($this->lookup()->resolve('Concello Ficticio', 'Lugo'));
        self::assertNull($this->lookup()->resolve('Concello ficticio', 'A Coruña'));
        self::assertNull($this->lookup()->resolve('Concello Descoñecido', 'A Coruña'));
    }

    public function testIncompleteOrMixedCatalogueNeverSuppliesReference(): void
    {
        static::createClient();
        self::assertNull($this->lookup()->resolve('Concello Ficticio', 'A Coruña'));
        $this->loadSyntheticCompleteCatalogue();
        $db = static::entityManager()->getConnection();
        $db->executeStatement('UPDATE municipal_boundaries SET source_version = ? WHERE code = ?', ['IET-IDEG-2026-02:'.str_repeat('b', 64), '27001']);
        self::assertNull($this->lookup()->resolve('Concello Ficticio', 'A Coruña'));
        $db->executeStatement('UPDATE municipal_boundaries SET source_version = ? WHERE code = ?', [self::SOURCE_VERSION, '27001']);
        $db->executeStatement('DELETE FROM municipal_boundaries WHERE code = ?', ['27001']);
        self::assertNull($this->lookup()->resolve('Concello Ficticio', 'A Coruña'));
    }

    public function testDuplicateTextualMatchRequiresReview(): void
    {
        static::createClient();
        $this->loadSyntheticCompleteCatalogue();
        $db = static::entityManager()->getConnection();
        $db->executeStatement("UPDATE municipal_boundaries SET name = 'Concello Ficticio' WHERE code = '15002'");
        self::assertNull($this->lookup()->resolve('Concello Ficticio', 'A Coruña'));
    }

    public function testCompleteButInconsistentProvinceCountsNeverResolve(): void
    {
        static::createClient();
        $this->loadSyntheticCompleteCatalogue();
        $db = static::entityManager()->getConnection();
        $db->executeStatement("UPDATE municipal_boundaries SET province = 'Lugo' WHERE code = '15002'");
        self::assertNull($this->lookup()->resolve('Concello Ficticio', 'A Coruña'));
    }

    private function lookup(): OfficialMunicipalityReferenceLookup
    {
        return new OfficialMunicipalityReferenceLookup(static::entityManager()->getConnection());
    }

    private function loadSyntheticCompleteCatalogue(): void
    {
        $db = static::entityManager()->getConnection();
        $db->executeStatement(<<<'SQL'
            INSERT INTO municipal_boundaries (code, name, province, source_version, boundary)
            SELECT prefix || lpad(i::text, 3, '0'),
                   CASE WHEN prefix = '15' AND i = 1 THEN 'Concello Ficticio' ELSE 'Exemplo ' || prefix || '-' || i END,
                   province, :version,
                   ST_Multi(ST_GeomFromText('POLYGON((-8 42,-7.99 42,-7.99 42.01,-8 42.01,-8 42))',4326))
            FROM (VALUES ('15','A Coruña',93),('27','Lugo',67),('32','Ourense',92),('36','Pontevedra',61)) AS p(prefix,province,total)
            CROSS JOIN LATERAL generate_series(1,total) AS i
            SQL, ['version' => self::SOURCE_VERSION]);
    }
}
