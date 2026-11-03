<?php

declare(strict_types=1);

namespace App\Tests\Unit\SystemStatus;

use App\SystemStatus\Infrastructure\Integration\RabbitMqManagementProbe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class RabbitMqManagementProbeTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function transportDsns(): iterable
    {
        yield 'default vhost' => ['amqp://guest:guest@rabbitmq:5672/%2f/playback_events', 'https://broker.example/api/queues/%2F'];
        yield 'managed vhost' => ['amqps://aero:secret@broker.example:5671/aero/playback_events?cacert=/etc/ssl/certs/ca-certificates.crt', 'https://broker.example/api/queues/aero'];
        yield 'no vhost in DSN' => ['amqp://guest:guest@rabbitmq:5672', 'https://broker.example/api/queues/%2F'];
    }

    #[DataProvider('transportDsns')]
    public function testListsQueuesInTheVhostOfTheTransport(string $transportDsn, string $expectedUrl): void
    {
        $requested = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$requested): MockResponse {
            $requested[] = [$url, $options['normalized_headers']['authorization'][0] ?? null];

            return new MockResponse('[{"name":"agent_commands","consumers":1,"messages_ready":2}]');
        });
        $probe = new RabbitMqManagementProbe($client, 'https://aero:p%40ss@broker.example', $transportDsn);

        $queues = $probe->queues();

        self::assertSame([[$expectedUrl, 'Authorization: Basic '.base64_encode('aero:p@ss')]], $requested);
        self::assertNotNull($queues);
        self::assertSame('agent_commands', $queues[0]->name);
        self::assertSame(1, $queues[0]->consumers);
        self::assertSame(2, $queues[0]->messagesReady);
    }

    public function testAnUnknownVhostReadsAsAnUnreachableBroker(): void
    {
        $client = new MockHttpClient(new MockResponse('{"error":"Object Not Found"}', ['http_code' => 404]));
        $probe = new RabbitMqManagementProbe($client, 'http://guest:guest@rabbitmq:15672', 'amqp://guest:guest@rabbitmq:5672/missing/playback_events');

        self::assertNull($probe->queues());
    }
}
