<?php

declare(strict_types=1);

namespace App\Notification;

use App\Entity\BackupTaskLog;
use App\Entity\NotificationStream;
use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\UrlHelper;
use Symfony\Component\Notifier\Bridge\Discord\DiscordOptions;
use Symfony\Component\Notifier\Bridge\Discord\DiscordTransport;
use Symfony\Component\Notifier\Bridge\Discord\Embeds\DiscordEmbed;
use Symfony\Component\Notifier\Bridge\Discord\Embeds\DiscordFieldEmbedObject;
use Symfony\Component\Notifier\Bridge\Discord\Embeds\DiscordFooterEmbedObject;
use Symfony\Component\Notifier\Bridge\MicrosoftTeams\MicrosoftTeamsOptions;
use Symfony\Component\Notifier\Bridge\MicrosoftTeams\MicrosoftTeamsTransport;
use Symfony\Component\Notifier\Bridge\MicrosoftTeams\Section\Field\Activity;
use Symfony\Component\Notifier\Bridge\MicrosoftTeams\Section\Field\Fact;
use Symfony\Component\Notifier\Bridge\MicrosoftTeams\Section\Section;
use Symfony\Component\Notifier\Bridge\Pushover\PushoverOptions;
use Symfony\Component\Notifier\Bridge\Pushover\PushoverTransport;
use Symfony\Component\Notifier\Bridge\Slack\SlackOptions;
use Symfony\Component\Notifier\Bridge\Telegram\TelegramOptions;
use Symfony\Component\Notifier\Bridge\Telegram\TelegramTransport;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Message\PushMessage;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Envoie le résultat d'une sauvegarde sur un flux Discord, Slack, Teams, Pushover ou
 * Telegram, avec le contenu des méthodes send*Notification() de NotificationStreamable dans
 * Laravel. Le transport est construit pour chaque flux : l'URL ou le jeton est enregistré
 * dans le flux, pas dans la configuration. Le message suit la langue du propriétaire de la
 * tâche, comme les mails, et l'anglais si cette langue n'est pas proposée.
 */
final readonly class NotificationStreamSender
{
    /**
     * @param array<string, string> $availableLanguages langues proposées aux utilisateurs
     */
    public function __construct(
        private HttpClientInterface $client,
        private UrlHelper $urlHelper,
        private Packages $packages,
        private TranslatorInterface $translator,
        #[Autowire(env: 'APP_NAME')]
        private string $appName,
        #[Autowire(env: 'TELEGRAM_BOT_TOKEN')]
        private string $telegramBotToken,
        #[Autowire(param: 'app.available_languages')]
        private array $availableLanguages,
    ) {
    }

    public function send(NotificationStream $stream, BackupTaskLog $log): void
    {
        $value = (string) $stream->getValue();

        match ($stream->getType()) {
            NotificationStream::TYPE_DISCORD => $this->sendDiscord($log, $value),
            NotificationStream::TYPE_SLACK => $this->sendSlack($log, $value),
            NotificationStream::TYPE_TEAMS => $this->sendTeams($log, $value),
            NotificationStream::TYPE_PUSHOVER => $this->sendPushover($log, $value, (string) $stream->getAdditionalFieldOne()),
            NotificationStream::TYPE_TELEGRAM => $this->sendTelegram($log, $value),
            default => throw new \InvalidArgumentException(\sprintf('Unsupported notification type: %s', $stream->getType())),
        };
    }

    private function sendDiscord(BackupTaskLog $log, string $webhookUrl): void
    {
        if (!preg_match('#^https://[^/]+/api/webhooks/([^/]+)/([^/?]+)#', $webhookUrl, $matches)) {
            throw new \InvalidArgumentException('Invalid Discord webhook URL.');
        }
        $embed = new DiscordEmbed()
            ->title($this->title($log))
            ->description($this->resultSentence($log))
            ->color(self::isSuccessful($log) ? 3066993 : 15158332)
            ->footer(new DiscordFooterEmbedObject()->iconUrl($this->iconUrl())->text($this->sentBy($log)));
        foreach ($this->details($log) as $name => $value) {
            $embed->addField(new DiscordFieldEmbedObject()->name($name)->value($value)->inline(true));
        }
        $options = new DiscordOptions(['username' => $this->appName, 'avatar_url' => $this->iconUrl()])->addEmbed($embed);

        new DiscordTransport($matches[2], $matches[1], $this->client)
            ->setHost((string) parse_url($webhookUrl, \PHP_URL_HOST))
            ->send(new ChatMessage('', $options));
    }

    private function sendSlack(BackupTaskLog $log, string $webhookUrl): void
    {
        $fields = [];
        foreach ($this->details($log) as $title => $value) {
            $fields[] = ['title' => $title, 'value' => $value, 'short' => true];
        }
        $options = new SlackOptions(['attachments' => [[
            'title' => $this->title($log),
            'text' => $this->resultSentence($log),
            'color' => self::isSuccessful($log) ? 'good' : 'danger',
            'fields' => $fields,
            'footer' => $this->sentBy($log),
        ]]]);

        new SlackWebhookTransport($webhookUrl, $this->client)->send(new ChatMessage('', $options));
    }

    private function sendTeams(BackupTaskLog $log, string $webhookUrl): void
    {
        $title = $this->title($log);
        $section = new Section()
            ->activity(new Activity()->title($title)->subtitle($this->resultSentence($log)))
            ->text($this->sentBy($log));
        foreach ($this->details($log) as $name => $value) {
            $section->fact(new Fact()->name($name)->value($value));
        }
        $options = new MicrosoftTeamsOptions()
            ->themeColor(self::isSuccessful($log) ? '#00FF00' : '#FF0000')
            ->summary($title)
            ->section($section);

        $path = (string) parse_url($webhookUrl, \PHP_URL_PATH);
        $query = parse_url($webhookUrl, \PHP_URL_QUERY);
        new MicrosoftTeamsTransport(\is_string($query) ? $path.'?'.$query : $path, $this->client)
            ->setHost((string) parse_url($webhookUrl, \PHP_URL_HOST))
            ->send(new ChatMessage('', $options));
    }

    private function sendPushover(BackupTaskLog $log, string $appToken, string $userKey): void
    {
        $successful = self::isSuccessful($log);
        $content = $this->trans($log, $successful ? 'The backup task was successful.' : 'The backup task failed.').' '.$this->detailLines($log);

        new PushoverTransport($userKey, $appToken, $this->client)->send(new PushMessage(
            $this->trans($log, '{label} Backup Task: {result}', ['label' => $log->getBackupTask()->getLabel(), 'result' => $this->trans($log, $successful ? 'Success' : 'Failure')]),
            $content,
            new PushoverOptions()->priority($successful ? 0 : 1),
        ));
    }

    private function sendTelegram(BackupTaskLog $log, string $chatId): void
    {
        if ('' === $this->telegramBotToken) {
            throw new \RuntimeException('Telegram bot token is not configured.');
        }
        $text = $this->trans($log, self::isSuccessful($log) ? 'The backup task was <b>SUCCESSFUL</b>. 👌' : 'The backup task <b>FAILED</b>. 😭')
            ."\n".$this->detailLines($log);

        new TelegramTransport($this->telegramBotToken, $chatId, $this->client)
            ->send(new ChatMessage($text, new TelegramOptions()->parseMode(TelegramOptions::PARSE_MODE_HTML)));
    }

    /**
     * Les détails en texte, pour Pushover et Telegram.
     */
    private function detailLines(BackupTaskLog $log): string
    {
        $task = $log->getBackupTask();
        $destination = $task->getBackupDestination();
        $na = $this->trans($log, 'N/A');
        $lines = [$this->trans($log, 'Details:')];
        foreach ([
            'Backup Type' => $this->trans($log, ucfirst($task->getType())),
            'Remote Server' => $task->getRemoteServer()?->getLabel() ?? $na,
            'Backup Destination' => $destination->getLabel().' ('.($destination->getTypeLabel() ?? $na).')',
            'Ran at' => $this->ranAt($log),
        ] as $name => $value) {
            $lines[] = $this->trans($log, '{name}: {value}', ['name' => $this->trans($log, $name), 'value' => $value]);
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<string, string>
     */
    private function details(BackupTaskLog $log): array
    {
        $task = $log->getBackupTask();
        $destination = $task->getBackupDestination();

        return [
            $this->trans($log, 'Backup Type') => $this->trans($log, ucfirst($task->getType())),
            $this->trans($log, 'Remote Server') => (string) $task->getRemoteServer()?->getLabel(),
            $this->trans($log, 'Backup Destination') => $destination->getLabel().' ('.$destination->getTypeLabel().')',
            $this->trans($log, 'Result') => $this->trans($log, self::isSuccessful($log) ? 'Success' : 'Failure'),
            $this->trans($log, 'Ran at') => $this->ranAt($log),
        ];
    }

    private static function isSuccessful(BackupTaskLog $log): bool
    {
        return $log->getSuccessfulAt() instanceof \DateTimeImmutable;
    }

    private function title(BackupTaskLog $log): string
    {
        return $this->trans($log, '{label} Backup Task', ['label' => $log->getBackupTask()->getLabel()]);
    }

    private function resultSentence(BackupTaskLog $log): string
    {
        return $this->trans($log, self::isSuccessful($log)
            ? 'The backup task was successful. Please see the details below for more information about this task.'
            : 'The backup task failed. Please see the details below for more information about this task.');
    }

    /**
     * « 5th December 2026, 15:00:00 » en anglais, comme Laravel, « 5 décembre 2026 à
     * 15:00:00 » en français.
     */
    private function ranAt(BackupTaskLog $log): string
    {
        $date = $log->getCreatedAt() ?? new \DateTimeImmutable();
        $locale = $this->locale($log);
        if ('en' === $locale) {
            return $date->format('jS F Y, H:i:s');
        }
        $pattern = new \IntlDatePatternGenerator($locale)->getBestPattern('yMMMMdHHmmss');
        $formatted = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $date->getTimezone(), \IntlDateFormatter::GREGORIAN, false === $pattern ? null : $pattern)->format($date);

        return false === $formatted ? $date->format('Y-m-d H:i:s') : $formatted;
    }

    private function sentBy(BackupTaskLog $log): string
    {
        return $this->trans($log, 'This notification was sent by {app}.', ['app' => $this->appName]);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function trans(BackupTaskLog $log, string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, locale: $this->locale($log));
    }

    private function locale(BackupTaskLog $log): string
    {
        $language = $log->getBackupTask()->getUser()->getLanguage();

        return isset($this->availableLanguages[$language]) ? $language : 'en';
    }

    private function iconUrl(): string
    {
        return $this->urlHelper->getAbsoluteUrl($this->packages->getUrl('notification-streams-assets/images/icon.png'));
    }
}
