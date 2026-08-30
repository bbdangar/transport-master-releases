<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Active broker
    |--------------------------------------------------------------------------
    | Only "upstox" is implemented today. Groww is a planned second gateway.
    */

    'broker' => env('TRADING_BROKER', 'upstox'),

    /*
    |--------------------------------------------------------------------------
    | Paper trading
    |--------------------------------------------------------------------------
    | When true, orders are simulated and never sent to the broker. Every
    | simulated order is still written to trades + order_audit_logs so the
    | run can be reviewed exactly like a live one.
    */

    'paper_trading' => env('TRADING_PAPER_MODE', true),

    /*
    |--------------------------------------------------------------------------
    | Market session (IST)
    |--------------------------------------------------------------------------
    */

    'timezone' => env('TRADING_TIMEZONE', 'Asia/Kolkata'),
    'session' => [
        'open' => env('TRADING_SESSION_OPEN', '09:15'),
        'close' => env('TRADING_SESSION_CLOSE', '15:30'),
        // No new entries after this time; the EOD job still runs after close.
        'last_entry' => env('TRADING_LAST_ENTRY', '15:00'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Risk rules
    |--------------------------------------------------------------------------
    */

    'risk' => [
        // Total capital the agent is allowed to deploy (INR).
        'capital' => (float) env('TRADING_CAPITAL', 100000),

        // 'percent' sizes each trade as a % of capital risked against the
        // stop-loss distance; 'fixed' spends a flat rupee amount per trade.
        'sizing_mode' => env('TRADING_SIZING_MODE', 'percent'),
        'risk_percent_per_trade' => (float) env('TRADING_RISK_PERCENT', 1.0),
        'fixed_amount_per_trade' => (float) env('TRADING_FIXED_AMOUNT', 10000),

        // Hard ceiling on the notional value of a single position (INR).
        'max_position_value' => (float) env('TRADING_MAX_POSITION_VALUE', 25000),

        'max_concurrent_positions' => (int) env('TRADING_MAX_CONCURRENT', 5),

        // Realised + unrealised loss (INR, positive number) that trips the
        // auto kill-switch for the rest of the day.
        'max_daily_loss' => (float) env('TRADING_MAX_DAILY_LOSS', 3000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Strategy parameters
    |--------------------------------------------------------------------------
    */

    'strategy' => [
        'candle_interval' => env('TRADING_CANDLE_INTERVAL', '15minute'),

        // Number of candles that must form the consolidation base.
        'consolidation_lookback' => (int) env('TRADING_CONSOLIDATION_LOOKBACK', 12),
        // Max (high-low)/low of the base, as a percentage, to call it tight.
        'consolidation_max_range_percent' => (float) env('TRADING_CONSOLIDATION_MAX_RANGE', 3.0),
        // Breakout candle must close this far beyond the base high/low.
        'breakout_buffer_percent' => (float) env('TRADING_BREAKOUT_BUFFER', 0.15),

        'rsi_period' => (int) env('TRADING_RSI_PERIOD', 14),
        'rsi_long_min' => (float) env('TRADING_RSI_LONG_MIN', 55),
        'rsi_long_max' => (float) env('TRADING_RSI_LONG_MAX', 78),
        'rsi_short_max' => (float) env('TRADING_RSI_SHORT_MAX', 45),
        'rsi_short_min' => (float) env('TRADING_RSI_SHORT_MIN', 22),

        // Breakout candle volume must be this multiple of the average volume
        // over the consolidation window.
        'volume_multiplier' => (float) env('TRADING_VOLUME_MULTIPLIER', 1.5),

        // Stop-loss sits just past the opposite side of the base.
        'stop_buffer_percent' => (float) env('TRADING_STOP_BUFFER', 0.2),
        // Target = stop distance * this multiple.
        'reward_risk_ratio' => (float) env('TRADING_REWARD_RISK', 2.0),

        // Allow short signals (needs a broker/product that permits shorting).
        'allow_shorts' => (bool) env('TRADING_ALLOW_SHORTS', false),

        // Minimum confidence (0-1) required before a signal is routed to
        // execution; lower-scoring signals are logged as skipped.
        'min_confidence' => (float) env('TRADING_MIN_CONFIDENCE', 0.6),
    ],

    /*
    |--------------------------------------------------------------------------
    | Order defaults
    |--------------------------------------------------------------------------
    */

    'order' => [
        'product' => env('TRADING_PRODUCT', 'I'),      // I = intraday, D = delivery
        'order_type' => env('TRADING_ORDER_TYPE', 'MARKET'),
        'validity' => env('TRADING_VALIDITY', 'DAY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard access
    |--------------------------------------------------------------------------
    | The dashboard carries the kill switch, so it must not be open to the
    | internet. Set a token and reach it as /dashboard?token=... (it is then
    | remembered in the session). Outside local/testing a token is required.
    */

    'dashboard' => [
        'token' => env('TRADING_DASHBOARD_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Upstox
    |--------------------------------------------------------------------------
    */

    'upstox' => [
        'base_url' => env('UPSTOX_BASE_URL', 'https://api.upstox.com/v2'),
        'client_id' => env('UPSTOX_CLIENT_ID'),
        'client_secret' => env('UPSTOX_CLIENT_SECRET'),
        'redirect_uri' => env('UPSTOX_REDIRECT_URI'),
        'timeout' => (int) env('UPSTOX_TIMEOUT', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Groww (not implemented — placeholder for the second gateway)
    |--------------------------------------------------------------------------
    */

    'groww' => [
        'base_url' => env('GROWW_BASE_URL', 'https://api.groww.in/v1'),
        'api_key' => env('GROWW_API_KEY'),
        'api_secret' => env('GROWW_API_SECRET'),
    ],
];
