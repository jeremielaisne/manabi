<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the chess learning space to the existing learning-domain hierarchy.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "INSERT INTO learning_domain (name, slug, description)
            SELECT 'Jeux', 'jeux', 'Apprentissage des jeux de stratégie.'
            WHERE NOT EXISTS (SELECT 1 FROM learning_domain WHERE slug = 'jeux')
            AND NOT EXISTS (SELECT 1 FROM subject WHERE slug = 'echecs')"
        );
        $this->addSql(
            "INSERT INTO subject (name, slug, description, icon, is_active, created_at, learning_domain_id)
            SELECT 'Échecs', 'echecs', 'Apprentissage du jeu d’échecs.', NULL, TRUE, CURRENT_TIMESTAMP, domain.id
            FROM learning_domain AS domain
            WHERE domain.slug = 'jeux'
            AND domain.id = (SELECT MIN(id) FROM learning_domain WHERE slug = 'jeux')
            AND NOT EXISTS (SELECT 1 FROM subject WHERE slug = 'echecs')"
        );
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException(
            'Chess data may be referenced by courses and must not be removed automatically.'
        );
    }
}
