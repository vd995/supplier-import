<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pipeline;

use App\Pipeline\DropRulesStage;
use App\Pipeline\ProductData;
use PHPUnit\Framework\TestCase;

final class DropRulesStageTest extends TestCase
{
    private DropRulesStage $stage;

    protected function setUp(): void
    {
        $this->stage = new DropRulesStage();
    }

    public function testAProductThatMatchesNoRuleIsKept(): void
    {
        $this->assertSame([], $this->stage->check($this->product(brand: 'LOGITECH', stock: 150, price: 8999)));
    }

    public function testAcmeWithoutStockIsDropped(): void
    {
        $this->assertSame(['Out of stock ACME'], $this->stage->check($this->product(brand: 'ACME', stock: 0, price: 1999)));
    }

    public function testAcmeWithStockIsKept(): void
    {
        $this->assertSame([], $this->stage->check($this->product(brand: 'ACME', stock: 5, price: 1999)));
    }

    // SKU003 of the sample feed: no stock, but the brand is not ACME.
    public function testAnotherBrandWithoutStockIsKept(): void
    {
        $this->assertSame([], $this->stage->check($this->product(brand: 'SAMSUNG', stock: 0, price: 17995)));
    }

    public function testAPriceOfZeroIsDropped(): void
    {
        $this->assertSame(['Zero price'], $this->stage->check($this->product(brand: 'LOGITECH', stock: 150, price: 0)));
    }

    // SKU005 of the sample feed matches both rules, and the task expects both to be named.
    public function testEveryMatchingRuleIsReported(): void
    {
        $this->assertSame(
            ['Out of stock ACME', 'Zero price'],
            $this->stage->check($this->product(brand: 'ACME', stock: 0, price: 0)),
        );
    }

    // A product as it leaves stage 3, with the three values the rules look at.
    private function product(string $brand, int $stock, int $price): ProductData
    {
        return new ProductData(
            sku: 'SKU001',
            name: 'Some product',
            brand: $brand,
            price: $price,
            stock: $stock,
            category: 'Input Devices',
        );
    }
}
