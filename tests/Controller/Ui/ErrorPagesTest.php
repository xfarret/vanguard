<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use App\Tests\Api\ApiTestTrait;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Pages d'erreur (resources/views/errors de Laravel).
 */
final class ErrorPagesTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    public function testAnUnknownPageShowsTheNotFoundPage(): void
    {
        $client = self::createClient(['debug' => false]);

        $client->request('GET', '/this-page-does-not-exist');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', '404');
        self::assertSelectorTextContains('h2', 'Not Found');
        self::assertSelectorTextContains('body', 'Oh no, the page you are looking for must be lost in space.');
        self::assertSelectorExists('a[href="/"]');
    }

    public function testAnAdminPageShowsTheNotFoundPageToARegularUser(): void
    {
        $client = self::createClient(['debug' => false]);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/users');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h2', 'Not Found');
    }

    public function testApiErrorsStayInJson(): void
    {
        $client = self::createClient(['debug' => false]);
        $token = self::createToken(UserFactory::createOne());

        $client->request('GET', '/api/backup-tasks/999999', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token]);

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('content-type', 'application/json');
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function errors(): iterable
    {
        yield '401' => [401, 'Unauthorized', 'Oops! It seems this page is shy and doesn\'t want to be seen.'];
        yield '402' => [402, 'Payment Required', 'Oops! It seems your credit has run out in the intergalactic bank.'];
        yield '403' => [403, 'Forbidden', 'Oops! It seems you have wandered into a restricted zone.'];
        yield '419' => [419, 'Page Expired', 'Oops! It seems the page has expired. It must have been a time traveler.'];
        yield '429' => [429, 'Too Many Requests', 'Oops! It seems you\'ve been clicking too fast. Let\'s take a short break.'];
        yield '500' => [500, 'Server Error', 'Oh dear! Our server seems to be having a bad day. Please try again later.'];
        yield '503' => [503, 'Service Unavailable', 'Oh no! Vanguard is currently unavailable.'];
    }

    #[DataProvider('errors')]
    public function testEachErrorHasItsOwnMessage(int $code, string $title, string $message): void
    {
        $html = self::getContainer()->get(Environment::class)->render('@Twig/Exception/error.html.twig', ['status_code' => $code, 'status_text' => 'Error']);

        self::assertStringContainsString('>'.$code.'<', str_replace([' ', "\n"], '', $html));
        self::assertStringContainsString($title, $html);
        self::assertStringContainsString(htmlspecialchars($message, \ENT_QUOTES), $html);
    }

    public function testAnotherCodeShowsTheStatusText(): void
    {
        $html = self::getContainer()->get(Environment::class)->render('@Twig/Exception/error.html.twig', ['status_code' => 418, 'status_text' => 'I\'m a teapot']);

        self::assertStringContainsString('418', $html);
        self::assertStringContainsString(htmlspecialchars('I\'m a teapot', \ENT_QUOTES), $html);
    }
}
