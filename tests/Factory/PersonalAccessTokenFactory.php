<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\PersonalAccessToken;
use App\Entity\User;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<PersonalAccessToken>
 */
final class PersonalAccessTokenFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return PersonalAccessToken::class;
    }

    protected function defaults(): array
    {
        return [
            'tokenableType' => User::MORPH_CLASS,
            'tokenableId' => 1,
            'name' => self::faker()->word(),
            'token' => hash('sha256', self::faker()->uuid()),
        ];
    }
}
