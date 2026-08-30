<?php

namespace App\Services\Upstox;

use App\Exceptions\BrokerException;
use App\Models\BrokerToken;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Upstox OAuth. Access tokens expire daily (~03:30 IST), and Upstox has no
 * silent refresh: a human has to open the authorization URL and log in. The
 * artisan command broker:refresh-token walks through that flow.
 */
class UpstoxAuthService
{
    public const BROKER = 'upstox';

    /** URL the user opens in a browser to authorise the app. */
    public function authorizationUrl(?string $state = null): string
    {
        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $this->requireConfig('client_id'),
            'redirect_uri' => $this->requireConfig('redirect_uri'),
            'state' => $state ?: Str::random(16),
        ]);

        return rtrim(config('trading.upstox.base_url'), '/')
            .'/login/authorization/dialog?'.$query;
    }

    /** Exchange the ?code= from the redirect for an access token and store it. */
    public function exchangeCodeForToken(string $code): BrokerToken
    {
        $response = Http::acceptJson()
            ->timeout(config('trading.upstox.timeout'))
            ->asForm()
            ->post(rtrim(config('trading.upstox.base_url'), '/').'/login/authorization/token', [
                'code' => $code,
                'client_id' => $this->requireConfig('client_id'),
                'client_secret' => $this->requireConfig('client_secret'),
                'redirect_uri' => $this->requireConfig('redirect_uri'),
                'grant_type' => 'authorization_code',
            ]);

        $body = $response->json() ?? [];

        if ($response->failed() || empty($body['access_token'])) {
            throw new BrokerException(
                'Upstox token exchange failed: '.($body['errors'][0]['message'] ?? $body['message'] ?? 'HTTP '.$response->status()),
                is_array($body) ? $body : null,
                $response->status(),
            );
        }

        return $this->store($body['access_token'], $body['user_id'] ?? null);
    }

    public function store(string $accessToken, ?string $userIdentifier = null): BrokerToken
    {
        return BrokerToken::updateOrCreate(
            ['broker' => self::BROKER],
            [
                'access_token' => $accessToken,
                'user_identifier' => $userIdentifier,
                'expires_at' => $this->nextExpiry(),
            ],
        );
    }

    public function token(): ?BrokerToken
    {
        return BrokerToken::where('broker', self::BROKER)->latest('id')->first();
    }

    public function hasValidToken(): bool
    {
        $token = $this->token();

        return $token !== null && ! $token->isExpired();
    }

    public function accessToken(): string
    {
        $token = $this->token();

        if ($token === null) {
            throw new BrokerException('No Upstox token stored. Run: php artisan broker:refresh-token');
        }

        if ($token->isExpired()) {
            throw new BrokerException('Upstox token expired at '.$token->expires_at->toDateTimeString().'. Run: php artisan broker:refresh-token');
        }

        return $token->access_token;
    }

    /**
     * Upstox invalidates tokens daily at 03:30 IST, so that is the effective
     * expiry regardless of when the token was issued.
     */
    public function nextExpiry(): CarbonImmutable
    {
        $tz = config('trading.timezone');
        $now = CarbonImmutable::now($tz);
        $expiry = $now->setTime(3, 30);

        if ($now->greaterThanOrEqualTo($expiry)) {
            $expiry = $expiry->addDay();
        }

        return $expiry->setTimezone(config('app.timezone'));
    }

    private function requireConfig(string $key): string
    {
        $value = config("trading.upstox.$key");

        if (blank($value)) {
            throw new BrokerException("Missing Upstox config value: trading.upstox.$key");
        }

        return $value;
    }
}
