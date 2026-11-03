<?php

declare(strict_types=1);

namespace App\SystemStatus\Infrastructure\Integration;

use App\SystemStatus\Application\Port\MessageBrokerProbeInterface;
use App\SystemStatus\Application\Port\QueueSnapshot;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads queue depths and subscriptions from the RabbitMQ management API
 * (`RABBITMQ_MANAGEMENT_URL`, credentials in the URL). Short timeout: the status
 * screen must answer even when the broker hangs.
 *
 * Queues are listed in the vhost of core's own AMQP transport, so a broker with
 * a vhost other than `/` (a managed one, as a rule) needs no extra setting.
 */
final readonly class RabbitMqManagementProbe implements MessageBrokerProbeInterface
{
    public function __construct(
        private HttpClientInterface $client,
        #[Autowire(env: 'RABBITMQ_MANAGEMENT_URL')]
        private string $managementUrl,
        #[Autowire(env: 'MESSENGER_PLAYBACK_EVENTS_DSN')]
        private string $transportDsn,
    ) {
    }

    public function queues(): ?array
    {
        $parts = parse_url($this->managementUrl);
        if (false === $parts || !isset($parts['host'])) {
            return null;
        }
        $base = sprintf('%s://%s%s', $parts['scheme'] ?? 'http', $parts['host'], isset($parts['port']) ? ':'.$parts['port'] : '');

        try {
            $response = $this->client->request('GET', $base.'/api/queues/'.rawurlencode($this->vhost()), [
                'auth_basic' => [urldecode($parts['user'] ?? 'guest'), urldecode($parts['pass'] ?? 'guest')],
                'timeout' => 2,
                'max_duration' => 3,
            ]);
            /** @var list<array<string,mixed>> $queues */
            $queues = $response->toArray();
        } catch (ExceptionInterface) {
            return null;
        }

        return array_map(
            static fn (array $queue): QueueSnapshot => new QueueSnapshot(
                (string) ($queue['name'] ?? ''),
                (int) ($queue['consumers'] ?? 0),
                (int) ($queue['messages_ready'] ?? 0),
            ),
            $queues,
        );
    }

    /** The first path segment of the DSN, as the AMQP transport reads it; `/` when there is none. */
    private function vhost(): string
    {
        $path = trim((string) parse_url($this->transportDsn, PHP_URL_PATH), '/');

        return '' === $path ? '/' : urldecode(explode('/', $path)[0]);
    }
}
