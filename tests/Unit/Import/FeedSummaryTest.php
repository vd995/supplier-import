<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Import\FeedSummary;
use PHPUnit\Framework\TestCase;

final class FeedSummaryTest extends TestCase
{
    public function testAFeedWithNothingOddHasNoHints(): void
    {
        $this->assertSame([], (new FeedSummary())->hints());
    }

    public function testUnknownCategoriesAreCountedWithTheMostFrequentFirst(): void
    {
        $summary = new FeedSummary();
        $summary->addUnknownCategory('toys/lego');
        $summary->addUnknownCategory('cables/hdmi');
        $summary->addUnknownCategory('cables/hdmi');

        $this->assertSame(['Unknown supplier categories: cables/hdmi (2), toys/lego (1)'], $summary->hints());
    }

    public function testAProductWithoutAnyCategoryIsShownAsEmpty(): void
    {
        $summary = new FeedSummary();
        $summary->addUnknownCategory('');

        $this->assertSame(['Unknown supplier categories: (empty) (1)'], $summary->hints());
    }

    public function testProductsWithoutABrandAreCounted(): void
    {
        $summary = new FeedSummary();
        $summary->addProductWithoutBrand();
        $summary->addProductWithoutBrand();

        $this->assertSame(['Products without a brand: 2'], $summary->hints());
    }

    public function testBothKindsOfHintCanAppearTogether(): void
    {
        $summary = new FeedSummary();
        $summary->addUnknownCategory('cables/hdmi');
        $summary->addProductWithoutBrand();

        $this->assertSame(
            ['Unknown supplier categories: cables/hdmi (1)', 'Products without a brand: 1'],
            $summary->hints(),
        );
    }

    // A feed could hold thousands of different unknown categories. The line in the log stays short.
    public function testOnlyTheTenMostFrequentCategoriesAreListed(): void
    {
        $summary = new FeedSummary();
        for ($number = 1; $number <= 12; ++$number) {
            $summary->addUnknownCategory('category/'.$number);
        }
        $summary->addUnknownCategory('category/12');

        $hint = $summary->hints()[0];

        $this->assertStringStartsWith('Unknown supplier categories: category/12 (2), ', $hint);
        $this->assertStringEndsWith(', and 2 more', $hint);
    }
}
