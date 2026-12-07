<?php

declare(strict_types=1);

namespace App\Import;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Uid\Uuid;

/**
 * Knows where the CSV files of imports are kept. Each file is stored under the ID
 * of its import, so whoever knows the ID can find the file.
 */
final class FeedStorage
{
    public function __construct(
        private readonly Filesystem $filesystem,
        // A text cannot be found by its type, so this attribute says which value to pass in.
        #[Autowire('%kernel.project_dir%/var/uploads')]
        private readonly string $directory,
    ) {
    }

    // Copies the given file into the uploads folder. The folder is created if it is missing.
    public function store(string $sourcePath, Uuid $importId): void
    {
        $this->filesystem->copy($sourcePath, $this->pathFor($importId), true);
    }

    public function pathFor(Uuid $importId): string
    {
        return sprintf('%s/%s.csv', $this->directory, $importId->toRfc4122());
    }
}
