<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pipeline;

use App\Pipeline\CategoryMappingStage;
use App\Pipeline\ProductData;
use PHPUnit\Framework\TestCase;

final class CategoryMappingStageTest extends TestCase
{
    private CategoryMappingStage $stage;

    protected function setUp(): void
    {
        $this->stage = new CategoryMappingStage();
    }

    public function testEverySupplierCategoryOfTheTaskIsMapped(): void
    {
        $table = [
            ['peripherals/mice', 'Input Devices'],
            ['peripherals/keyboards', 'Input Devices'],
            ['monitors/27inch', 'Displays'],
            ['storage/ssd', 'Storage'],
            ['printers/laser', 'Printers'],
            ['networking/switches', 'Networking'],
        ];

        foreach ($table as [$supplierCategory, $ourCategory]) {
            $this->assertSame($ourCategory, $this->stage->map($this->product($supplierCategory))->category, $supplierCategory);
        }
    }

    public function testAnUnknownSupplierCategoryBecomesUncategorized(): void
    {
        $this->assertSame('Uncategorized', $this->stage->map($this->product('cables/hdmi'))->category);
    }

    public function testAnEmptySupplierCategoryBecomesUncategorized(): void
    {
        $this->assertSame('Uncategorized', $this->stage->map($this->product(''))->category);
    }

    // The match is exact: the task's table is written in lower case.
    public function testADifferentSpellingIsNotMapped(): void
    {
        $this->assertSame('Uncategorized', $this->stage->map($this->product('Peripherals/Mice'))->category);
    }

    public function testNothingButTheCategoryChanges(): void
    {
        $before = $this->product('storage/ssd');

        $after = $this->stage->map($before);

        $this->assertSame('SKU003', $after->sku);
        $this->assertSame('Samsung 990 Pro 2TB', $after->name);
        $this->assertSame('SAMSUNG', $after->brand);
        $this->assertSame(17995, $after->price);
        $this->assertSame(0, $after->stock);
        // The object that went in is untouched: the stage returned a copy.
        $this->assertSame('storage/ssd', $before->category);
    }

    // The third row of the sample feed as it leaves stage 2, with the category a test asks for.
    private function product(string $category): ProductData
    {
        return new ProductData(
            sku: 'SKU003',
            name: 'Samsung 990 Pro 2TB',
            brand: 'SAMSUNG',
            price: 17995,
            stock: 0,
            category: $category,
        );
    }
}
