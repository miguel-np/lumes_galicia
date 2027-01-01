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

    public function testUnverifiedStoredEstimatesAreNeverPublished(): void
    {
        $client = static::createClient();
        $this->seedMunicipality();

        $client->request('GET', '/api/municipalities/risks');

        self::assertResponseStatusCodeSame(503);
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');

        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('unavailable', $data['status']);
        self::assertSame([], $data['items']);
        self::assertSame('https://mediorural.xunta.gal/gl/temas/defensa-monte/irdi', $data['official_source']);
    }

    public function testMissingRiskDataIsUnavailableNotLowRisk(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/municipalities/risks');

        self::assertResponseStatusCodeSame(503);
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('unavailable', $data['status']);
        self::assertSame([], $data['items']);
    }
}
