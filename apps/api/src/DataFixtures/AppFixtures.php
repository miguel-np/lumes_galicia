<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\CitizenReport;
use App\Entity\Enum\SeverityLevel;
use App\Entity\Enum\ValidationStatus;
use App\Entity\MunicipalityRisk;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AppFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->loadUsers($manager);
        $this->loadCitizenReports($manager);
        $this->loadMunicipalityRisks($manager);

        $manager->flush();
    }

    private function loadUsers(ObjectManager $manager): void
    {
        $admin = new User();
        $admin->setEmail('admin@test.com');
        $admin->setPassword($this->passwordHasher->hashPassword($admin, 'password'));
        $admin->setRoles(['ROLE_ADMIN']);
        $manager->persist($admin);
        $this->addReference('user.admin', $admin);

        $moderator = new User();
        $moderator->setEmail('moderador@test.com');
        $moderator->setPassword($this->passwordHasher->hashPassword($moderator, 'password'));
        $moderator->setRoles(['ROLE_MODERATOR']);
        $manager->persist($moderator);
        $this->addReference('user.moderator', $moderator);

        $user = new User();
        $user->setEmail('usuario@test.com');
        $user->setPassword($this->passwordHasher->hashPassword($user, 'password'));
        $user->setRoles(['ROLE_USER']);
        $manager->persist($user);
        $this->addReference('user.regular', $user);
    }

    private function loadCitizenReports(ObjectManager $manager): void
    {
        $report1 = new CitizenReport();
        $report1->setReporterPhoneHash(hash('sha256', 'phone1'));
        $report1->setReportedLatitude(42.88);
        $report1->setReportedLongitude(-8.54);
        $report1->setSeverityLevel(SeverityLevel::HIGH);
        $report1->setValidationStatus(ValidationStatus::PENDING);
        $report1->setReportDescription('Fuego activo cerca del Monte Pedroso en Santiago de Compostela');
        $manager->persist($report1);
        $this->addReference('report.santiago_active', $report1);

        $report2 = new CitizenReport();
        $report2->setReporterPhoneHash(hash('sha256', 'phone2'));
        $report2->setReportedLatitude(43.37);
        $report2->setReportedLongitude(-8.40);
        $report2->setSeverityLevel(SeverityLevel::MEDIUM);
        $report2->setValidationStatus(ValidationStatus::VALIDATED);
        $report2->setReportDescription('Columna de humo visible desde la Torre de Hércules');
        $report2->setPublicDescription('Columna de humo visible na zona');
        $report2->setModerationNotes('Confirmado por el moderador: incendio controlado');
        $manager->persist($report2);
        $this->addReference('report.coruna_validated', $report2);

        $report3 = new CitizenReport();
        $report3->setReporterPhoneHash(hash('sha256', 'phone3'));
        $report3->setReportedLatitude(42.23);
        $report3->setReportedLongitude(-8.71);
        $report3->setSeverityLevel(SeverityLevel::CRITICAL);
        $report3->setValidationStatus(ValidationStatus::PENDING);
        $report3->setReportDescription('Incendio forestal descontrolado en el Monte do Castro');
        $manager->persist($report3);
        $this->addReference('report.vigo_critical', $report3);

        $report4 = new CitizenReport();
        $report4->setReporterPhoneHash(hash('sha256', 'phone4'));
        $report4->setReportedLatitude(42.34);
        $report4->setReportedLongitude(-7.86);
        $report4->setSeverityLevel(SeverityLevel::LOW);
        $report4->setValidationStatus(ValidationStatus::REJECTED);
        $report4->setReportDescription('Quema controlada de rastrojos cerca de Ourense');
        $report4->setModerationNotes('Reporte rechazado: quema agrícola autorizada');
        $manager->persist($report4);
        $this->addReference('report.ourense_rejected', $report4);

        $report5 = new CitizenReport();
        $report5->setReporterPhoneHash(hash('sha256', 'phone5'));
        $report5->setReportedLatitude(43.01);
        $report5->setReportedLongitude(-7.56);
        $report5->setSeverityLevel(SeverityLevel::MEDIUM);
        $report5->setValidationStatus(ValidationStatus::VALIDATED);
        $report5->setReportDescription('Foco activo detectado en la Serra do Xistral');
        $report5->setPublicDescription('Fume observado na Serra do Xistral');
        $report5->setModerationNotes('Validado por múltiples fuentes. Riesgo moderado.');
        $manager->persist($report5);
        $this->addReference('report.lugo_validated', $report5);
    }

    private function loadMunicipalityRisks(ObjectManager $manager): void
    {
        $santiago = new MunicipalityRisk();
        $santiago->setMunicipalityCode('15078');
        $santiago->setMunicipalityName('Santiago de Compostela');
        $santiago->setIrdiScore(0.72);
        $santiago->setFireHistoryScore(0.65);
        $santiago->setVegetationScore(0.58);
        $santiago->setClimateScore(0.71);
        $manager->persist($santiago);
        $this->addReference('risk.santiago', $santiago);

        $coruna = new MunicipalityRisk();
        $coruna->setMunicipalityCode('15030');
        $coruna->setMunicipalityName('A Coruña');
        $coruna->setIrdiScore(0.45);
        $coruna->setFireHistoryScore(0.30);
        $coruna->setVegetationScore(0.35);
        $coruna->setClimateScore(0.48);
        $manager->persist($coruna);
        $this->addReference('risk.coruna', $coruna);

        $vigo = new MunicipalityRisk();
        $vigo->setMunicipalityCode('36057');
        $vigo->setMunicipalityName('Vigo');
        $vigo->setIrdiScore(0.88);
        $vigo->setFireHistoryScore(0.82);
        $vigo->setVegetationScore(0.76);
        $vigo->setClimateScore(0.85);
        $manager->persist($vigo);
        $this->addReference('risk.vigo', $vigo);

        $ourense = new MunicipalityRisk();
        $ourense->setMunicipalityCode('32054');
        $ourense->setMunicipalityName('Ourense');
        $ourense->setIrdiScore(0.91);
        $ourense->setFireHistoryScore(0.94);
        $ourense->setVegetationScore(0.80);
        $ourense->setClimateScore(0.92);
        $manager->persist($ourense);
        $this->addReference('risk.ourense', $ourense);

        $lugo = new MunicipalityRisk();
        $lugo->setMunicipalityCode('27028');
        $lugo->setMunicipalityName('Lugo');
        $lugo->setIrdiScore(0.63);
        $lugo->setFireHistoryScore(0.55);
        $lugo->setVegetationScore(0.60);
        $lugo->setClimateScore(0.58);
        $manager->persist($lugo);
        $this->addReference('risk.lugo', $lugo);

        $manager->flush();

        $this->loadGeometryData($manager);
    }

    private function loadGeometryData(ObjectManager $manager): void
    {
        if (!$manager instanceof EntityManagerInterface) {
            throw new \LogicException('PostGIS fixtures require the ORM entity manager');
        }
        $connection = $manager->getConnection();

        $connection->executeStatement(
            'UPDATE municipality_risks SET geometry = ST_GeogFromText(:ewkt) WHERE municipality_code = :code',
            [
                'ewkt' => 'SRID=4326;POLYGON((-8.62 42.80, -8.46 42.80, -8.46 42.96, -8.62 42.96, -8.62 42.80))',
                'code' => '15078',
            ],
        );

        $connection->executeStatement(
            'UPDATE municipality_risks SET geometry = ST_GeogFromText(:ewkt) WHERE municipality_code = :code',
            [
                'ewkt' => 'SRID=4326;POLYGON((-8.48 43.29, -8.32 43.29, -8.32 43.45, -8.48 43.45, -8.48 43.29))',
                'code' => '15030',
            ],
        );

        $connection->executeStatement(
            'UPDATE municipality_risks SET geometry = ST_GeogFromText(:ewkt) WHERE municipality_code = :code',
            [
                'ewkt' => 'SRID=4326;POLYGON((-8.79 42.15, -8.63 42.15, -8.63 42.31, -8.79 42.31, -8.79 42.15))',
                'code' => '36057',
            ],
        );

        $connection->executeStatement(
            'UPDATE municipality_risks SET geometry = ST_GeogFromText(:ewkt) WHERE municipality_code = :code',
            [
                'ewkt' => 'SRID=4326;POLYGON((-7.94 42.26, -7.78 42.26, -7.78 42.42, -7.94 42.42, -7.94 42.26))',
                'code' => '32054',
            ],
        );

        $connection->executeStatement(
            'UPDATE municipality_risks SET geometry = ST_GeogFromText(:ewkt) WHERE municipality_code = :code',
            [
                'ewkt' => 'SRID=4326;POLYGON((-7.64 42.93, -7.48 42.93, -7.48 43.09, -7.64 43.09, -7.64 42.93))',
                'code' => '27028',
            ],
        );
    }
}
