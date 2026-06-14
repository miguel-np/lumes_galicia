<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

use function is_array;
use function is_object;

final class ValidGalicianCoordinatesValidator extends ConstraintValidator
{
    private const float MIN_LATITUDE = 41.0;
    private const float MAX_LATITUDE = 44.0;
    private const float MIN_LONGITUDE = -9.5;
    private const float MAX_LONGITUDE = -6.5;

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidGalicianCoordinates) {
            throw new UnexpectedTypeException($constraint, ValidGalicianCoordinates::class);
        }

        if ($value === null) {
            return;
        }

        $latitude = null;
        $longitude = null;
        $latitudePath = null;
        $longitudePath = null;

        if (is_object($value)) {
            if (method_exists($value, 'getReportedLatitude') && method_exists($value, 'getReportedLongitude')) {
                $latitude = $value->getReportedLatitude();
                $longitude = $value->getReportedLongitude();
                $latitudePath = 'reportedLatitude';
                $longitudePath = 'reportedLongitude';
            } else {
                throw new UnexpectedValueException($value, 'object with getReportedLatitude() and getReportedLongitude() methods');
            }
        } elseif (is_array($value)) {
            if (!isset($value['latitude']) || !isset($value['longitude'])) {
                throw new UnexpectedValueException($value, 'array with "latitude" and "longitude" keys');
            }

            $latitude = $value['latitude'];
            $longitude = $value['longitude'];
            $latitudePath = '[latitude]';
            $longitudePath = '[longitude]';
        } else {
            throw new UnexpectedValueException($value, 'object or array');
        }

        $latitudeValid = $latitude >= self::MIN_LATITUDE && $latitude <= self::MAX_LATITUDE;
        $longitudeValid = $longitude >= self::MIN_LONGITUDE && $longitude <= self::MAX_LONGITUDE;

        if (!$latitudeValid && !$longitudeValid) {
            $this->context->buildViolation($constraint->message)
                ->atPath($latitudePath)
                ->addViolation();

            $this->context->buildViolation($constraint->message)
                ->atPath($longitudePath)
                ->addViolation();
        } elseif (!$latitudeValid) {
            $this->context->buildViolation($constraint->message)
                ->atPath($latitudePath)
                ->addViolation();
        } elseif (!$longitudeValid) {
            $this->context->buildViolation($constraint->message)
                ->atPath($longitudePath)
                ->addViolation();
        }
    }
}
