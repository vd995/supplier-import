<?php

declare(strict_types=1);

namespace App\Import;

/**
 * The file as a whole cannot be used: it is missing, empty, or not text we can store.
 * A single bad row is not this case. Bad rows are dropped by the pipeline.
 */
final class UnreadableFeedException extends \RuntimeException
{
}
