<?php

namespace EolNetwork\LibreNMS\Api;

use EolNetwork\LibreNMS\Plugin;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;

/**
 * Minimal eol.network integration API client. Framework-free (Guzzle only) so it
 * can be unit tested without LibreNMS.
 *
 * Only the two integration endpoints are used; both take at most 100 items per
 * call and count each item against the key's daily integration quota.
 */
class EolClient
{
    public const BATCH = 100;

    /** largest response body accepted (100 results are far below this) */
    public const MAX_BODY = 2_000_000;

    private ClientInterface $http;

    /** @var callable(int):void */
    private $sleeper;

    public function __construct(
        private string $apiKey,
        private string $baseUrl = 'https://eol.network',
        ?ClientInterface $http = null,
        ?callable $sleeper = null,
        private int $maxRetryAfter = 60,
    ) {
        $this->http = $http ?? new Client(['timeout' => 30, 'connect_timeout' => 10]);
        $this->sleeper = $sleeper ?? fn (int $s) => sleep($s);
    }

    /**
     * @param  array<int, array{q: string, vendor?: ?string, ref?: mixed}>  $queries  at most 100
     * @return array<int, array<string, mixed>> one result row per query, in order
     */
    public function match(array $queries): array
    {
        $this->assertBatch($queries);
        $body = $this->post('/api/v1/integrations/match', ['queries' => array_values($queries)]);
        $data = $body['data'] ?? null;
        if (! is_array($data) || count($data) !== count($queries)) {
            throw new EolApiException('unexpected match response: result count does not match query count', 'bad_response');
        }

        return array_values($data);
    }

    /**
     * @param  array<int, array{vendor_slug: string, product_id: string}>  $products  at most 100
     * @return array<int, array<string, mixed>>
     */
    public function kevLookup(array $products): array
    {
        $this->assertBatch($products);
        $body = $this->post('/api/v1/integrations/kev/lookup', ['products' => array_values($products)]);
        $data = $body['data'] ?? null;
        if (! is_array($data) || count($data) !== count($products)) {
            throw new EolApiException('unexpected kev response: result count does not match product count', 'bad_response');
        }

        return array_values($data);
    }

    private function assertBatch(array $items): void
    {
        if (count($items) < 1 || count($items) > self::BATCH) {
            throw new \InvalidArgumentException('batch must hold 1-' . self::BATCH . ' items');
        }
    }

    /** @return array<string, mixed> */
    private function post(string $path, array $payload): array
    {
        $retried = false;
        while (true) {
            try {
                $resp = $this->http->request('POST', rtrim($this->baseUrl, '/') . $path, [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $this->apiKey,
                        'Accept' => 'application/json',
                        'User-Agent' => Plugin::userAgent(),
                    ],
                    'json' => $payload,
                    'http_errors' => false,
                ]);
            } catch (ConnectException|RequestException $e) {
                throw new EolApiException('could not reach eol.network: ' . $e->getMessage(), 'network', 0, $e);
            }

            $status = $resp->getStatusCode();
            if ($status === 200) {
                $json = json_decode($this->body($resp), true, 32);
                if (! is_array($json)) {
                    throw new EolApiException('eol.network returned a non-JSON body', 'bad_response', 200);
                }

                return $json;
            }

            if ($status === 429 && ! $retried) {
                $wait = $this->retryAfter($resp);
                if ($wait !== null && $wait <= $this->maxRetryAfter) {
                    ($this->sleeper)($wait);
                    $retried = true;
                    continue;
                }
            }

            throw $this->errorFor($resp);
        }
    }

    private function body(ResponseInterface $resp): string
    {
        $body = Utils::copyToString($resp->getBody(), self::MAX_BODY + 1);
        if (strlen($body) > self::MAX_BODY) {
            throw new EolApiException('eol.network response too large', 'bad_response', $resp->getStatusCode());
        }

        return $body;
    }

    private function retryAfter(ResponseInterface $resp): ?int
    {
        $h = trim($resp->getHeaderLine('Retry-After'));

        return ctype_digit($h) ? (int) $h : null;
    }

    private function errorFor(ResponseInterface $resp): EolApiException
    {
        $status = $resp->getStatusCode();
        $json = json_decode($this->body($resp), true, 32);
        $code = is_array($json) && is_string($json['error']['code'] ?? null) ? mb_substr($json['error']['code'], 0, 64) : null;
        $msg = is_array($json) && is_string($json['error']['message'] ?? null) ? mb_substr($json['error']['message'], 0, 200) : null;

        $kind = match (true) {
            $status === 401, $status === 403 => 'auth',
            $status === 429 => 'rate_limited',
            $status >= 500 => 'server',
            default => 'http',
        };

        return new EolApiException(
            sprintf('eol.network returned HTTP %d%s', $status, $msg ? ": $msg" : ($code ? " ($code)" : '')),
            $kind,
            $status,
        );
    }
}
