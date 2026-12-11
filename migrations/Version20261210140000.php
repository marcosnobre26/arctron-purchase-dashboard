<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Allow customers without a document (WooCommerce orders without CPF)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customers ALTER COLUMN document DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customers ALTER COLUMN document SET NOT NULL');
    }
}
