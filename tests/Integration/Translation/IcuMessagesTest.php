<?php

declare(strict_types=1);

namespace App\Tests\Integration\Translation;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Les traductions sont au format ICU MessageFormat (translations/messages+intl-icu.*.yaml).
 */
final class IcuMessagesTest extends KernelTestCase
{
    private const string BACKUPS_TODAY = '{count, plural, one {# backup has} other {# backups have}}';

    public function testPluralsFollowTheCount(): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);

        self::assertSame('1 backup has', $translator->trans(self::BACKUPS_TODAY, ['count' => 1], locale: 'en'));
        self::assertSame('3 backups have', $translator->trans(self::BACKUPS_TODAY, ['count' => 3], locale: 'en'));
        self::assertSame('1 sauvegarde a été effectuée', $translator->trans(self::BACKUPS_TODAY, ['count' => 1], locale: 'fr'));
        self::assertSame('3 sauvegardes ont été effectuées', $translator->trans(self::BACKUPS_TODAY, ['count' => 3], locale: 'fr'));
        self::assertSame('3 backup sono stati completati', $translator->trans(self::BACKUPS_TODAY, ['count' => 3], locale: 'it'));
        self::assertSame('3 Sicherungen wurden', $translator->trans(self::BACKUPS_TODAY, ['count' => 3], locale: 'de'));
    }

    public function testNamedParametersAreReplaced(): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);

        self::assertSame('Le tag Prod a été ajouté.', $translator->trans('The tag {label} has been added.', ['label' => 'Prod'], locale: 'fr'));
    }
}
