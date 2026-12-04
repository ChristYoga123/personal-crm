@php
    use App\Enums\ContractVersionStatus;

    $payload = $version->payload_json;
    $draft = $version->draft_data ?? [];
    $provider = $payload['parties']['provider'] ?? \App\Models\ContractVersion::provider();
    $client = $payload['parties']['client'] ?? ['name' => $draft['client_name'] ?? null, 'representative' => $draft['client_representative'] ?? null, 'title' => $draft['client_title'] ?? null];
    $isDraft = $version->status === ContractVersionStatus::Draf;
    $approvals = $version->validApprovals()->with('pic', 'user')->get();
    $picApproval = $approvals->firstWhere('party', \App\Enums\ApprovalParty::Pic);
    $adminApproval = $approvals->firstWhere('party', \App\Enums\ApprovalParty::Admin);
    $heading = $version->isAmendment() ? 'AMANDEMEN PERJANJIAN KERJA SAMA' : 'PERJANJIAN KERJA SAMA';
@endphp
<x-document :title="$heading.' '.($version->number ?? '')" :heading="$heading" :number="($version->number ?? 'Belum bernomor').($isDraft ? ' · DRAF' : '')" :business="$business">
    @if ($isDraft)
        <p><span class="badge warn">DRAF</span> Dokumen ini belum dikirim ke klien dan belum mengikat.</p>
    @elseif ($version->status === ContractVersionStatus::Superseded)
        <p><span class="badge warn">DIGANTIKAN</span> Versi ini sudah diganti oleh amandemen yang lebih baru.</p>
    @endif

    <p>
        {{ $version->isAmendment() ? 'Amandemen ini mengubah Perjanjian Kerja Sama dengan hash '.($payload['amends_chain_hash'] ?? $version->previousSealedVersion()?->chain_hash).', dan' : 'Perjanjian ini' }}
        dibuat untuk proyek <strong>{{ $project->name }}</strong> ({{ $project->code }}).
    </p>

    @foreach ($articles as $article)
        <h2>Pasal {{ $article['number'] }} · {{ $article['title'] }}</h2>
        <div style="white-space: pre-line">{{ $article['text'] }}</div>
    @endforeach

    <h2>Lampiran A</h2>
    <table>
        <tbody>
            <tr><td style="width: 200px" class="muted">Dokumen</td><td>Dokumen Kebutuhan (PRD) {{ $version->prdVersion?->label }}</td></tr>
            <tr><td class="muted">Hash rantai PRD</td><td class="hash">{{ $version->prd_chain_hash }}</td></tr>
            <tr><td class="muted">Verifikasi PRD</td><td class="hash">{{ route('verify.show', ['hash' => $version->prd_chain_hash]) }}</td></tr>
        </tbody>
    </table>

    <div class="sign">
        <div>Penyedia
            <div class="line">{{ $provider['representative'] ?: '……………………' }}<br><span class="muted">{{ $provider['name'] }}{{ ! empty($provider['title']) ? ' · '.$provider['title'] : '' }}</span></div>
            @if ($adminApproval) <div class="muted">Disetujui elektronik {{ $adminApproval->approved_at->translatedFormat('d M Y H:i') }}</div> @endif
        </div>
        <div>Klien
            <div class="line">{{ $client['representative'] ?: '……………………' }}<br><span class="muted">{{ $client['name'] }}{{ ! empty($client['title']) ? ' · '.$client['title'] : '' }}</span></div>
            @if ($picApproval) <div class="muted">Disetujui elektronik {{ $picApproval->approved_at->translatedFormat('d M Y H:i') }}</div> @endif
        </div>
    </div>

    @if ($version->content_sha256)
        <h2>Sidik dokumen</h2>
        <div class="hash">Isi: {{ $version->content_sha256 }}</div>
        @if ($version->chain_hash)
            <div class="hash">Rantai: {{ $version->chain_hash }}</div>
            <div class="hash">Verifikasi keaslian: {{ route('verify.show', ['hash' => $version->chain_hash]) }}</div>
        @endif
        <p class="muted">Persetujuan elektronik melalui Sistem mengikat isi dokumen sesuai hash di atas. Cetakan ini adalah salinan; acuan yang mengikat adalah versi tersegel di Sistem.</p>
    @endif
</x-document>
