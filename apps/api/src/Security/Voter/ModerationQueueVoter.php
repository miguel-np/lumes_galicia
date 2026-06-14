<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\ModerationQueue;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

use function in_array;

final class ModerationQueueVoter extends Voter
{
    public const VIEW    = 'MODERATION_VIEW';
    public const APPROVE = 'MODERATION_APPROVE';
    public const REJECT  = 'MODERATION_REJECT';
    public const ASSIGN  = 'MODERATION_ASSIGN';

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!in_array($attribute, [self::VIEW, self::APPROVE, self::REJECT, self::ASSIGN], true)) {
            return false;
        }

        return $subject instanceof ModerationQueue || $subject === null;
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

        if (!in_array('ROLE_MODERATOR', $user->getRoles(), true)) {
            return false;
        }

        if ($subject instanceof ModerationQueue) {
            $assignedTo       = $subject->getAssignedTo();
            $isAssignedToUser = $assignedTo !== null && $assignedTo->getId()->equals($user->getId());

            return match ($attribute) {
                self::VIEW                  => true,
                self::APPROVE, self::REJECT => $isAssignedToUser || $assignedTo === null,
                self::ASSIGN                => $assignedTo === null,
                default                     => false,
            };
        }

        return true;
    }
}
