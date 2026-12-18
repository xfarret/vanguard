<?php

declare(strict_types=1);

namespace App\Notification;

use Symfony\Component\Notifier\Exception\TransportException;
use Symfony\Component\Notifier\Exception\UnsupportedMessageTypeException;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Message\MessageInterface;
use Symfony\Component\Notifier\Message\SentMessage;
use Symfony\Component\Notifier\Transport\AbstractTransport;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Envoi par webhook entrant Slack (https://hooks.slack.com/services/…), l'URL que les flux
 * Laravel enregistrent. symfony/slack-notifier n'appelle que chat.postMessage, avec le
 * jeton d'un bot : il a utilisé les webhooks entrants en 5.1, puis y a renoncé en 5.2
 * (voir son CHANGELOG).
 */
final class SlackWebhookTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $webhookUrl,
        private readonly HttpClientInterface $httpClient,
    ) {
        parent::__construct($httpClient);
        $this->setHost((string) parse_url($webhookUrl, \PHP_URL_HOST));
    }

    public function __toString(): string
    {
        return \sprintf('slack-webhook://%s', $this->getEndpoint());
    }

    public function supports(MessageInterface $message): bool
    {
        return $message instanceof ChatMessage;
    }

    protected function doSend(MessageInterface $message): SentMessage
    {
        if (!$message instanceof ChatMessage) {
            throw new UnsupportedMessageTypeException(self::class, ChatMessage::class, $message);
        }

        $payload = $message->getOptions()?->toArray() ?? [];
        if ('' !== $message->getSubject()) {
            $payload['text'] = $message->getSubject();
        }

        $response = $this->httpClient->request('POST', $this->webhookUrl, ['json' => $payload]);

        try {
            $statusCode = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (TransportExceptionInterface $e) {
            throw new TransportException('Could not reach the remote Slack server.', $response, 0, $e);
        }

        if (200 !== $statusCode || 'ok' !== $body) {
            throw new TransportException('Slack webhook failed: '.$body, $response);
        }

        return new SentMessage($message, (string) $this);
    }
}
