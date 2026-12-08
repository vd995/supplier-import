<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\DroppedProduct;
use App\Entity\Import;
use App\Entity\Product;
use App\Import\CsvReader;
use App\Import\DroppedRow;
use App\Import\FeedProcessor;
use App\Import\FeedStorage;
use App\Import\FeedSummary;
use App\Import\UnreadableFeedException;
use App\Message\ProcessImport;
use App\Pipeline\ProductData;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Uid\Uuid;

/**
 * Does the work for a ProcessImport message. It only connects the pieces and talks to
 * the database: the reader reads the file, the processor decides about the rows, and
 * this class saves what was decided.
 */
#[AsMessageHandler]
final class ProcessImportHandler
{
    // How many rows are sent to the database at a time.
    private const BATCH_SIZE = 500;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FeedStorage $storage,
        private readonly CsvReader $reader,
        private readonly FeedProcessor $processor,
        private readonly LoggerInterface $logger,
    ) {
    }

    // Symfony calls this method when a ProcessImport message is to be handled.
    public function __invoke(ProcessImport $message): void
    {
        $import = $this->entityManager->find(Import::class, $message->importId);
        if ($import === null) {
            // An import that does not exist now will not exist later either: trying again is pointless.
            throw new UnrecoverableMessageHandlingException(sprintf('Import %s does not exist.', $message->importId));
        }

        if ($import->isFinished()) {
            // A queue may deliver the same message twice. This import is already completed
            // or failed, so there is nothing left to do, and the message is ignored.
            $this->logger->info('Import {id} is already {status}: nothing to do.', [
                'id' => $message->importId,
                'status' => $import->getStatus()->value,
            ]);

            return;
        }

        if (!$import->hasAttemptsLeft()) {
            // The work on this import was started as often as allowed and never came to an
            // end. A try that fails with an error is counted by the queue itself, so what
            // is left are tries in which the worker died. One more start would most likely
            // kill it again, so the import is given up and the message is done with.
            $import->markFailed();
            $this->entityManager->flush();

            $this->logger->error('Import {id} failed: given up after {attempts} tries.', [
                'id' => $message->importId,
                'attempts' => $import->getAttempts(),
            ]);

            return;
        }

        // Saved at once, so that the status is visible while the work runs, and so that
        // this try is counted even if the worker dies in the middle of it.
        $import->markProcessing();
        $this->entityManager->flush();

        $importId = $import->getId();
        $connection = $this->entityManager->getConnection();

        $imported = 0;
        $dropped = 0;
        $summary = new FeedSummary();

        // From here to commit() is one database transaction. The rows go to the database in
        // batches, but they only count once commit() has run. If anything fails before
        // that, rollBack() undoes every batch: an import is saved completely or not at all.
        $connection->beginTransaction();

        try {
            $rows = $this->reader->read($this->storage->pathFor($importId));

            foreach ($this->processor->process($rows, $summary) as $result) {
                if ($result instanceof ProductData) {
                    $this->entityManager->persist($this->toProduct($import, $result));
                    ++$imported;
                } else {
                    $this->entityManager->persist($this->toDroppedProduct($import, $result));
                    ++$dropped;
                }

                if (($imported + $dropped) % self::BATCH_SIZE === 0) {
                    $import = $this->sendBatch($importId);
                }
            }

            // The rows since the last full batch.
            $import = $this->sendBatch($importId);

            $import->markCompleted($imported, $dropped);
            $this->entityManager->flush();

            $connection->commit();
        } catch (UnreadableFeedException $exception) {
            // The file itself is the problem: missing, empty or not UTF-8 text. Trying again
            // would fail in the same way, so the import is marked as failed and that is the end.
            $connection->rollBack();
            $this->markFailed($importId, $exception);

            return;
        } catch (\Throwable $exception) {
            // Anything else, such as a lost database connection. Nothing of the import stays
            // saved, and the error is passed on so that the import can be tried again.
            //
            // When the connection itself was lost, MySQL has undone the transaction already
            // and there is none left to roll back. Asking for it anyway would raise a second
            // error ("There is no active transaction") that hides the real one.
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $exception;
        }

        // For a human reading the log: one line per import, and a second one only when
        // something was imported that looks odd.
        $this->logger->info('Import {id} completed: {imported} imported, {dropped} dropped.', [
            'id' => (string) $importId,
            'imported' => $imported,
            'dropped' => $dropped,
        ]);

        if ($summary->hints() !== []) {
            $this->logger->warning('Import {id} has hints. {hints}.', [
                'id' => (string) $importId,
                'hints' => implode('. ', $summary->hints()),
            ]);
        }
    }

    private function markFailed(Uuid $importId, UnreadableFeedException $exception): void
    {
        // Doctrine may still hold rows that were collected but not sent. They must not be
        // saved now, so it forgets everything, and the import is loaded again.
        $this->entityManager->clear();

        $import = $this->entityManager->find(Import::class, $importId);
        $import->markFailed();
        $this->entityManager->flush();

        // The table has no column for the reason, so the log is where it goes.
        $this->logger->error('Import {id} failed: {reason}', [
            'id' => (string) $importId,
            'reason' => $exception->getMessage(),
        ]);
    }

    /**
     * Sends the rows collected so far to the database and lets Doctrine forget them, so
     * that memory stays small however large the file is.
     *
     * clear() makes Doctrine forget every object, the import included. That is why the
     * import is loaded again and handed back.
     */
    private function sendBatch(Uuid $importId): Import
    {
        $this->entityManager->flush();
        $this->entityManager->clear();

        return $this->entityManager->find(Import::class, $importId);
    }

    private function toProduct(Import $import, ProductData $data): Product
    {
        return new Product(
            $import,
            $data->sku,
            $data->name,
            $data->brand,
            $data->price,
            $data->stock,
            $data->category,
        );
    }

    private function toDroppedProduct(Import $import, DroppedRow $droppedRow): DroppedProduct
    {
        $sku = trim($droppedRow->row['sku'] ?? '');

        return new DroppedProduct(
            $import,
            // The column holds 255 characters. The full value stays in the original row.
            $sku === '' ? null : mb_substr($sku, 0, 255),
            implode('; ', $droppedRow->reasons),
            $droppedRow->row,
        );
    }
}
