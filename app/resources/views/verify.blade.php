@php
    use App\Services\Sealing;

    $name = $business['name'] ?? null ?: config('app.name');
    $states = [
        Sealing::Valid => ['Asli & utuh', 'Isi dokumen sama persis dengan saat diterbitkan, dan rantai versinya tidak terputus.', 'ok'],
        Sealing::ContentMismatch => ['Isi tidak cocok', 'Isi dokumen yang tersimpan sudah berbeda dari saat diterbitkan. Jangan jadikan dokumen ini pegangan; hubungi kami.', 'bad'],
        Sealing::ChainBroken => ['Rantai versi terputus', 'Ada versi sebelumnya yang hilang atau berubah. Hubungi kami untuk klarifikasi.', 'bad'],
        Sealing::NotSealed => ['Belum disegel', 'Dokumen ini belum final.', 'warn'],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Verifikasi dokumen · {{ $name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #111827; margin: 0; background: #f3f4f6; font-size: 14px; line-height: 1.55; }
        main { max-width: 640px; margin: 40px auto; padding: 0 16px; }
        .card { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,.08); padding: 28px; margin-bottom: 16px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        .muted { color: #6b7280; }
        form { display: flex; gap: 8px; margin-top: 16px; }
        input { flex: 1; min-width: 0; border: 1px solid #d1d5db; border-radius: 8px; padding: 10px 12px; font: 13px ui-monospace, Menlo, monospace; }
        button { background: #111827; color: #fff; border: 0; border-radius: 8px; padding: 10px 16px; font-size: 14px; cursor: pointer; }
        .status { border-radius: 10px; padding: 16px; margin-bottom: 20px; }
        .status strong { display: block; font-size: 17px; }
        .ok { background: #dcfce7; color: #166534; }
        .bad { background: #fee2e2; color: #991b1b; }
        .warn { background: #fef3c7; color: #92400e; }
        .none { background: #f3f4f6; color: #374151; }
        dl { display: grid; grid-template-columns: 160px 1fr; gap: 8px 16px; margin: 0; }
        dt { color: #6b7280; }
        dd { margin: 0; }
        .hash { font: 11px ui-monospace, Menlo, monospace; word-break: break-all; color: #374151; }
        .disclaimer { font-size: 12px; color: #6b7280; }
        @media (max-width: 520px) { dl { grid-template-columns: 1fr; gap: 2px; } dd { margin-bottom: 8px; } }
    </style>
</head>
<body>
<main>
    <div class="card">
        <h1>Verifikasi keaslian dokumen</h1>
        <div class="muted">{{ $name }} · tempel kode hash yang tertera di bagian bawah dokumen.</div>
        <form method="get" action="{{ route('verify.index') }}">
            <input name="hash" value="{{ $hash }}" placeholder="64 karakter, mis. 3f9a…" aria-label="Kode hash" required>
            <button type="submit">Periksa</button>
        </form>
    </div>

    @if ($hash !== null)
        <div class="card">
            @if ($result === null)
                <div class="status none">
                    <strong>Dokumen tidak ditemukan</strong>
                    Tidak ada dokumen tersegel dengan kode ini. Pastikan kode disalin lengkap, atau hubungi kami bila Anda menerima dokumen dengan kode tersebut.
                </div>
            @else
                @php [$label, $explain, $tone] = $states[$result['status']]; @endphp
                <div class="status {{ $tone }}">
                    <strong>{{ $label }}</strong>
                    {{ $explain }}
                </div>
                <dl>
                    <dt>Dokumen</dt><dd>{{ $result['document'] }}</dd>
                    <dt>Nomor / versi</dt><dd>{{ $result['number'] }}</dd>
                    <dt>Proyek</dt><dd>{{ $result['project'] }}</dd>
                    <dt>Klien</dt><dd>{{ $result['client'] }}</dd>
                    <dt>Tanggal</dt><dd>{{ $result['date']?->timezone(config('app.timezone'))->translatedFormat('d F Y H:i') ?? '—' }}</dd>
                    @foreach ($result['details'] as $term => $value)
                        <dt>{{ $term }}</dt><dd>{{ $value }}</dd>
                    @endforeach
                    @foreach ($result['hashes'] as $term => $value)
                        <dt>{{ $term }}</dt><dd class="hash">{{ $value }}</dd>
                    @endforeach
                </dl>
            @endif
        </div>
    @endif

    <p class="disclaimer">
        Pemeriksaan ini mencocokkan isi dokumen dengan sidik digital (SHA-256) yang dicatat saat dokumen disegel, dan memeriksa rantai antarversinya.
        Rantai ini dicatat oleh sistem kami sendiri, bukan oleh pihak ketiga, sehingga bukan bukti tanggal independen.
    </p>
</main>
</body>
</html>
