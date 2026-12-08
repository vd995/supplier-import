<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * One more column on the import table: how often the work on an import was started.
 * Doctrine generated the SQL by comparing the classes in src/Entity with the database
 * (doctrine:migrations:diff). It was not written by hand.
 */
final class Version20261208135454 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the attempts column to the import table';
    }

    public function up(Schema $schema): void
    {
        // An import that exists already gets 0: MySQL fills a new number column that must
        // not be empty with 0 when no other value is given.
        $this->addSql('ALTER TABLE import ADD attempts INT NOT NULL');
    }

    // The way back: removes what up() added.
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE import DROP attempts');
    }

    // MySQL saves every change to a table at once and cannot undo it,
    // so there is no transaction to wrap this migration in.
    public function isTransactional(): bool
    {
        return false;
    }
}
