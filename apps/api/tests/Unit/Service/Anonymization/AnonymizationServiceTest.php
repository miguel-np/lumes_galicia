<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Anonymization;

use App\Service\Anonymization\AnonymizationService;
use PHPUnit\Framework\TestCase;

final class AnonymizationServiceTest extends TestCase
{
    public function testMalformedImageDoesNotReturnOriginalAsPublicDerivative(): void
    {
        self::assertSame([
            'anonymizedBytes' => '',
            'hasFaces' => null,
            'faceCount' => null,
            'safe' => false,
            'explicitContent' => null,
        ], (new AnonymizationService())->process('not-a-valid-image'));
    }

    public function testEmptyImageIsNotSafeOrClassified(): void
    {
        $result = (new AnonymizationService())->process('');
        self::assertSame('', $result['anonymizedBytes']);
        self::assertFalse($result['safe']);
        self::assertNull($result['explicitContent']);
    }

    public function testValidSyntheticImageStillRequiresVerifiedAnonymization(): void
    {
        $image = imagecreatetruecolor(640, 480);
        ob_start();
        imagejpeg($image);
        $bytes = ob_get_clean();
        imagedestroy($image);
        self::assertIsString($bytes);
        self::assertNotFalse(getimagesizefromstring($bytes));

        $result = (new AnonymizationService())->process($bytes);
        self::assertFalse($result['safe']);
        self::assertNull($result['hasFaces']);
        self::assertNull($result['faceCount']);
        self::assertNull($result['explicitContent']);
        self::assertSame('', $result['anonymizedBytes']);
    }
}
