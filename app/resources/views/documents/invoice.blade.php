@php $rupiah = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.'); @endphp
<x-document :title="'Invoice '.($invoice->number ?? 'Draf')" heading="INVOICE" :number="$invoice->number ?? 'DRAF'" :business="$business">
    <div class="grid">
        <div class="box">
            <div class="muted">Ditagihkan kepada</div>
            <strong>{{ $invoice->project->client?->name }}</strong>
            <div class="muted">{{ $invoice->project->client?->address ?? '' }}</div>
            <div class="muted" style="margin-top: 6px">Proyek</div>
            <strong>{{ $invoice->project->name }}</strong> ({{ $invoice->project->code }})
        </div>
        <div class="box">
            <div class="muted">Tanggal</div>
            <strong>{{ $invoice->issued_at?->translatedFormat('d F Y') ?? '—' }}</strong>
            <div class="muted" style="margin-top: 6px">Jatuh tempo</div>
            <strong>{{ $invoice->due_at?->translatedFormat('d F Y') ?? '—' }}</strong>
            <div style="margin-top: 6px"><span class="badge {{ $invoice->status === \App\Enums\InvoiceStatus::Lunas ? 'ok' : '' }}">{{ $invoice->status->getLabel() }}</span></div>
        </div>
    </div>

    <h2>Rincian</h2>
    <table>
        <thead><tr><th>Uraian</th><th class="right" style="width: 180px">Jumlah</th></tr></thead>
        <tbody>
            @foreach ($invoice->invoiceLines as $line)
                <tr><td>{{ $line->description }}</td><td class="right">{{ $rupiah($line->amount) }}</td></tr>
            @endforeach
            <tr><td class="right"><strong>Total</strong></td><td class="right"><strong>{{ $rupiah($invoice->total) }}</strong></td></tr>
            @if ($invoice->paidAmount() > 0)
                <tr><td class="right">Sudah dibayar</td><td class="right">{{ $rupiah($invoice->paidAmount()) }}</td></tr>
                <tr><td class="right"><strong>Sisa</strong></td><td class="right"><strong>{{ $rupiah($invoice->outstandingAmount()) }}</strong></td></tr>
            @endif
        </tbody>
    </table>

    @if (! empty($bank['number']))
        <h2>Pembayaran</h2>
        <div class="box">
            Transfer ke <strong>{{ $bank['bank'] }}</strong> · <strong>{{ $bank['number'] }}</strong> a.n. <strong>{{ $bank['holder'] }}</strong>.<br>
            <span class="muted">Cantumkan nomor invoice di berita transfer, lalu unggah bukti transfer di portal klien.</span>
        </div>
    @endif

    @if ($invoice->status === \App\Enums\InvoiceStatus::Batal)
        <p><span class="badge warn">Dibatalkan</span> {{ $invoice->cancel_reason }}</p>
    @endif
</x-document>
