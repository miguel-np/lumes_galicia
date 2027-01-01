<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: Events::JWT_CREATED)]
final class AccountJwtClaimsSubscriber
{
    public function __invoke(JWTCreatedEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }
        // Keep Lexik's configured login identifier unchanged; the stable UUID
        // is the signed subject used by the account-scoped API.
        $payload = $event->getData();
        $payload['sub'] = $user->getId()->toRfc4122();
        $event->setData($payload);
    }
}
