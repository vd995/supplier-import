<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\ApiKeyChecker;
use PHPUnit\Framework\TestCase;

final class ApiKeyCheckerTest extends TestCase
{
    public function testTheRightKeyIsAccepted(): void
    {
        $checker = new ApiKeyChecker('the-right-key');

        $this->assertTrue($checker->isValid('the-right-key'));
    }

    public function testAWrongKeyIsRefused(): void
    {
        $checker = new ApiKeyChecker('the-right-key');

        $this->assertFalse($checker->isValid('another-key'));
    }

    public function testARequestWithoutAKeyIsRefused(): void
    {
        $checker = new ApiKeyChecker('the-right-key');

        $this->assertFalse($checker->isValid(null));
        $this->assertFalse($checker->isValid(''));
    }

    // The whole key has to match, exactly as it is written.
    public function testAKeyThatIsOnlyNearlyRightIsRefused(): void
    {
        $checker = new ApiKeyChecker('the-right-key');

        $this->assertFalse($checker->isValid('the-right-ke'));
        $this->assertFalse($checker->isValid('the-right-key2'));
        $this->assertFalse($checker->isValid('THE-RIGHT-KEY'));
        $this->assertFalse($checker->isValid(' the-right-key'));
    }

    // The trap: if nobody set a key, an empty key sent must not count as a match.
    // Otherwise a forgotten setting would open the API to everyone.
    public function testWhenNoKeyIsSetNobodyGetsIn(): void
    {
        $checker = new ApiKeyChecker('');

        $this->assertFalse($checker->isValid(''));
        $this->assertFalse($checker->isValid(null));
        $this->assertFalse($checker->isValid('anything'));
    }
}
