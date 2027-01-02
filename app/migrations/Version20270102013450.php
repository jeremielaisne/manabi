<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102013450 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add nullable audit metadata to lessons and exercises.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lesson ADD created_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE lesson ADD updated_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE lesson ADD created_by VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE lesson ADD updated_by VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE exercise ADD created_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE exercise ADD updated_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE exercise ADD created_by VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE exercise ADD updated_by VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lesson DROP COLUMN created_at');
        $this->addSql('ALTER TABLE lesson DROP COLUMN updated_at');
        $this->addSql('ALTER TABLE lesson DROP COLUMN created_by');
        $this->addSql('ALTER TABLE lesson DROP COLUMN updated_by');
        $this->addSql('ALTER TABLE exercise DROP COLUMN created_at');
        $this->addSql('ALTER TABLE exercise DROP COLUMN updated_at');
        $this->addSql('ALTER TABLE exercise DROP COLUMN created_by');
        $this->addSql('ALTER TABLE exercise DROP COLUMN updated_by');
    }
}
