<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add UNIQUE constraint on products.name for safe find-or-create';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE products ADD CONSTRAINT uq_products_name UNIQUE (name)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE products DROP CONSTRAINT uq_products_name');
    }
}
