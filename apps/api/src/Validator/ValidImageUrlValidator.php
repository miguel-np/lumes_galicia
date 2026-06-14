<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use const FILTER_VALIDATE_URL;

final readonly class ValidImageUrlValidator extends ConstraintValidator
{
    public function __construct(
        private ?HttpClientInterface $httpClient = null,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidImageUrl) {
            throw new UnexpectedTypeException($constraint, ValidImageUrl::class);
        }

        if ($value === null || $value === '') {
            return;
        }

        if (!\is_string($value)) {
            throw new UnexpectedTypeException($value, 'string');
        }

        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            $this->context->buildViolation($constraint->message)
                ->addViolation();

            return;
        }

        $scheme = parse_url($value, PHP_URL_SCHEME);

        if ($scheme !== 'http' && $scheme !== 'https') {
            $this->context->buildViolation($constraint->message)
                ->addViolation();

            return;
        }

        if ($constraint->checkContentType && $this->httpClient !== null) {
            try {
                $response = $this->httpClient->request('HEAD', $value, [
                    'timeout' => 5.0,
                ]);

                $contentType = $response->getHeaders(false)['content-type'][0] ?? null;

                if ($contentType === null || !str_starts_with($contentType, 'image/')) {
                    $this->context->buildViolation($constraint->message)
                        ->addViolation();
                }
            } catch (\Throwable) {
                $this->context->buildViolation($constraint->message)
                    ->addViolation();
            }
        }
    }
}
