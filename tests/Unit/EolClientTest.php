<?php

namespace EolNetwork\LibreNMS\Tests\Unit;

use EolNetwork\LibreNMS\Api\EolApiException;
use EolNetwork\LibreNMS\Api\EolClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class EolClientTest extends TestCase
{
    private array $history = [];

    private array $slept = [];

    private function client(array $responses): EolClient
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new EolClient('k-123', 'https://eol.test', new Client(['handler' => $stack]), fn ($s) => $this->slept[] = $s);
    }

    private static function json(int $status, array $body, array $headers = []): Response
    {
        return new Response($status, $headers + ['Content-Type' => 'application/json'], json_encode($body));
    }

    public function test_match_sends_batch_with_key_and_user_agent(): void
    {
        $c = $this->client([self::json(200, ['data' => [['matched' => true], ['matched' => false]], 'meta' => ['requested' => 2]])]);
        $rows = $c->match([['q' => 'WS-C3850-48P', 'vendor' => 'cisco'], ['q' => 'EX4300-48P']]);

        $this->assertCount(2, $rows);
        $req = $this->history[0]['request'];
        $this->assertSame('POST', $req->getMethod());
        $this->assertSame('https://eol.test/api/v1/integrations/match', (string) $req->getUri());
        $this->assertSame('Bearer k-123', $req->getHeaderLine('Authorization'));
        $this->assertStringStartsWith('librenms-eol/', $req->getHeaderLine('User-Agent'));
        $this->assertSame(['queries' => [['q' => 'WS-C3850-48P', 'vendor' => 'cisco'], ['q' => 'EX4300-48P']]], json_decode((string) $req->getBody(), true));
    }

    public function test_rejects_batches_over_100(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client([])->match(array_fill(0, 101, ['q' => 'x1']));
    }

    public function test_rejects_empty_batch(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client([])->kevLookup([]);
    }

    public function test_result_count_mismatch_is_an_error(): void
    {
        try {
            $this->client([self::json(200, ['data' => [['matched' => true]]])])->match([['q' => 'a1'], ['q' => 'b2']]);
            $this->fail('expected exception');
        } catch (EolApiException $e) {
            $this->assertSame('bad_response', $e->kind);
        }
    }

    public function test_401_is_fatal_auth_error_with_server_message(): void
    {
        try {
            $this->client([self::json(401, ['error' => ['code' => 'invalid_key', 'message' => 'Key is revoked or does not exist.']])])->match([['q' => 'a1']]);
            $this->fail('expected exception');
        } catch (EolApiException $e) {
            $this->assertSame('auth', $e->kind);
            $this->assertTrue($e->isFatal());
            $this->assertStringContainsString('Key is revoked', $e->getMessage());
        }
    }

    public function test_429_with_short_retry_after_is_retried_once(): void
    {
        $c = $this->client([
            self::json(429, ['error' => ['code' => 'rate_limited']], ['Retry-After' => '7']),
            self::json(200, ['data' => [['matched' => false]]]),
        ]);
        $this->assertCount(1, $c->match([['q' => 'a1']]));
        $this->assertSame([7], $this->slept);
        $this->assertCount(2, $this->history);
    }

    public function test_429_twice_gives_up(): void
    {
        $c = $this->client([
            self::json(429, [], ['Retry-After' => '1']),
            self::json(429, [], ['Retry-After' => '1']),
        ]);
        try {
            $c->match([['q' => 'a1']]);
            $this->fail('expected exception');
        } catch (EolApiException $e) {
            $this->assertSame('rate_limited', $e->kind);
            $this->assertCount(2, $this->history);
        }
    }

    public function test_429_with_long_retry_after_is_not_waited_for(): void
    {
        $c = $this->client([self::json(429, [], ['Retry-After' => '3600'])]);
        try {
            $c->match([['q' => 'a1']]);
            $this->fail('expected exception');
        } catch (EolApiException $e) {
            $this->assertSame('rate_limited', $e->kind);
            $this->assertSame([], $this->slept);
        }
    }

    public function test_kev_lookup_endpoint(): void
    {
        $c = $this->client([self::json(200, ['data' => [['found' => true, 'kev' => ['exposed' => true, 'count' => 2]]]])]);
        $rows = $c->kevLookup([['vendor_slug' => 'cisco', 'product_id' => 'ASA5505']]);
        $this->assertTrue($rows[0]['found']);
        $this->assertSame('https://eol.test/api/v1/integrations/kev/lookup', (string) $this->history[0]['request']->getUri());
    }

    public function test_oversized_and_hostile_error_bodies_are_bounded(): void
    {
        try {
            $this->client([new Response(200, [], str_repeat('x', EolClient::MAX_BODY + 1))])->match([['q' => 'A']]);
            $this->fail('expected bad_response');
        } catch (EolApiException $e) {
            $this->assertSame('bad_response', $e->kind);
        }
        try {
            $this->client([self::json(500, ['error' => ['message' => str_repeat('m', 5000), 'code' => ['x']]])])->match([['q' => 'A']]);
        } catch (EolApiException $e) {
            $this->assertLessThan(260, strlen($e->getMessage()));
        }
    }
}
