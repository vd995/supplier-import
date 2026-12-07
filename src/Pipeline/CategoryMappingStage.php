<?php

declare(strict_types=1);

namespace App\Pipeline;

/**
 * Stage 3 of the pipeline. Replaces the supplier's category with our own.
 */
final class CategoryMappingStage
{
    // The lookup table from the task: the supplier's category => our category.
    private const CATEGORIES = [
        'peripherals/mice' => 'Input Devices',
        'peripherals/keyboards' => 'Input Devices',
        'monitors/27inch' => 'Displays',
        'storage/ssd' => 'Storage',
        'printers/laser' => 'Printers',
        'networking/switches' => 'Networking',
    ];

    // For every supplier category that is not in the table.
    private const UNKNOWN = 'Uncategorized';

    public function map(ProductData $product): ProductData
    {
        return $product->withCategory(self::CATEGORIES[$product->category] ?? self::UNKNOWN);
    }
}
