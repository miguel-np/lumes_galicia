<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CitizenReport;
use App\Entity\Enum\ValidationStatus;
use App\Service\Geocoding\GeocodingServiceInterface;
use App\Service\Geocoding\MunicipalBoundaryImporter;

final class LocalGeocodingTest extends IsolatedWebTestCase
{
    public function testReportReadUsesPersistedLocationAndNeverResolvesExternalData(): void
    {
        $client = static::createClient();
        $em = static::entityManager();
        $report = new CitizenReport();
        $report->setReporterPhoneHash(hash('sha256', 'synthetic'));
        $report->setReportedLatitude(42.8);
        $report->setReportedLongitude(-8.1);
        $report->setValidationStatus(ValidationStatus::VALIDATED);
        $em->persist($report);
        $em->flush();
        $client->request('GET', '/api/reports');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        // Existing records without a local authoritative match must be unknown, never a provider guess.
        self::assertSame('', $data['items'][0]['municipality']);
        self::assertSame('', $data['items'][0]['province']);
        self::assertNull($data['items'][0]['locationSource']);
    }

    private function seedBoundary(): void
    {
        static::entityManager()->getConnection()->executeStatement(
            "INSERT INTO municipal_boundaries (code, name, province, source_version, boundary) VALUES ('15001','Synthetic municipality','A Coruña','synthetic-fixture',ST_GeomFromText('MULTIPOLYGON(((-8.2 42.7,-8.0 42.7,-8.0 42.9,-8.2 42.9,-8.2 42.7)))',4326))",
        );
    }

    public function testLocalGeocodingAvoidsOceanAndAmbiguousBoundary(): void
    {
        static::createClient();
        $this->seedBoundary();
        $geocoder = static::getContainer()->get(GeocodingServiceInterface::class);
        self::assertInstanceOf(GeocodingServiceInterface::class, $geocoder);
        self::assertSame('Synthetic municipality', $geocoder->resolve(42.8, -8.1)['municipality']);
        self::assertNull($geocoder->resolve(42.8, -8.2)['source_version']);
        self::assertNull($geocoder->resolve(42.8, -8.1999)['source_version']);
        self::assertNull($geocoder->resolve(42.8, -9.1)['source_version']);
    }

    public function testPersistedLocationSurvivesDatasetUnavailableAndFiltersUseIt(): void
    {
        $client = static::createClient();
        $this->seedBoundary();
        $client->request('POST', '/api/reports', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'latitude' => 42.8,
            'longitude' => -8.1,
            'phone_hash' => 'synthetic-only',
            'description' => 'synthetic',
        ], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $id = $data['id'];
        $em = static::entityManager();
        $report = $em->find(CitizenReport::class, \Symfony\Component\Uid\Uuid::fromString($id));
        self::assertInstanceOf(CitizenReport::class, $report);
        self::assertSame(['municipality' => 'Synthetic municipality', 'province' => 'A Coruña', 'source_version' => 'synthetic-fixture'], $report->getResolvedLocation());
        $report->setValidationStatus(ValidationStatus::VALIDATED);
        $em->flush();
        $em->getConnection()->executeStatement('DELETE FROM municipal_boundaries');
        $client->request('GET', '/api/reports?municipality=Synthetic%20municipality');
        self::assertResponseIsSuccessful();
        $list = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(1, $list['total']);
        self::assertSame('Synthetic municipality', $list['items'][0]['municipality']);
        self::assertSame('synthetic-fixture', $list['items'][0]['locationSource']);
        $client->request('GET', '/api/reports?province=Lugo');
        self::assertResponseIsSuccessful();
        $list = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(0, $list['total']);
    }

    public function testInvalidManifestDoesNotReplaceExistingBoundary(): void
    {
        static::createClient();
        $this->seedBoundary();
        $importer = static::getContainer()->get(MunicipalBoundaryImporter::class);
        self::assertInstanceOf(MunicipalBoundaryImporter::class, $importer);
        $file = tempnam(sys_get_temp_dir(), 'geo-fixture');
        self::assertIsString($file);

        try {
            file_put_contents($file, '{"type":"FeatureCollection","features":[]}');
            $sha = hash_file('sha256', $file);
            self::assertIsString($sha);

            try {
                $importer->import($file, $sha);
                self::fail('Truncated dataset accepted');
            } catch (\InvalidArgumentException) {
                self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM municipal_boundaries'));
            }
        } finally {
            unlink($file);
        }
    }

    public function testFullInvalidReplacementRollsBackAllInsertedRows(): void
    {
        static::createClient();
        $this->seedBoundary();
        $importer = static::getContainer()->get(MunicipalBoundaryImporter::class);
        self::assertInstanceOf(MunicipalBoundaryImporter::class, $importer);
        $features = [];
        foreach ([15 => ['A Coruña', 93], 27 => ['Lugo', 67], 32 => ['Ourense', 92], 36 => ['Pontevedra', 61]] as $provinceCode => [$province, $count]) {
            for ($n = 1; $n <= $count; ++$n) {
                // One otherwise valid polygon outside the configured geographic extent.
                $x = 36 === $provinceCode && 61 === $n ? -15.0 : -8.0;
                $features[] = [
                    'type' => 'Feature',
                    'properties' => ['CODCONC' => $provinceCode * 1000 + $n, 'CONCELLO' => 'Synthetic '.$n, 'PROVINCIA' => $province],
                    'geometry' => ['type' => 'Polygon', 'coordinates' => [[[$x, 42], [$x + 0.001, 42], [$x + 0.001, 42.001], [$x, 42.001], [$x, 42]]]],
                ];
            }
        }
        $file = tempnam(sys_get_temp_dir(), 'geo-fixture');
        self::assertIsString($file);

        try {
            file_put_contents($file, json_encode(['type' => 'FeatureCollection', 'features' => $features], JSON_THROW_ON_ERROR));
            $sha = hash_file('sha256', $file);
            self::assertIsString($sha);

            try {
                $importer->import($file, $sha);
                self::fail('Out-of-range polygon accepted');
            } catch (\InvalidArgumentException $exception) {
                self::assertStringContainsString('outside supported bounds', $exception->getMessage());
                self::assertSame(1, (int) static::entityManager()->getConnection()->fetchOne('SELECT COUNT(*) FROM municipal_boundaries'));
                self::assertSame('Synthetic municipality', static::entityManager()->getConnection()->fetchOne('SELECT name FROM municipal_boundaries'));
            }
        } finally {
            unlink($file);
        }
    }
}
