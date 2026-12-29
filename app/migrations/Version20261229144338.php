<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261229144338 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__subject AS SELECT id, name, slug, description, icon, is_active, created_at FROM subject');
        $this->addSql('DROP TABLE subject');
        $this->addSql('CREATE TABLE subject (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(100) NOT NULL, slug VARCHAR(120) NOT NULL, description CLOB DEFAULT NULL, icon VARCHAR(50) DEFAULT NULL, is_active BOOLEAN NOT NULL, created_at DATETIME NOT NULL, learning_domain_id INTEGER NOT NULL, CONSTRAINT FK_FBCE3E7AEB744382 FOREIGN KEY (learning_domain_id) REFERENCES learning_domain (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO subject (id, name, slug, description, icon, is_active, created_at) SELECT id, name, slug, description, icon, is_active, created_at FROM __temp__subject');
        $this->addSql('DROP TABLE __temp__subject');
        $this->addSql('CREATE INDEX IDX_FBCE3E7AEB744382 ON subject (learning_domain_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__subject AS SELECT id, name, slug, description, icon, is_active, created_at FROM subject');
        $this->addSql('DROP TABLE subject');
        $this->addSql('CREATE TABLE subject (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(100) NOT NULL, slug VARCHAR(120) NOT NULL, description CLOB DEFAULT NULL, icon VARCHAR(50) DEFAULT NULL, is_active BOOLEAN NOT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('INSERT INTO subject (id, name, slug, description, icon, is_active, created_at) SELECT id, name, slug, description, icon, is_active, created_at FROM __temp__subject');
        $this->addSql('DROP TABLE __temp__subject');
    }
}
