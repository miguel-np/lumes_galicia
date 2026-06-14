<?php

declare(strict_types=1);

namespace App\Validator;

use App\Repository\CitizenReportRepository;
use App\Service\Validation\PerceptualHashService;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final readonly class ValidPerceptualHashValidator extends ConstraintValidator
{
    public function __construct(
        private PerceptualHashService $perceptualHashService,
        private CitizenReportRepository $citizenReportRepository,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidPerceptualHash) {
            throw new UnexpectedTypeException($constraint, ValidPerceptualHash::class);
        }

        if ($value === null || $value === '') {
            return;
        }

        if (!\is_string($value)) {
            throw new UnexpectedTypeException($value, 'string');
        }

        $candidates = $this->citizenReportRepository->findDuplicatesByPerceptualHash($value, $constraint->threshold);

        $object = $this->context->getObject();

        foreach ($candidates as $existingReport) {
            if ($object === $existingReport) {
                continue;
            }

            $existingHash = $existingReport->getPerceptualHash();

            if ($existingHash === null) {
                continue;
            }

            if ($this->perceptualHashService->isDuplicate($value, $existingHash, $constraint->threshold)) {
                $this->context->buildViolation($constraint->message)
                    ->addViolation();

                return;
            }
        }
    }
}
