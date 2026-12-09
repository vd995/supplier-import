<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Import\DroppedRow;
use App\Import\FeedProcessor;
use App\Import\FeedSummary;
use App\Pipeline\CategoryMappingStage;
use App\Pipeline\DropRulesStage;
use App\Pipeline\NormalizationStage;
use App\Pipeline\ProductData;
use App\Pipeline\ProductPipeline;
use App\Pipeline\ValidationStage;
use PHPUnit\Framework\TestCase;

final class FeedProcessorTest extends TestCase
{
    private FeedProcessor $processor;

    // A fresh one for every test. The processor writes its notes into it.
    private FeedSummary $summary;

    protected function setUp(): void
    {
        // The real pipeline, not a stand-in: it is fast and needs no database.
        $this->processor = new FeedProcessor(new ProductPipeline(
            new ValidationStage(),
            new NormalizationStage(),
            new CategoryMappingStage(),
            new DropRulesStage(),
        ));
        $this->summary = new FeedSummary();
    }

    public function testAnImportedProductWithAnUnknownCategoryIsNoted(): void
    {
        $this->resultsOf([
            $this->row(['sku' => 'SKU001', 'supplier_category' => 'cables/hdmi']),
            $this->row(['sku' => 'SKU002', 'supplier_category' => ' cables/hdmi ']),
            $this->row(['sku' => 'SKU003', 'supplier_category' => 'storage/ssd']),
        ]);

        $this->assertSame(['Unknown supplier categories: cables/hdmi (2)'], $this->summary->hints());
    }

    public function testAnImportedProductWithoutABrandIsNoted(): void
    {
        $this->resultsOf([
            $this->row(['sku' => 'SKU001', 'brand' => '']),
            $this->row(['sku' => 'SKU002', 'brand' => '   ']),
            $this->row(['sku' => 'SKU003', 'brand' => 'logitech']),
        ]);

        $this->assertSame(['Products without a brand: 2'], $this->summary->hints());
    }

    // The hints are about what was imported. A row that is dropped anyway is not mentioned.
    public function testADroppedRowLeavesNoNote(): void
    {
        $this->resultsOf([
            $this->row(['sku' => 'SKU001', 'name' => '', 'brand' => '', 'supplier_category' => 'cables/hdmi']),
            $this->row(['sku' => 'SKU002']),
            $this->row(['sku' => 'SKU002', 'brand' => '', 'supplier_category' => 'cables/hdmi']),
        ]);

        $this->assertSame([], $this->summary->hints());
    }

    public function testEveryRowGivesOneResultInTheOrderOfTheFile(): void
    {
        $results = $this->resultsOf([
            $this->row(['sku' => 'SKU001']),
            $this->row(['sku' => 'SKU002', 'name' => '']),
            $this->row(['sku' => 'SKU003']),
        ]);

        $this->assertCount(3, $results);
        $this->assertInstanceOf(ProductData::class, $results[0]);
        $this->assertInstanceOf(DroppedRow::class, $results[1]);
        $this->assertInstanceOf(ProductData::class, $results[2]);
        $this->assertSame('SKU001', $results[0]->sku);
        $this->assertSame(['Missing required field: name'], $results[1]->reasons);
        $this->assertSame('SKU003', $results[2]->sku);
    }

    // The row is kept as it was read, so that it can be saved as the original data.
    public function testADroppedRowKeepsItsOriginalRow(): void
    {
        $row = $this->row(['sku' => 'SKU002', 'name' => '']);

        $results = $this->resultsOf([$row]);

        $this->assertSame($row, $results[0]->row);
    }

    public function testTheSecondRowWithTheSameSkuIsDropped(): void
    {
        $results = $this->resultsOf([
            $this->row(['sku' => 'SKU001', 'name' => 'Mouse']),
            $this->row(['sku' => 'SKU001', 'name' => 'Mouse again']),
        ]);

        $this->assertSame('Mouse', $results[0]->name);
        $this->assertInstanceOf(DroppedRow::class, $results[1]);
        $this->assertSame(['Duplicate SKU in this feed'], $results[1]->reasons);
        $this->assertSame('Mouse again', $results[1]->row['name']);
    }

    public function testEveryLaterRowWithTheSameSkuIsDropped(): void
    {
        $results = $this->resultsOf([
            $this->row(['sku' => 'SKU001']),
            $this->row(['sku' => 'SKU001']),
            $this->row(['sku' => 'SKU001']),
        ]);

        $this->assertSame(['SKU001'], $this->importedSkus($results));
        $this->assertSame(2, $this->droppedCount($results));
    }

    // Stage 2 trims the SKU, so the comparison happens after trimming.
    public function testSpacesAroundASkuDoNotMakeItADifferentSku(): void
    {
        $results = $this->resultsOf([
            $this->row(['sku' => 'SKU001']),
            $this->row(['sku' => '  SKU001  ']),
        ]);

        $this->assertSame(['SKU001'], $this->importedSkus($results));
        $this->assertSame(['Duplicate SKU in this feed'], $results[1]->reasons);
    }

    // Decided on 2026-12-06: a SKU keeps its case, so these are two different SKUs.
    public function testSkusThatDifferOnlyInCaseAreBothImported(): void
    {
        $results = $this->resultsOf([
            $this->row(['sku' => 'SKU001']),
            $this->row(['sku' => 'sku001']),
        ]);

        $this->assertSame(['SKU001', 'sku001'], $this->importedSkus($results));
        $this->assertSame(0, $this->droppedCount($results));
    }

    // Only an imported row takes its SKU. A row that was dropped for another reason does not.
    public function testARowThatWasDroppedDoesNotBlockItsSku(): void
    {
        $results = $this->resultsOf([
            $this->row(['sku' => 'SKU009', 'name' => '']),
            $this->row(['sku' => 'SKU009', 'name' => 'Lamp']),
            $this->row(['sku' => 'SKU009', 'name' => 'Lamp, new version']),
        ]);

        $this->assertSame(['Missing required field: name'], $results[0]->reasons);
        $this->assertSame('Lamp', $results[1]->name);
        $this->assertSame(['Duplicate SKU in this feed'], $results[2]->reasons);
    }

    public function testAFeedWithoutRowsGivesNoResults(): void
    {
        $this->assertSame([], $this->resultsOf([]));
    }

    // A line that did not have one cell per column comes from the reader as a dropped row.
    // It never reaches the pipeline, and it is counted like every other dropped row.
    public function testARowTheReaderDroppedIsPassedOnAsItIs(): void
    {
        $dropped = new DroppedRow(['sku' => 'SKU001', 'name' => 'Mouse', 'price' => '19', 'stock' => '99', 'column 5' => '5'], ['Wrong number of columns']);

        $results = $this->resultsOf([
            $dropped,
            $this->row(['sku' => 'SKU001']),
        ]);

        $this->assertSame($dropped, $results[0]);
        // Its SKU was not imported, so a good row with the same SKU still is.
        $this->assertSame(['SKU001'], $this->importedSkus($results));
        $this->assertSame([], $this->summary->hints());
    }

    /**
     * process() hands out results one by one. This collects them all into a list.
     *
     * @param list<array<string, string>|DroppedRow> $rows
     *
     * @return list<ProductData|DroppedRow>
     */
    private function resultsOf(array $rows): array
    {
        return iterator_to_array($this->processor->process($rows, $this->summary), false);
    }

    /**
     * @param list<ProductData|DroppedRow> $results
     *
     * @return list<string>
     */
    private function importedSkus(array $results): array
    {
        $skus = [];
        foreach ($results as $result) {
            if ($result instanceof ProductData) {
                $skus[] = $result->sku;
            }
        }

        return $skus;
    }

    /**
     * @param list<ProductData|DroppedRow> $results
     */
    private function droppedCount(array $results): int
    {
        return count(array_filter($results, static fn ($result): bool => $result instanceof DroppedRow));
    }

    /**
     * The first row of the sample feed. A test replaces single values where it needs to.
     *
     * @param array<string, string> $changes
     *
     * @return array<string, string>
     */
    private function row(array $changes = []): array
    {
        return array_merge([
            'sku' => 'SKU001',
            'name' => 'Logitech MX Master 3S',
            'brand' => 'logitech',
            'price' => '89.99',
            'stock' => '150',
            'supplier_category' => 'peripherals/mice',
            'description' => 'Wireless ergonomic mouse',
        ], $changes);
    }
}
