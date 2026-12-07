<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\Import;
use App\Message\ProcessImport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Starts an import of a CSV file. The command uses it now, and the API endpoint will
 * use it later, so both start an import in exactly the same way.
 */
final class ImportStarter
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FeedStorage $storage,
        private readonly MessageBusInterface $bus,
    ) {
    }

    public function start(string $filePath): Import
    {
        // The ID exists from this line on, before anything is saved.
        $import = new Import();

        // The file first, then the row. If the copy fails, no row without a file is left behind.
        $this->storage->store($filePath, $import->getId());

        $this->entityManager->persist($import);
        $this->entityManager->flush();

        // The message last. Whoever handles it finds both the row and the file.
        $this->bus->dispatch(new ProcessImport($import->getId()->toRfc4122()));

        return $import;
    }
}
