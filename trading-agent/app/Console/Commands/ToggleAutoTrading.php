<?php

namespace App\Console\Commands;

use App\Services\Risk\RiskManager;
use Illuminate\Console\Command;

class ToggleAutoTrading extends Command
{
    protected $signature = 'trading:kill
                            {--resume : Re-enable auto-trading instead of halting it}
                            {--reason=manual_kill_switch : Why trading is being halted}';

    protected $description = 'Kill switch — halt or resume automated trading immediately';

    public function handle(RiskManager $risk): int
    {
        if ($this->option('resume')) {
            $risk->enableAutoTrading();
            $this->info('Auto-trading ENABLED.');

            return self::SUCCESS;
        }

        $state = $risk->disableAutoTrading($this->option('reason'));

        $this->warn('Auto-trading DISABLED ('.$state->disabled_reason.').');
        $this->line('Open positions are untouched — square them off with: php artisan trading:eod');

        return self::SUCCESS;
    }
}
