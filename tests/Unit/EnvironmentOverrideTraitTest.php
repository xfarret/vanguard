<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Tests\EnvironmentOverrideTrait;
use PHPUnit\Framework\TestCase;

final class EnvironmentOverrideTraitTest extends TestCase
{
    use EnvironmentOverrideTrait;

    public function testAVariableOfDotEnvGetsItsValueBack(): void
    {
        $_SERVER['VANGUARD_TEST_VARIABLE'] = $_ENV['VANGUARD_TEST_VARIABLE'] = 'from .env';

        $this->overrideEnv('VANGUARD_TEST_VARIABLE', 'first');
        $this->overrideEnv('VANGUARD_TEST_VARIABLE', 'second');
        self::assertSame('second', $_ENV['VANGUARD_TEST_VARIABLE']);

        $this->restoreEnv();

        self::assertSame('from .env', $_SERVER['VANGUARD_TEST_VARIABLE']);
        self::assertSame('from .env', $_ENV['VANGUARD_TEST_VARIABLE']);
        unset($_SERVER['VANGUARD_TEST_VARIABLE'], $_ENV['VANGUARD_TEST_VARIABLE']);
    }

    public function testAVariableThatDidNotExistIsRemoved(): void
    {
        $this->overrideEnv('VANGUARD_TEST_VARIABLE', 'value');

        $this->restoreEnv();

        self::assertArrayNotHasKey('VANGUARD_TEST_VARIABLE', $_SERVER);
        self::assertArrayNotHasKey('VANGUARD_TEST_VARIABLE', $_ENV);
    }
}
