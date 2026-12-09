<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create customers, products, purchases and purchase_items tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE customers (
                id UUID NOT NULL,
                name VARCHAR(255) NOT NULL,
                email VARCHAR(255) NOT NULL,
                document VARCHAR(14) NOT NULL,
                created_at TIMESTAMPTZ NOT NULL,
                PRIMARY KEY (id),
                CONSTRAINT uq_customers_email UNIQUE (email),
                CONSTRAINT uq_customers_document UNIQUE (document)
            )
        SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE products (
                id UUID NOT NULL,
                name VARCHAR(255) NOT NULL,
                created_at TIMESTAMPTZ NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE purchases (
                id UUID NOT NULL,
                reference_code VARCHAR(100) NOT NULL,
                customer_id UUID NOT NULL,
                purchased_at TIMESTAMPTZ NOT NULL,
                gross_amount NUMERIC(12,2) NOT NULL,
                discount_amount NUMERIC(12,2) NOT NULL DEFAULT 0,
                net_amount NUMERIC(12,2) NOT NULL,
                notes TEXT,
                created_at TIMESTAMPTZ NOT NULL,
                PRIMARY KEY (id),
                CONSTRAINT uq_purchases_reference_code UNIQUE (reference_code),
                CONSTRAINT fk_purchases_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
            )
        SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE purchase_items (
                id UUID NOT NULL,
                purchase_id UUID NOT NULL,
                product_id UUID NOT NULL,
                quantity INT NOT NULL,
                unit_price NUMERIC(12,2) NOT NULL,
                line_total NUMERIC(12,2) NOT NULL,
                PRIMARY KEY (id),
                CONSTRAINT fk_purchase_items_purchase FOREIGN KEY (purchase_id) REFERENCES purchases (id),
                CONSTRAINT fk_purchase_items_product FOREIGN KEY (product_id) REFERENCES products (id),
                CONSTRAINT chk_purchase_items_quantity CHECK (quantity > 0)
            )
        SQL);

        $this->addSql('CREATE INDEX idx_purchases_purchased_at ON purchases (purchased_at)');
        $this->addSql('CREATE INDEX idx_purchases_customer_id_purchased_at ON purchases (customer_id, purchased_at)');
        $this->addSql('CREATE INDEX idx_purchase_items_purchase_id ON purchase_items (purchase_id)');
        $this->addSql('CREATE INDEX idx_purchase_items_product_id ON purchase_items (product_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE purchase_items');
        $this->addSql('DROP TABLE purchases');
        $this->addSql('DROP TABLE products');
        $this->addSql('DROP TABLE customers');
    }
}
