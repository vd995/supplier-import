<?php

declare(strict_types=1);

namespace App\Pipeline;

/**
 * What the pipeline decided about one row. There are exactly two outcomes:
 * accepted, with the cleaned product, or dropped, with the reasons.
 *
 * The constructor is private, so an object can only be made through accepted()
 * or dropped(). A result with a product and reasons at once cannot exist.
 */
final readonly class PipelineResult
{
    /**
     * @param list<string> $reasons
     */
    private function __construct(
        public ?ProductData $product,
        public array $reasons,
    ) {
    }

    public static function accepted(ProductData $product): self
    {
        return new self($product, []);
    }

    /**
     * @param list<string> $reasons
     */
    public static function dropped(array $reasons): self
    {
        return new self(null, $reasons);
    }

    public function isAccepted(): bool
    {
        return $this->product !== null;
    }
}
