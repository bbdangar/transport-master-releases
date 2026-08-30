<?php

namespace App\Services\Upstox;

use App\Exceptions\BrokerException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin HTTP wrapper around the Upstox v2 REST API. Every call goes through
 * here so auth headers, timeouts and error shaping stay in one place.
 */
class UpstoxClient
{
    public function __construct(private readonly UpstoxAuthService $auth) {}

    public function get(string $path, array $query = []): array
    {
        return $this->send('get', $path, $query);
    }

    public function post(string $path, array $payload = []): array
    {
        return $this->send('post', $path, $payload);
    }

    public function put(string $path, array $payload = []): array
    {
        return $this->send('put', $path, $payload);
    }

    public function delete(string $path, array $query = []): array
    {
        return $this->send('delete', $path, $query);
    }

    /** Unauthenticated form post — used only by the token exchange. */
    public function postForm(string $path, array $payload): array
    {
        $response = $this->baseRequest()
            ->asForm()
            ->post($this->url($path), $payload);

        return $this->handle($response, $path);
    }

    private function send(string $method, string $path, array $data): array
    {
        $response = $this->baseRequest()
            ->withToken($this->auth->accessToken())
            ->{$method}($this->url($path), $data);

        return $this->handle($response, $path);
    }

    private function baseRequest(): PendingRequest
    {
        return Http::acceptJson()
            ->timeout(config('trading.upstox.timeout'))
            ->retry(2, 250, throw: false);
    }

    private function url(string $path): string
    {
        return rtrim(config('trading.upstox.base_url'), '/').'/'.ltrim($path, '/');
    }

    private function handle(Response $response, string $path): array
    {
        $body = $response->json() ?? [];

        if ($response->failed() || ($body['status'] ?? null) === 'error') {
            throw new BrokerException(
                sprintf('Upstox %s failed: %s', $path, $this->errorMessage($body, $response)),
                is_array($body) ? $body : null,
                $response->status(),
            );
        }

        return is_array($body) ? $body : [];
    }

    private function errorMessage(mixed $body, Response $response): string
    {
        if (is_array($body) && isset($body['errors'][0]['message'])) {
            return (string) $body['errors'][0]['message'];
        }

        if (is_array($body) && isset($body['message'])) {
            return (string) $body['message'];
        }

        return 'HTTP '.$response->status();
    }
}
