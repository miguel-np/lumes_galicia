<?php

declare(strict_types=1);

namespace App\Validator;

use App\Repository\CitizenReportRepository;
use App\Service\Validation\PerceptualHashService;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class ValidPerceptualHashValidator extends ConstraintValidator
{
    public function __construct(
        private readonly PerceptualHashService $perceptualHashService,
        private readonly CitizenReportRepository $citizenReportRepository,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidPerceptualHash) {
            throw new UnexpectedTypeException($constraint, ValidPerceptualHash::class);
        }

        if (null === $value || '' === $value) {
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

            if (null === $existingHash) {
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
