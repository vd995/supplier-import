<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The first tables. Doctrine generated the SQL by comparing the classes in src/Entity
 * with the empty database (doctrine:migrations:diff). It was not written by hand.
 */
final class Version20261206205234 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the import, product and dropped_product tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE dropped_product (
                id BINARY(16) NOT NULL,
                sku VARCHAR(255) DEFAULT NULL,
                reason VARCHAR(255) NOT NULL,
                original_data JSON NOT NULL,
                import_id BINARY(16) NOT NULL,
                INDEX IDX_131AADC6B6A263D9 (import_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE import (
                id BINARY(16) NOT NULL,
                status VARCHAR(20) NOT NULL,
                total_products INT NOT NULL,
                imported_count INT NOT NULL,
                dropped_count INT NOT NULL,
                created_at DATETIME NOT NULL,
                completed_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE product (
                id BINARY(16) NOT NULL,
                sku VARCHAR(255) NOT NULL COLLATE `utf8mb4_0900_bin`,
                name VARCHAR(255) NOT NULL,
                brand VARCHAR(255) NOT NULL,
                price INT NOT NULL,
                stock INT NOT NULL,
                category VARCHAR(255) NOT NULL,
                import_id BINARY(16) NOT NULL,
                UNIQUE INDEX uniq_product_import_sku (import_id, sku),
                INDEX IDX_D34A04ADB6A263D9 (import_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                dropped_product
            ADD
                CONSTRAINT FK_131AADC6B6A263D9 FOREIGN KEY (import_id) REFERENCES import (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                product
            ADD
                CONSTRAINT FK_D34A04ADB6A263D9 FOREIGN KEY (import_id) REFERENCES import (id)
        SQL);
    }

    // The way back: removes what up() created.
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE dropped_product DROP FOREIGN KEY FK_131AADC6B6A263D9');
        $this->addSql('ALTER TABLE product DROP FOREIGN KEY FK_D34A04ADB6A263D9');
        $this->addSql('DROP TABLE dropped_product');
        $this->addSql('DROP TABLE import');
        $this->addSql('DROP TABLE product');
    }

    // MySQL saves every change to a table at once and cannot undo it,
    // so there is no transaction to wrap this migration in.
    public function isTransactional(): bool
    {
        return false;
    }
}
