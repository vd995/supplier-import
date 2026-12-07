<?php

declare(strict_types=1);

namespace App\Pipeline;

/**
 * One cleaned row of a feed: the values of a product before it is saved.
 * It is not an entity and knows nothing about the database.
 *
 * "readonly" means that the values cannot be changed once the object exists.
 */
final readonly class ProductData
{
    public function __construct(
        public string $sku,
        public string $name,
        public string $brand,
        // In cents: 8999 means 89.99.
        public int $price,
        public int $stock,
        // The supplier's own category until stage 3 has replaced it with ours.
        public string $category,
    ) {
    }

    // The values cannot be changed, so this returns a copy that has another category.
    public function withCategory(string $category): self
    {
        return new self($this->sku, $this->name, $this->brand, $this->price, $this->stock, $category);
    }
}
