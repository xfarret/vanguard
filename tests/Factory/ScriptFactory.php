<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Script;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Script>
 */
final class ScriptFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Script::class;
    }

    protected function defaults(): array
    {
        return [
            'user' => UserFactory::new(),
            'label' => self::faker()->words(2, true),
            'type' => Script::TYPE_PRESCRIPT,
            'script' => 'echo ok',
        ];
    }
}
