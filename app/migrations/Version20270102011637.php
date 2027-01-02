<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102011637 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track Gemini calls by Paris calendar day.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE gemini_daily_usage (usage_date DATE NOT NULL, call_count INTEGER NOT NULL, PRIMARY KEY (usage_date))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE gemini_daily_usage');
    }
}
