<?php

declare(strict_types=1);

namespace App\Pipeline;

/**
 * Stage 4 of the pipeline. Applies the task's two drop rules to a cleaned product.
 */
final class DropRulesStage
{
    /**
     * @return list<string> the names of the rules that match. An empty list means: keep the product.
     */
    public function check(ProductData $product): array
    {
        $reasons = [];

        // Both conditions must hold. Stage 2 has already put the brand in upper case.
        if ($product->brand === 'ACME' && $product->stock === 0) {
            $reasons[] = 'Out of stock ACME';
        }

        if ($product->price === 0) {
            $reasons[] = 'Zero price';
        }

        return $reasons;
    }
}
