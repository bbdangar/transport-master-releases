@extends('layouts.trading')

@section('title', 'Signal log')

@section('content')
    <div class="section" style="margin-top:0">
        <h2>Signal log</h2>

        <form method="GET" class="filters">
            <input type="text" name="symbol" value="{{ request('symbol') }}" placeholder="Symbol">
            <select name="status">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
                @endforeach
            </select>
            <button type="submit">Filter</button>
            <a href="{{ route('trading.signals') }}"><button type="button">Reset</button></a>
        </form>

        <table>
            <thead>
            <tr>
                <th>Time</th><th>Symbol</th><th>Dir</th><th class="num">Entry</th><th class="num">Stop</th>
                <th class="num">Target</th><th class="num">Range</th><th class="num">RSI</th>
                <th class="num">Vol×</th><th class="num">Conf</th><th>Status</th><th>Reason</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($signals as $signal)
                <tr>
                    <td class="muted">{{ $signal->generated_at?->format('d M H:i') }}</td>
                    <td>{{ $signal->symbol }}</td>
                    <td class="{{ $signal->isLong() ? 'up' : 'down' }}">{{ $signal->direction }}</td>
                    <td class="num">{{ number_format($signal->entry_price, 2) }}</td>
                    <td class="num">{{ number_format($signal->stop_loss, 2) }}</td>
                    <td class="num">{{ number_format($signal->target, 2) }}</td>
                    <td class="num muted">
                        {{ number_format((float) $signal->range_low, 2) }}–{{ number_format((float) $signal->range_high, 2) }}
                    </td>
                    <td class="num">{{ $signal->rsi }}</td>
                    <td class="num">{{ $signal->volume_ratio }}</td>
                    <td class="num">{{ $signal->confidence }}</td>
                    <td>{{ $signal->status }}</td>
                    <td class="muted">{{ $signal->skip_reason ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="12" class="empty">No signals match this filter.</td></tr>
            @endforelse
            </tbody>
        </table>

        <div style="margin-top:14px">{{ $signals->links() }}</div>
    </div>
@endsection
