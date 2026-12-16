<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Jour fixe des sauvegardes hebdomadaires. Colonne ignorée par Laravel, donc compatible
 * avec un retour arrière. Remplie pour les tâches existantes par app:import-from-laravel.
 */
final class Version20261216221015 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Jour fixe des sauvegardes hebdomadaires (backup_tasks.weekly_day)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE backup_tasks ADD weekly_day SMALLINT DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN backup_tasks.weekly_day IS \'Day of the weekly backups, 0 (Sunday) to 6\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE backup_tasks DROP weekly_day');
    }
}
