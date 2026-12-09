<?php

declare(strict_types=1);

namespace App\Import;

use App\Pipeline\CategoryMappingStage;
use App\Pipeline\ProductData;
use App\Pipeline\ProductPipeline;

/**
 * Works through all rows of one feed. The pipeline judges one row at a time. This class
 * adds what needs a memory across rows, such as "this SKU was in the file before".
 *
 * It knows nothing about the database, so it can be tested without one.
 */
final class FeedProcessor
{
    public const DUPLICATE_SKU = 'Duplicate SKU in this feed';

    public function __construct(
        private readonly ProductPipeline $pipeline,
    ) {
    }

    /**
     * Hands out one result per row, in the order of the file: a ProductData for a row to
     * import, a DroppedRow for a row to drop. Like the reader, it works one row at a time,
     * so a large feed is never in memory as a whole.
     *
     * @param iterable<array<string, string>|DroppedRow> $rows    the rows of one feed, as the reader hands them out
     * @param FeedSummary                                $summary filled along the way with notes for a human
     *
     * @return iterable<ProductData|DroppedRow>
     */
    public function process(iterable $rows, FeedSummary $summary): iterable
    {
        // The only thing kept for the whole file: the SKUs that were imported so far.
        $seenSkus = [];

        foreach ($rows as $row) {
            // A line that did not have one cell per column never became values. The reader
            // hands it out as a dropped row, and it is passed on as it is.
            if ($row instanceof DroppedRow) {
                yield $row;
                continue;
            }

            $result = $this->pipeline->process($row);

            if (!$result->isAccepted()) {
                yield new DroppedRow($row, $result->reasons);
                continue;
            }

            // The SKU after cleaning, so " SKU001 " and "SKU001" count as the same.
            $sku = $result->product->sku;

            // A SKU is unique per import: the first row with it is imported, later ones are dropped.
            if (isset($seenSkus[$sku])) {
                yield new DroppedRow($row, [self::DUPLICATE_SKU]);
                continue;
            }

            $seenSkus[$sku] = true;
            $this->takeNotes($row, $result->product, $summary);

            yield $result->product;
        }
    }

    /**
     * Notes for a human about a product that is imported but looks odd. The product only
     * holds our category, so the supplier's own one is taken from the original row.
     *
     * @param array<string, string> $row
     */
    private function takeNotes(array $row, ProductData $product, FeedSummary $summary): void
    {
        if ($product->category === CategoryMappingStage::UNKNOWN) {
            $summary->addUnknownCategory(trim($row['supplier_category'] ?? ''));
        }

        if ($product->brand === '') {
            $summary->addProductWithoutBrand();
        }
    }
}
