<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use App\Entity\BackupDestination;
use App\Message\CheckBackupDestinationConnection;
use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Feature/BackupDestinations/Livewire, Pages et Sftp/SftpFormsAndApiTest de Laravel.
 */
final class BackupDestinationsTest extends WebTestCase
{
    use BrowserEventsTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use MessengerAssertionsTrait;
    use ResetDatabase;

    public function testThePagesAreRenderedForTheOwner(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $destination = BackupDestinationFactory::createOne(['user' => $user, 'label' => 'Offsite bucket', 'status' => BackupDestination::STATUS_REACHABLE]);
        BackupDestinationFactory::createOne(['label' => 'Not mine']);
        $client->loginUser($user);

        $client->request('GET', '/backup-destinations');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Offsite bucket');
        self::assertSelectorTextContains('main', 'Reachable');
        self::assertSelectorTextNotContains('main', 'Not mine');

        $client->request('GET', '/backup-destinations/create');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Security Notice');

        $client->request('GET', '/backup-destinations/edit/'.$destination->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Remove Backup Destination');
    }

    public function testTheEditPageIsForbiddenToOtherUsersAndThePagesToGuests(): void
    {
        $client = self::createClient();
        $destination = BackupDestinationFactory::createOne();

        $client->request('GET', '/backup-destinations');
        self::assertResponseRedirects('/login');

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/backup-destinations/edit/'.$destination->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnS3DestinationIsAdded(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();

        $this->createLiveComponent('BackupDestinations:BackupDestinationForm', client: $client)->actingAs($user)
            ->submitForm(['backup_destination' => [
                'label' => 'Test Destination',
                'type' => 'custom_s3',
                's3AccessKey' => 'access',
                's3SecretKey' => 'secret',
                's3BucketName' => 'bucket',
                'customS3Region' => 'us-east-1',
                'customS3Endpoint' => 'https://s3.example.com',
            ]], 'submit');

        self::assertResponseRedirects('/backup-destinations');
        $destination = BackupDestinationFactory::repository()->findOneBy(['label' => 'Test Destination']);
        self::assertInstanceOf(BackupDestination::class, $destination);
        self::assertSame($user->getId(), $destination->getUser()->getId());
        self::assertSame('custom_s3', $destination->getType());
        self::assertSame('access', $destination->getS3AccessKey());
        self::assertSame('secret', $destination->getS3SecretKey());
        self::assertSame('bucket', $destination->getS3BucketName());
        self::assertSame('us-east-1', $destination->getCustomS3Region());
        self::assertSame('https://s3.example.com', $destination->getCustomS3Endpoint());
        self::assertTrue($destination->isPathStyleEndpoint());
    }

    public function testAnSftpDestinationIsAddedWithTrimmedValues(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();

        $this->createLiveComponent('BackupDestinations:BackupDestinationForm', client: $client)->actingAs($user)
            ->submitForm(['backup_destination' => [
                'label' => 'Backup server',
                'type' => 'sftp',
                'sftpHost' => ' backup.example.com ',
                'sftpPort' => '2222',
                'sftpUsername' => 'backups',
                'sftpPath' => '/srv/backups',
            ]], 'submit');

        $destination = BackupDestinationFactory::repository()->findOneBy(['label' => 'Backup server']);
        self::assertInstanceOf(BackupDestination::class, $destination);
        self::assertSame('sftp', $destination->getType());
        self::assertSame('backup.example.com', $destination->getSftpHost());
        self::assertSame(2222, $destination->getSftpPort());
        self::assertSame('backups', $destination->getSftpUsername());
        self::assertSame('/srv/backups', $destination->getSftpPath());
        self::assertSame('SFTP', $destination->getTypeLabel());
    }

    public function testSftpFieldsAreDroppedForOtherTypes(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();

        $this->createLiveComponent('BackupDestinations:BackupDestinationForm', client: $client)->actingAs($user)
            ->submitForm(['backup_destination' => ['label' => 'Local', 'type' => 'local', 'sftpHost' => 'ignored.example.com']], 'submit');

        BackupDestinationFactory::assert()->exists(['label' => 'Local', 'sftpHost' => null, 'sftpPort' => null]);
    }

    /**
     * @return iterable<string, array{array<string, string>, list<string>}>
     */
    public static function provideInvalidDestinations(): iterable
    {
        yield 'libellé et type vides' => [['type' => ''], ['Please enter a label.', 'Please select a type.']];
        yield 'type inconnu' => [['label' => 'Test', 'type' => 'invalid-type'], ['Please select a valid type.']];
        yield 'champs S3 personnalisé' => [['label' => 'Test', 'type' => 'custom_s3'], [
            'Please enter a valid S3 access key.',
            'Please enter a valid S3 secret key.',
            'Please enter a valid S3 bucket name.',
            'Please enter a valid S3 endpoint URL.',
        ]];
        yield 'région Amazon S3' => [['label' => 'Test', 'type' => 's3', 's3AccessKey' => 'a', 's3SecretKey' => 'b', 's3BucketName' => 'c'], ['Please enter a valid S3 region.']];
        yield 'champs SFTP' => [['label' => 'Test', 'type' => 'sftp', 'sftpPort' => ''], [
            'Please enter the host of the SFTP server.',
            'Please enter the SSH port of the SFTP server.',
            'Please enter the SSH username.',
            'Please enter the base directory on the SFTP server.',
        ]];
        yield 'port et chemin SFTP' => [['label' => 'Test', 'type' => 'sftp', 'sftpHost' => 'h', 'sftpPort' => '70000', 'sftpUsername' => 'u', 'sftpPath' => 'srv/backups'], [
            'The SSH port must be a number between 1 and 65535.',
            'The base directory must be an absolute Unix path.',
        ]];
    }

    /**
     * @param array<string, string> $values
     * @param list<string>          $messages
     */
    #[DataProvider('provideInvalidDestinations')]
    public function testInvalidDestinationsAreRefused(array $values, array $messages): void
    {
        $client = self::createClient();
        $component = $this->createLiveComponent('BackupDestinations:BackupDestinationForm', client: $client)->actingAs(UserFactory::createOne());

        try {
            $component->submitForm(['backup_destination' => $values], 'submit');
            self::fail('Le formulaire aurait dû être refusé.');
        } catch (UnprocessableEntityHttpException $exception) {
            foreach ($messages as $message) {
                self::assertStringContainsString($message, $exception->getMessage());
            }
        }
        BackupDestinationFactory::assert()->empty();
    }

    public function testTheOwnerCanUpdateTheDestination(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $destination = BackupDestinationFactory::createOne(['user' => $user, 'pathStyleEndpoint' => true]);

        $this->createLiveComponent('BackupDestinations:BackupDestinationForm', ['destination' => $destination], $client)->actingAs($user)
            ->submitForm(['backup_destination' => [
                'label' => 'Updated',
                'type' => 's3',
                's3AccessKey' => 'new-access',
                's3SecretKey' => 'new-secret',
                's3BucketName' => 'new-bucket',
                'customS3Region' => 'eu-west-3',
                'usePathStyleEndpoint' => false,
            ]], 'submit');

        self::assertResponseRedirects('/backup-destinations');
        $updated = BackupDestinationFactory::repository()->find($destination->getId());
        self::assertInstanceOf(BackupDestination::class, $updated);
        self::assertSame($user->getId(), $updated->getUser()->getId());
        self::assertSame('Updated', $updated->getLabel());
        self::assertSame('s3', $updated->getType());
        self::assertSame('new-access', $updated->getS3AccessKey());
        self::assertSame('new-secret', $updated->getS3SecretKey());
        self::assertSame('new-bucket', $updated->getS3BucketName());
        self::assertSame('eu-west-3', $updated->getCustomS3Region());
        self::assertFalse($updated->isPathStyleEndpoint());
    }

    public function testAnSftpPathKeepsItsTrailingSlash(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $destination = BackupDestinationFactory::createOne(['user' => $user, 'type' => 'sftp', 'sftpHost' => 'h', 'sftpPort' => 22, 'sftpUsername' => 'u', 'sftpPath' => '/data']);

        $this->createLiveComponent('BackupDestinations:BackupDestinationForm', ['destination' => $destination], $client)->actingAs($user)
            ->submitForm(['backup_destination' => ['sftpPath' => '/data/backups/']], 'submit');

        BackupDestinationFactory::assert()->exists(['id' => $destination->getId(), 'sftpPath' => '/data/backups/']);
    }

    public function testAnotherUserCannotUpdateTheDestination(): void
    {
        $client = self::createClient();
        $destination = BackupDestinationFactory::createOne(['label' => 'Original']);
        $component = $this->createLiveComponent('BackupDestinations:BackupDestinationForm', ['destination' => $destination], $client)->actingAs(UserFactory::createOne());

        try {
            $component->submitForm(['backup_destination' => ['label' => 'Hacked']], 'submit');
            self::fail("L'action aurait dû être refusée.");
        } catch (AccessDeniedException) {
            BackupDestinationFactory::assert()->exists(['id' => $destination->getId(), 'label' => 'Original']);
        }
    }

    public function testTheOwnerCanRemoveTheDestination(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $destination = BackupDestinationFactory::createOne(['user' => $user]);
        $id = $destination->getId();

        $this->createLiveComponent('BackupDestinations:DeleteBackupDestinationForm', ['destination' => $destination], $client)->actingAs($user)->call('delete');

        self::assertResponseRedirects('/backup-destinations');
        BackupDestinationFactory::assert()->notExists(['id' => $id]);
    }

    public function testAnotherUserCannotRemoveTheDestination(): void
    {
        $client = self::createClient();
        $destination = BackupDestinationFactory::createOne();
        $component = $this->createLiveComponent('BackupDestinations:DeleteBackupDestinationForm', ['destination' => $destination], $client)->actingAs(UserFactory::createOne());

        try {
            $component->call('delete');
            self::fail("L'action aurait dû être refusée.");
        } catch (AccessDeniedException) {
            BackupDestinationFactory::assert()->exists(['id' => $destination->getId()]);
        }
    }

    public function testTheConnectionCanBeChecked(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $destination = BackupDestinationFactory::createOne(['user' => $user]);

        $component = $this->createLiveComponent('BackupDestinations:DestinationRow', ['destination' => $destination], $client)->actingAs($user);
        $component->call('checkConnection');

        self::assertSame(['type' => 'info', 'message' => 'Performing a connectivity check.'], self::dispatchedToast($component->render()));
        self::assertStringContainsString('Checking Connection', $component->render()->toString());
        self::assertQueuedMessageCount(1, 'async', CheckBackupDestinationConnection::class);
    }

    public function testAStatusChangeShowsAToast(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $reachable = BackupDestinationFactory::createOne(['user' => $user, 'status' => BackupDestination::STATUS_REACHABLE]);
        $unreachable = BackupDestinationFactory::createOne(['user' => $user, 'status' => BackupDestination::STATUS_UNREACHABLE]);

        $component = $this->createLiveComponent('BackupDestinations:DestinationRow', ['destination' => $reachable], $client)->actingAs($user);
        $component->call('statusChanged');
        self::assertSame(['type' => 'success', 'message' => 'The connection to the backup destination has been established.'], self::dispatchedToast($component->render()));

        $component = $this->createLiveComponent('BackupDestinations:DestinationRow', ['destination' => $unreachable], $client)->actingAs($user);
        $component->call('statusChanged');
        self::assertSame(['type' => 'error', 'message' => 'The connection to the backup destination could not be established. Please check the credentials.'], self::dispatchedToast($component->render()));
    }

    public function testALocalDestinationHasNoConnectionCheck(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $destination = BackupDestinationFactory::createOne(['user' => $user, 'type' => 'local']);

        $html = $this->createLiveComponent('BackupDestinations:DestinationRow', ['destination' => $destination], $client)->actingAs($user)->render()->toString();

        self::assertStringNotContainsString('Check Connection', $html);
    }
}
