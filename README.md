# Transport Master — Releases

Public distribution channel for the **Transport Master** desktop app: Windows
installers plus the `electron-updater` feed (`latest.yml` + block maps).

Binaries only — the application source lives in a separate private repository.
Releases here are published automatically by CI on each version tag.

**Download the latest version:**
https://github.com/bbdangar/transport-master-releases/releases/latest
---

## `trading-agent/`

Unrelated to the Transport Master binaries above: a Laravel application that
scans the Nifty 100 for consolidation breakouts and routes orders through
Upstox (paper-trading mode by default). See
[`trading-agent/README.md`](trading-agent/README.md).
