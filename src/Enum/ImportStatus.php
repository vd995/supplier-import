<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The states an import goes through. The text on the right of each case is what
 * the database stores and what the API returns.
 */
enum ImportStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
}
