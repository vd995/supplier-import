<?php

declare(strict_types=1);

namespace App\Import;

/**
 * Reads a CSV file one row at a time. The first line holds the column names.
 */
final class CsvReader
{
    // Some programs, Excel among them, put these three invisible bytes at the start of a file.
    private const BYTE_ORDER_MARK = "\xEF\xBB\xBF";

    /**
     * Hands out the rows one by one, so a large file is never in memory as a whole.
     * Nothing happens when this method is called: the file is opened when the
     * foreach over the result starts.
     *
     * @return iterable<array<string, string>> each row as column name => value, exactly as written in the file
     *
     * @throws UnreadableFeedException when the file is missing, empty or not UTF-8 text
     */
    public function read(string $path): iterable
    {
        $file = is_file($path) && is_readable($path) ? fopen($path, 'r') : false;
        if ($file === false) {
            throw new UnreadableFeedException(sprintf('The file "%s" cannot be read.', $path));
        }

        try {
            // The three invisible bytes are skipped here, before the first line is split into
            // cells. A file without them is read from its very start again.
            if (fread($file, 3) !== self::BYTE_ORDER_MARK) {
                rewind($file);
            }

            $columns = null;

            while (($cells = fgetcsv($file, null, ',', '"', '')) !== false) {
                if ($this->isBlank($cells)) {
                    continue;
                }

                if (!mb_check_encoding($cells, 'UTF-8')) {
                    throw new UnreadableFeedException(sprintf('The file "%s" is not UTF-8 text.', $path));
                }

                // The first line that is not blank holds the column names.
                if ($columns === null) {
                    $columns = $this->columnNames($cells);
                    continue;
                }

                yield $this->combine($columns, $cells);
            }

            if ($columns === null) {
                throw new UnreadableFeedException(sprintf('The file "%s" is empty.', $path));
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * A line with nothing on it, or with nothing but commas.
     *
     * @param array<int, string|null> $cells
     */
    private function isBlank(array $cells): bool
    {
        return trim(implode('', $cells)) === '';
    }

    /**
     * "SKU" and " sku " both become "sku", so a feed with slightly different column names still works.
     *
     * @param array<int, string|null> $cells
     *
     * @return list<string>
     */
    private function columnNames(array $cells): array
    {
        return array_map(static fn (?string $name): string => strtolower(trim((string) $name)), array_values($cells));
    }

    /**
     * A row with fewer cells than there are columns gets empty values. Extra cells are left out.
     *
     * @param list<string>            $columns
     * @param array<int, string|null> $cells
     *
     * @return array<string, string>
     */
    private function combine(array $columns, array $cells): array
    {
        $row = [];
        foreach ($columns as $position => $column) {
            $row[$column] = (string) ($cells[$position] ?? '');
        }

        return $row;
    }
}
