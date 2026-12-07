<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pipeline;

use App\Pipeline\ValidationStage;
use PHPUnit\Framework\TestCase;

final class ValidationStageTest extends TestCase
{
    private ValidationStage $stage;

    protected function setUp(): void
    {
        $this->stage = new ValidationStage();
    }

    public function testACompleteRowIsAccepted(): void
    {
        $this->assertSame([], $this->stage->validate($this->row()));
    }

    public function testAMissingRequiredFieldIsRejected(): void
    {
        $this->assertSame(['Missing required field: sku'], $this->stage->validate($this->row(['sku' => ''])));
        $this->assertSame(['Missing required field: name'], $this->stage->validate($this->row(['name' => ''])));
        $this->assertSame(['Missing required field: price'], $this->stage->validate($this->row(['price' => ''])));
    }

    public function testACellOfOnlySpacesCountsAsMissing(): void
    {
        $this->assertSame(['Missing required field: name'], $this->stage->validate($this->row(['name' => '   '])));
    }

    public function testAColumnThatIsNotInTheFileCountsAsMissing(): void
    {
        $row = $this->row();
        unset($row['price']);

        $this->assertSame(['Missing required field: price'], $this->stage->validate($row));
    }

    public function testEveryMissingFieldIsReported(): void
    {
        $this->assertSame(
            ['Missing required field: sku', 'Missing required field: name'],
            $this->stage->validate($this->row(['sku' => '', 'name' => ''])),
        );
    }

    // empty('0') is true in PHP. A price of 0 is a value: the drop rules of stage 4 deal with it.
    public function testAPriceOfZeroIsNotMissing(): void
    {
        $this->assertSame([], $this->stage->validate($this->row(['price' => '0'])));
    }

    public function testAPriceThatIsNotAPlainNumberIsRejected(): void
    {
        foreach (['abc', '12,50', '-5', '1e3', '89.99 EUR'] as $price) {
            $this->assertSame(['Invalid price'], $this->stage->validate($this->row(['price' => $price])), 'price: '.$price);
        }
    }

    public function testAPriceTooLargeForTheDatabaseIsRejected(): void
    {
        $this->assertSame([], $this->stage->validate($this->row(['price' => '21474836.47'])));
        $this->assertSame(['Invalid price'], $this->stage->validate($this->row(['price' => '21474836.48'])));
    }

    // Stock is not one of the required fields.
    public function testAnEmptyStockIsAccepted(): void
    {
        $this->assertSame([], $this->stage->validate($this->row(['stock' => ''])));
    }

    public function testAStockThatIsNotAWholeNumberIsRejected(): void
    {
        foreach (['many', '3.5', '-1', '99999999999'] as $stock) {
            $this->assertSame(['Invalid stock'], $this->stage->validate($this->row(['stock' => $stock])), 'stock: '.$stock);
        }
    }

    // Brand is not one of the required fields.
    public function testAnEmptyBrandIsAccepted(): void
    {
        $this->assertSame([], $this->stage->validate($this->row(['brand' => ''])));
    }

    public function testATextLongerThan255CharactersIsRejected(): void
    {
        $this->assertSame([], $this->stage->validate($this->row(['name' => str_repeat('a', 255)])));
        $this->assertSame(
            ['Field longer than 255 characters: name'],
            $this->stage->validate($this->row(['name' => str_repeat('a', 256)])),
        );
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
