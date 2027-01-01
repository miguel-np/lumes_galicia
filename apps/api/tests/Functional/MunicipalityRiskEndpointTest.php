<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\MunicipalityRisk;
use Doctrine\ORM\EntityManagerInterface;

class MunicipalityRiskEndpointTest extends IsolatedWebTestCase
{
    private function seedMunicipality(): void
    {
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $risk = new MunicipalityRisk();
        $risk->setMunicipalityCode('15078');
        $risk->setMunicipalityName('Santiago de Compostela');
        $risk->setIrdiScore(0.65);
        $risk->setFireHistoryScore(0.4);
        $risk->setVegetationScore(0.3);
        $risk->setClimateScore(0.55);

        $em->persist($risk);
        $em->flush();
    }

    public function testItReturnsMunicipalityRiskList(): void
    {
        $client = static::createClient();
        $this->seedMunicipality();

        $client->request('GET', '/api/municipalities/risks');

        self::assertResponseStatusCodeSame(200);

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($data);
        self::assertNotEmpty($data);
    }

    public function testItReturnsCorrectStructure(): void
    {
        $client = static::createClient();
        $this->seedMunicipality();

        $client->request('GET', '/api/municipalities/risks');

        self::assertResponseStatusCodeSame(200);

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertNotEmpty($data);
        $item = $data[0];

        self::assertArrayHasKey('municipalityId', $item);
        self::assertArrayHasKey('name', $item);
        self::assertArrayHasKey('province', $item);
        self::assertArrayHasKey('riskLevel', $item);
        self::assertArrayHasKey('coordinates', $item);
    }

    public function testItIncludesProvinceField(): void
    {
        $client = static::createClient();
        $this->seedMunicipality();

        $client->request('GET', '/api/municipalities/risks');

        self::assertResponseStatusCodeSame(200);

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertNotEmpty($data);
        $item = $data[0];

        self::assertIsString($item['province']);
        self::assertNotEmpty($item['province']);
    }
}
