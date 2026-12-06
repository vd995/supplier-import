<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A row of a feed that passed every pipeline stage.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_product_import_sku', columns: ['import_id', 'sku'])]
class Product
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Import $import;

    // Compared exactly, byte by byte, the way PHP's === compares strings. MySQL's
    // default comparison would treat "sku001" and "SKU001" as the same value.
    #[ORM\Column(length: 255, options: ['collation' => 'utf8mb4_0900_bin'])]
    private string $sku;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(length: 255)]
    private string $brand;

    // In cents: 8999 means 89.99.
    #[ORM\Column]
    private int $price;

    #[ORM\Column]
    private int $stock;

    #[ORM\Column(length: 255)]
    private string $category;

    public function __construct(
        Import $import,
        string $sku,
        string $name,
        string $brand,
        int $price,
        int $stock,
        string $category,
    ) {
        $this->id = Uuid::v7();
        $this->import = $import;
        $this->sku = $sku;
        $this->name = $name;
        $this->brand = $brand;
        $this->price = $price;
        $this->stock = $stock;
        $this->category = $category;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getImport(): Import
    {
        return $this->import;
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getBrand(): string
    {
        return $this->brand;
    }

    public function getPrice(): int
    {
        return $this->price;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    public function getCategory(): string
    {
        return $this->category;
    }
}
