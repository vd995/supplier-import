<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\DroppedProduct;
use App\Entity\Import;
use App\Entity\Product;

/**
 * Turns entities into the arrays that the API sends as JSON. The shape of the JSON is
 * decided here, in one place, so it does not change by accident when an entity changes.
 */
final class Presenter
{
    /**
     * @return array<string, int|string|null>
     */
    public function import(Import $import): array
    {
        return [
            'id' => $import->getId()->toRfc4122(),
            'status' => $import->getStatus()->value,
            'totalProducts' => $import->getTotalProducts(),
            'importedCount' => $import->getImportedCount(),
            'droppedCount' => $import->getDroppedCount(),
            // The international format, for example 2026-12-07T17:00:54+00:00.
            'createdAt' => $import->getCreatedAt()->format(\DATE_ATOM),
            // Empty until the import has completed.
            'completedAt' => $import->getCompletedAt()?->format(\DATE_ATOM),
        ];
    }

    /**
     * @return array<string, int|string>
     */
    public function product(Product $product): array
    {
        return [
            'id' => $product->getId()->toRfc4122(),
            'sku' => $product->getSku(),
            'name' => $product->getName(),
            'brand' => $product->getBrand(),
            // In cents, as it is stored: 8999 is 89.99.
            'price' => $product->getPrice(),
            'stock' => $product->getStock(),
            'category' => $product->getCategory(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function droppedProduct(DroppedProduct $droppedProduct): array
    {
        return [
            'id' => $droppedProduct->getId()->toRfc4122(),
            // Empty when the row had no SKU.
            'sku' => $droppedProduct->getSku(),
            // Every reason the row was dropped for, separated by "; ".
            'reason' => $droppedProduct->getReason(),
            // The row as it stood in the file. The order of its values is not kept.
            'originalData' => $droppedProduct->getOriginalData(),
        ];
    }
}
