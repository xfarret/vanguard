<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Tag;
use App\Tests\Factory\TagFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Tags/Api/TagAPITest de Laravel.
 */
final class TagApiTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    public function testUserCanListTheirTags(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['manage-tags']);
        TagFactory::createMany(3, ['user' => $user]);
        TagFactory::createOne();

        $client->request('GET', '/api/tags');

        self::assertResponseIsSuccessful();
        $json = self::json($client);
        self::assertCount(3, $json['data']);
        self::assertSame(['id', 'user_id', 'label', 'description', 'colour', 'created_at', 'updated_at'], array_keys($json['data'][0]));
        self::assertArrayHasKey('links', $json);
        self::assertArrayHasKey('meta', $json);
    }

    public function testUserCannotListTagsWithoutProperPermission(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: []);

        $client->request('GET', '/api/tags');

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['message' => 'Access denied due to insufficient permissions. Required token ability scopes: manage-tags'], self::json($client));
    }

    public function testUserCanCreateANewTag(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['manage-tags']);

        $client->jsonRequest('POST', '/api/tags', ['label' => 'New Tag', 'colour' => '#d37445', 'description' => 'This is a new tag']);

        self::assertResponseStatusCodeSame(201);
        $data = self::json($client)['data'];
        self::assertSame(['New Tag', '#d37445', 'This is a new tag', $user->getId()], [$data['label'], $data['colour'], $data['description'], $data['user_id']]);
        self::assertNotNull(TagFactory::repository()->findOneBy(['label' => 'New Tag', 'user' => $user]));
    }

    public function testUserCannotCreateATagWithoutProperPermission(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: []);

        $client->jsonRequest('POST', '/api/tags', ['label' => 'New Tag']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheTagIsValidated(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['manage-tags']);

        $client->jsonRequest('POST', '/api/tags', ['colour' => 'red']);

        self::assertResponseStatusCodeSame(422);
        $json = self::json($client);
        self::assertSame(['Validation Error', 'The given data was invalid.'], [$json['error'], $json['message']]);
        self::assertSame(['label', 'colour'], array_keys($json['errors']));
        self::assertSame(['The colour must be a valid hex color code (e.g., #d37445 or #f60).'], $json['errors']['colour']);
    }

    public function testUserCanViewASpecificTag(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['manage-tags']);
        $tag = TagFactory::createOne(['user' => $user, 'description' => 'Description', 'colour' => '#f60']);

        $client->request('GET', '/api/tags/'.$tag->getId());

        self::assertResponseIsSuccessful();
        self::assertSame([
            'id' => $tag->getId(),
            'user_id' => $user->getId(),
            'label' => $tag->getLabel(),
            'description' => 'Description',
            'colour' => '#f60',
            'created_at' => $tag->getCreatedAt()?->format('Y-m-d\TH:i:s.u\Z'),
            'updated_at' => $tag->getUpdatedAt()?->format('Y-m-d\TH:i:s.u\Z'),
        ], self::json($client)['data']);
    }

    public function testUserCannotViewATagWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $tag = TagFactory::createOne(['user' => $user]);

        $client->request('GET', '/api/tags/'.$tag->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanUpdateTheirTag(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['manage-tags']);
        $tag = TagFactory::createOne(['user' => $user, 'description' => 'Kept']);

        $client->jsonRequest('PUT', '/api/tags/'.$tag->getId(), ['label' => 'Updated Tag', 'colour' => '#d37445']);

        self::assertResponseIsSuccessful();
        $data = self::json($client)['data'];
        self::assertSame(['Updated Tag', '#d37445', 'Kept'], [$data['label'], $data['colour'], $data['description']]);
    }

    public function testUserCannotUpdateATagWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $tag = TagFactory::createOne(['user' => $user]);

        $client->jsonRequest('PUT', '/api/tags/'.$tag->getId(), ['label' => 'Updated Tag']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanDeleteTheirTag(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['manage-tags']);
        $tag = TagFactory::createOne(['user' => $user]);
        $id = $tag->getId();

        $client->request('DELETE', '/api/tags/'.$id);

        self::assertResponseStatusCodeSame(204);
        self::assertNull(TagFactory::repository()->find($id));
    }

    public function testUserCannotDeleteATagWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $tag = TagFactory::createOne(['user' => $user]);

        $client->request('DELETE', '/api/tags/'.$tag->getId());

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMissingTagRequests(): iterable
    {
        yield 'view' => ['GET', '/api/tags/9999'];
        yield 'update' => ['PUT', '/api/tags/9999'];
        yield 'delete' => ['DELETE', '/api/tags/9999'];
        yield 'identifiant non numérique' => ['GET', '/api/tags/abc'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideMissingTagRequests')]
    public function testAMissingTagReturns404(string $method, string $uri): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['manage-tags']);

        $client->jsonRequest($method, $uri, ['label' => 'Updated Tag']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'Not Found', 'message' => 'Tag not found'], self::json($client));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideOtherUserTagRequests(): iterable
    {
        yield 'view' => ['GET', 'view'];
        yield 'update' => ['PUT', 'update'];
        yield 'delete' => ['DELETE', 'delete'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideOtherUserTagRequests')]
    public function testUserCannotUseATagBelongingToAnotherUser(string $method, string $verb): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['manage-tags']);
        $tag = TagFactory::createOne(['label' => 'Original']);

        $client->jsonRequest($method, '/api/tags/'.$tag->getId(), ['label' => 'Updated Tag']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'Forbidden', 'message' => "You are not authorized to {$verb} this tag"], self::json($client));
        self::assertInstanceOf(Tag::class, TagFactory::repository()->find($tag->getId()));
    }

    public function testAnUnauthenticatedRequestIsRefused(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/tags', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
        self::assertSame(['message' => 'Unauthenticated.'], self::json($client));
    }
}
