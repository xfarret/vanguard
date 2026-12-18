<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use App\Migrations\Version20261218090000;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Le danois n'est plus proposé : la migration passe ces utilisateurs en anglais. La base
 * de test a déjà la colonne language_for_interface, seule la mise à jour des données est
 * rejouée.
 */
final class DanishUsersMigrationTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testDanishUsersAreSwitchedToEnglish(): void
    {
        $danish = UserFactory::createOne(['language' => 'da']);
        $german = UserFactory::createOne(['language' => 'de']);
        $connection = self::getContainer()->get(Connection::class);

        $migration = new Version20261218090000($connection, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            if (str_starts_with($query->getStatement(), 'UPDATE')) {
                $connection->executeStatement($query->getStatement());
            }
        }

        self::assertSame('en', $connection->fetchOne('SELECT language FROM users WHERE id = ?', [$danish->getId()]));
        self::assertSame('de', $connection->fetchOne('SELECT language FROM users WHERE id = ?', [$german->getId()]));
    }
}
