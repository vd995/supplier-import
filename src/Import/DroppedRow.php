<?php

declare(strict_types=1);

namespace App\Import;

/**
 * One row of a feed that will not become a product, with the reasons why.
 * It is plain data. The handler turns it into a DroppedProduct entity.
 */
final readonly class DroppedRow
{
    /**
     * @param array<string, string> $row     the row as it was read from the file
     * @param list<string>          $reasons
     */
    public function __construct(
        public array $row,
        public array $reasons,
    ) {
    }
}
