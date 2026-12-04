@php $payload = $bast->exclusions_snapshot; @endphp
<x-document :title="'BAST '.$bast->number" heading="BERITA ACARA SERAH TERIMA" :number="$bast->number.($bast->revision ? ' · Revisi '.$bast->revision : '')" :business="$business">
    <div class="grid">
        <div class="box">
            <div class="muted">Proyek</div>
            <strong>{{ $project->name }}</strong> ({{ $project->code }})
            <div class="muted" style="margin-top: 6px">Klien</div>
            <strong>{{ $project->client?->name }}</strong>
        </div>
        <div class="box">
            <div class="muted">Milestone</div>
            <strong>{{ $submission->milestone->name }}</strong>
            <div class="muted" style="margin-top: 6px">Tanggal serah terima</div>
            <strong>{{ $bast->issued_at->translatedFormat('d F Y') }}</strong>
        </div>
    </div>

    <h2>Dasar penerimaan</h2>
    @if ($bast->basis === \App\Enums\BastBasis::Diterima)
        <p><span class="badge ok">Diterima klien</span>
            Diterima oleh {{ $submission->respondedByPic?->name ?? 'PIC klien' }} pada {{ $submission->responded_at?->translatedFormat('d F Y H:i') }} WIB melalui portal klien.</p>
    @else
        <p><span class="badge warn">Dianggap diterima</span>
            Pengajuan penerimaan dikirim {{ $submission->notified_at?->translatedFormat('d F Y H:i') }} WIB dengan batas tanggapan {{ $submission->period_days }} hari kerja.
            Tidak ada tanggapan hingga {{ $submission->deadline_at?->translatedFormat('d F Y H:i') }} WIB, sehingga pekerjaan dianggap diterima.</p>
        @unless ($bast->has_contract_basis)
            <p class="muted">Catatan: belum ada kontrak tersegel yang memuat klausul penerimaan diam-diam; BAST ini diterbitkan atas konfirmasi penyedia.</p>
        @endunless
    @endif

    @if (! empty($payload['acceptance_criteria']))
    <h2>Pekerjaan yang diserahkan</h2>
    <table>
        <thead><tr><th style="width: 110px">AC</th><th>Kriteria penerimaan</th></tr></thead>
        <tbody>
            @foreach ($payload['acceptance_criteria'] ?? [] as $criterion)
                <tr><td><strong>{{ $criterion['ac_code'] }}</strong></td><td>{{ $criterion['text'] }}</td></tr>
            @endforeach
        </tbody>
    </table>
    @endif

    @if (! empty($payload['change_requests']))
        <h2>Change request yang diserahkan</h2>
        <table>
            <tbody>
                @foreach ($payload['change_requests'] as $request)
                    <tr>
                        <td><strong>{{ $request['title'] }}</strong>
                            @if (! empty($request['note'])) <div class="muted">{{ $request['note'] }}</div> @endif
                            @if (! empty($request['done_criteria'])) <div class="muted">Kriteria: {{ implode(' · ', $request['done_criteria']) }}</div> @endif
                        </td>
                        <td class="right" style="width: 160px">Rp {{ number_format((int) $request['amount'], 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (! empty($payload['extras']))
        <h2>Tambahan di luar PRD (tanpa biaya)</h2>
        <table>
            <tbody>
                @foreach ($payload['extras'] as $extra)
                    <tr>
                        <td><strong>{{ $extra['title'] }}</strong>
                            @if (! empty($extra['done_criteria']))
                                <div class="muted">{{ implode(' · ', $extra['done_criteria']) }}</div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="muted">Tambahan ini diberikan tanpa biaya dan tidak mengubah ruang lingkup kontrak.</p>
    @endif

    <h2>Tidak termasuk dalam serah terima</h2>
    <table>
        <tbody>
            @forelse ($bast->exclusions() as $exclusion)
                <tr><td style="width: 180px" class="muted">{{ $exclusion['label'] }}</td><td>{{ $exclusion['text'] }}</td></tr>
            @empty
                <tr><td class="muted">—</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Garansi</h2>
    <p>
        Masa garansi perbaikan cacat mulai {{ $bast->warranty_starts_on->translatedFormat('d F Y') }}
        @if ($bast->warranty_ends_on) sampai {{ $bast->warranty_ends_on->translatedFormat('d F Y') }} @endif,
        terbatas pada kriteria penerimaan di atas.
    </p>

    <div class="sign">
        <div>Pihak penyedia<div class="line">{{ ($business['signer'] ?? '') ?: ($business['name'] ?: config('app.name')) }}@if (! empty($business['signer']))<br><span class="muted">{{ $business['name'] }}</span>@endif</div></div>
        <div>Pihak klien<div class="line">{{ $submission->respondedByPic?->name ?? $project->client?->name }}</div></div>
    </div>

    <h2>Sidik dokumen</h2>
    <div class="hash">Isi: {{ $bast->content_sha256 }}</div>
    <div class="hash">PRD: {{ $bast->prd_chain_hash }}</div>
    <div class="hash">Baseline: {{ $bast->baseline_hash }}</div>
    <div class="hash">Verifikasi keaslian: {{ route('verify.show', ['hash' => $bast->content_sha256]) }}</div>
</x-document>
