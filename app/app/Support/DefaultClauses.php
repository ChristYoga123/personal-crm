<?php

namespace App\Support;

use App\Enums\ClauseRiskLevel;

/**
 * Starter clause library (M10). Written to match how this app works (sealed PRD, acceptance, change requests).
 * It is a template, not legal advice: have a lawyer review it, especially the high-risk clauses.
 */
final class DefaultClauses
{
    /**
     * Placeholders a clause body may use, with what they mean.
     *
     * @var array<string, string>
     */
    public const Placeholders = [
        'penyedia.nama' => 'Nama usaha penyedia (Pengaturan → Profil bisnis)',
        'penyedia.wakil' => 'Penanda tangan penyedia (Pengaturan → Usaha)',
        'penyedia.jabatan' => 'Jabatan penanda tangan penyedia',
        'penyedia.alamat' => 'Alamat penyedia',
        'klien.nama' => 'Nama resmi klien (perorangan/badan usaha)',
        'klien.wakil' => 'Nama yang menandatangani untuk klien',
        'klien.jabatan' => 'Jabatan penanda tangan klien',
        'klien.alamat' => 'Alamat klien',
        'proyek.nama' => 'Nama proyek',
        'proyek.mulai' => 'Tanggal mulai',
        'proyek.selesai' => 'Tanggal target selesai',
        'nilai' => 'Nilai kontrak (Rp)',
        'termin' => 'Daftar termin pembayaran',
        'prd.versi' => 'Versi PRD tersegel yang menjadi Lampiran A',
        'prd.hash' => 'Hash rantai PRD tersegel',
        'penerimaan.hari' => 'Masa uji penerimaan (hari kerja)',
        'garansi.hari' => 'Masa garansi (hari)',
        'jatuh_tempo.hari' => 'Jatuh tempo invoice (hari)',
        'denda' => 'Denda keterlambatan bayar (% per bulan, Pengaturan → Aturan)',
        'kota' => 'Kota penandatanganan / forum',
    ];

    /**
     * @return list<array{code: string, title: string, is_required: bool, risk_level: ClauseRiskLevel, body: string}>
     */
    public static function all(): array
    {
        return [
            [
                'code' => 'PSL-01',
                'title' => 'Para Pihak',
                'is_required' => true,
                'risk_level' => ClauseRiskLevel::Rendah,
                'body' => "Perjanjian ini dibuat oleh dan antara:\n1. {{penyedia.nama}}, beralamat di {{penyedia.alamat}}, dalam hal ini diwakili oleh {{penyedia.wakil}} selaku {{penyedia.jabatan}}, selanjutnya disebut \"Penyedia\"; dan\n2. {{klien.nama}}, beralamat di {{klien.alamat}}, dalam hal ini diwakili oleh {{klien.wakil}} selaku {{klien.jabatan}}, selanjutnya disebut \"Klien\".\nPenyedia dan Klien secara bersama-sama disebut \"Para Pihak\".",
            ],
            [
                'code' => 'PSL-02',
                'title' => 'Definisi',
                'is_required' => false,
                'risk_level' => ClauseRiskLevel::Rendah,
                'body' => "1. \"Pekerjaan\" adalah pembuatan perangkat lunak {{proyek.nama}} sebagaimana dirinci dalam Lampiran A.\n2. \"Sistem\" adalah portal proyek milik Penyedia yang dipakai Para Pihak untuk menyetujui dokumen, mengajukan permintaan, dan menerima hasil Pekerjaan.\n3. \"Change Request\" adalah permintaan perubahan atau penambahan di luar Lampiran A yang disetujui melalui Sistem.\n4. \"Bug\" adalah ketidaksesuaian hasil Pekerjaan dengan kriteria penerimaan pada Lampiran A.",
            ],
            [
                'code' => 'PSL-03',
                'title' => 'Ruang Lingkup Pekerjaan',
                'is_required' => true,
                'risk_level' => ClauseRiskLevel::Sedang,
                'body' => "1. Penyedia melaksanakan Pekerjaan {{proyek.nama}} untuk Klien.\n2. Ruang lingkup Pekerjaan beserta kriteria penerimaannya diatur dalam Lampiran A, yaitu Dokumen Kebutuhan (PRD) versi {{prd.versi}} yang telah disetujui Para Pihak melalui Sistem, dengan kode hash {{prd.hash}}.\n3. Revisi PRD yang disetujui PIC Klien dan disegel melalui Sistem menjadi Lampiran A yang berlaku tanpa perlu amandemen Perjanjian ini. Yang berlaku adalah versi tersegel terbaru; versi sebelumnya tetap tersimpan sebagai riwayat.\n4. Lampiran A merupakan bagian yang tidak terpisahkan dari Perjanjian ini. Hal yang tidak tercantum di Lampiran A, termasuk yang dinyatakan \"tidak dikerjakan\", berada di luar ruang lingkup.",
            ],
            [
                'code' => 'PSL-04',
                'title' => 'Urutan Prioritas Dokumen',
                'is_required' => true,
                'risk_level' => ClauseRiskLevel::Tinggi,
                'body' => "1. Perjanjian ini beserta lampirannya merupakan keseluruhan kesepakatan Para Pihak.\n2. Dalam hal terdapat perbedaan penafsiran, dokumen berlaku dengan urutan: (a) Perjanjian ini; (b) Lampiran A yang telah disegel; (c) Change Request yang disetujui melalui Sistem; (d) dokumen tertulis lain yang ditandatangani Para Pihak.\n3. Komunikasi di luar Sistem, termasuk pesan singkat, surel, dan rapat, tidak mengubah ruang lingkup Pekerjaan kecuali telah dituangkan sebagai Change Request yang disetujui melalui Sistem.",
            ],
            [
                'code' => 'PSL-05',
                'title' => 'Jangka Waktu',
                'is_required' => true,
                'risk_level' => ClauseRiskLevel::Rendah,
                'body' => "1. Pekerjaan dimulai pada {{proyek.mulai}} dan ditargetkan selesai pada {{proyek.selesai}}.\n2. Jangka waktu dapat bergeser bila Klien terlambat memberikan informasi, akses, atau tanggapan yang dibutuhkan, atau bila terdapat Change Request yang memengaruhi jadwal. Pergeseran dicatat melalui Sistem.",
            ],
            [
                'code' => 'PSL-06',
                'title' => 'Nilai Kontrak dan Termin Pembayaran',
                'is_required' => true,
                'risk_level' => ClauseRiskLevel::Sedang,
                'body' => "1. Nilai Perjanjian adalah {{nilai}}.\n2. Pembayaran dilakukan bertahap sebagai berikut:\n{{termin}}\n3. Termin milestone ditagihkan setelah milestone terkait diterima Klien sesuai Pasal Penerimaan Pekerjaan.\n4. Invoice dibayar paling lambat {{jatuh_tempo.hari}} hari sejak diterbitkan.\n5. Biaya Change Request ditagihkan terpisah sesuai nilai yang disetujui melalui Sistem.",
            ],
            [
                'code' => 'PSL-07',
                'title' => 'Keterlambatan Pembayaran',
                'is_required' => false,
                'risk_level' => ClauseRiskLevel::Sedang,
                'body' => "1. Keterlambatan pembayaran dikenai denda {{denda}}% per bulan dari jumlah yang terlambat, dihitung sejak jatuh tempo.\n2. Bila pembayaran terlambat lebih dari 30 hari, Penyedia berhak menunda Pekerjaan sampai pembayaran diterima, dan jadwal disesuaikan.",
            ],
            [
                'code' => 'PSL-08',
                'title' => 'Hak Kekayaan Intelektual',
                'is_required' => true,
                'risk_level' => ClauseRiskLevel::Tinggi,
                'body' => "1. Hak ekonomi atas hasil Pekerjaan beralih kepada Klien setelah seluruh nilai Perjanjian dibayar lunas.\n2. Komponen pihak ketiga (pustaka, font, layanan) tetap milik pemiliknya; Klien menggunakannya sesuai lisensi masing-masing.\n3. Kode sumber diserahkan kepada Klien setelah pelunasan dalam bentuk repositori atau arsip.\n4. Bila Perjanjian berakhir sebelum selesai, Klien berhak atas bagian Pekerjaan yang telah dibayar.",
            ],
            [
                'code' => 'PSL-09',
                'title' => 'Kerahasiaan',
                'is_required' => false,
                'risk_level' => ClauseRiskLevel::Rendah,
                'body' => 'Para Pihak wajib menjaga kerahasiaan informasi bisnis, data, dan dokumen pihak lain yang diperoleh selama pelaksanaan Perjanjian, dan tidak mengungkapkannya kepada pihak ketiga tanpa persetujuan tertulis, kecuali diwajibkan oleh hukum. Kewajiban ini tetap berlaku 2 (dua) tahun setelah Perjanjian berakhir.',
            ],
            [
                'code' => 'PSL-10',
                'title' => 'Prosedur Perubahan Lingkup',
                'is_required' => true,
                'risk_level' => ClauseRiskLevel::Sedang,
                'body' => "1. Permintaan perubahan atau penambahan diajukan Klien melalui Sistem.\n2. Penyedia memberi keputusan melalui Sistem: dimasukkan sebagai Change Request beserta biaya dan kriteria selesainya, dikerjakan tanpa biaya, dijadwalkan untuk fase berikutnya, atau tidak diambil.\n3. Change Request berlaku setelah keputusan tercatat di Sistem dan menjadi bagian dari ruang lingkup tanpa mengubah Lampiran A.",
            ],
            [
                'code' => 'PSL-11',
                'title' => 'Penerimaan Pekerjaan',
                'is_required' => true,
                'risk_level' => ClauseRiskLevel::Tinggi,
                'body' => "1. Penyedia mengajukan penerimaan milestone melalui Sistem beserta tautan uji dan catatan akses.\n2. Klien menguji dan menyatakan menerima, atau menolak dengan menunjuk kriteria penerimaan yang tidak terpenuhi beserta alasannya, dalam {{penerimaan.hari}} hari kerja sejak pemberitahuan terkirim.\n3. Bila Klien tidak memberi tanggapan dalam jangka waktu tersebut, milestone dianggap diterima.\n4. Penerimaan dicatat dalam Berita Acara Serah Terima (BAST) yang diterbitkan Sistem.",
            ],
            [
                'code' => 'PSL-12',
                'title' => 'Jaminan dan Masa Pemeliharaan',
                'is_required' => false,
                'risk_level' => ClauseRiskLevel::Sedang,
                'body' => "1. Penyedia memperbaiki Bug tanpa biaya selama {{garansi.hari}} hari sejak tanggal BAST.\n2. Laporan Bug diajukan melalui Sistem sebagai tiket.\n3. Permintaan fitur baru atau perubahan perilaku yang sesuai Lampiran A bukan Bug, dan mengikuti Pasal Prosedur Perubahan Lingkup.",
            ],
            [
                'code' => 'PSL-13',
                'title' => 'Keadaan Kahar',
                'is_required' => false,
                'risk_level' => ClauseRiskLevel::Rendah,
                'body' => 'Para Pihak dibebaskan dari tanggung jawab atas keterlambatan atau kegagalan yang disebabkan keadaan di luar kendali yang wajar, antara lain bencana alam, wabah, kerusuhan, gangguan listrik atau jaringan berskala luas, dan kebijakan pemerintah. Pihak yang terdampak wajib memberi tahu pihak lain melalui Sistem paling lambat 7 (tujuh) hari sejak kejadian.',
            ],
            [
                'code' => 'PSL-14',
                'title' => 'Pengakhiran Perjanjian',
                'is_required' => false,
                'risk_level' => ClauseRiskLevel::Sedang,
                'body' => "1. Perjanjian dapat diakhiri lebih awal atas kesepakatan Para Pihak, atau oleh salah satu pihak bila pihak lain lalai dan tidak memperbaikinya dalam 14 (empat belas) hari setelah teguran tertulis.\n2. Pada pengakhiran, Klien membayar Pekerjaan yang telah diselesaikan secara proporsional, dan Penyedia menyerahkan hasil Pekerjaan yang telah dibayar.\n3. Uang muka tidak dapat dikembalikan kecuali pengakhiran disebabkan kelalaian Penyedia.",
            ],
            [
                'code' => 'PSL-16',
                'title' => 'Penyelesaian Sengketa',
                'is_required' => true,
                'risk_level' => ClauseRiskLevel::Sedang,
                'body' => 'Sengketa diselesaikan lebih dulu secara musyawarah dalam 30 (tiga puluh) hari. Bila tidak tercapai kesepakatan, Para Pihak sepakat menyelesaikannya melalui Pengadilan Negeri {{kota}}.',
            ],
            [
                'code' => 'PSL-17',
                'title' => 'Hukum yang Berlaku',
                'is_required' => true,
                'risk_level' => ClauseRiskLevel::Rendah,
                'body' => 'Perjanjian ini tunduk pada dan ditafsirkan berdasarkan hukum Negara Republik Indonesia.',
            ],
            [
                'code' => 'PSL-18',
                'title' => 'Persetujuan dan Tanda Tangan Elektronik',
                'is_required' => true,
                'risk_level' => ClauseRiskLevel::Tinggi,
                'body' => "1. Para Pihak sepakat bahwa persetujuan melalui Sistem, dengan identifikasi akun, pencatatan waktu, dan nilai hash dokumen, merupakan persetujuan yang sah dan mengikat berdasarkan UU No. 11 Tahun 2008 tentang Informasi dan Transaksi Elektronik beserta perubahannya, dan PP No. 71 Tahun 2019.\n2. Nilai hash yang tercatat di Sistem merupakan identifikasi unik atas isi dokumen versi tersebut, dan dapat diperiksa melalui halaman verifikasi Penyedia.\n3. Perubahan atas Perjanjian hanya sah melalui versi baru (amandemen) yang disetujui Para Pihak melalui Sistem.\n4. Para Pihak mengakui dokumen elektronik ini sebagai alat bukti yang sah.",
            ],
            [
                'code' => 'PSL-20',
                'title' => 'Penggunaan sebagai Portofolio',
                'is_required' => false,
                'risk_level' => ClauseRiskLevel::Rendah,
                'body' => 'Penyedia boleh menampilkan nama Klien dan tangkapan layar hasil Pekerjaan yang tidak memuat data rahasia sebagai portofolio, kecuali Klien menyatakan keberatan secara tertulis melalui Sistem.',
            ],
        ];
    }
}
