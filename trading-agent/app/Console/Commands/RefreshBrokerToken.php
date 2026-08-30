<?php

namespace App\Console\Commands;

use App\Exceptions\BrokerException;
use App\Services\Upstox\UpstoxAuthService;
use Illuminate\Console\Command;

class RefreshBrokerToken extends Command
{
    protected $signature = 'broker:refresh-token
                            {--code= : Authorization code from the redirect URL}
                            {--token= : Paste an access token obtained elsewhere}
                            {--url : Only print the authorization URL}';

    protected $description = 'Re-authenticate with Upstox (tokens expire daily at 03:30 IST)';

    public function handle(UpstoxAuthService $auth): int
    {
        try {
            if ($this->option('token')) {
                $token = $auth->store($this->option('token'));
                $this->info('Token stored. Expires at '.$token->expires_at->toDateTimeString());

                return self::SUCCESS;
            }

            $url = $auth->authorizationUrl();

            if ($this->option('url')) {
                $this->line($url);

                return self::SUCCESS;
            }

            $code = $this->option('code');

            if (blank($code)) {
                // Upstox has no silent refresh: a human has to log in and the
                // redirect hands back a one-time ?code=.
                $this->line('1. Open this URL in a browser and log in to Upstox:');
                $this->newLine();
                $this->line($url);
                $this->newLine();
                $this->line('2. After the redirect, copy the "code" query parameter.');
                $code = $this->ask('Authorization code');
            }

            if (blank($code)) {
                $this->error('No authorization code provided.');

                return self::FAILURE;
            }

            $token = $auth->exchangeCodeForToken($code);

            $this->info('Access token stored. Expires at '.$token->expires_at->toDateTimeString());

            return self::SUCCESS;
        } catch (BrokerException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
