@props(["title", "heading", "number", "business"])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #111827; margin: 0; background: #f3f4f6; font-size: 13px; line-height: 1.5; }
        .page { max-width: 820px; margin: 24px auto; background: #fff; padding: 48px 56px; box-shadow: 0 1px 3px rgba(0,0,0,.1); }
        .toolbar { max-width: 820px; margin: 24px auto 0; text-align: right; }
        .toolbar button { background: #111827; color: #fff; border: 0; border-radius: 6px; padding: 8px 16px; font-size: 13px; cursor: pointer; }
        header { display: flex; justify-content: space-between; gap: 24px; border-bottom: 2px solid #111827; padding-bottom: 16px; margin-bottom: 24px; }
        h1 { font-size: 20px; margin: 0 0 4px; letter-spacing: .02em; }
        h2 { font-size: 14px; margin: 24px 0 8px; text-transform: uppercase; letter-spacing: .04em; color: #374151; }
        .muted { color: #6b7280; }
        .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .box { border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px 16px; }
        .badge { display: inline-block; border-radius: 999px; padding: 2px 10px; font-size: 11px; font-weight: 600; background: #f3f4f6; }
        .warn { background: #fef3c7; color: #92400e; }
        .ok { background: #dcfce7; color: #166534; }
        .hash { font-family: ui-monospace, Menlo, monospace; font-size: 10px; color: #6b7280; word-break: break-all; }
        .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 48px; margin-top: 48px; text-align: center; }
        .sign .line { margin-top: 64px; border-top: 1px solid #111827; padding-top: 4px; }
        @media print { body { background: #fff; } .page { margin: 0; box-shadow: none; padding: 0; } .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar"><button onclick="window.print()">Cetak / Simpan PDF</button></div>
    <div class="page">
        <header>
            <div>
                <strong style="font-size: 15px">{{ $business['name'] ?: config('app.name') }}</strong>
                <div class="muted">{{ $business['address'] ?? '' }}</div>
                <div class="muted">
                    @if (! empty($business['email'])) {{ $business['email'] }} @endif
                    @if (! empty($business['phone'])) · {{ $business['phone'] }} @endif
                    @if (! empty($business['npwp'])) · NPWP {{ $business['npwp'] }} @endif
                </div>
            </div>
            <div class="right">
                <h1>{{ $heading }}</h1>
                <div>{{ $number }}</div>
            </div>
        </header>

        {{ $slot }}
    </div>
</body>
</html>
