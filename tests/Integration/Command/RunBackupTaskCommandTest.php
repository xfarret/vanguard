<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\BackupEngine\Ssh\KeySshConnector;
use App\Entity\BackupDestination;
use App\Entity\BackupTaskLog;
use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Integration\BackupEngine\DockerServices;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Sauvegarde de bout en bout, avec la configuration du conteneur de services : tâche en
 * base, clé SSH de var/ssh, conteneurs backup-target et SFTP.
 */
final class RunBackupTaskCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testItRunsABackupTask(): void
    {
        DockerServices::skipUnlessAvailable($this);
        $storePath = 'cmd'.bin2hex(random_bytes(4));
        $task = BackupTaskFactory::createOne([
            'remoteServer' => RemoteServerFactory::new(['ipAddress' => DockerServices::HOST, 'port' => (string) DockerServices::TARGET_PORT, 'username' => 'vanguard']),
            'backupDestination' => BackupDestinationFactory::new([
                'type' => BackupDestination::TYPE_SFTP,
                'label' => 'SFTP',
                's3AccessKey' => null,
                's3SecretKey' => null,
                's3BucketName' => null,
                'sftpHost' => DockerServices::HOST,
                'sftpPort' => DockerServices::SFTP_PORT,
                'sftpUsername' => 'vanguard',
                'sftpPath' => '/upload',
            ]),
            'sourcePath' => '/srv/site',
            'storePath' => $storePath,
        ]);

        // Connecteur partagé avec les autres tests : la clé n'est déchiffrée qu'une fois.
        self::getContainer()->set(KeySshConnector::class, DockerServices::connector());

        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        try {
            $tester = new CommandTester(new Application($kernel)->find('app:backup:run'));
            $tester->execute(['id' => $task->getId()]);

            $tester->assertCommandIsSuccessful();
            self::assertStringContainsString('File backup has been uploaded to SFTP - SFTP: backup_', $tester->getDisplay());
            $log = self::getContainer()->get(EntityManagerInterface::class)->getRepository(BackupTaskLog::class)->findOneBy(['backupTask' => $task->getId()]);
            self::assertNotNull($log?->getSuccessfulAt());
        } finally {
            $sftp = DockerServices::connector()->connect(DockerServices::HOST, DockerServices::SFTP_PORT, 'vanguard', 30);
            foreach (array_keys($sftp->rawlist('/upload/'.$storePath) ?: []) as $name) {
                $sftp->delete('/upload/'.$storePath.'/'.$name, false);
            }
            $sftp->delete('/upload/'.$storePath);
        }
    }

    public function testItRejectsAnUnknownTask(): void
    {
        $tester = new CommandTester(new Application(self::bootKernel())->find('app:backup:run'));

        self::assertSame(1, $tester->execute(['id' => 999999]));
        self::assertStringContainsString('La tâche 999999 n\'existe pas.', $tester->getDisplay());
    }
}
