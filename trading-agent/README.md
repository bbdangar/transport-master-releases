# AI Trading Agent (Laravel + Upstox)

Monitors the Nifty 100, looks for consolidation breakouts confirmed by RSI and
volume, and routes orders through Upstox — **in paper-trading mode by default**.

> Ships with `TRADING_PAPER_MODE=true`. Nothing reaches the broker until that
> flag is flipped, and it should stay on until a paper run has been reviewed.

## Setup

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan db:seed --class=Database\\Seeders\\WatchlistSeeder   # Nifty 100 symbols
```

Fill in the Upstox credentials in `.env` (`UPSTOX_CLIENT_ID`,
`UPSTOX_CLIENT_SECRET`, `UPSTOX_REDIRECT_URI` — the redirect URI must match the
one registered on the Upstox developer console exactly).

Then resolve broker instrument keys and authorise:

```bash
php artisan watchlist:resolve-instruments   # maps symbols -> NSE_EQ|INE... keys
php artisan broker:refresh-token            # prints a login URL, takes the ?code=
```

## Daily operation

Upstox access tokens die every day at 03:30 IST and **cannot be refreshed
silently** — someone has to log in through the browser. Either run
`php artisan broker:refresh-token` before the open, or hit
`/broker/upstox/redirect` from the dashboard.

Two long-running processes:

```bash
php artisan schedule:work        # or a system cron running schedule:run every minute
php artisan queue:work           # order placement — signals stall without this
```

Use Supervisor (or Horizon, if you add Redis) to keep the queue worker alive.

## Commands

| Command | What it does |
| --- | --- |
| `broker:refresh-token` | Upstox OAuth; `--url`, `--code=`, `--token=` |
| `watchlist:resolve-instruments` | Fills instrument keys from the Upstox instrument master |
| `market:sync-candles` | Fetches OHLCV; `--days=N` backfills, `--symbol=`, `--force` |
| `strategy:scan` | Runs the strategy; `--dry` prints hits without recording |
| `trading:sync-positions` | Marks positions to market, exits on stop/target |
| `trading:eod` | Squares off and logs the daily summary |
| `trading:kill` / `trading:kill --resume` | Kill switch |
| `trading:status` | Mode, kill switch, token validity, today's activity |

## Schedule

Defined in `routes/console.php`, all fenced to weekdays and IST session hours:

- `market:sync-candles` and `strategy:scan` every 5 minutes, 09:15–15:30
- `trading:sync-positions` every minute during the session
- `trading:eod` at 15:25
- weekly prune of candles older than 90 days

Each command re-checks the market clock itself, so a stray manual run outside
the session does nothing (`--force` overrides).

## Dashboard

`/dashboard` — day P&L, open positions with live LTP, closed trades, the signal
log (taken *and* skipped, with the reason), the order audit log, token status,
and the kill switch. `/dashboard/signals` is the filterable full log.

There is no user auth scaffolding: set `TRADING_DASHBOARD_TOKEN` and reach it as
`/dashboard?token=...` (remembered in the session). Outside `local`/`testing`
the token is **required**. Replace `DashboardAccess` with real auth
(Breeze/Fortify) before more than one person uses it.

## Strategy

Reading the candle series oldest-first, the last candle is the potential
breakout and the previous `consolidation_lookback` candles are the base:

1. base range `(high - low) / low` within `consolidation_max_range_percent`
2. close beyond the base edge by `breakout_buffer_percent`
3. breakout volume ≥ `volume_multiplier` × the base's average volume
4. RSI(14) inside a momentum-but-not-exhausted band

Stop sits `stop_buffer_percent` past the far side of the base; target is
`reward_risk_ratio` × the stop distance. Confidence is a 0–1 blend of the
volume surge (40%), base tightness (30%) and RSI position in its band (30%);
anything under `min_confidence` is logged as skipped rather than traded.

Every parameter is in `config/trading.php` and env-overridable. Shorts are off
by default (`TRADING_ALLOW_SHORTS`).

RSI/ATR/SMA are computed in pure PHP (`app/Services/Strategy/Indicators.php`) —
the maths is Wilder smoothing and means, so a Python/TA-Lib sidecar would add a
network hop for no accuracy gain. Revisit if the strategy needs exotic studies.

## Safety rails

- **Paper mode** — `TRADING_PAPER_MODE=true` simulates every order, still
  writing `trades` and `order_audit_logs` so a paper run reads like a real one
- **Daily loss limit** — `TRADING_MAX_DAILY_LOSS`; breaching it trips the kill
  switch for the rest of the day, and it lifts by itself the next trading day
- **Concurrency cap** — `TRADING_MAX_CONCURRENT`, plus one position per symbol
- **Position caps** — risk-based or fixed sizing, clipped by
  `TRADING_MAX_POSITION_VALUE`
- **Entry cutoff** — no new entries after `TRADING_LAST_ENTRY` (15:00)
- **Kill switch** — dashboard button and `php artisan trading:kill`; it stops
  *new* entries and leaves open positions alone (square off with `trading:eod`)
- **Audit log** — every order attempt, success or failure, with request and
  response bodies

All of it lives in `app/Services/Risk/RiskManager.php`; nothing places an order
without an `allow()` from `RiskManager::check()`.

## Going live

1. Paper trade for at least 1–2 weeks and review the signal log — especially the
   skipped signals, which show where the rails are binding
2. Confirm the sizing and loss limits against real capital
3. Set `TRADING_PAPER_MODE=false`, and start with a small
   `TRADING_MAX_POSITION_VALUE`

## Tests

```bash
./vendor/bin/phpunit      # 93 tests
./vendor/bin/pint         # style
```

Strategy logic is tested against hand-built OHLCV sequences; broker calls are
tested with `Http::fake()`. No test touches a live API.

## Known gaps

- **Groww** is not implemented — `config/trading.groww` is a placeholder. A
  second broker means extracting a gateway contract behind `OrderService` /
  `MarketDataService`.
- **Fills are assumed at the signal price.** Market orders slip; live runs
  should reconcile `entry_price` from the broker's order/trade book (Upstox
  `GET /order/details`) rather than trusting the signal price.
- **Stops are software-side.** Exits are driven by `trading:sync-positions`
  every minute — a real bracket/SL order at the broker would survive this app
  being down.
- **The Nifty 100 CSV is a point-in-time snapshot** and index composition
  changes; re-seed periodically. `watchlist:resolve-instruments` reports any
  symbol it cannot match.
- **No backtester yet.** The `signals` and `candles` tables carry everything a
  backtest needs; the runner itself is not built.
