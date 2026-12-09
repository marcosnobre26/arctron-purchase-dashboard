<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Relax derived/audit columns so the ORM can persist the Purchase aggregate';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE purchases ALTER COLUMN gross_amount DROP NOT NULL');
        $this->addSql('ALTER TABLE purchases ALTER COLUMN net_amount DROP NOT NULL');
        $this->addSql('ALTER TABLE purchases ALTER COLUMN created_at SET DEFAULT now()');
        $this->addSql('ALTER TABLE purchase_items ALTER COLUMN line_total DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE purchases ALTER COLUMN gross_amount SET NOT NULL');
        $this->addSql('ALTER TABLE purchases ALTER COLUMN net_amount SET NOT NULL');
        $this->addSql('ALTER TABLE purchases ALTER COLUMN created_at DROP DEFAULT');
        $this->addSql('ALTER TABLE purchase_items ALTER COLUMN line_total SET NOT NULL');
    }
}
