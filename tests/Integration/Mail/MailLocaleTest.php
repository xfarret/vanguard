<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mail;

use App\Entity\PersonalAccessToken;
use App\Entity\User;
use App\Mail\EmailFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Un mail part dans la langue du destinataire, même si son interface reste en anglais,
 * et en anglais si sa langue n'est pas proposée.
 */
final class MailLocaleTest extends KernelTestCase
{
    public function testTheMailUsesTheLanguageOfTheUserEvenWhenTheInterfaceStaysInEnglish(): void
    {
        $user = new User()->setName('Jeanne Martin')->setEmail('jeanne@example.com')->setLanguage('fr')->setLanguageForInterface(false);

        $email = $this->send(static fn (EmailFactory $factory): \Symfony\Bridge\Twig\Mime\TemplatedEmail => $factory->twoFactorEnabled($user));

        self::assertEmailSubjectContains($email, 'Vous avez activé l’authentification à deux facteurs');
        self::assertEmailHtmlBodyContains($email, 'Bonjour Jeanne,');
        self::assertEmailHtmlBodyContains($email, 'Tous droits réservés.');
    }

    public function testTheMailIsInEnglishWhenTheLanguageIsNotOffered(): void
    {
        $user = new User()->setName('Jane Doe')->setEmail('jane@example.com')->setLanguage('da');

        $email = $this->send(static fn (EmailFactory $factory): \Symfony\Bridge\Twig\Mime\TemplatedEmail => $factory->twoFactorEnabled($user));

        self::assertEmailSubjectContains($email, 'You have enabled two-factor authentication');
        self::assertEmailHtmlBodyContains($email, 'Hey Jane,');
    }

    public function testTheSubjectParametersAreTranslated(): void
    {
        $user = new User()->setName('Anna Rossi')->setEmail('anna@example.com')->setLanguage('it');

        $email = $this->send(static fn (EmailFactory $factory): \Symfony\Bridge\Twig\Mime\TemplatedEmail => $factory->welcome($user, 'Vanguard'));

        self::assertEmailSubjectContains($email, 'Benvenuti su Vanguard!');
        self::assertEmailHtmlBodyContains($email, 'Ciao Anna!');
    }

    public function testTheDatesFollowTheLanguageOfTheUser(): void
    {
        $user = new User()->setName('Jeanne Martin')->setEmail('jeanne@example.com')->setLanguage('fr')->setLanguageForInterface(false);
        $data = ['total_tasks' => 3, 'successful_tasks' => 2, 'failed_tasks' => 1, 'success_rate' => 66.67];

        $email = $this->send(static fn (EmailFactory $factory): \Symfony\Bridge\Twig\Mime\TemplatedEmail => $factory->backupSummary($user, new \DateTimeImmutable('2026-12-07'), new \DateTimeImmutable('2026-12-11'), $data));

        self::assertEmailSubjectContains($email, 'Bilan de vos sauvegardes du 07 déc. au 11 déc. 2026');
    }

    public function testTheTokenDatesFollowTheLanguageOfTheUser(): void
    {
        $user = new User()->setName('Hans Weber')->setEmail('hans@example.com')->setLanguage('de');
        $token = new PersonalAccessToken()->setName('CI')->setLastUsedAt(new \DateTimeImmutable('2026-12-01 09:30', new \DateTimeZone('UTC')))->setExpiresAt(new \DateTimeImmutable('2026-12-21 15:00', new \DateTimeZone('UTC')));

        $email = $this->send(static fn (EmailFactory $factory): \Symfony\Bridge\Twig\Mime\TemplatedEmail => $factory->tokenExpiringSoon($user, $token, new \DateTimeImmutable('2026-12-18 15:00', new \DateTimeZone('UTC'))));

        self::assertEmailHtmlBodyContains($email, '1. Dezember 2026 um 09:30');
        self::assertEmailHtmlBodyContains($email, '21. Dezember 2026 um 15:00');
    }

    public function testTheTokenDatesKeepTheLaravelFormatInEnglish(): void
    {
        $user = new User()->setName('Jane Doe')->setEmail('jane@example.com');
        $token = new PersonalAccessToken()->setName('CI')->setExpiresAt(new \DateTimeImmutable('2026-12-21 15:00', new \DateTimeZone('UTC')));

        $email = $this->send(static fn (EmailFactory $factory): \Symfony\Bridge\Twig\Mime\TemplatedEmail => $factory->tokenExpiringSoon($user, $token, new \DateTimeImmutable('2026-12-18 15:00', new \DateTimeZone('UTC'))));

        self::assertEmailHtmlBodyContains($email, 'December 21, 2026 at 3:00 PM');
    }

    /**
     * @param \Closure(EmailFactory): \Symfony\Bridge\Twig\Mime\TemplatedEmail $factory
     */
    private function send(\Closure $factory): Email
    {
        self::getContainer()->get(MailerInterface::class)->send($factory(self::getContainer()->get(EmailFactory::class)));

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }
}
