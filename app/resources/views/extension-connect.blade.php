<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Hubungkan ekstensi · {{ config('app.name') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #111827; margin: 0; background: #f3f4f6; font-size: 14px; line-height: 1.55; }
        main { max-width: 460px; margin: 60px auto; padding: 0 16px; }
        .card { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,.08); padding: 28px; }
        h1 { font-size: 19px; margin: 0 0 6px; }
        .muted { color: #6b7280; }
        ul { padding-left: 18px; margin: 14px 0; }
        .actions { display: flex; gap: 8px; margin-top: 20px; }
        button { border: 0; border-radius: 8px; padding: 10px 16px; font-size: 14px; cursor: pointer; }
        .primary { background: #111827; color: #fff; flex: 1; }
        .secondary { background: #e5e7eb; color: #111827; }
        .link { background: none; padding: 0; color: #2563eb; text-decoration: underline; font-size: 13px; }
    </style>
</head>
<body>
<main>
    <div class="card">
        <h1>Hubungkan ekstensi pelapor</h1>
        <p class="muted">Masuk sebagai <strong>{{ $user->name }}</strong> ({{ $user->email }}).</p>
        <form method="post" action="{{ route('ext.connect.switch') }}" style="margin:-6px 0 8px">
            @csrf
            <input type="hidden" name="redirect_uri" value="{{ $redirect_uri }}">
            <input type="hidden" name="state" value="{{ $state }}">
            <button type="submit" class="link">Bukan Anda? Ganti akun</button>
        </form>
        <p>Ekstensi Chrome akan bisa:</p>
        <ul>
            <li>melihat daftar proyek Anda;</li>
            <li>mengirim tiket beserta langkah dan screenshot atas nama Anda.</li>
        </ul>
        <p class="muted">Ekstensi tidak bisa menyetujui dokumen, membayar, atau mengubah data lain. Akses berlaku {{ \App\Http\Controllers\ExtensionConnectController::LifetimeDays }} hari dan bisa diputus dari ekstensi.</p>
        <form method="post" action="{{ route('ext.connect.store') }}" class="actions">
            @csrf
            <input type="hidden" name="redirect_uri" value="{{ $redirect_uri }}">
            <input type="hidden" name="state" value="{{ $state }}">
            <button type="button" class="secondary" onclick="window.close()">Batal</button>
            <button type="submit" class="primary">Izinkan</button>
        </form>
    </div>
</main>
</body>
</html>
