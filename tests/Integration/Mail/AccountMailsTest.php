<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mail;

use App\Entity\User;
use App\Mail\EmailFactory;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Mails de compte dont le déclencheur arrive aux étapes 6 et 7 (profil, API) :
 * UnsuspendMailTest de Laravel, et les sujets et textes des Mailables.
 */
final class AccountMailsTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{\Closure(User): TemplatedEmail, string, list<string>}>
     */
    public static function mails(): iterable
    {
        yield 'suspension lifted' => [EmailFactory::suspensionLifted(...), 'Your suspension has been lifted', [
            'Your suspension has been lifted. You are now able to log in.',
            'Please be aware that any future breaking of rules will result in your account being suspended once more.',
        ]];
        yield 'deletion confirmation' => [EmailFactory::deletionConfirmation(...), 'Confirmation of account deletion', ['Hello Jane,']];
        yield 'device login' => [EmailFactory::deviceLogin(...), 'Security Alert: New Device Login Detected', ['We noticed a new login to your account from a mobile device.']];
        yield '2FA enabled' => [EmailFactory::twoFactorEnabled(...), 'You have enabled two-factor authentication', ['Jane']];
        yield '2FA disabled' => [EmailFactory::twoFactorDisabled(...), 'Your two factor authentication has been disabled', ['Jane']];
        yield 'backup codes regenerated' => [EmailFactory::backupCodesRegenerated(...), 'You have regenerated your backup codes', ['Jane']];
        yield 'backup codes viewed' => [EmailFactory::backupCodesViewed(...), 'You have just viewed your backup codes', ['Jane']];
    }

    /**
     * @param \Closure(User): TemplatedEmail $factory
     * @param list<string>                   $texts
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('mails')]
    public function testTheMailIsRendered(\Closure $factory, string $subject, array $texts): void
    {
        $user = new User()->setName('Jane Doe')->setEmail('jane@example.com');

        self::getContainer()->get(MailerInterface::class)->send($factory($user));

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', 'jane@example.com');
        self::assertEmailSubjectContains($email, $subject);
        foreach ($texts as $text) {
            self::assertEmailHtmlBodyContains($email, $text);
        }
    }
}
