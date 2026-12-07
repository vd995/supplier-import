<?php

declare(strict_types=1);

namespace App\Pipeline;

/**
 * Sends one CSV row through the four stages, in the order the task gives.
 * This is the only place that knows the order.
 */
final class ProductPipeline
{
    public function __construct(
        private readonly ValidationStage $validation,
        private readonly NormalizationStage $normalization,
        private readonly CategoryMappingStage $categoryMapping,
        private readonly DropRulesStage $dropRules,
    ) {
    }

    /**
     * @param array<string, string> $row one CSV row as it was read: column name => value
     */
    public function process(array $row): PipelineResult
    {
        // Stage 1. A row that fails here never reaches the other stages.
        $reasons = $this->validation->validate($row);
        if ($reasons !== []) {
            return PipelineResult::dropped($reasons);
        }

        // Stages 2 and 3 only change the row. They cannot reject it.
        $product = $this->normalization->normalize($row);
        $product = $this->categoryMapping->map($product);

        // Stage 4.
        $reasons = $this->dropRules->check($product);
        if ($reasons !== []) {
            return PipelineResult::dropped($reasons);
        }

        return PipelineResult::accepted($product);
    }
}
