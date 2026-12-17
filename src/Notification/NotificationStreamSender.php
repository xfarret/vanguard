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

/**
 * Envoie le résultat d'une sauvegarde sur un flux Discord, Slack, Teams, Pushover ou
 * Telegram, avec le contenu des méthodes send*Notification() de NotificationStreamable dans
 * Laravel. Le transport est construit pour chaque flux : l'URL ou le jeton est enregistré
 * dans le flux, pas dans la configuration.
 */
final readonly class NotificationStreamSender
{
    public function __construct(
        private HttpClientInterface $client,
        private UrlHelper $urlHelper,
        private Packages $packages,
        #[Autowire(env: 'APP_NAME')]
        private string $appName,
        #[Autowire(env: 'TELEGRAM_BOT_TOKEN')]
        private string $telegramBotToken,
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
        $task = $log->getBackupTask();
        $successful = self::isSuccessful($log);
        $embed = new DiscordEmbed()
            ->title($task->getLabel().' Backup Task')
            ->description(self::resultSentence($log))
            ->color($successful ? 3066993 : 15158332)
            ->footer(new DiscordFooterEmbedObject()->iconUrl($this->iconUrl())->text($this->sentBy()));
        foreach (self::details($log) as $name => $value) {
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
        foreach (self::details($log) as $title => $value) {
            $fields[] = ['title' => $title, 'value' => $value, 'short' => true];
        }
        $options = new SlackOptions(['attachments' => [[
            'title' => $log->getBackupTask()->getLabel().' Backup Task',
            'text' => self::resultSentence($log),
            'color' => self::isSuccessful($log) ? 'good' : 'danger',
            'fields' => $fields,
            'footer' => $this->sentBy(),
        ]]]);

        new SlackWebhookTransport($webhookUrl, $this->client)->send(new ChatMessage('', $options));
    }

    private function sendTeams(BackupTaskLog $log, string $webhookUrl): void
    {
        $title = $log->getBackupTask()->getLabel().' Backup Task';
        $section = new Section()
            ->activity(new Activity()->title($title)->subtitle(self::resultSentence($log)))
            ->text($this->sentBy());
        foreach (self::details($log) as $name => $value) {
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
        $task = $log->getBackupTask();
        $successful = self::isSuccessful($log);
        $destination = $task->getBackupDestination();
        $content = ($successful ? 'The backup task was successful.' : 'The backup task failed.')." Details:\n"
            .'Backup Type: '.ucfirst($task->getType())."\n"
            .'Remote Server: '.($task->getRemoteServer()?->getLabel() ?? 'N/A')."\n"
            .'Backup Destination: '.$destination->getLabel().' ('.($destination->getTypeLabel() ?? 'N/A').")\n"
            .'Ran at: '.self::ranAt($log);

        new PushoverTransport($userKey, $appToken, $this->client)->send(new PushMessage(
            \sprintf('%s Backup Task: %s', $task->getLabel(), $successful ? 'Success' : 'Failure'),
            $content,
            new PushoverOptions()->priority($successful ? 0 : 1),
        ));
    }

    private function sendTelegram(BackupTaskLog $log, string $chatId): void
    {
        if ('' === $this->telegramBotToken) {
            throw new \RuntimeException('Telegram bot token is not configured.');
        }
        $task = $log->getBackupTask();
        $destination = $task->getBackupDestination();
        $text = (self::isSuccessful($log) ? 'The backup task was <b>SUCCESSFUL</b>. 👌' : 'The backup task <b>FAILED</b>. 😭')
            ."\nDetails:\n"
            .'Backup Type: '.ucfirst($task->getType())."\n"
            .'Remote Server: '.($task->getRemoteServer()?->getLabel() ?? 'N/A')."\n"
            .'Backup Destination: '.$destination->getLabel().' ('.($destination->getTypeLabel() ?? 'N/A').")\n"
            .'Ran at: '.self::ranAt($log);

        new TelegramTransport($this->telegramBotToken, $chatId, $this->client)
            ->send(new ChatMessage($text, new TelegramOptions()->parseMode(TelegramOptions::PARSE_MODE_HTML)));
    }

    /**
     * @return array<string, string>
     */
    private static function details(BackupTaskLog $log): array
    {
        $task = $log->getBackupTask();
        $destination = $task->getBackupDestination();

        return [
            'Backup Type' => ucfirst($task->getType()),
            'Remote Server' => (string) $task->getRemoteServer()?->getLabel(),
            'Backup Destination' => $destination->getLabel().' ('.$destination->getTypeLabel().')',
            'Result' => self::isSuccessful($log) ? 'Success' : 'Failure',
            'Ran at' => self::ranAt($log),
        ];
    }

    private static function isSuccessful(BackupTaskLog $log): bool
    {
        return $log->getSuccessfulAt() instanceof \DateTimeImmutable;
    }

    private static function resultSentence(BackupTaskLog $log): string
    {
        return self::isSuccessful($log)
            ? 'The backup task was successful. Please see the details below for more information about this task.'
            : 'The backup task failed. Please see the details below for more information about this task.';
    }

    private static function ranAt(BackupTaskLog $log): string
    {
        return ($log->getCreatedAt() ?? new \DateTimeImmutable())->format('jS F Y, H:i:s');
    }

    private function sentBy(): string
    {
        return \sprintf('This notification was sent by %s.', $this->appName);
    }

    private function iconUrl(): string
    {
        return $this->urlHelper->getAbsoluteUrl($this->packages->getUrl('notification-streams-assets/images/icon.png'));
    }
}
