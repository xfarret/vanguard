<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class KernelTest extends KernelTestCase
{
    public function testTheApplicationWorksInUtcWhateverTheTimezoneOfPhpIni(): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');

        try {
            self::bootKernel();

            self::assertSame('UTC', date_default_timezone_get());
        } finally {
            date_default_timezone_set($previous);
        }
    }
}
