<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Import;
use App\Message\ProcessImport;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;

/**
 * Called by the worker each time handling a message has failed. When the queue has given
 * up on a ProcessImport message, this marks the import as failed. Without it the import
 * would stay at "processing" for ever, although nobody works on it any more.
 */
#[AsEventListener]
final class MarkImportFailedListener
{
    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly LoggerInterface $logger,
    ) {
    }

    // Symfony finds out which event this is for from the type of the parameter.
    public function __invoke(WorkerMessageFailedEvent $event): void
    {
        $message = $event->getEnvelope()->getMessage();

        // While the queue is going to try again, the import is left as it is.
        if (!$message instanceof ProcessImport || $event->willRetry()) {
            return;
        }

        try {
            // The failed try may have closed the entity manager (a failed flush does that),
            // so Doctrine is asked for a fresh one.
            $entityManager = $this->doctrine->resetManager();

            $import = $entityManager->find(Import::class, $message->importId);
            if ($import === null || $import->isFinished()) {
                return;
            }

            $import->markFailed();
            $entityManager->flush();
        } catch (\Throwable $error) {
            // For example, the database is still down. The error must not leave this method:
            // the worker would then never remove the message, and it would come back.
            $this->logger->error('Import {id} could not be marked as failed: {reason}', [
                'id' => $message->importId,
                'reason' => $error->getMessage(),
            ]);

            return;
        }

        $this->logger->error('Import {id} failed: the queue gave up after {tries} tries. Last error: {reason}', [
            'id' => $message->importId,
            // The message carries the number of tries that came after the first one.
            'tries' => RedeliveryStamp::getRetryCountFromEnvelope($event->getEnvelope()) + 1,
            'reason' => $event->getThrowable()->getMessage(),
        ]);
    }
}
