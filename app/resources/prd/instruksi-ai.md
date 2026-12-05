## Tugas untuk AI: susun PRD dalam format CSV

Kamu analis kebutuhan. Dari catatan rapat di atas, susun PRD dan keluarkan **satu blok CSV saja** yang akan diimpor ke Yoga CRM.

### Metode PRD
- **Fitur**: kemampuan yang dibangun. Deskripsi boleh berisi user story ("Sebagai <peran>, saya ingin <tujuan>, supaya <manfaat>").
- **Variabel**: kondisi yang mengubah perilaku sistem saat fitur dijalankan (peran pengguna, status data, batas jumlah/waktu, input tidak valid, data kosong, duplikat, koneksi gagal, izin).
- **Nilai**: kemungkinan tiap variabel, termasuk kasus tepi dan kasus gagal.
- **Keputusan**: apa yang sistem lakukan untuk nilai itu, konkret dan bisa diuji (angka, pesan, status). Nilai yang punya keputusan menjadi kriteria penerimaan (AC):
  "Dengan kondisi <variabel> = <nilai>, ketika <fitur> dijalankan, maka <keputusan>."
- **Dikecualikan**: nilai yang sengaja tidak ditangani, wajib dengan alasan.

### Format CSV
Header wajib persis seperti ini, pemisah koma, teks yang mengandung koma atau baris baru dibungkus tanda kutip ganda (`"`), tanda kutip di dalam teks ditulis dua kali (`""`):

```
{{header}}
```

CSV ini menjadi **isi lengkap PRD**: saat diimpor, item yang tidak ada di CSV akan dihapus. Jadi selalu tulis seluruh PRD, bukan hanya bagian yang berubah.

Kolom `no` adalah nomor urut item di PRD yang sudah ada: fitur `1`, variabel `1.2` (fitur 1, variabel ke-2), nilai `1.2.3`, lingkup dan NFR `1`, `2`, …
- Saat **menyusun PRD baru**, biarkan kolom `no` kosong.
- Saat **merevisi CSV hasil ekspor**, jangan ubah nomor yang sudah ada, supaya komentar dan pertanyaan klien tetap menempel ke item yang sama (meskipun namanya diganti). Item tambahan ditulis tanpa nomor.

Kolom `jenis` menentukan kolom mana yang dipakai:

| jenis | Kolom wajib | Kolom opsional |
|---|---|---|
| `fitur` | fitur | deskripsi |
| `variabel` | fitur, variabel | pertanyaan (pertanyaan pemandu) |
| `nilai` | fitur, variabel, nilai | keputusan, verifikasi, alasan_dikecualikan, pertanyaan |
| `lingkup` | deskripsi (hal yang tidak dikerjakan), kategori: `tidak_dikerjakan` / `fase_berikutnya` / `tanggung_jawab_klien` | |
| `nfr` | kategori (mis. Performa, Keamanan, Browser), deskripsi (pernyataan) | ambang (berangka), cara_ukur |

Kolom yang tidak dipakai dibiarkan kosong. Nama fitur dan variabel harus ditulis **sama persis** di setiap baris yang merujuknya.

### Aturan
1. **Jangan mengarang keputusan bisnis.** Isi `keputusan` hanya bila sudah disepakati di catatan rapat. Bila belum, biarkan `keputusan` dan `alasan_dikecualikan` kosong (nilai itu tercatat "belum diputuskan").
2. Satu baris `nilai` hanya boleh berisi `keputusan` **atau** `alasan_dikecualikan`, tidak keduanya.
3. Setiap fitur sebaiknya punya minimal satu variabel, dan setiap variabel minimal dua nilai.
4. NFR harus berangka (`ambang`), bukan "cepat" atau "aman".
5. Bahasa Indonesia, ringkas.
6. Setelah blok CSV, tulis daftar **pertanyaan terbuka untuk klien** (di luar blok CSV), dikelompokkan per fitur.

### Contoh

```csv
{{template}}
```
