<?php

declare(strict_types=1);

namespace App\Service\Observability;

use Sentry\Event;

/** Keeps external error diagnostics structural; details stay in local logs. */
final class SentryPrivacyFilter
{
    public function __invoke(Event $event): Event
    {
        if (null !== $event->getMessage()) {
            $event->setMessage('Application error; details retained locally');
        }
        $event->setRequest([]);
        $event->setUser(null);
        $event->setExtra([]);
        $event->setTags([]);
        $event->setBreadcrumb([]);
        foreach ($event->getExceptions() as $exception) {
            $exception->setValue('Exception details retained locally');
        }

        return $event;
    }
}
