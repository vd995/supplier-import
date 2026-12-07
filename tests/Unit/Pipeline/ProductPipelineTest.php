<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pipeline;

use App\Pipeline\CategoryMappingStage;
use App\Pipeline\DropRulesStage;
use App\Pipeline\NormalizationStage;
use App\Pipeline\ProductPipeline;
use App\Pipeline\ValidationStage;
use PHPUnit\Framework\TestCase;

/**
 * Sends the six rows of the task's sample feed through all four stages and compares
 * the outcome with the "Expected results" of the task.
 */
final class ProductPipelineTest extends TestCase
{
    private const COLUMNS = ['sku', 'name', 'brand', 'price', 'stock', 'supplier_category', 'description'];

    // The rows of data/sample_feed.csv, exactly as the task gives them.
    private const SAMPLE_FEED = [
        'SKU001' => ['SKU001', 'Logitech MX Master 3S', 'logitech', '89.99', '150', 'peripherals/mice', 'Wireless ergonomic mouse'],
        'SKU002' => ['SKU002', '', 'Dell', '249.00', '30', 'monitors/27inch', '27 inch IPS monitor'],
        'SKU003' => ['SKU003', 'Samsung 990 Pro 2TB', 'SAMSUNG', '179.95', '0', 'storage/ssd', 'NVMe M.2 SSD'],
        'SKU004' => ['SKU004', '  HP LaserJet Pro  ', 'hp', '399.00', '12', 'printers/laser', 'Color laser printer'],
        'SKU005' => ['SKU005', 'Cisco Catalyst Switch', 'ACME', '0', '0', 'networking/switches', 'Managed network switch'],
        'SKU006' => ['SKU006', 'Apple Magic Keyboard', 'Apple', '109.00', '85', 'peripherals/keyboards', 'Wireless keyboard with Touch ID'],
    ];

    private ProductPipeline $pipeline;

    protected function setUp(): void
    {
        $this->pipeline = new ProductPipeline(
            new ValidationStage(),
            new NormalizationStage(),
            new CategoryMappingStage(),
            new DropRulesStage(),
        );
    }

    // The task: "SKU001, SKU003, SKU004, SKU006 → imported (SKU004 trimmed)".
    public function testFourRowsOfTheSampleFeedAreAccepted(): void
    {
        $expected = [
            'SKU001' => ['Logitech MX Master 3S', 'LOGITECH', 8999, 150, 'Input Devices'],
            'SKU003' => ['Samsung 990 Pro 2TB', 'SAMSUNG', 17995, 0, 'Storage'],
            'SKU004' => ['HP LaserJet Pro', 'HP', 39900, 12, 'Printers'],
            'SKU006' => ['Apple Magic Keyboard', 'APPLE', 10900, 85, 'Input Devices'],
        ];

        foreach ($expected as $sku => [$name, $brand, $price, $stock, $category]) {
            $result = $this->pipeline->process($this->sampleRow($sku));

            $this->assertTrue($result->isAccepted(), $sku);
            $this->assertSame([], $result->reasons, $sku);
            $this->assertSame($sku, $result->product->sku);
            $this->assertSame($name, $result->product->name, $sku);
            $this->assertSame($brand, $result->product->brand, $sku);
            $this->assertSame($price, $result->product->price, $sku);
            $this->assertSame($stock, $result->product->stock, $sku);
            $this->assertSame($category, $result->product->category, $sku);
        }
    }

    // The task: "SKU002 → dropped (missing name)".
    public function testTheRowWithoutANameIsDropped(): void
    {
        $result = $this->pipeline->process($this->sampleRow('SKU002'));

        $this->assertFalse($result->isAccepted());
        $this->assertNull($result->product);
        $this->assertSame(['Missing required field: name'], $result->reasons);
    }

    // The task: "SKU005 → dropped (brand ACME + stock 0, AND price 0)".
    public function testTheAcmeRowWithoutStockAndPriceIsDroppedForBothReasons(): void
    {
        $result = $this->pipeline->process($this->sampleRow('SKU005'));

        $this->assertFalse($result->isAccepted());
        $this->assertNull($result->product);
        $this->assertSame(['Out of stock ACME', 'Zero price'], $result->reasons);
    }

    public function testTheSampleFeedGivesFourProductsAndTwoDroppedRows(): void
    {
        $accepted = 0;
        $dropped = 0;

        foreach (array_keys(self::SAMPLE_FEED) as $sku) {
            $this->pipeline->process($this->sampleRow($sku))->isAccepted() ? ++$accepted : ++$dropped;
        }

        $this->assertSame(4, $accepted);
        $this->assertSame(2, $dropped);
    }

    // The order of the stages: a row that fails stage 1 stops there.
    // SKU005 without its name also matches both drop rules, but stage 4 never sees it.
    public function testARowThatFailsValidationNeverReachesTheDropRules(): void
    {
        $row = $this->sampleRow('SKU005');
        $row['name'] = '';

        $this->assertSame(['Missing required field: name'], $this->pipeline->process($row)->reasons);
    }

    /**
     * @return array<string, string>
     */
    private function sampleRow(string $sku): array
    {
        return array_combine(self::COLUMNS, self::SAMPLE_FEED[$sku]);
    }
}
