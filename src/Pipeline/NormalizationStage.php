<?php

declare(strict_types=1);

namespace App\Pipeline;

/**
 * Stage 2 of the pipeline. Turns a raw CSV row, which is all text, into clean values
 * with the right types.
 */
final class NormalizationStage
{
    /**
     * @param array<string, string> $row a row that has passed the validation stage.
     *                                   This stage relies on that and checks nothing again.
     */
    public function normalize(array $row): ProductData
    {
        return new ProductData(
            sku: $this->value($row, 'sku'),
            name: $this->value($row, 'name'),
            // mb_strtoupper also handles letters such as "ë". strtoupper only knows a to z.
            brand: mb_strtoupper($this->value($row, 'brand')),
            price: $this->toCents($this->value($row, 'price')),
            // An empty stock becomes 0: (int) '' is 0.
            stock: (int) $this->value($row, 'stock'),
            category: $this->value($row, 'supplier_category'),
        );
    }

    /**
     * Every text value is trimmed here.
     *
     * @param array<string, string> $row
     */
    private function value(array $row, string $field): string
    {
        return trim($row[$field] ?? '');
    }

    // 19.99 * 100 is 1998.9999999999998 in PHP, and (int) would cut that down to 1998.
    // round() makes it 1999 first. About 1 price in 20 would lose a cent without it.
    private function toCents(string $price): int
    {
        return (int) round((float) $price * 100);
    }
}
