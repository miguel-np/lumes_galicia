<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Notification;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class EmailSafetyTemplateTest extends TestCase
{
    public function testRegistrationExplainsThePlatformLimitsWithoutClaimingLiveRisk(): void
    {
        $html = $this->render('registration_confirmation', ['email' => 'fixture@example.invalid', 'userId' => 'fixture-id']);
        self::assertStringNotContainsString('risco de incendios en tempo real', $html);
        self::assertStringContainsString('avisos cidadáns', $html);
        $this->assertSafetyChannels($html);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function statuses(): iterable
    {
        yield 'moderated approval' => ['validated', 'aprobado pola moderación', 'Non é unha confirmación oficial'];
        yield 'rejected' => ['rejected', 'rexeitado pola moderación', 'non significa que a zona sexa segura'];
        yield 'unknown never treated as rejected' => ['pending', 'estado actualizado', 'Non se pode deducir a súa situación actual'];
    }

    #[DataProvider('statuses')]
    public function testReportNotificationNeverRepresentsAnOfficialConfirmation(string $status, string $expected, string $uncertainty): void
    {
        $html = $this->render('report_status_update', ['reportId' => 'fixture-id', 'status' => $status, 'notes' => null]);
        self::assertStringContainsString($expected, $html);
        self::assertStringContainsString($uncertainty, $html);
        self::assertStringNotContainsString('foi verificado', $html);
        self::assertStringNotContainsString('xa é visible no mapa público', $html);
        self::assertStringNotContainsString('podes enviar un novo reporte con máis información', $html);
        $this->assertSafetyChannels($html);
    }

    /** @param array<string, string|null> $context */
    private function render(string $template, array $context): string
    {
        $twig = new Environment(new FilesystemLoader(\dirname(__DIR__, 4).'/templates'), ['strict_variables' => true, 'autoescape' => 'html']);

        return $twig->render('emails/'.$template.'.html.twig', $context);
    }

    private function assertSafetyChannels(string $html): void
    {
        self::assertStringContainsString('lang="gl"', $html);
        self::assertStringContainsString('non substitúe os servizos de emerxencias', $html);
        self::assertStringContainsString('href="tel:085"', $html);
        self::assertStringContainsString('href="tel:112"', $html);
        self::assertStringContainsString('Non te expoñas ao perigo', $html);
    }
}
