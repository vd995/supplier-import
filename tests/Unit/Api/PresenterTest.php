<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\Presenter;
use App\Entity\DroppedProduct;
use App\Entity\Import;
use App\Entity\Product;
use PHPUnit\Framework\TestCase;

final class PresenterTest extends TestCase
{
    private Presenter $presenter;

    protected function setUp(): void
    {
        $this->presenter = new Presenter();
    }

    public function testANewImportIsShownAsPendingWithNoCounts(): void
    {
        $import = new Import();

        $this->assertSame([
            'id' => $import->getId()->toRfc4122(),
            'status' => 'pending',
            'totalProducts' => 0,
            'importedCount' => 0,
            'droppedCount' => 0,
            'createdAt' => $import->getCreatedAt()->format(\DATE_ATOM),
            'completedAt' => null,
        ], $this->presenter->import($import));
    }

    public function testACompletedImportShowsItsCountsAndWhenItCompleted(): void
    {
        $import = new Import();
        $import->markCompleted(4, 2);

        $shown = $this->presenter->import($import);

        $this->assertSame('completed', $shown['status']);
        $this->assertSame(6, $shown['totalProducts']);
        $this->assertSame(4, $shown['importedCount']);
        $this->assertSame(2, $shown['droppedCount']);
        $this->assertSame($import->getCompletedAt()->format(\DATE_ATOM), $shown['completedAt']);
    }

    // A failed import was never completed, so that time stays empty.
    public function testAFailedImportHasNoCompletionTime(): void
    {
        $import = new Import();
        $import->markFailed();

        $shown = $this->presenter->import($import);

        $this->assertSame('failed', $shown['status']);
        $this->assertNull($shown['completedAt']);
    }

    // For example 01a25173-8174-7d90-8bf1-bc3c4720e633 and 2026-12-07T17:00:54+00:00.
    public function testTheIdAndTheTimesAreWrittenInTheirUsualTextForm(): void
    {
        $shown = $this->presenter->import(new Import());

        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $shown['id']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $shown['createdAt']);
    }

    // The price stays a whole number of cents, as it is stored.
    public function testAProductIsShownWithItsSevenValues(): void
    {
        $product = new Product(new Import(), 'SKU001', 'Logitech MX Master 3S', 'LOGITECH', 8999, 150, 'Input Devices');

        $this->assertSame([
            'id' => $product->getId()->toRfc4122(),
            'sku' => 'SKU001',
            'name' => 'Logitech MX Master 3S',
            'brand' => 'LOGITECH',
            'price' => 8999,
            'stock' => 150,
            'category' => 'Input Devices',
        ], $this->presenter->product($product));
    }

    public function testADroppedRowIsShownWithItsReasonAndTheOriginalRow(): void
    {
        $row = ['sku' => 'SKU005', 'name' => 'Cisco Catalyst Switch', 'brand' => 'ACME', 'price' => '0', 'stock' => '0'];
        $droppedProduct = new DroppedProduct(new Import(), 'SKU005', 'Out of stock ACME; Zero price', $row);

        $this->assertSame([
            'id' => $droppedProduct->getId()->toRfc4122(),
            'sku' => 'SKU005',
            'reason' => 'Out of stock ACME; Zero price',
            'originalData' => $row,
        ], $this->presenter->droppedProduct($droppedProduct));
    }

    // A row can be dropped because its SKU is missing. Then there is none to show.
    public function testADroppedRowWithoutASkuShowsAnEmptySku(): void
    {
        $droppedProduct = new DroppedProduct(new Import(), null, 'Missing required field: sku', ['sku' => '', 'name' => 'Lamp']);

        $this->assertNull($this->presenter->droppedProduct($droppedProduct)['sku']);
    }
}
