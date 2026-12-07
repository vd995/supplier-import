<?php

declare(strict_types=1);

namespace App\Pipeline;

/**
 * Stage 1 of the pipeline. Decides whether a raw CSV row can become a product at all.
 * It only looks at the row and never changes it: cleaning up is the job of stage 2.
 */
final class ValidationStage
{
    private const REQUIRED_FIELDS = ['sku', 'name', 'price'];

    // These three end up in text columns that hold 255 characters.
    private const TEXT_FIELDS = ['sku', 'name', 'brand'];
    private const MAX_TEXT_LENGTH = 255;

    // The largest whole number an INT column holds. Prices are stored in cents.
    private const MAX_INT = 2_147_483_647;

    /**
     * @param array<string, string> $row one CSV row as it was read: column name => value
     *
     * @return list<string> the reasons why the row cannot be used. An empty list means the row is fine.
     */
    public function validate(array $row): array
    {
        $reasons = [];

        foreach (self::REQUIRED_FIELDS as $field) {
            // Never empty() here: empty('0') is true, and a price of 0 is a value.
            if ($this->value($row, $field) === '') {
                $reasons[] = 'Missing required field: '.$field;
            }
        }

        foreach (self::TEXT_FIELDS as $field) {
            if (mb_strlen($this->value($row, $field)) > self::MAX_TEXT_LENGTH) {
                $reasons[] = sprintf('Field longer than %d characters: %s', self::MAX_TEXT_LENGTH, $field);
            }
        }

        $price = $this->value($row, 'price');
        if ($price !== '' && !$this->isValidPrice($price)) {
            $reasons[] = 'Invalid price';
        }

        // Stock is not a required field. An empty stock becomes 0 in stage 2.
        $stock = $this->value($row, 'stock');
        if ($stock !== '' && !$this->isValidStock($stock)) {
            $reasons[] = 'Invalid stock';
        }

        return $reasons;
    }

    /**
     * A column that is not in the file and a cell of only spaces both count as "no value".
     *
     * @param array<string, string> $row
     */
    private function value(array $row, string $field): string
    {
        return trim($row[$field] ?? '');
    }

    // Digits, optionally followed by a dot and more digits: "89.99", "249", "0".
    private function isValidPrice(string $price): bool
    {
        return preg_match('/^\d+(\.\d+)?$/', $price) === 1
            && round((float) $price * 100) <= self::MAX_INT;
    }

    // Digits only: "150", "0".
    private function isValidStock(string $stock): bool
    {
        return preg_match('/^\d+$/', $stock) === 1
            && (float) $stock <= self::MAX_INT;
    }
}
