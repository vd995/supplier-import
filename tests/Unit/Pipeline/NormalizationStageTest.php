<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pipeline;

use App\Pipeline\NormalizationStage;
use PHPUnit\Framework\TestCase;

final class NormalizationStageTest extends TestCase
{
    private NormalizationStage $stage;

    protected function setUp(): void
    {
        $this->stage = new NormalizationStage();
    }

    public function testEveryTextFieldIsTrimmed(): void
    {
        $product = $this->stage->normalize($this->row([
            'sku' => ' SKU004 ',
            'name' => '  HP LaserJet Pro  ',
            'brand' => ' hp ',
            'supplier_category' => ' printers/laser ',
        ]));

        $this->assertSame('SKU004', $product->sku);
        $this->assertSame('HP LaserJet Pro', $product->name);
        $this->assertSame('HP', $product->brand);
        $this->assertSame('printers/laser', $product->category);
    }

    public function testTheBrandBecomesUpperCase(): void
    {
        $this->assertSame('LOGITECH', $this->stage->normalize($this->row(['brand' => 'logitech']))->brand);
        $this->assertSame('APPLE', $this->stage->normalize($this->row(['brand' => 'Apple']))->brand);
        $this->assertSame('SAMSUNG', $this->stage->normalize($this->row(['brand' => 'SAMSUNG']))->brand);
        $this->assertSame('CITROËN', $this->stage->normalize($this->row(['brand' => 'citroën']))->brand);
    }

    // The task changes the case of the brand only. A SKU stays as the supplier wrote it.
    public function testTheSkuKeepsItsCase(): void
    {
        $this->assertSame('sku001', $this->stage->normalize($this->row(['sku' => 'sku001']))->sku);
    }

    // (int) (19.99 * 100) is 1998 in PHP, so the stage has to round before it converts.
    // 89.99 is the task's own example. It happens to come out right even without rounding,
    // which is why 19.99, 1.15 and 0.29 are in this list: they do not.
    public function testThePriceBecomesWholeCents(): void
    {
        $prices = [
            ['89.99', 8999],
            ['179.95', 17995],
            ['19.99', 1999],
            ['1.15', 115],
            ['0.29', 29],
            ['249.00', 24900],
            ['249', 24900],
            ['0.01', 1],
            ['0', 0],
        ];

        foreach ($prices as [$price, $cents]) {
            $this->assertSame($cents, $this->stage->normalize($this->row(['price' => $price]))->price, 'price: '.$price);
        }
    }

    public function testAPriceWithMoreThanTwoDecimalsIsRounded(): void
    {
        $this->assertSame(8999, $this->stage->normalize($this->row(['price' => '89.994']))->price);
        $this->assertSame(9000, $this->stage->normalize($this->row(['price' => '89.999']))->price);
    }

    public function testTheStockBecomesAWholeNumber(): void
    {
        $this->assertSame(150, $this->stage->normalize($this->row(['stock' => '150']))->stock);
        $this->assertSame(12, $this->stage->normalize($this->row(['stock' => ' 12 ']))->stock);
    }

    // Stock is not a required field.
    public function testAnEmptyStockBecomesZero(): void
    {
        $this->assertSame(0, $this->stage->normalize($this->row(['stock' => '']))->stock);
    }

    // Brand is not a required field.
    public function testAnEmptyBrandStaysEmpty(): void
    {
        $this->assertSame('', $this->stage->normalize($this->row(['brand' => '']))->brand);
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
