<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\BackupDestination;
use App\Security\Encryption\LaravelEncrypter;
use App\Tests\Factory\BackupDestinationFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class EncryptedColumnsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testSecretsAreStoredInTheLaravelFormatAndReadBackInClear(): void
    {
        $destination = BackupDestinationFactory::createOne(['s3SecretKey' => 'secret-S3', 'customS3Endpoint' => null]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        $raw = $em->getConnection()->fetchAssociative('SELECT s3_secret_key, custom_s3_endpoint FROM backup_destinations WHERE id = ?', [$destination->getId()]);
        self::assertIsArray($raw);
        self::assertNotSame('secret-S3', $raw['s3_secret_key']);
        self::assertNull($raw['custom_s3_endpoint']);
        $encrypter = self::getContainer()->get(LaravelEncrypter::class);
        self::assertSame('secret-S3', $encrypter->decryptString((string) $raw['s3_secret_key']));

        $reloaded = $em->find(BackupDestination::class, $destination->getId());
        self::assertSame('secret-S3', $reloaded?->getS3SecretKey());
    }

    public function testLoadingWithoutChangeDoesNotRewriteTheSecret(): void
    {
        $destination = BackupDestinationFactory::createOne();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $connection = $em->getConnection();
        $before = $connection->fetchOne('SELECT s3_access_key FROM backup_destinations WHERE id = ?', [$destination->getId()]);
        $em->clear();

        $em->find(BackupDestination::class, $destination->getId());
        $em->flush();

        self::assertSame($before, $connection->fetchOne('SELECT s3_access_key FROM backup_destinations WHERE id = ?', [$destination->getId()]));
    }
}
