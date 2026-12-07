<?php

declare(strict_types=1);

namespace App\Message;

/**
 * A message: "process the import with this ID". It only carries data and does no work.
 * The work is in ProcessImportHandler.
 *
 * The ID travels as plain text, so the message stays small and any queue can carry it.
 */
final readonly class ProcessImport
{
    public function __construct(
        public string $importId,
    ) {
    }
}
