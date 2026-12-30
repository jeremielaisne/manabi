<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229180045 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE exercise (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, title VARCHAR(150) NOT NULL, type VARCHAR(50) NOT NULL, instruction CLOB DEFAULT NULL, question CLOB DEFAULT NULL, choices CLOB NOT NULL, correct_answer CLOB NOT NULL, explanation CLOB DEFAULT NULL, position INTEGER NOT NULL, lesson_id INTEGER NOT NULL, CONSTRAINT FK_AEDAD51CCDF80196 FOREIGN KEY (lesson_id) REFERENCES lesson (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_AEDAD51CCDF80196 ON exercise (lesson_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE exercise');
    }
}
