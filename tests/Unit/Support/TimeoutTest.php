<?php

namespace Eelcol\LaravelMeilisearch\Tests\Unit\Support;

use Eelcol\LaravelMeilisearch\Connector\Facades\Meilisearch;
use Eelcol\LaravelMeilisearch\Connector\Facades\MeilisearchQuery;
use Eelcol\LaravelMeilisearch\Connector\MeilisearchConnector;
use Eelcol\LaravelMeilisearch\Exceptions\InvalidQuery;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchApiException;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchConnectionFailed;
use Eelcol\LaravelMeilisearch\Exceptions\MeilisearchTimeout;
use Eelcol\LaravelMeilisearch\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class TimeoutTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        app()->instance('meilisearch', new MeilisearchConnector([
            'host' => 'http://meilisearch:7700',
            'key' => 123,
            'timeout' => 5,
            'connect_timeout' => 2,
        ]));
    }

    public function testHttp408OnSearchIsATimeoutNotAnInvalidQuery()
    {
        Http::fake(['*' => Http::response('', 408)]);

        try {
            MeilisearchQuery::index('products')->search('phone')->get();
            $this->fail('Expected MeilisearchTimeout');
        } catch (MeilisearchTimeout $e) {
            $this->assertNotInstanceOf(InvalidQuery::class, $e);
            $this->assertInstanceOf(MeilisearchApiException::class, $e);
            $this->assertSame(408, $e->getHttpStatus());
            $this->assertFalse($e->isClientTimeout());
            $this->assertSame('POST', $e->getMethod());
            $this->assertSame('indexes/products/search', $e->getPath());
            $this->assertSame('timeout', $e->getErrorCode());
            $this->assertSame('Meilisearch answered with HTTP 408 (Request Timeout) for POST indexes/products/search', $e->getMessage());
        }
    }

    public function testGatewayTimeoutsOnOtherRequests()
    {
        Http::fake(['*' => Http::response('<html>Gateway Timeout</html>', 504)]);

        try {
            Meilisearch::updateSettings('products', ['stopWords' => ['the']]);
            $this->fail('Expected MeilisearchTimeout');
        } catch (MeilisearchTimeout $e) {
            $this->assertSame(504, $e->getHttpStatus());
            $this->assertSame('PATCH', $e->getMethod());
        }
    }

    public function testNoAnswerWithinTheTimeout()
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 5001 milliseconds with 0 bytes received'));

        try {
            MeilisearchQuery::index('products')->get();
            $this->fail('Expected MeilisearchTimeout');
        } catch (MeilisearchTimeout $e) {
            $this->assertTrue($e->isClientTimeout());
            $this->assertSame(0, $e->getHttpStatus());
            $this->assertSame(5.0, $e->getTimeoutSeconds());
            $this->assertSame('Meilisearch did not answer within 5 seconds (POST indexes/products/search)', $e->getMessage());
            $this->assertInstanceOf(ConnectionException::class, $e->getPrevious());
        }
    }

    public function testNoConnectionWithinTheConnectTimeout()
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Connection timed out after 2002 milliseconds'));

        try {
            Meilisearch::getHealth();
            $this->fail('Expected MeilisearchTimeout');
        } catch (MeilisearchTimeout $e) {
            $this->assertSame(2.0, $e->getTimeoutSeconds());
            $this->assertSame('Could not connect to Meilisearch within 2 seconds (GET health)', $e->getMessage());
        }
    }

    public function testOtherConnectionProblems()
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect to meilisearch port 7700: Connection refused'));

        $this->expectException(MeilisearchConnectionFailed::class);
        Meilisearch::getHealth();
    }

    public function testInvalidQueryKeepsTheMeilisearchError()
    {
        Http::fake(['*' => Http::response(['message' => 'Invalid syntax for the filter parameter', 'code' => 'invalid_search_filter', 'type' => 'invalid_request', 'link' => 'https://docs.meilisearch.com/errors#invalid_search_filter'], 400)]);

        try {
            MeilisearchQuery::index('products')->whereRaw('(')->get();
            $this->fail('Expected InvalidQuery');
        } catch (InvalidQuery $e) {
            $this->assertSame(400, $e->getHttpStatus());
            $this->assertSame('invalid_search_filter', $e->getErrorCode());
        }
    }

    public function testServerErrorsOnSearchAreNoLongerSilent()
    {
        Http::fake(['*' => Http::response(['message' => 'Internal error', 'code' => 'internal', 'type' => 'internal', 'link' => ''], 500)]);

        try {
            MeilisearchQuery::index('products')->get();
            $this->fail('Expected MeilisearchApiException');
        } catch (MeilisearchApiException $e) {
            $this->assertSame(500, $e->getHttpStatus());
            $this->assertSame('internal', $e->getErrorCode());
        }
    }
}
