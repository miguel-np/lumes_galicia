<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Enum\ModerationStatus;
use App\Entity\ModerationQueue;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, ModerationQueue|null> */
final class ModerationQueueVoter extends Voter
{
    public const VIEW = 'MODERATION_VIEW';
    public const APPROVE = 'MODERATION_APPROVE';
    public const REJECT = 'MODERATION_REJECT';
    public const ASSIGN = 'MODERATION_ASSIGN';
    public const OVERRIDE = 'MODERATION_OVERRIDE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!\in_array($attribute, [self::VIEW, self::APPROVE, self::REJECT, self::ASSIGN, self::OVERRIDE], true)) {
            return false;
        }

        return $subject instanceof ModerationQueue;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        $isAdmin = $user->hasRole('ROLE_ADMIN');
        if (!$isAdmin && !$user->hasRole('ROLE_MODERATOR')) {
            return false;
        }
        if (!$subject instanceof ModerationQueue) {
            return false;
        }

        $assignedTo = $subject->getAssignedTo();
        $isAssignedToUser = null !== $assignedTo && $assignedTo->getId()->equals($user->getId());

        return match ($attribute) {
            self::VIEW, self::APPROVE, self::REJECT => $isAssignedToUser,
            self::ASSIGN => null === $assignedTo && ModerationStatus::PENDING === $subject->getStatus(),
            self::OVERRIDE => $isAdmin,
            default => false,
        };
    }
}
