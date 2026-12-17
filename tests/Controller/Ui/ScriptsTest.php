<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use App\Entity\BackupTask;
use App\Entity\Script;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\ScriptFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Feature/Scripts/Livewire et Feature/Scripts/Pages de Laravel.
 */
final class ScriptsTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testThePagesAreRenderedForUsers(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $script = ScriptFactory::createOne(['user' => $user, 'label' => 'Stop the queue']);
        BackupTaskFactory::createOne(['user' => $user, 'label' => 'Nightly files']);
        BackupTaskFactory::createOne(['label' => 'Other user task']);
        $client->loginUser($user);

        $client->request('GET', '/scripts');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Stop the queue');
        self::assertSelectorTextContains('main', 'Not Run');

        $client->request('GET', '/scripts/create');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Nightly files');
        self::assertSelectorTextNotContains('main', 'Other user task');

        $client->request('GET', '/scripts/edit/'.$script->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Update a Script');
    }

    public function testThePagesAreNotRenderedForGuests(): void
    {
        $client = self::createClient();

        foreach (['/scripts', '/scripts/create'] as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects('/login');
        }
    }

    public function testTheEditPageIsForbiddenToOtherUsers(): void
    {
        $client = self::createClient();
        $script = ScriptFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/scripts/edit/'.$script->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testAUserCanCreateAScriptAttachedToATask(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user]);

        $this->createLiveComponent('Scripts:ScriptForm', client: $client)->actingAs($user)
            ->submitForm(['script' => ['label' => 'New Script', 'script' => 'blah blah', 'type' => Script::TYPE_PRESCRIPT, 'backupTasks' => [(string) $task->getId()]]], 'submit');

        self::assertResponseRedirects('/scripts');
        $script = ScriptFactory::repository()->findOneBy(['label' => 'New Script']);
        self::assertInstanceOf(Script::class, $script);
        self::assertSame('blah blah', $script->getScript());
        self::assertSame($user->getId(), $script->getUser()->getId());
        self::assertSame([$script->getId()->toRfc4122()], $this->scriptIdsOf($task));
    }

    public function testAUserCanCreateAScriptWithoutTasks(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();

        $this->createLiveComponent('Scripts:ScriptForm', client: $client)->actingAs($user)
            ->submitForm(['script' => ['label' => 'New Standalone Script', 'script' => 'echo "standalone"', 'type' => Script::TYPE_PRESCRIPT]], 'submit');

        self::assertResponseRedirects('/scripts');
        ScriptFactory::assert()->count(1);
    }

    public function testALabelAndAScriptAreRequired(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();

        foreach ([['script' => 'echo ok'], ['label' => 'Test Script']] as $values) {
            $component = $this->createLiveComponent('Scripts:ScriptForm', client: $client)->actingAs($user);
            try {
                $component->submitForm(['script' => $values + ['type' => Script::TYPE_PRESCRIPT]], 'submit');
                self::fail('Le formulaire aurait dû être refusé.');
            } catch (UnprocessableEntityHttpException $exception) {
                self::assertStringContainsString(isset($values['label']) ? 'Please enter a script.' : 'Please enter a label.', $exception->getMessage());
            }
        }
        ScriptFactory::assert()->empty();
    }

    public function testATaskOfAnotherUserCannotBeSelected(): void
    {
        $client = self::createClient();
        $task = BackupTaskFactory::createOne();

        $component = $this->createLiveComponent('Scripts:ScriptForm', client: $client)->actingAs(UserFactory::createOne());
        try {
            $component->submitForm(['script' => ['label' => 'Sneaky', 'script' => 'id', 'type' => Script::TYPE_PRESCRIPT, 'backupTasks' => [(string) $task->getId()]]], 'submit');
            self::fail('Le formulaire aurait dû être refusé.');
        } catch (UnprocessableEntityHttpException) {
            ScriptFactory::assert()->empty();
        }
    }

    public function testANewScriptReplacesTheScriptOfTheSameTypeOnATask(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $existing = ScriptFactory::createOne(['user' => $user, 'type' => Script::TYPE_PRESCRIPT, 'label' => 'Existing Pre-script']);
        $postscript = ScriptFactory::createOne(['user' => $user, 'type' => Script::TYPE_POSTSCRIPT]);
        $task = BackupTaskFactory::createOne(['user' => $user]);
        $task->addScript($existing)->addScript($postscript);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $component = $this->createLiveComponent('Scripts:ScriptForm', client: $client)->actingAs($user);
        self::assertStringContainsString('Warning: Will replace existing &quot;Pre-backup&quot; script: Existing Pre-script', $component->render()->toString());
        $component->submitForm(['script' => ['label' => 'New Replacement Script', 'script' => 'echo new', 'type' => Script::TYPE_PRESCRIPT, 'backupTasks' => [(string) $task->getId()]]], 'submit');

        $new = ScriptFactory::repository()->findOneBy(['label' => 'New Replacement Script']);
        self::assertInstanceOf(Script::class, $new);
        $ids = $this->scriptIdsOf($task);
        sort($ids);
        $expected = [$new->getId()->toRfc4122(), $postscript->getId()->toRfc4122()];
        sort($expected);
        self::assertSame($expected, $ids);
    }

    public function testUpdatingAScriptReplacesItsTasks(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $script = ScriptFactory::createOne(['user' => $user, 'label' => 'Old label']);
        $kept = BackupTaskFactory::createOne(['user' => $user]);
        $dropped = BackupTaskFactory::createOne(['user' => $user]);
        $kept->addScript($script);
        $dropped->addScript($script);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        // submitForm() fusionne les cases cochées avec les valeurs initiales : la liste est
        // remplacée d'abord.
        $this->createLiveComponent('Scripts:ScriptForm', ['script' => $script], $client)->actingAs($user)
            ->set('script.backupTasks', [(string) $kept->getId()])
            ->submitForm(['script' => ['label' => 'New label', 'script' => 'echo ok', 'type' => Script::TYPE_PRESCRIPT]], 'submit');

        self::assertResponseRedirects('/scripts');
        self::assertSame([$script->getId()->toRfc4122()], $this->scriptIdsOf($kept));
        self::assertSame([], $this->scriptIdsOf($dropped));
        ScriptFactory::assert()->exists(['id' => $script->getId(), 'label' => 'New label']);
    }

    public function testATemplateFillsTheScript(): void
    {
        $client = self::createClient();

        $component = $this->createLiveComponent('Scripts:ScriptForm', client: $client)->actingAs(UserFactory::createOne());
        $component->call('setScriptTemplate', ['template' => 'python']);

        self::assertStringContainsString('#!/usr/bin/env python3', $component->render()->toString());
    }

    public function testAUserCanDeleteTheirOwnScript(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $script = ScriptFactory::createOne(['user' => $user]);

        $this->createLiveComponent('Scripts:DeleteScriptButton', ['script' => $script], $client)->actingAs($user)->call('delete');

        self::assertResponseRedirects('/scripts');
        ScriptFactory::assert()->empty();
    }

    public function testAnotherUserCannotDeleteAScript(): void
    {
        $client = self::createClient();
        $script = ScriptFactory::createOne();

        $component = $this->createLiveComponent('Scripts:DeleteScriptButton', ['script' => $script], $client)->actingAs(UserFactory::createOne());
        try {
            $component->call('delete');
            self::fail("L'action aurait dû être refusée.");
        } catch (AccessDeniedException) {
            ScriptFactory::assert()->count(1);
        }
    }

    /**
     * @return list<string>
     */
    private function scriptIdsOf(BackupTask $task): array
    {
        /** @var list<string> */
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchFirstColumn('SELECT script_id FROM backup_task_script WHERE backup_task_id = ?', [$task->getId()]);
    }
}
