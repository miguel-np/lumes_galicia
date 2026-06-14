<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\CitizenReport;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

use function in_array;

final class CitizenReportVoter extends Voter
{
    public const VIEW   = 'REPORT_VIEW';
    public const EDIT   = 'REPORT_EDIT';
    public const DELETE = 'REPORT_DELETE';
    public const SUBMIT = 'REPORT_SUBMIT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!in_array($attribute, [self::VIEW, self::EDIT, self::DELETE, self::SUBMIT], true)) {
            return false;
        }

        return $subject instanceof CitizenReport || $subject === null;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        if (in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            return true;
        }

        return match ($attribute) {
            self::SUBMIT             => true,
            self::VIEW               => true,
            self::EDIT, self::DELETE => in_array('ROLE_MODERATOR', $user->getRoles(), true),
            default                  => false,
        };
    }
}
