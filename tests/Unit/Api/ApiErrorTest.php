<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\ApiError;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ApiErrorTest extends TestCase
{
    // Symfony's own text names a PHP class. The API sends a short one of its own.
    public function testNotFoundGetsAShortTextOfOurOwn(): void
    {
        $error = ApiError::from(new NotFoundHttpException('"App\Entity\Import" object not found by "EntityValueResolver".'), false);

        $this->assertSame(404, $error->status);
        $this->assertSame('Not found.', $error->message);
    }

    // The answer keeps the line that says which methods the address does allow.
    public function testAWrongMethodKeepsTheListOfAllowedMethods(): void
    {
        $error = ApiError::from(new MethodNotAllowedHttpException(['GET'], 'No route found for "DELETE http://localhost/api/imports/…"'), false);

        $this->assertSame(405, $error->status);
        $this->assertSame('Method not allowed.', $error->message);
        $this->assertSame(['Allow' => 'GET'], $error->headers);
    }

    public function testAWrongValueKeepsTheTextThatExplainsIt(): void
    {
        $error = ApiError::from(new BadRequestHttpException('The limit must not be larger than 100.'), false);

        $this->assertSame(400, $error->status);
        $this->assertSame('The limit must not be larger than 100.', $error->message);
    }

    public function testAFileThatIsTooLargeKeepsItsStatusCodeAndText(): void
    {
        $error = ApiError::from(new HttpException(413, 'The file is too large. The limit is 20 MB.'), false);

        $this->assertSame(413, $error->status);
        $this->assertSame('The file is too large. The limit is 20 MB.', $error->message);
    }

    // The real text could hold a table name or a password. It belongs in the log only.
    public function testAnUnexpectedErrorDoesNotShowItsDetails(): void
    {
        $error = ApiError::from(new \RuntimeException('SQLSTATE[HY000] [1045] Access denied for user app'), false);

        $this->assertSame(500, $error->status);
        $this->assertSame('Internal server error.', $error->message);
        $this->assertSame([], $error->headers);
    }

    public function testInDevelopmentModeAnUnexpectedErrorShowsItsRealText(): void
    {
        $error = ApiError::from(new \RuntimeException('Something we need to see while developing'), true);

        $this->assertSame(500, $error->status);
        $this->assertSame('Something we need to see while developing', $error->message);
    }
}
