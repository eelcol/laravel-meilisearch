<?php

namespace Eelcol\LaravelMeilisearch\Tests\Unit\Support;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchConnectionFailed;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchTimeout;
use Eelcol\LaravelMeilisearch\Tests\TestCase;

class HttpTimeoutTest extends TestCase
{
    public function testNoAnswerFromAServer()
    {
        // a server that accepts connections but never answers
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($server, false);

        Meilisearch::swap(new MeilisearchConnector(['host' => 'http://' . $address, 'key' => 'x', 'timeout' => 0.3]));

        $start = microtime(true);
        try {
            Meilisearch::getStats();
            $this->fail('Expected MeilisearchTimeout');
        } catch (MeilisearchTimeout $e) {
            $this->assertTrue($e->isClientTimeout());
            $this->assertSame(0.3, $e->getTimeoutSeconds());
            $this->assertSame('Meilisearch did not answer within 0.3 seconds (GET stats)', $e->getMessage());
            $this->assertLessThan(3, microtime(true) - $start);
        } finally {
            fclose($server);
        }
    }

    public function testUnreachableHost()
    {
        Meilisearch::swap(new MeilisearchConnector(['host' => 'http://127.0.0.1:1', 'key' => 'x']));

        $this->expectException(MeilisearchConnectionFailed::class);
        Meilisearch::getHealth();
    }
}
