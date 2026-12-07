<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\Pagination;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class PaginationTest extends TestCase
{
    public function testWithoutValuesItIsTheFirstPageOfTwentyRows(): void
    {
        $pagination = Pagination::fromQuery(null, null);

        $this->assertSame(1, $pagination->page);
        $this->assertSame(20, $pagination->limit);
        $this->assertSame(0, $pagination->offset());
    }

    public function testTheValuesOfTheAddressAreUsed(): void
    {
        $pagination = Pagination::fromQuery('3', '50');

        $this->assertSame(3, $pagination->page);
        $this->assertSame(50, $pagination->limit);
        // Two pages of 50 rows come before page 3.
        $this->assertSame(100, $pagination->offset());
    }

    public function testOneHundredRowsAPageAreAllowed(): void
    {
        $this->assertSame(100, Pagination::fromQuery(null, '100')->limit);
    }

    public function testMoreThanOneHundredRowsAPageAreRefused(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('The limit must not be larger than 100.');

        Pagination::fromQuery(null, '101');
    }

    public function testAPageBelowOneIsRefused(): void
    {
        $this->assertRefused('0', null);
        $this->assertRefused('-1', null);
    }

    public function testALimitBelowOneIsRefused(): void
    {
        $this->assertRefused(null, '0');
        $this->assertRefused(null, '-5');
    }

    public function testAValueThatIsNotAWholeNumberIsRefused(): void
    {
        $this->assertRefused('abc', null);
        $this->assertRefused('1.5', null);
        $this->assertRefused('', null);
        $this->assertRefused(' 2', null);
        $this->assertRefused(null, 'ten');
    }

    // Such a number does not fit into a PHP integer. Without the check the page would
    // become a wrong number, and counting the rows to skip would fail.
    public function testANumberTooLongForPhpIsRefused(): void
    {
        $this->assertRefused('99999999999999999999', null);
    }

    public function testTheNumberOfPagesIsRoundedUp(): void
    {
        $pagination = Pagination::fromQuery(null, '20');

        $this->assertSame(0, $pagination->pages(0));
        $this->assertSame(1, $pagination->pages(1));
        $this->assertSame(1, $pagination->pages(20));
        $this->assertSame(2, $pagination->pages(21));
        $this->assertSame(47, $pagination->pages(932));
    }

    private function assertRefused(?string $page, ?string $limit): void
    {
        try {
            Pagination::fromQuery($page, $limit);
        } catch (BadRequestHttpException) {
            // PHPUnit counts a test without any assertion as risky, so this counts one.
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail(sprintf('Page "%s" and limit "%s" should have been refused.', $page ?? 'not given', $limit ?? 'not given'));
    }
}
