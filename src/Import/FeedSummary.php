<?php

declare(strict_types=1);

namespace App\Import;

/**
 * Notes about one feed for a human to read: things that were imported but look odd.
 * The processor writes into it while it works, and the handler puts the result into the log.
 */
final class FeedSummary
{
    // A feed could contain thousands of different unknown categories. The log line stays short.
    private const MAX_CATEGORIES_SHOWN = 10;

    /** @var array<string, int> the supplier's category => how many imported products had it */
    private array $unknownCategories = [];

    private int $productsWithoutBrand = 0;

    public function addUnknownCategory(string $supplierCategory): void
    {
        $this->unknownCategories[$supplierCategory] = ($this->unknownCategories[$supplierCategory] ?? 0) + 1;
    }

    public function addProductWithoutBrand(): void
    {
        ++$this->productsWithoutBrand;
    }

    /**
     * @return list<string> one sentence per kind of hint. Empty when there is nothing to mention.
     */
    public function hints(): array
    {
        $hints = [];

        if ($this->unknownCategories !== []) {
            $hints[] = 'Unknown supplier categories: '.$this->describeCategories();
        }

        if ($this->productsWithoutBrand > 0) {
            $hints[] = 'Products without a brand: '.$this->productsWithoutBrand;
        }

        return $hints;
    }

    // For example: "cables/hdmi (2), (empty) (1)". The most frequent one comes first.
    private function describeCategories(): string
    {
        $categories = $this->unknownCategories;
        arsort($categories);

        $parts = [];
        foreach (array_slice($categories, 0, self::MAX_CATEGORIES_SHOWN, true) as $category => $count) {
            $parts[] = sprintf('%s (%d)', $category === '' ? '(empty)' : $category, $count);
        }

        $notShown = count($categories) - count($parts);
        if ($notShown > 0) {
            $parts[] = sprintf('and %d more', $notShown);
        }

        return implode(', ', $parts);
    }
}
