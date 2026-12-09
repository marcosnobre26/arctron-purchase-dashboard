<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Restore NOT NULL on derived columns (gross_amount, net_amount, line_total)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE purchases ALTER COLUMN gross_amount SET NOT NULL');
        $this->addSql('ALTER TABLE purchases ALTER COLUMN gross_amount SET DEFAULT 0');
        $this->addSql('ALTER TABLE purchases ALTER COLUMN net_amount SET NOT NULL');
        $this->addSql('ALTER TABLE purchases ALTER COLUMN net_amount SET DEFAULT 0');
        $this->addSql('ALTER TABLE purchase_items ALTER COLUMN line_total SET NOT NULL');
        $this->addSql('ALTER TABLE purchase_items ALTER COLUMN line_total SET DEFAULT 0');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE purchases ALTER COLUMN gross_amount DROP NOT NULL');
        $this->addSql('ALTER TABLE purchases ALTER COLUMN gross_amount DROP DEFAULT');
        $this->addSql('ALTER TABLE purchases ALTER COLUMN net_amount DROP NOT NULL');
        $this->addSql('ALTER TABLE purchases ALTER COLUMN net_amount DROP DEFAULT');
        $this->addSql('ALTER TABLE purchase_items ALTER COLUMN line_total DROP NOT NULL');
        $this->addSql('ALTER TABLE purchase_items ALTER COLUMN line_total DROP DEFAULT');
    }
}
