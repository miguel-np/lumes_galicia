<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\ReviewDto;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class ReviewDtoTest extends TestCase
{
    public function test_from_request_correctly_maps_action_and_notes(): void
    {
        $data = [
            'action' => 'approve',
            'notes'  => 'Looks legit',
        ];

        $dto = ReviewDto::fromRequest($data);

        $this->assertSame('approve', $dto->action);
        $this->assertSame('Looks legit', $dto->notes);
    }

    public function test_from_request_handles_missing_optional_notes(): void
    {
        $data = [
            'action' => 'reject',
        ];

        $dto = ReviewDto::fromRequest($data);

        $this->assertSame('reject', $dto->action);
        $this->assertNull($dto->notes);
    }

    public function test_from_request_defaults_missing_action_to_empty_string(): void
    {
        $dto = ReviewDto::fromRequest([]);

        $this->assertSame('', $dto->action);
        $this->assertNull($dto->notes);
    }

    public function test_is_reject_returns_true_for_reject_action(): void
    {
        $dto = new ReviewDto(action: 'reject');

        $this->assertTrue($dto->isReject());
    }

    public function test_is_reject_returns_false_for_approve_action(): void
    {
        $dto = new ReviewDto(action: 'approve');

        $this->assertFalse($dto->isReject());
    }

    public function test_has_notes_returns_true_with_non_empty_notes(): void
    {
        $dto = new ReviewDto(action: 'approve', notes: '  Content is okay  ');

        $this->assertTrue($dto->hasNotes());
    }

    public function test_has_notes_returns_false_with_null_notes(): void
    {
        $dto = new ReviewDto(action: 'approve', notes: null);

        $this->assertFalse($dto->hasNotes());
    }

    public function test_has_notes_returns_false_with_empty_or_whitespace_notes(): void
    {
        $dto = new ReviewDto(action: 'approve', notes: '   ');

        $this->assertFalse($dto->hasNotes());
    }

    public function test_valid_actions_pass_validation(): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $dto = new ReviewDto(action: 'approve', notes: 'Good report');
        $violations = $validator->validate($dto);
        $this->assertCount(0, $violations);

        $dto2 = new ReviewDto(action: 'reject');
        $violations2 = $validator->validate($dto2);
        $this->assertCount(0, $violations2);
    }

    public function test_invalid_action_fails_validation(): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $dto = new ReviewDto(action: 'delete');

        $violations = $validator->validate($dto);

        $this->assertGreaterThan(0, $violations->count());

        $messages = [];
        foreach ($violations as $violation) {
            $messages[] = (string) $violation->getMessage();
        }

        $this->assertContains('La acción debe ser "approve" o "reject"', $messages);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validActionProvider(): array
    {
        return [
            'approve' => ['approve'],
            'reject'  => ['reject'],
        ];
    }

    /**
     * @dataProvider validActionProvider
     */
    public function test_valid_actions_create_valid_dto(string $action): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $dto        = new ReviewDto(action: $action);
        $violations = $validator->validate($dto);

        $this->assertCount(0, $violations);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidActionProvider(): array
    {
        return [
            'empty string' => [''],
            'random'       => ['delete'],
            'uppercase'    => ['APPROVE'],
        ];
    }

    /**
     * @dataProvider invalidActionProvider
     */
    public function test_invalid_actions_fail_validation(string $action): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $dto        = new ReviewDto(action: $action);
        $violations = $validator->validate($dto);

        $this->assertGreaterThan(0, $violations->count());
    }
}
