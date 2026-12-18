<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mail;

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
