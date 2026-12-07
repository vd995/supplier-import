<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Which page of a list is asked for, and how many rows a page holds. It is made from the
 * "page" and "limit" values of the address, for example ?page=2&limit=50.
 */
final readonly class Pagination
{
    public const DEFAULT_LIMIT = 20;
    public const MAX_LIMIT = 100;

    // A longer number would not fit into a PHP integer.
    private const MAX_DIGITS = 9;

    private function __construct(
        public int $page,
        public int $limit,
    ) {
    }

    /**
     * @param string|null $page  as written in the address, or null when it was left out
     * @param string|null $limit as written in the address, or null when it was left out
     *
     * @throws BadRequestHttpException for a value that is not a usable number. Symfony
     *                                 turns it into the answer "400 Bad Request".
     */
    public static function fromQuery(?string $page, ?string $limit): self
    {
        $page = self::wholeNumber('page', $page, 1);
        $limit = self::wholeNumber('limit', $limit, self::DEFAULT_LIMIT);

        if ($limit > self::MAX_LIMIT) {
            throw new BadRequestHttpException(sprintf('The limit must not be larger than %d.', self::MAX_LIMIT));
        }

        return new self($page, $limit);
    }

    // How many rows come before this page.
    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }

    // How many pages this many rows fill. An empty list has no pages.
    public function pages(int $total): int
    {
        return (int) ceil($total / $this->limit);
    }

    private static function wholeNumber(string $name, ?string $value, int $default): int
    {
        if ($value === null) {
            return $default;
        }

        // Digits only, so "-1", "1.5", "abc" and "" are refused. Then 0 is refused too.
        if (!ctype_digit($value) || strlen($value) > self::MAX_DIGITS || (int) $value < 1) {
            throw new BadRequestHttpException(sprintf('The %s must be a whole number of 1 or more.', $name));
        }

        return (int) $value;
    }
}
