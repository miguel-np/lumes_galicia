<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\ReviewDto;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class ReviewDtoTest extends TestCase
{
    public function testFromRequestCorrectlyMapsActionAndNotes(): void
    {
        $data = [
            'action' => 'approve',
            'notes' => 'Looks legit',
        ];

        $dto = ReviewDto::fromRequest($data);

        $this->assertSame('approve', $dto->action);
        $this->assertSame('Looks legit', $dto->notes);
    }

    public function testFromRequestHandlesMissingOptionalNotes(): void
    {
        $data = [
            'action' => 'reject',
        ];

        $dto = ReviewDto::fromRequest($data);

        $this->assertSame('reject', $dto->action);
        $this->assertNull($dto->notes);
    }

    public function testFromRequestDefaultsMissingActionToEmptyString(): void
    {
        $dto = ReviewDto::fromRequest([]);

        $this->assertSame('', $dto->action);
        $this->assertNull($dto->notes);
    }

    public function testIsRejectReturnsTrueForRejectAction(): void
    {
        $dto = new ReviewDto(action: 'reject');

        $this->assertTrue($dto->isReject());
    }

    public function testIsRejectReturnsFalseForApproveAction(): void
    {
        $dto = new ReviewDto(action: 'approve');

        $this->assertFalse($dto->isReject());
    }

    public function testHasNotesReturnsTrueWithNonEmptyNotes(): void
    {
        $dto = new ReviewDto(action: 'approve', notes: '  Content is okay  ');

        $this->assertTrue($dto->hasNotes());
    }

    public function testHasNotesReturnsFalseWithNullNotes(): void
    {
        $dto = new ReviewDto(action: 'approve', notes: null);

        $this->assertFalse($dto->hasNotes());
    }

    public function testHasNotesReturnsFalseWithEmptyOrWhitespaceNotes(): void
    {
        $dto = new ReviewDto(action: 'approve', notes: '   ');

        $this->assertFalse($dto->hasNotes());
    }

    public function testValidActionsPassValidation(): void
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

    public function testInvalidActionFailsValidation(): void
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
            'reject' => ['reject'],
        ];
    }

    /**
     * @dataProvider validActionProvider
     */
    public function testValidActionsCreateValidDto(string $action): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $dto = new ReviewDto(action: $action);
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
            'random' => ['delete'],
            'uppercase' => ['APPROVE'],
        ];
    }

    /**
     * @dataProvider invalidActionProvider
     */
    public function testInvalidActionsFailValidation(string $action): void
    {
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $dto = new ReviewDto(action: $action);
        $violations = $validator->validate($dto);

        $this->assertGreaterThan(0, $violations->count());
    }
}
