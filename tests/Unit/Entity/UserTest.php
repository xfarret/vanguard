<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

/**
 * Accesseurs de User repris du modèle Laravel (Unit/Models/UserTest).
 */
final class UserTest extends TestCase
{
    public function testTheGravatarUsesTheAccountAddressWithTheDefaultSize(): void
    {
        $user = new User()->setEmail('john.doe@example.com');

        self::assertSame('https://www.gravatar.com/avatar/'.md5('john.doe@example.com').'?s=80', $user->gravatar());
        self::assertSame('https://www.gravatar.com/avatar/'.md5('john.doe@example.com').'?s=200', $user->gravatar(200));
    }

    public function testTheGravatarAddressComesFirst(): void
    {
        $user = new User()->setEmail('john.doe@example.com')->setGravatarEmail('johndoe.gravatar@example.com');

        self::assertSame('https://www.gravatar.com/avatar/'.md5('johndoe.gravatar@example.com').'?s=80', $user->gravatar());
    }

    public function testAnEmptyAddressStillGivesAGravatar(): void
    {
        self::assertSame('https://www.gravatar.com/avatar/'.md5('').'?s=80', new User()->setEmail('')->gravatar());
    }

    public function testAZeroOrNegativeSizeFallsBackToTheDefault(): void
    {
        $user = new User()->setEmail('john.doe@example.com');
        $expected = 'https://www.gravatar.com/avatar/'.md5('john.doe@example.com').'?s=80';

        self::assertSame($expected, $user->gravatar(0));
        self::assertSame($expected, $user->gravatar(-100));
    }

    public function testFirstAndLastNames(): void
    {
        $user = new User()->setName('John Doe');

        self::assertSame('John', $user->getFirstName());
        self::assertSame('Doe', $user->getLastName());
    }

    public function testQuietModeFollowsItsEndDate(): void
    {
        $user = new User();
        self::assertFalse($user->hasQuietMode());

        self::assertTrue($user->setQuietUntil(new \DateTimeImmutable('+1 day'))->hasQuietMode());
        self::assertFalse($user->setQuietUntil(null)->hasQuietMode());
    }
}
