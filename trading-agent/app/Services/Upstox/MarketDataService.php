<?php

namespace App\Services\Upstox;

use App\Models\Candle;
use App\Models\WatchlistItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Candle + quote retrieval. Upstox returns candles newest-first as
 * [timestamp, open, high, low, close, volume, open_interest]; we normalise
 * them to oldest-first rows in the candles table.
 */
class MarketDataService
{
    public function __construct(private readonly UpstoxClient $client) {}

    /**
     * Pull today's intraday candles for an instrument and upsert them.
     *
     * @return int number of candles written
     */
    public function syncIntradayCandles(WatchlistItem $item, ?string $interval = null): int
    {
        $interval = $interval ?: config('trading.strategy.candle_interval');

        $response = $this->client->get(
            sprintf('historical-candle/intraday/%s/%s', $item->instrument_key, $interval)
        );

        return $this->persist($item->symbol, $interval, $response['data']['candles'] ?? []);
    }

    /**
     * Pull a date range of historical candles (used to warm up indicators
     * before the session starts, and for backtests).
     */
    public function syncHistoricalCandles(
        WatchlistItem $item,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?string $interval = null,
    ): int {
        $interval = $interval ?: config('trading.strategy.candle_interval');

        $response = $this->client->get(sprintf(
            'historical-candle/%s/%s/%s/%s',
            $item->instrument_key,
            $interval,
            $to->toDateString(),
            $from->toDateString(),
        ));

        return $this->persist($item->symbol, $interval, $response['data']['candles'] ?? []);
    }

    /**
     * Last traded price per instrument key.
     *
     * @param  array<int, string>  $instrumentKeys
     * @return array<string, float> keyed by instrument key
     */
    public function lastTradedPrices(array $instrumentKeys): array
    {
        if ($instrumentKeys === []) {
            return [];
        }

        $prices = [];

        // Upstox caps the number of instruments per quote call.
        foreach (array_chunk(array_values(array_unique($instrumentKeys)), 100) as $chunk) {
            $response = $this->client->get('market-quote/ltp', [
                'instrument_key' => implode(',', $chunk),
            ]);

            foreach ($response['data'] ?? [] as $payload) {
                $key = $payload['instrument_key'] ?? null;

                if ($key !== null && isset($payload['last_price'])) {
                    $prices[$key] = (float) $payload['last_price'];
                }
            }
        }

        return $prices;
    }

    /**
     * Oldest-first candle series straight from the local store.
     *
     * @return Collection<int, Candle>
     */
    public function series(string $symbol, ?string $interval = null, int $limit = 200): Collection
    {
        $interval = $interval ?: config('trading.strategy.candle_interval');

        return Candle::query()
            ->where('symbol', $symbol)
            ->where('interval', $interval)
            ->orderByDesc('opened_at')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();
    }

    /**
     * @param  array<int, array<int, mixed>>  $candles
     */
    private function persist(string $symbol, string $interval, array $candles): int
    {
        $rows = [];
        $now = now();

        foreach ($candles as $candle) {
            if (count($candle) < 6) {
                continue;
            }

            $rows[] = [
                'symbol' => $symbol,
                'interval' => $interval,
                'opened_at' => CarbonImmutable::parse($candle[0])->utc()->toDateTimeString(),
                'open' => (float) $candle[1],
                'high' => (float) $candle[2],
                'low' => (float) $candle[3],
                'close' => (float) $candle[4],
                'volume' => (int) $candle[5],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows === []) {
            return 0;
        }

        // The in-progress candle keeps changing, so upsert rather than insert.
        foreach (array_chunk($rows, 500) as $chunk) {
            Candle::upsert(
                $chunk,
                ['symbol', 'interval', 'opened_at'],
                ['open', 'high', 'low', 'close', 'volume', 'updated_at'],
            );
        }

        return count($rows);
    }
}
