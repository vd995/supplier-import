<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Import\CsvReader;
use App\Import\DroppedRow;
use App\Import\UnreadableFeedException;
use PHPUnit\Framework\TestCase;

final class CsvReaderTest extends TestCase
{
    private CsvReader $reader;

    /** @var list<string> files a test has written, removed again in tearDown() */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        $this->reader = new CsvReader();
    }

    // Runs after every test.
    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            unlink($path);
        }
    }

    public function testTheSampleFeedOfTheTaskHasSixRows(): void
    {
        $rows = $this->rowsOf(dirname(__DIR__, 3).'/data/sample_feed.csv');

        $this->assertCount(6, $rows);
        $this->assertSame([
            'sku' => 'SKU001',
            'name' => 'Logitech MX Master 3S',
            'brand' => 'logitech',
            'price' => '89.99',
            'stock' => '150',
            'supplier_category' => 'peripherals/mice',
            'description' => 'Wireless ergonomic mouse',
        ], $rows[0]);
    }

    // Trimming is the job of stage 2. The reader hands out what the file says.
    public function testValuesAreReturnedExactlyAsWritten(): void
    {
        $rows = $this->rowsOf(dirname(__DIR__, 3).'/data/sample_feed.csv');

        $this->assertSame('  HP LaserJet Pro  ', $rows[3]['name']);
        $this->assertSame('', $rows[1]['name']);
    }

    public function testColumnNamesAreTrimmedAndPutInLowerCase(): void
    {
        $rows = $this->rowsOf($this->fileWith("SKU, Name ,BRAND\nSKU001,Mouse,logitech\n"));

        $this->assertSame(['sku' => 'SKU001', 'name' => 'Mouse', 'brand' => 'logitech'], $rows[0]);
    }

    public function testBlankLinesAreSkipped(): void
    {
        $rows = $this->rowsOf($this->fileWith("\nsku,name\n\nSKU001,Mouse\n,\n   \nSKU002,Keyboard\n\n"));

        $this->assertSame([
            ['sku' => 'SKU001', 'name' => 'Mouse'],
            ['sku' => 'SKU002', 'name' => 'Keyboard'],
        ], $rows);
    }

    // A price written as 19,99 without quotes makes two cells out of one. Read as values,
    // 19 would be the price and 99 the stock: a product with wrong numbers and no warning.
    public function testARowWithMoreCellsThanColumnsIsDropped(): void
    {
        $rows = $this->rowsOf($this->fileWith("sku,name,price,stock\nSKU001,Mouse,19,99,5\nSKU002,Keyboard,49.00,7\n"));

        $this->assertInstanceOf(DroppedRow::class, $rows[0]);
        $this->assertSame(['Wrong number of columns'], $rows[0]->reasons);
        // Every cell is kept for a human to look at. The one beyond the last column gets a name.
        $this->assertSame(['sku' => 'SKU001', 'name' => 'Mouse', 'price' => '19', 'stock' => '99', 'column 5' => '5'], $rows[0]->row);

        // The line after it is read as usual.
        $this->assertSame(['sku' => 'SKU002', 'name' => 'Keyboard', 'price' => '49.00', 'stock' => '7'], $rows[1]);
    }

    // Which cell is missing cannot be known, so nothing is filled in: an empty stock
    // would be stored as 0, and the product would look out of stock.
    public function testARowWithFewerCellsThanColumnsIsDropped(): void
    {
        $rows = $this->rowsOf($this->fileWith("sku,name,price,stock\nSKU001,Mouse,19.99\n"));

        $this->assertInstanceOf(DroppedRow::class, $rows[0]);
        $this->assertSame(['Wrong number of columns'], $rows[0]->reasons);
        $this->assertSame(['sku' => 'SKU001', 'name' => 'Mouse', 'price' => '19.99'], $rows[0]->row);
    }

    // Some programs end a line with an extra comma. Nothing is lost by leaving it out.
    public function testEmptyCellsAfterTheLastColumnAreIgnored(): void
    {
        $rows = $this->rowsOf($this->fileWith("sku,name\nSKU001,Mouse,\nSKU002,Keyboard,, \n"));

        $this->assertSame([
            ['sku' => 'SKU001', 'name' => 'Mouse'],
            ['sku' => 'SKU002', 'name' => 'Keyboard'],
        ], $rows);
    }

    // An empty cell is still a cell: this row has all of its four.
    public function testARowWithEmptyCellsInItFitsTheColumns(): void
    {
        $rows = $this->rowsOf($this->fileWith("sku,name,price,stock\nSKU001,,,\n"));

        $this->assertSame(['sku' => 'SKU001', 'name' => '', 'price' => '', 'stock' => ''], $rows[0]);
    }

    public function testAValueInQuotesMayContainAComma(): void
    {
        $rows = $this->rowsOf($this->fileWith("sku,name\nSKU001,\"Mouse, wireless\"\n"));

        $this->assertSame('Mouse, wireless', $rows[0]['name']);
    }

    // Files saved on Windows end their lines differently.
    public function testWindowsLineEndingsAreRead(): void
    {
        $rows = $this->rowsOf($this->fileWith("sku,name\r\nSKU001,Mouse\r\nSKU002,Keyboard\r\n"));

        $this->assertSame([
            ['sku' => 'SKU001', 'name' => 'Mouse'],
            ['sku' => 'SKU002', 'name' => 'Keyboard'],
        ], $rows);
    }

    // Excel puts three invisible bytes at the start of a file. Left in, the first column
    // would not be called "sku" and every row would count as having no SKU.
    public function testTheInvisibleBytesExcelAddsAreRemoved(): void
    {
        $rows = $this->rowsOf($this->fileWith("\xEF\xBB\xBFsku,name\nSKU001,Mouse\n"));

        $this->assertSame(['sku' => 'SKU001', 'name' => 'Mouse'], $rows[0]);
    }

    // Some programs write those bytes and also put every column name in quotes. The bytes
    // then stand in front of the opening quote, and must be gone before the line is split.
    public function testTheInvisibleBytesAreAlsoRemovedInFrontOfAQuotedColumnName(): void
    {
        $rows = $this->rowsOf($this->fileWith("\xEF\xBB\xBF\"sku\",\"name\"\n\"SKU001\",\"Mouse\"\n"));

        $this->assertSame(['sku' => 'SKU001', 'name' => 'Mouse'], $rows[0]);
    }

    public function testAFileWithNothingButTheInvisibleBytesIsEmpty(): void
    {
        $this->expectException(UnreadableFeedException::class);

        $this->rowsOf($this->fileWith("\xEF\xBB\xBF"));
    }

    public function testAMissingFileCannotBeRead(): void
    {
        $this->expectException(UnreadableFeedException::class);

        $this->rowsOf('/no/such/file.csv');
    }

    public function testAnEmptyFileCannotBeRead(): void
    {
        $this->expectException(UnreadableFeedException::class);

        $this->rowsOf($this->fileWith("\n\n"));
    }

    // "\xE9" is the letter é in an older encoding. MySQL and JSON can only store UTF-8.
    public function testAFileThatIsNotUtf8CannotBeRead(): void
    {
        $this->expectException(UnreadableFeedException::class);

        $this->rowsOf($this->fileWith("sku,name\nSKU001,Caf\xE9\n"));
    }

    /**
     * read() hands out rows one by one. This collects them all into a list.
     *
     * @return list<array<string, string>|DroppedRow>
     */
    private function rowsOf(string $path): array
    {
        return iterator_to_array($this->reader->read($path), false);
    }

    // Writes a throwaway file with the given content and returns its path.
    private function fileWith(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'feed');
        file_put_contents($path, $content);
        $this->temporaryFiles[] = $path;

        return $path;
    }
}
