<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261229144125 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE learning_domain ADD COLUMN name VARCHAR(100) NOT NULL');
        $this->addSql('ALTER TABLE learning_domain ADD COLUMN description CLOB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__learning_domain AS SELECT id, slug FROM learning_domain');
        $this->addSql('DROP TABLE learning_domain');
        $this->addSql('CREATE TABLE learning_domain (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, slug VARCHAR(120) NOT NULL)');
        $this->addSql('INSERT INTO learning_domain (id, slug) SELECT id, slug FROM __temp__learning_domain');
        $this->addSql('DROP TABLE __temp__learning_domain');
    }
}
