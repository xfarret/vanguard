<?php

declare(strict_types=1);

namespace App\Tests\Unit\Helper;

use App\Entity\NotificationStream;
use App\Helper\NotificationStreamHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Libellé et icône de chaque type de flux (formatted_type et type_icon de
 * Unit/Models/NotificationStreamTest).
 */
final class NotificationStreamHelperTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, non-empty-string}>
     */
    public static function types(): iterable
    {
        yield 'email' => [NotificationStream::TYPE_EMAIL, 'Email', 'M20 4H4c-1.1 0-1.99.9'];
        yield 'discord' => [NotificationStream::TYPE_DISCORD, 'Discord Webhook', 'M20.317 4.3698a19.7913'];
        yield 'slack' => [NotificationStream::TYPE_SLACK, 'Slack Webhook', 'M5.042 15.165a2.528'];
        yield 'teams' => [NotificationStream::TYPE_TEAMS, 'Teams Webhook', 'M 12.5 2 A 3 3 0 0 0 9.7089844'];
        yield 'pushover' => [NotificationStream::TYPE_PUSHOVER, 'Pushover', 'M11.6685 21.0473c5.2435'];
        yield 'telegram' => [NotificationStream::TYPE_TELEGRAM, 'Telegram', 'M 18.632812 1.714844 L 0.519531'];
    }

    /**
     * @param non-empty-string $iconStart
     */
    #[DataProvider('types')]
    public function testEachTypeHasItsLabelAndIcon(string $type, string $label, string $iconStart): void
    {
        self::assertSame($label, NotificationStreamHelper::label($type));
        self::assertStringStartsWith($iconStart, NotificationStreamHelper::icon($type));
    }

    public function testEachTypeHasItsOwnIcon(): void
    {
        $icons = array_map(static fn (array $type): string => NotificationStreamHelper::icon($type[0]), iterator_to_array(self::types()));

        self::assertCount(6, array_unique($icons));
    }

    public function testAnUnknownTypeHasTheDefaultIconAndNoLabel(): void
    {
        self::assertNull(NotificationStreamHelper::label('unknown'));
        self::assertSame('M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z', NotificationStreamHelper::icon('unknown'));
    }
}
