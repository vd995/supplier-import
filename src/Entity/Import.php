<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ImportStatus;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One supplier feed that was handed in, and the outcome of processing it.
 */
#[ORM\Entity]
class Import
{
    // How often the work on one import is started before it is given up.
    public const MAX_ATTEMPTS = 4;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 20, enumType: ImportStatus::class)]
    private ImportStatus $status;

    #[ORM\Column]
    private int $totalProducts = 0;

    #[ORM\Column]
    private int $importedCount = 0;

    #[ORM\Column]
    private int $droppedCount = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    // How often the work on this import was started. It is for the worker only, and the
    // API does not show it.
    #[ORM\Column]
    private int $attempts = 0;

    public function __construct()
    {
        // A version 7 UUID begins with the time it was made, so new rows sort after old ones.
        $this->id = Uuid::v7();
        $this->status = ImportStatus::Pending;
        $this->createdAt = new \DateTimeImmutable();
    }

    // Called when the work on this import starts, so every call counts as one try.
    public function markProcessing(): void
    {
        $this->status = ImportStatus::Processing;
        ++$this->attempts;
    }

    // A try that is cut off, because the worker died in the middle of it, leaves the import
    // at "processing", and the queue hands the message out again. Without a limit that
    // could go on for ever.
    public function hasAttemptsLeft(): bool
    {
        return $this->attempts < self::MAX_ATTEMPTS;
    }

    // Every row of a feed ends as an imported product or as a dropped one,
    // so the total is the sum of the two.
    public function markCompleted(int $importedCount, int $droppedCount): void
    {
        $this->status = ImportStatus::Completed;
        $this->importedCount = $importedCount;
        $this->droppedCount = $droppedCount;
        $this->totalProducts = $importedCount + $droppedCount;
        $this->completedAt = new \DateTimeImmutable();
    }

    // For a file that cannot be used at all. Nothing of it was saved, so the counts stay
    // at 0, and completedAt stays empty: that one is for completed imports.
    public function markFailed(): void
    {
        $this->status = ImportStatus::Failed;
    }

    // An import ends in one of two ways: completed or failed. After that it is never
    // processed again. Pending and processing are not the end: there is still work to do.
    public function isFinished(): bool
    {
        return $this->status === ImportStatus::Completed || $this->status === ImportStatus::Failed;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getStatus(): ImportStatus
    {
        return $this->status;
    }

    public function getTotalProducts(): int
    {
        return $this->totalProducts;
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getDroppedCount(): int
    {
        return $this->droppedCount;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }
}
