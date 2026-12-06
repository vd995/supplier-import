<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A row of a feed that was rejected, kept with the reason and with the row as it arrived.
 */
#[ORM\Entity]
class DroppedProduct
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Import $import;

    // Null when the row had no SKU at all.
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $sku;

    #[ORM\Column(length: 255)]
    private string $reason;

    /** @var array<string, mixed> The CSV row before any clean-up: column name => value. */
    #[ORM\Column(type: Types::JSON)]
    private array $originalData;

    /**
     * @param array<string, mixed> $originalData
     */
    public function __construct(Import $import, ?string $sku, string $reason, array $originalData)
    {
        $this->id = Uuid::v7();
        $this->import = $import;
        $this->sku = $sku;
        $this->reason = $reason;
        $this->originalData = $originalData;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getImport(): Import
    {
        return $this->import;
    }

    public function getSku(): ?string
    {
        return $this->sku;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOriginalData(): array
    {
        return $this->originalData;
    }
}
