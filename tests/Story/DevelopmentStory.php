<?php

declare(strict_types=1);

namespace App\Tests\Story;

use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\Script;
use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\NotificationStreamFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\ScriptFactory;
use App\Tests\Factory\TagFactory;
use App\Tests\Factory\UserFactory;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de développement, sur une base vierge :
 *
 *   symfony console foundry:load-fixtures dev
 *
 * Les destinations pointent sur les services Docker de compose.override.yaml (Garage
 * sur le port 3900, SFTP sur le port 2222). Les tâches « (Docker) » sauvegardent le
 * conteneur backup-target (port 2223) : symfony console app:backup:run <id>.
 * Compte : dev@vanguard.test / password.
 */
#[AsFixture(name: 'dev')]
final class DevelopmentStory extends Story
{
    public function build(): void
    {
        $user = UserFactory::createOne([
            'name' => 'Développeur Vanguard',
            'email' => 'dev@vanguard.test',
            // Haché bcrypt de « password », au format de Laravel
            'password' => '$2y$12$76j4HHhLktcQQRPlsLnB4ey/cZ06Cq5hpKdxuPHV3VuQQSeIW3Nx.',
            'emailVerifiedAt' => new \DateTimeImmutable(),
            'timezone' => 'Europe/Paris',
            'language' => 'fr',
        ]);

        $garage = BackupDestinationFactory::createOne([
            'user' => $user,
            'label' => 'Garage (Docker)',
            'type' => BackupDestination::TYPE_CUSTOM_S3,
            // Identifiants créés par docker/garage/init.sh
            's3AccessKey' => 'GK0123456789abcdef01234567',
            's3SecretKey' => '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
            's3BucketName' => 'vanguard-backups',
            'customS3Region' => 'garage',
            'customS3Endpoint' => 'http://127.0.0.1:3900',
            'pathStyleEndpoint' => true,
        ]);
        $sftp = BackupDestinationFactory::createOne([
            'user' => $user,
            'label' => 'SFTP (Docker)',
            'type' => BackupDestination::TYPE_SFTP,
            's3AccessKey' => null,
            's3SecretKey' => null,
            's3BucketName' => null,
            'sftpHost' => '127.0.0.1',
            'sftpPort' => 2222,
            'sftpUsername' => 'vanguard',
            'sftpPath' => '/upload',
        ]);
        $local = BackupDestinationFactory::createOne([
            'user' => $user,
            'label' => 'Disque local',
            'type' => BackupDestination::TYPE_LOCAL,
            's3AccessKey' => null,
            's3SecretKey' => null,
            's3BucketName' => null,
        ]);

        $web = RemoteServerFactory::createOne([
            'user' => $user,
            'label' => 'Serveur web (exemple)',
            'ipAddress' => '192.0.2.10',
            'username' => 'deploy',
            'databaseUsername' => 'app',
            'databasePassword' => 'motdepasse-de-demo',
        ]);
        $files = RemoteServerFactory::createOne([
            'user' => $user,
            'label' => 'Serveur de fichiers (exemple)',
            'ipAddress' => '192.0.2.20',
            'username' => 'backup',
        ]);

        $docker = RemoteServerFactory::createOne([
            'user' => $user,
            'label' => 'Serveur de test (Docker)',
            'ipAddress' => '127.0.0.1',
            'port' => '2223',
            'username' => 'vanguard',
            'databaseUsername' => 'app',
            'databasePassword' => 'app-secret',
        ]);

        $production = TagFactory::createOne(['user' => $user, 'label' => 'production', 'colour' => '#dc2626']);
        TagFactory::createOne(['user' => $user, 'label' => 'interne', 'colour' => '#2563eb']);

        $email = NotificationStreamFactory::createOne([
            'user' => $user,
            'label' => 'E-mail du développeur',
            'value' => 'dev@vanguard.test',
        ]);
        $email->setNotificationPreferences(onSuccess: false, onFailure: true);

        $maintenance = ScriptFactory::createOne([
            'user' => $user,
            'label' => 'Mode maintenance',
            'type' => Script::TYPE_PRESCRIPT,
            'script' => 'php artisan down',
        ]);

        $site = BackupTaskFactory::createOne([
            'user' => $user,
            'label' => 'Fichiers du site',
            'remoteServer' => $web,
            'backupDestination' => $garage,
            'sourcePath' => '/var/www/site',
            'frequency' => BackupTask::FREQUENCY_DAILY,
            'timeToRunAt' => '02:00',
        ]);
        $site->addScript($maintenance)->addNotificationStream($email);

        BackupTaskFactory::createOne([
            'user' => $user,
            'label' => 'Base de données du site',
            'remoteServer' => $web,
            'backupDestination' => $garage,
            'type' => BackupTask::TYPE_DATABASE,
            'sourcePath' => null,
            'databaseType' => 'postgresql',
            'databaseName' => 'app',
            'frequency' => BackupTask::FREQUENCY_WEEKLY,
            'timeToRunAt' => '03:00',
            'encryptionPassword' => 'chiffrement-de-demo',
        ]);
        BackupTaskFactory::createOne([
            'user' => $user,
            'label' => 'Archives (en pause)',
            'remoteServer' => $files,
            'backupDestination' => $local,
            'sourcePath' => '/srv/archives',
            'frequency' => null,
            'timeToRunAt' => null,
            'customCronExpression' => '0 4 * * 0',
            'pausedAt' => new \DateTimeImmutable(),
        ]);

        BackupTaskFactory::createOne([
            'user' => $user,
            'label' => 'Projet Laravel (Docker)',
            'remoteServer' => $docker,
            'backupDestination' => $sftp,
            'sourcePath' => '/srv/laravel',
            'storePath' => 'laravel',
            'maximumBackupsToKeep' => 3,
        ]);
        BackupTaskFactory::createOne([
            'user' => $user,
            'label' => 'Base PostgreSQL (Docker)',
            'remoteServer' => $docker,
            'backupDestination' => $garage,
            'type' => BackupTask::TYPE_DATABASE,
            'sourcePath' => null,
            'databaseType' => 'postgresql',
            'databaseName' => 'shop',
            'storePath' => 'shop',
            'encryptionPassword' => 'chiffrement-de-demo',
        ]);
        BackupTaskFactory::createOne([
            'user' => $user,
            'label' => 'Base MariaDB (Docker)',
            'remoteServer' => $docker,
            'backupDestination' => $local,
            'type' => BackupTask::TYPE_DATABASE,
            'sourcePath' => null,
            'databaseName' => 'shop',
            'databaseHost' => 'mariadb',
            'databasePort' => 3306,
            'storePath' => '/home/vanguard/backups',
        ]);

        foreach (range(1, 10) as $day) {
            $finishedAt = new \DateTimeImmutable(\sprintf('-%d days 02:05', $day));
            BackupTaskLogFactory::createOne([
                'backupTask' => $site,
                'output' => 3 === $day ? 'Échec : connexion SSH refusée.' : 'Sauvegarde terminée.',
                'finishedAt' => $finishedAt,
                'successfulAt' => 3 === $day ? null : $finishedAt,
            ]);
        }

        $this->addState('user', $user);
        $this->addState('production', $production);
    }
}
