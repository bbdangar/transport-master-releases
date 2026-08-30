@extends('layouts.trading')

@section('title', 'Trading Dashboard')

@section('badges')
    <span class="pill {{ $paperMode ? 'warn' : 'off' }}">{{ $paperMode ? 'PAPER' : 'LIVE' }}</span>
    <span class="pill {{ $autoTradingEnabled ? 'on' : 'off' }}">
        auto-trading {{ $autoTradingEnabled ? 'on' : 'halted' }}
    </span>
    <span class="pill {{ $marketOpen ? 'on' : '' }}">market {{ $marketOpen ? 'open' : 'closed' }}</span>
@endsection

@section('content')
    @php $dayPnl = $realisedToday + $unrealised; @endphp

    <div class="grid">
        <div class="card">
            <h3>Day P&amp;L</h3>
            <div class="value {{ $dayPnl >= 0 ? 'up' : 'down' }}">₹{{ number_format($dayPnl, 2) }}</div>
            <div class="muted">realised ₹{{ number_format($realisedToday, 2) }} ·
                unrealised ₹{{ number_format($unrealised, 2) }}</div>
        </div>
        <div class="card">
            <h3>Open positions</h3>
            <div class="value">{{ $openTrades->count() }} <span class="muted">/ {{ $maxConcurrent }}</span></div>
        </div>
        <div class="card">
            <h3>Daily loss limit</h3>
            <div class="value">₹{{ number_format($maxDailyLoss, 0) }}</div>
            <div class="muted">{{ $dayPnl <= -abs($maxDailyLoss) ? 'BREACHED' : 'within limit' }}</div>
        </div>
        <div class="card">
            <h3>Broker token</h3>
            @if ($token === null)
                <div class="value down">missing</div>
                <div class="muted"><a href="{{ route('broker.upstox.redirect') }}">Authorise Upstox</a></div>
            @elseif ($token->isExpired())
                <div class="value down">expired</div>
                <div class="muted"><a href="{{ route('broker.upstox.redirect') }}">Re-authorise</a></div>
            @else
                <div class="value {{ $token->expiresSoon() ? 'down' : 'up' }}">
                    {{ $token->expiresSoon() ? 'expiring' : 'valid' }}
                </div>
                <div class="muted">until {{ $token->expires_at->toDayDateTimeString() }}</div>
            @endif
        </div>
        <div class="card">
            <h3>Kill switch</h3>
            <form method="POST" action="{{ route('trading.auto-trading') }}">
                @csrf
                <input type="hidden" name="enable" value="{{ $autoTradingEnabled ? 0 : 1 }}">
                <button type="submit" class="{{ $autoTradingEnabled ? 'danger' : 'go' }}">
                    {{ $autoTradingEnabled ? 'Halt trading' : 'Resume trading' }}
                </button>
            </form>
            @if (! $autoTradingEnabled && $state->disabled_reason)
                <div class="muted" style="margin-top:8px">
                    halted: {{ $state->disabled_reason }}
                    @if ($state->disabled_at) ({{ $state->disabled_at->diffForHumans() }}) @endif
                </div>
            @endif
        </div>
    </div>

    <div class="section">
        <h2>Open positions</h2>
        <table>
            <thead>
            <tr>
                <th>Symbol</th><th>Side</th><th class="num">Qty</th><th class="num">Entry</th>
                <th class="num">LTP</th><th class="num">Stop</th><th class="num">Target</th>
                <th class="num">Unrealised</th><th>Placed</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($openTrades as $trade)
                @php
                    $ltp = $prices[$trade->symbol] ?? null;
                    $pnl = $ltp !== null ? $trade->unrealisedPnl($ltp) : null;
                @endphp
                <tr>
                    <td>{{ $trade->symbol }}</td>
                    <td>{{ $trade->side }}</td>
                    <td class="num">{{ $trade->quantity }}</td>
                    <td class="num">{{ $trade->entry_price !== null ? number_format($trade->entry_price, 2) : '—' }}</td>
                    <td class="num">{{ $ltp !== null ? number_format($ltp, 2) : '—' }}</td>
                    <td class="num">{{ $trade->stop_loss !== null ? number_format($trade->stop_loss, 2) : '—' }}</td>
                    <td class="num">{{ $trade->target !== null ? number_format($trade->target, 2) : '—' }}</td>
                    <td class="num {{ $pnl === null ? 'muted' : ($pnl >= 0 ? 'up' : 'down') }}">
                        {{ $pnl === null ? '—' : number_format($pnl, 2) }}
                    </td>
                    <td class="muted">{{ $trade->placed_at?->diffForHumans() ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty">No open positions.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="section">
        <h2>Closed today</h2>
        <table>
            <thead>
            <tr>
                <th>Symbol</th><th>Side</th><th class="num">Qty</th><th class="num">Entry</th>
                <th class="num">Exit</th><th>Reason</th><th class="num">P&amp;L</th><th>Closed</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($closedToday as $trade)
                <tr>
                    <td>{{ $trade->symbol }}</td>
                    <td>{{ $trade->side }}</td>
                    <td class="num">{{ $trade->quantity }}</td>
                    <td class="num">{{ number_format((float) $trade->entry_price, 2) }}</td>
                    <td class="num">{{ number_format((float) $trade->exit_price, 2) }}</td>
                    <td class="muted">{{ $trade->exit_reason }}</td>
                    <td class="num {{ $trade->pnl >= 0 ? 'up' : 'down' }}">{{ number_format($trade->pnl, 2) }}</td>
                    <td class="muted">{{ $trade->closed_at?->format('H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty">Nothing closed today.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="section">
        <h2>Recent signals · <a href="{{ route('trading.signals') }}">see all</a></h2>
        <table>
            <thead>
            <tr>
                <th>Time</th><th>Symbol</th><th>Dir</th><th class="num">Entry</th><th class="num">Stop</th>
                <th class="num">Target</th><th class="num">RSI</th><th class="num">Vol×</th>
                <th class="num">Conf</th><th>Status</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($recentSignals as $signal)
                <tr>
                    <td class="muted">{{ $signal->generated_at?->format('d M H:i') }}</td>
                    <td>{{ $signal->symbol }}</td>
                    <td class="{{ $signal->isLong() ? 'up' : 'down' }}">{{ $signal->direction }}</td>
                    <td class="num">{{ number_format($signal->entry_price, 2) }}</td>
                    <td class="num">{{ number_format($signal->stop_loss, 2) }}</td>
                    <td class="num">{{ number_format($signal->target, 2) }}</td>
                    <td class="num">{{ $signal->rsi }}</td>
                    <td class="num">{{ $signal->volume_ratio }}</td>
                    <td class="num">{{ $signal->confidence }}</td>
                    <td class="muted">
                        {{ $signal->status }}@if ($signal->skip_reason) <span class="muted">({{ $signal->skip_reason }})</span>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty">No signals yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="section">
        <h2>Order audit log</h2>
        <table>
            <thead>
            <tr><th>Time</th><th>Action</th><th>Symbol</th><th>Mode</th><th>Result</th><th>Message</th></tr>
            </thead>
            <tbody>
            @forelse ($recentAudit as $log)
                <tr>
                    <td class="muted">{{ $log->created_at->format('d M H:i:s') }}</td>
                    <td>{{ $log->action }}</td>
                    <td>{{ $log->symbol ?? '—' }}</td>
                    <td class="muted">{{ $log->is_paper ? 'paper' : 'live' }}</td>
                    <td class="{{ $log->successful ? 'up' : 'down' }}">{{ $log->successful ? 'ok' : 'failed' }}</td>
                    <td class="muted">{{ $log->message ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">No order attempts logged.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
