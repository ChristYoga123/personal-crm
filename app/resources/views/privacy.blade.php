@php
    $name = ($business['name'] ?? null) ?: config('app.name');
    $email = $business['email'] ?? null;
    $address = $business['address'] ?? null;
    $updated = \Illuminate\Support\Carbon::parse('2026-12-04')->translatedFormat('d F Y');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kebijakan Privasi · {{ $name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #111827; margin: 0; background: #f3f4f6; font-size: 15px; line-height: 1.65; }
        main { max-width: 760px; margin: 40px auto; padding: 0 16px 48px; }
        .card { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,.08); padding: 32px; }
        h1 { font-size: 26px; margin: 0 0 4px; }
        h2 { font-size: 18px; margin: 28px 0 8px; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin: 8px 0; font-size: 14px; }
        th, td { text-align: left; vertical-align: top; border-top: 1px solid #e5e7eb; padding: 8px 10px 8px 0; }
        th { width: 34%; }
        ul { padding-left: 20px; }
    </style>
</head>
<body>
<main>
    <div class="card">
        <h1>Kebijakan Privasi</h1>
        <p class="muted">{{ $name }} · berlaku untuk portal proyek dan ekstensi Chrome "Yoga CRM Pelapor" · diperbarui {{ $updated }}</p>

        <p>Kebijakan ini menjelaskan data apa yang kami kumpulkan saat Anda memakai portal proyek kami dan ekstensi Chrome <strong>Yoga CRM Pelapor</strong>, untuk apa data itu dipakai, dan bagaimana Anda dapat meminta penghapusannya.</p>

        <h2>1. Pengelola data</h2>
        <p>Data dikelola oleh <strong>{{ $name }}</strong>{{ $address ? ', '.$address : '' }}.</p>
        @if ($email)
            <p>Pertanyaan atau permintaan terkait privasi: <a href="mailto:{{ $email }}">{{ $email }}</a>.</p>
        @endif

        <h2>2. Data yang dikumpulkan ekstensi</h2>
        <p>Ekstensi hanya merekam saat Anda menekan <strong>Mulai rekam</strong>, dan hanya di tab yang sedang direkam. Tidak ada yang dikirim sebelum Anda meninjau laporan dan menekan <strong>Kirim sebagai tiket</strong>.</p>
        <table>
            <tr><th>Informasi identitas</th><td>Nama dan email akun portal Anda, untuk menampilkan akun yang terhubung dan mencatat pelapor tiket. Isian formulir yang Anda rekam dapat memuat data pribadi; Anda bisa menghapus atau mengubah langkah tersebut sebelum mengirim.</td></tr>
            <tr><th>Informasi autentikasi</th><td>Token akses portal yang diterbitkan setelah Anda menekan "Izinkan". Token disimpan di perangkat Anda dan berlaku 90 hari. Kata sandi tidak pernah direkam: isian kata sandi, PIN, OTP, dan nomor kartu otomatis disamarkan.</td></tr>
            <tr><th>Histori web</th><td>Alamat (URL) dan judul halaman yang Anda buka selama perekaman, sebagai bagian dari langkah laporan.</td></tr>
            <tr><th>Aktivitas pengguna</th><td>Klik, isian, pilihan, dan tombol Enter selama perekaman, untuk menyusun langkah-langkah laporan.</td></tr>
            <tr><th>Konten situs</th><td>Screenshot bagian halaman yang terlihat pada setiap langkah, teks tombol/label yang diklik, serta pesan error di console halaman yang direkam.</td></tr>
        </table>
        <p>Data teknis berupa jenis browser dan ukuran layar ikut dikirim untuk membantu tim memperbaiki masalah.</p>

        <h2>3. Data yang dikumpulkan portal</h2>
        <p>Saat Anda memakai portal, kami menyimpan data akun (nama, email, nomor telepon bila diisi), data proyek (dokumen kebutuhan, kontrak, persetujuan, tiket, pesan, tagihan), alamat IP dan jenis browser pada setiap persetujuan dokumen sebagai bukti, serta file yang Anda unggah.</p>

        <h2>4. Untuk apa data dipakai</h2>
        <ul>
            <li>Menjalankan proyek Anda: menyusun dan menyetujui dokumen, menangani tiket, dan menerbitkan tagihan.</li>
            <li>Memperbaiki masalah yang Anda laporkan.</li>
            <li>Membuktikan persetujuan dan keaslian dokumen (hash dan jejak persetujuan).</li>
        </ul>
        <p>Data tidak dijual, tidak dipakai untuk iklan, tidak dipakai untuk tujuan di luar fungsi di atas, dan tidak dipakai untuk menilai kelayakan kredit.</p>

        <h2>5. Dengan siapa data dibagikan</h2>
        <ul>
            <li><strong>Penyedia hosting</strong> tempat portal berjalan, untuk menyimpan data.</li>
            <li><strong>Penyedia layanan AI</strong>, hanya bila tim kami memakai asisten penyusunan dokumen kebutuhan: catatan rapat dan isi draf dokumen dikirim untuk diproses. Kami memakai penyedia yang tidak menyimpan data (zero data retention). Data dari ekstensi tidak dikirim ke layanan AI.</li>
        </ul>
        <p>Selain itu, data hanya dibuka bila diwajibkan hukum.</p>

        <h2>6. Penyimpanan dan keamanan</h2>
        <ul>
            <li>Rekaman di ekstensi disimpan sementara di perangkat Anda dan dihapus setelah terkirim atau dibuang.</li>
            <li>Data portal dikirim lewat HTTPS dan hanya bisa diakses oleh tim kami dan PIC proyek yang bersangkutan.</li>
            <li>Token akses disimpan di server dalam bentuk hash dan dapat dicabut kapan saja dengan tombol <strong>Putuskan akun</strong> di ekstensi.</li>
            <li>Data proyek disimpan selama proyek dan masa garansi berjalan, ditambah masa yang diperlukan untuk kewajiban hukum dan pembukuan.</li>
        </ul>

        <h2>7. Hak Anda</h2>
        <p>Anda dapat meminta salinan, perbaikan, atau penghapusan data pribadi Anda dengan menghubungi kami{!! $email ? ' di <a href="mailto:'.e($email).'">'.e($email).'</a>' : '' !!}. Dokumen yang sudah disegel sebagai bukti kesepakatan (kontrak, dokumen kebutuhan, berita acara) tidak dapat diubah, tetapi dapat dibatasi aksesnya sesuai hukum yang berlaku.</p>

        <h2>8. Perubahan kebijakan</h2>
        <p>Bila kebijakan ini berubah, tanggal pembaruan di atas ikut berubah. Perubahan penting akan kami sampaikan lewat portal.</p>
    </div>
</main>
</body>
</html>
