<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\CreateReportDto;
use App\Entity\Enum\SeverityLevel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class CreateReportDtoTest extends TestCase
{
    public function test_from_request_correctly_maps_all_fields(): void
    {
        $data = [
            'latitude'     => 42.8778,
            'longitude'    => -8.5472,
            'phone_hash'   => 'abc123hash',
            'severity'     => 'high',
            'description'  => 'Fuego en el monte',
            'photo_url'    => 'https://example.com/photo.jpg',
            'photo_base64' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk',
            'exif_data'    => ['Make' => 'Apple', 'Model' => 'iPhone 15'],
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

    public function test_from_request_handles_missing_optional_fields_with_defaults(): void
    {
        $data = [
            'latitude'   => 43.0,
            'longitude'  => -8.0,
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

    public function test_get_severity_enum_returns_low_for_null_severity(): void
    {
        $dto = new CreateReportDto(
            latitude: 42.0,
            longitude: -8.0,
            phoneHash: 'hash',
            severity: null,
        );

        $this->assertSame(SeverityLevel::LOW, $dto->getSeverityEnum());
    }

    public function test_get_severity_enum_returns_low_for_empty_string_severity(): void
    {
        $dto = new CreateReportDto(
            latitude: 42.0,
            longitude: -8.0,
            phoneHash: 'hash',
            severity: '',
        );

        $this->assertSame(SeverityLevel::LOW, $dto->getSeverityEnum());
    }

    public function test_get_severity_enum_returns_correct_enum_for_valid_severity(): void
    {
        $severities = [
            'low'      => SeverityLevel::LOW,
            'medium'   => SeverityLevel::MEDIUM,
            'high'     => SeverityLevel::HIGH,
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
                'latitude'     => 42.8778,
                'longitude'    => -8.5472,
                'phone_hash'   => 'abc123',
                'severity'     => 'critical',
                'description'  => 'Fire report',
                'photo_url'    => 'https://img.example.com/p.jpg',
                'photo_base64' => 'base64content',
                'exif_data'    => ['Make' => 'Samsung'],
            ]],
            'minimal data' => [[
                'latitude'   => 43.0,
                'longitude'  => -7.0,
                'phone_hash' => 'minhash',
            ]],
            'with float strings' => [[
                'latitude'   => '42.5',
                'longitude'  => '-8.3',
                'phone_hash' => 'hash',
            ]],
        ];
    }

    /**
     * @dataProvider validRequestDataProvider
     * @param array<string, mixed> $data
     */
    public function test_from_request_does_not_throw(array $data): void
    {
        $dto = CreateReportDto::fromRequest($data);

        $this->assertInstanceOf(CreateReportDto::class, $dto);
        $this->assertIsFloat($dto->latitude);
        $this->assertIsFloat($dto->longitude);
    }

    public function test_validation_constraints_exist_on_required_fields(): void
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
