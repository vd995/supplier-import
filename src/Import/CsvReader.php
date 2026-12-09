<?php

declare(strict_types=1);

namespace App\Import;

/**
 * Reads a CSV file one row at a time. The first line holds the column names.
 */
final class CsvReader
{
    public const WRONG_NUMBER_OF_COLUMNS = 'Wrong number of columns';

    // Some programs, Excel among them, put these three invisible bytes at the start of a file.
    private const BYTE_ORDER_MARK = "\xEF\xBB\xBF";

    /**
     * Hands out the rows one by one, so a large file is never in memory as a whole.
     * Nothing happens when this method is called: the file is opened when the
     * foreach over the result starts.
     *
     * @return iterable<array<string, string>|DroppedRow> each row as column name => value, exactly as written in
     *                                                    the file. A line that does not have one cell per column
     *                                                    comes as a DroppedRow instead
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

                // The cells of this line do not line up with the column names. A price
                // written as 19,99 without quotes does that: it makes two cells out of one,
                // and every value after it would slide into the column of its neighbour.
                // No value of such a line can be trusted, so it is never handed out as values.
                if (!$this->fitsTheColumns($columns, $cells)) {
                    yield new DroppedRow($this->labelled($columns, $cells), [self::WRONG_NUMBER_OF_COLUMNS]);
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
     * A line fits when it has one cell for every column. Empty cells after the last column
     * do not count: some programs end a line with an extra comma, and nothing is lost by
     * leaving those out.
     *
     * @param list<string>            $columns
     * @param array<int, string|null> $cells
     */
    private function fitsTheColumns(array $columns, array $cells): bool
    {
        $afterTheLastColumn = array_slice($cells, count($columns));

        return count($cells) >= count($columns) && $this->isBlank($afterTheLastColumn);
    }

    /**
     * For a line that fits the columns.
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
            $row[$column] = (string) $cells[$position];
        }

        return $row;
    }

    /**
     * The cells of a line that does not fit, for a human to look at. Each one stands under
     * the column name of its position, and one beyond the last column is called "column 8".
     *
     * @param list<string>            $columns
     * @param array<int, string|null> $cells
     *
     * @return array<string, string>
     */
    private function labelled(array $columns, array $cells): array
    {
        $row = [];
        foreach (array_values($cells) as $position => $cell) {
            $row[$columns[$position] ?? 'column '.($position + 1)] = (string) $cell;
        }

        return $row;
    }
}
