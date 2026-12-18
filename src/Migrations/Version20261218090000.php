<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le danois n'est plus proposé : ces utilisateurs passent en anglais. La colonne
 * language_for_interface est propre à Symfony, Laravel l'ignore.
 */
final class Version20261218090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Option « langue de l\'interface » (users.language_for_interface) et passage des utilisateurs danois en anglais';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD language_for_interface BOOLEAN DEFAULT true NOT NULL');
        $this->addSql("UPDATE users SET language = 'en' WHERE language = 'da'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP language_for_interface');
    }
}
