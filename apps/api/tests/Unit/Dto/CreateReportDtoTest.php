<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\CreateReportDto;
use App\Entity\Enum\SeverityLevel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class CreateReportDtoTest extends TestCase
{
    public function testFromRequestCorrectlyMapsAllFields(): void
    {
        $data = [
            'latitude' => 42.8778,
            'longitude' => -8.5472,
            'phone_hash' => 'abc123hash',
            'severity' => 'high',
            'description' => 'Fuego en el monte',
            'photo_url' => 'https://example.com/photo.jpg',
            'photo_base64' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk',
            'exif_data' => ['Make' => 'Apple', 'Model' => 'iPhone 15'],
        ];

        $dto = CreateReportDto::fromRequest($data);

        $this->assertSame(42.8778, $dto->latitude);
        $this->assertSame(-8.5472, $dto->longitude);
        $this->assertSame('abc123hash', $dto->phoneHash);
        $this->assertSame('high', $dto->severity);
        $this->assertSame('Fuego en el monte', $dto->description);
        $this->assertSame('https://example.com/photo.jpg', $dto->photoUrl);
        $this->assertSame('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk', $dto->photoBase64);
        $this->assertSame(['Make' => 'Apple', 'Model' => 'iPhone 15'], $dto->exifData);
    }

    public function testFromRequestHandlesMissingOptionalFieldsWithDefaults(): void
    {
        $data = [
            'latitude' => 43.0,
            'longitude' => -8.0,
            'phone_hash' => 'minimalhash',
        ];

        $dto = CreateReportDto::fromRequest($data);

        $this->assertSame(43.0, $dto->latitude);
        $this->assertSame(-8.0, $dto->longitude);
        $this->assertSame('minimalhash', $dto->phoneHash);
        $this->assertNull($dto->severity);
        $this->assertNull($dto->description);
        $this->assertNull($dto->photoUrl);
        $this->assertNull($dto->photoBase64);
        $this->assertSame([], $dto->exifData);
    }

    public function testGetSeverityEnumReturnsLowForNullSeverity(): void
    {
        $dto = new CreateReportDto(
            latitude: 42.0,
            longitude: -8.0,
            phoneHash: 'hash',
            severity: null,
        );

        $this->assertSame(SeverityLevel::LOW, $dto->getSeverityEnum());
    }

    public function testGetSeverityEnumReturnsLowForEmptyStringSeverity(): void
    {
        $dto = new CreateReportDto(
            latitude: 42.0,
            longitude: -8.0,
            phoneHash: 'hash',
            severity: '',
        );

        $this->assertSame(SeverityLevel::LOW, $dto->getSeverityEnum());
    }

    public function testGetSeverityEnumReturnsCorrectEnumForValidSeverity(): void
    {
        $severities = [
            'low' => SeverityLevel::LOW,
            'medium' => SeverityLevel::MEDIUM,
            'high' => SeverityLevel::HIGH,
            'critical' => SeverityLevel::CRITICAL,
        ];

        foreach ($severities as $string => $expected) {
            $dto = new CreateReportDto(
                latitude: 42.0,
                longitude: -8.0,
                phoneHash: 'hash',
                severity: $string,
            );

            $this->assertSame($expected, $dto->getSeverityEnum(), "Failed for severity '$string'");
        }
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function validRequestDataProvider(): array
    {
        return [
            'full data' => [[
                'latitude' => 42.8778,
                'longitude' => -8.5472,
                'phone_hash' => 'abc123',
                'severity' => 'critical',
                'description' => 'Fire report',
                'photo_url' => 'https://img.example.com/p.jpg',
                'photo_base64' => 'base64content',
                'exif_data' => ['Make' => 'Samsung'],
            ]],
            'minimal data' => [[
                'latitude' => 43.0,
                'longitude' => -7.0,
                'phone_hash' => 'minhash',
            ]],
            'with float strings' => [[
                'latitude' => '42.5',
                'longitude' => '-8.3',
                'phone_hash' => 'hash',
            ]],
        ];
    }

    /**
     * @dataProvider validRequestDataProvider
     *
     * @param array<string, mixed> $data
     */
    public function testFromRequestDoesNotThrow(array $data): void
    {
        $dto = CreateReportDto::fromRequest($data);

        self::assertSame((float) ($data['latitude'] ?? 0.0), $dto->latitude);
        self::assertSame((float) ($data['longitude'] ?? 0.0), $dto->longitude);
    }

    public function testValidationConstraintsExistOnRequiredFields(): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $dto = new CreateReportDto(
            latitude: 0.0,
            longitude: 0.0,
            phoneHash: '',
        );

        $violations = $validator->validate($dto);

        $this->assertGreaterThan(0, $violations->count());
    }
}
