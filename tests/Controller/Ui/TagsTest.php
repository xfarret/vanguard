<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use App\Entity\Tag;
use App\Tests\Factory\TagFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Feature/Tags/Livewire et Feature/Tags/Pages de Laravel.
 */
final class TagsTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testThePagesAreRenderedForUsers(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $tag = TagFactory::createOne(['user' => $user, 'label' => 'Production']);
        $client->loginUser($user);

        $client->request('GET', '/tags');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Production');

        $client->request('GET', '/tags/create');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Create a Tag');

        $client->request('GET', '/tags/edit/'.$tag->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Update a Tag');
        self::assertSelectorTextContains('main', 'Remove Tag');
    }

    public function testTheListShowsAnEmptyStateAndOnlyTheTagsOfTheUser(): void
    {
        $client = self::createClient();
        TagFactory::createOne(['label' => 'Other user tag']);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/tags');

        self::assertSelectorTextContains('main', "You don't have any tags setup!");
        self::assertSelectorTextNotContains('main', 'Other user tag');
    }

    public function testTheListIsPaginated(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne(['paginationCount' => 2]);
        TagFactory::createMany(3, ['user' => $user]);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/tags?tags=2');

        self::assertCount(1, $crawler->filter('a[href^="/tags/edit/"]'));
        self::assertSelectorTextContains('nav[aria-label="Pagination Navigation"]', 'Showing 3 to 3 of 3 results');
    }

    public function testThePagesAreNotRenderedForGuests(): void
    {
        $client = self::createClient();
        $tag = TagFactory::createOne();

        foreach (['/tags', '/tags/create', '/tags/edit/'.$tag->getId()] as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects('/login');
        }
    }

    public function testTheEditPageIsForbiddenToOtherUsers(): void
    {
        $client = self::createClient();
        $tag = TagFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/tags/edit/'.$tag->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testAUserCanCreateATag(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();

        $component = $this->createLiveComponent('Tags:TagForm', client: $client)->actingAs($user);
        $component->submitForm(['tag' => ['label' => 'New Tag', 'description' => 'This is a new tag', 'colour' => '#99ccff']], 'submit');

        self::assertResponseRedirects('/tags');
        $tag = TagFactory::repository()->findOneBy(['label' => 'New Tag']);
        self::assertInstanceOf(Tag::class, $tag);
        self::assertSame('This is a new tag', $tag->getDescription());
        self::assertSame('#99ccff', $tag->getColour());
        self::assertSame($user->getId(), $tag->getUser()->getId());
    }

    public function testALabelIsRequired(): void
    {
        $client = self::createClient();
        $component = $this->createLiveComponent('Tags:TagForm', client: $client)->actingAs(UserFactory::createOne());

        $this->expectValidationError(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->submitForm(['tag' => ['label' => '']], 'submit'), 'Please enter a label.');
        TagFactory::assert()->empty();
    }

    public function testAColourMustBeAValidHexColour(): void
    {
        $client = self::createClient();
        $component = $this->createLiveComponent('Tags:TagForm', client: $client)->actingAs(UserFactory::createOne());

        $this->expectValidationError(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->submitForm(['tag' => ['label' => 'My first tag!', 'colour' => '#123-not-a-valid-colour']], 'submit'), 'The colour must be a valid hex color code (e.g., #d37445 or #f60).');
        TagFactory::assert()->empty();
    }

    public function testAUserCanUpdateTheirOwnTag(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $tag = TagFactory::createOne(['user' => $user, 'label' => 'Old Tag', 'description' => 'Old Description', 'colour' => '#c1f11e']);

        $component = $this->createLiveComponent('Tags:TagForm', ['tag' => $tag], $client)->actingAs($user);
        $component->submitForm(['tag' => ['label' => 'New Tag', 'description' => 'New Description', 'colour' => '#2f4de5']], 'submit');

        self::assertResponseRedirects('/tags');
        TagFactory::assert()->exists(['id' => $tag->getId(), 'label' => 'New Tag', 'description' => 'New Description', 'colour' => '#2f4de5']);
    }

    public function testAnotherUserCannotUpdateATag(): void
    {
        $client = self::createClient();
        $tag = TagFactory::createOne(['label' => 'Old Tag']);

        $component = $this->createLiveComponent('Tags:TagForm', ['tag' => $tag], $client)->actingAs(UserFactory::createOne());
        $this->expectForbidden(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->submitForm(['tag' => ['label' => 'New Tag']], 'submit'));

        TagFactory::assert()->exists(['id' => $tag->getId(), 'label' => 'Old Tag']);
    }

    public function testAUserCanDeleteTheirOwnTag(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $tag = TagFactory::createOne(['user' => $user]);

        $this->createLiveComponent('Tags:DeleteTagButton', ['tag' => $tag], $client)->actingAs($user)->call('delete');

        self::assertResponseRedirects('/tags');
        TagFactory::assert()->notExists(['id' => $tag->getId()]);
    }

    public function testAnotherUserCannotDeleteATag(): void
    {
        $client = self::createClient();
        $tag = TagFactory::createOne();

        $component = $this->createLiveComponent('Tags:DeleteTagButton', ['tag' => $tag], $client)->actingAs(UserFactory::createOne());
        $this->expectForbidden(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->call('delete'));

        TagFactory::assert()->exists(['id' => $tag->getId()]);
    }

    private function expectValidationError(callable $submit, string $message): void
    {
        try {
            $submit();
            self::fail('Le formulaire aurait dû être refusé.');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
        }
    }

    private function expectForbidden(callable $call): void
    {
        try {
            $call();
            self::fail("L'action aurait dû être refusée.");
        } catch (AccessDeniedException) {
            self::addToAssertionCount(1);
        }
    }
}
