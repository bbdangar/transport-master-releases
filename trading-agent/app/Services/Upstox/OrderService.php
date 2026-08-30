<?php

namespace App\Services\Upstox;

use App\Exceptions\BrokerException;
use App\Models\OrderAuditLog;
use App\Models\Trade;
use App\Services\Trading\OrderRequest;
use Illuminate\Support\Str;

/**
 * Order placement against Upstox, with a paper-trading short circuit.
 *
 * When trading.paper_trading is true no HTTP call is made: the order is
 * simulated, given a paper- order id, and written to the audit log exactly
 * like a live one so a paper run reads the same as a real one.
 */
class OrderService
{
    public function __construct(private readonly UpstoxClient $client) {}

    public function isPaperMode(): bool
    {
        return (bool) config('trading.paper_trading');
    }

    /**
     * @return array{order_id: string, paper: bool, raw: array}
     */
    public function place(OrderRequest $request, ?Trade $trade = null): array
    {
        $payload = $request->toUpstoxPayload();

        if ($this->isPaperMode()) {
            $simulated = [
                'status' => 'success',
                'data' => ['order_id' => 'paper-'.Str::lower(Str::ulid())],
                'simulated' => true,
            ];

            $this->audit('place', $request->symbol, $payload, $simulated, true, 'Simulated (paper mode)', $trade);

            return ['order_id' => $simulated['data']['order_id'], 'paper' => true, 'raw' => $simulated];
        }

        try {
            $response = $this->client->post('order/place', $payload);
        } catch (BrokerException $e) {
            $this->audit('place', $request->symbol, $payload, $e->response, false, $e->getMessage(), $trade);

            throw $e;
        }

        $orderId = $response['data']['order_id'] ?? null;

        if ($orderId === null) {
            $this->audit('place', $request->symbol, $payload, $response, false, 'Broker returned no order id', $trade);

            throw new BrokerException('Upstox accepted the request but returned no order id', $response);
        }

        $this->audit('place', $request->symbol, $payload, $response, true, 'Order placed', $trade);

        return ['order_id' => (string) $orderId, 'paper' => false, 'raw' => $response];
    }

    public function modify(string $orderId, array $changes, ?Trade $trade = null): array
    {
        $payload = array_merge(['order_id' => $orderId], $changes);

        if ($this->isPaperMode()) {
            $simulated = ['status' => 'success', 'data' => ['order_id' => $orderId], 'simulated' => true];
            $this->audit('modify', $trade?->symbol, $payload, $simulated, true, 'Simulated (paper mode)', $trade);

            return $simulated;
        }

        try {
            $response = $this->client->put('order/modify', $payload);
        } catch (BrokerException $e) {
            $this->audit('modify', $trade?->symbol, $payload, $e->response, false, $e->getMessage(), $trade);

            throw $e;
        }

        $this->audit('modify', $trade?->symbol, $payload, $response, true, 'Order modified', $trade);

        return $response;
    }

    public function cancel(string $orderId, ?Trade $trade = null): array
    {
        $payload = ['order_id' => $orderId];

        if ($this->isPaperMode()) {
            $simulated = ['status' => 'success', 'data' => ['order_id' => $orderId], 'simulated' => true];
            $this->audit('cancel', $trade?->symbol, $payload, $simulated, true, 'Simulated (paper mode)', $trade);

            return $simulated;
        }

        try {
            $response = $this->client->delete('order/cancel', $payload);
        } catch (BrokerException $e) {
            $this->audit('cancel', $trade?->symbol, $payload, $e->response, false, $e->getMessage(), $trade);

            throw $e;
        }

        $this->audit('cancel', $trade?->symbol, $payload, $response, true, 'Order cancelled', $trade);

        return $response;
    }

    /** Current broker-side state of an order. Paper orders report as complete. */
    public function status(string $orderId, ?Trade $trade = null): array
    {
        if ($this->isPaperMode()) {
            return [
                'status' => 'success',
                'data' => ['order_id' => $orderId, 'status' => 'complete'],
                'simulated' => true,
            ];
        }

        $response = $this->client->get('order/details', ['order_id' => $orderId]);

        $this->audit('status', $trade?->symbol, ['order_id' => $orderId], $response, true, null, $trade);

        return $response;
    }

    private function audit(
        string $action,
        ?string $symbol,
        array $request,
        ?array $response,
        bool $successful,
        ?string $message,
        ?Trade $trade,
    ): void {
        OrderAuditLog::create([
            'trade_id' => $trade?->id,
            'symbol' => $symbol,
            'broker' => config('trading.broker'),
            'action' => $action,
            'is_paper' => $this->isPaperMode(),
            'successful' => $successful,
            'message' => $message === null ? null : Str::limit($message, 250),
            'request' => $request,
            'response' => $response,
        ]);
    }
}
