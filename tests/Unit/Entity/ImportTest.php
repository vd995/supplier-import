<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Import;
use App\Enum\ImportStatus;
use PHPUnit\Framework\TestCase;

final class ImportTest extends TestCase
{
    public function testANewImportIsPendingAndHasCountedNothing(): void
    {
        $import = new Import();

        $this->assertSame(ImportStatus::Pending, $import->getStatus());
        $this->assertSame(0, $import->getTotalProducts());
        $this->assertSame(0, $import->getImportedCount());
        $this->assertSame(0, $import->getDroppedCount());
        $this->assertNull($import->getCompletedAt());
    }

    public function testEveryNewImportGetsAnIdOfItsOwn(): void
    {
        $this->assertNotEquals((new Import())->getId(), (new Import())->getId());
    }

    public function testAnImportCanBeMarkedAsProcessing(): void
    {
        $import = new Import();

        $import->markProcessing();

        $this->assertSame(ImportStatus::Processing, $import->getStatus());
        $this->assertNull($import->getCompletedAt());
    }

    // Nothing of a failed import is saved, so it has counted nothing and was never completed.
    public function testAFailedImportHasNoCountsAndNoCompletionTime(): void
    {
        $import = new Import();
        $import->markProcessing();

        $import->markFailed();

        $this->assertSame(ImportStatus::Failed, $import->getStatus());
        $this->assertSame(0, $import->getTotalProducts());
        $this->assertSame(0, $import->getImportedCount());
        $this->assertSame(0, $import->getDroppedCount());
        $this->assertNull($import->getCompletedAt());
    }

    public function testACompletedImportHasItsCountsAndTheTimeItFinished(): void
    {
        $import = new Import();

        $import->markCompleted(4, 2);

        $this->assertSame(ImportStatus::Completed, $import->getStatus());
        $this->assertSame(4, $import->getImportedCount());
        $this->assertSame(2, $import->getDroppedCount());
        // The total is the sum: every row is either imported or dropped.
        $this->assertSame(6, $import->getTotalProducts());
        $this->assertNotNull($import->getCompletedAt());
    }

    // "Finished" decides whether a message is still worked on. The handler ignores a
    // message for a finished import, which is what makes a message that arrives twice harmless.
    public function testACompletedImportIsFinished(): void
    {
        $import = new Import();

        $import->markCompleted(4, 2);

        $this->assertTrue($import->isFinished());
    }

    public function testAFailedImportIsFinished(): void
    {
        $import = new Import();

        $import->markFailed();

        $this->assertTrue($import->isFinished());
    }

    public function testANewImportIsNotFinished(): void
    {
        $this->assertFalse((new Import())->isFinished());
    }

    // The trap: an import stays at "processing" when a try broke off, for example after a
    // lost database connection. Nothing of that try was saved, so the next try must do the
    // work. If "processing" counted as finished, such an import would be stuck for ever.
    public function testAnImportThatIsBeingProcessedIsNotFinished(): void
    {
        $import = new Import();

        $import->markProcessing();

        $this->assertFalse($import->isFinished());
    }

    public function testANewImportWasNeverTriedAndHasTriesLeft(): void
    {
        $import = new Import();

        $this->assertSame(0, $import->getAttempts());
        $this->assertTrue($import->hasAttemptsLeft());
    }

    // A try is counted when the work starts, not when it ends. A try that is cut off in
    // the middle, because the worker died, is counted too.
    public function testEveryStartOfTheWorkCountsAsOneTry(): void
    {
        $import = new Import();

        $import->markProcessing();
        $import->markProcessing();

        $this->assertSame(2, $import->getAttempts());
    }

    public function testAfterThreeTriesOneIsLeft(): void
    {
        $this->assertTrue($this->importTriedTimes(3)->hasAttemptsLeft());
    }

    // The limit. Without it, an import whose every try is cut off would be started again
    // for ever.
    public function testAfterFourTriesNoneIsLeft(): void
    {
        $this->assertFalse($this->importTriedTimes(4)->hasAttemptsLeft());
    }

    private function importTriedTimes(int $times): Import
    {
        $import = new Import();

        for ($try = 1; $try <= $times; ++$try) {
            $import->markProcessing();
        }

        return $import;
    }
}
