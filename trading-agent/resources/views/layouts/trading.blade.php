<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Trading Agent')</title>
    <style>
        :root {
            --bg: #0f1115; --panel: #171a21; --line: #262b36;
            --text: #e6e9ef; --muted: #8b93a7;
            --up: #35c07f; --down: #e5534b; --accent: #4c8dff; --warn: #e0a33e;
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text);
               font: 14px/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; }
        a { color: var(--accent); text-decoration: none; }
        header { display: flex; align-items: center; gap: 16px; flex-wrap: wrap;
                 padding: 16px 24px; border-bottom: 1px solid var(--line); background: var(--panel); }
        header h1 { font-size: 16px; margin: 0; letter-spacing: .3px; }
        nav { display: flex; gap: 14px; margin-left: auto; }
        main { padding: 24px; max-width: 1280px; margin: 0 auto; }
        .grid { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); }
        .card { background: var(--panel); border: 1px solid var(--line); border-radius: 10px; padding: 16px; }
        .card h3 { margin: 0 0 6px; font-size: 12px; font-weight: 500; color: var(--muted);
                   text-transform: uppercase; letter-spacing: .6px; }
        .value { font-size: 22px; font-weight: 600; }
        .section { margin-top: 28px; }
        .section h2 { font-size: 14px; margin: 0 0 10px; color: var(--muted);
                      text-transform: uppercase; letter-spacing: .6px; }
        table { width: 100%; border-collapse: collapse; background: var(--panel);
                border: 1px solid var(--line); border-radius: 10px; overflow: hidden; }
        th, td { padding: 9px 12px; text-align: left; border-bottom: 1px solid var(--line); }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: .5px; color: var(--muted); }
        tr:last-child td { border-bottom: none; }
        td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; }
        .up { color: var(--up); } .down { color: var(--down); } .muted { color: var(--muted); }
        .pill { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px;
                border: 1px solid var(--line); background: #1e222b; }
        .pill.on { color: var(--up); border-color: rgba(53,192,127,.4); }
        .pill.off { color: var(--down); border-color: rgba(229,83,75,.4); }
        .pill.warn { color: var(--warn); border-color: rgba(224,163,62,.4); }
        button { font: inherit; padding: 8px 14px; border-radius: 8px; cursor: pointer;
                 border: 1px solid var(--line); background: #1e222b; color: var(--text); }
        button.danger { background: var(--down); border-color: var(--down); color: #fff; }
        button.go { background: var(--up); border-color: var(--up); color: #06210f; }
        .flash { margin-bottom: 16px; padding: 10px 14px; border-radius: 8px;
                 background: #1d2733; border: 1px solid var(--accent); }
        .empty { padding: 14px; color: var(--muted); }
        form.inline { display: inline; }
        .filters { display: flex; gap: 8px; margin-bottom: 12px; flex-wrap: wrap; }
        .filters input, .filters select { font: inherit; padding: 7px 10px; border-radius: 8px;
                 border: 1px solid var(--line); background: #1e222b; color: var(--text); }
    </style>
</head>
<body>
<header>
    <h1>Trading Agent</h1>
    @yield('badges')
    <nav>
        <a href="{{ route('trading.dashboard') }}">Dashboard</a>
        <a href="{{ route('trading.signals') }}">Signals</a>
    </nav>
</header>
<main>
    @if (session('status'))
        <div class="flash">{{ session('status') }}</div>
    @endif
    @yield('content')
</main>
</body>
</html>
