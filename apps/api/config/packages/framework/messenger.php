<?php

declare(strict_types=1);

use Symfony\Config\FrameworkConfig;

return static function (FrameworkConfig $framework): void {
    $messenger = $framework->messenger();

    $messenger->failureTransport('failed');

    $messenger->transport('scoring_high_priority')
        ->dsn('%env(MESSENGER_TRANSPORT_DSN)%')
        ->options([
            'queue_name' => 'scoring_high_priority',
            'table_name' => 'messenger_messages',
        ]);

    $messenger->transport('scoring_standard')
        ->dsn('%env(MESSENGER_TRANSPORT_DSN)%')
        ->options([
            'queue_name' => 'scoring_standard',
            'table_name' => 'messenger_messages',
        ]);

    $messenger->transport('post_publication_watcher')
        ->dsn('%env(MESSENGER_TRANSPORT_DSN)%')
        ->options([
            'queue_name' => 'post_publication_watcher',
            'table_name' => 'messenger_messages',
        ]);

    $messenger->transport('failed')
        ->dsn('%env(MESSENGER_TRANSPORT_DSN)%')
        ->options([
            'queue_name' => 'failed',
            'table_name' => 'messenger_messages',
        ]);

    $messenger->routing('App\Message\Command\ScoreReportCommand')
        ->senders(['scoring_high_priority', 'scoring_standard']);

    $messenger->routing('App\Message\Command\PostPublicationWatchCommand')
        ->senders(['post_publication_watcher']);
};
