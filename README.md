# Sistem Informasi Sertifikat Sukarobot Academy

Modul manajemen sertifikat untuk Sukarobot Academy. Modul ini menjadi bagian dari **sistem perusahaan yang sudah berjalan**: admin membukanya dari menu navigasi sistem utama, lalu langsung masuk ke dashboard manajemen sertifikat. Modul menerbitkan, menyimpan, mencari, dan memverifikasi sertifikat secara terpusat, dengan data peserta yang diambil dari sistem utama lewat API.

> Status: **integrasi penerimaan peserta Subot tersedia di kode dan menunggu konfigurasi serta validasi staging**. Integrasi pengiriman sertifikat ke Subot (F-14) dan akses admin dari menu Subot/SSO (F-15) masih berupa rencana.

## Perubahan terbaru

Hasil diskusi dengan atasan:

1. **Terintegrasi dengan sistem perusahaan.** Modul ini menjadi halaman atau tautan di navigasi sistem utama. Satu klik membawa admin ke dashboard manajemen sertifikat.
2. **Jenis sertifikat lebih dari satu dan dapat bertambah.** Jenis awal: kursus, magang, PKL, ujikom DUDI, dan jenis lain sesuai kebutuhan perusahaan.
3. **Data peserta (siswa) berasal dari sistem utama lewat API.** Sistem utama dapat mengirim data siswa ke modul ini, dan sebaliknya modul ini dapat mengirim data ke sistem utama.
4. **Pengguna hanya admin.** Tidak ada pengguna peserta, sehingga halaman cari dan unduh sertifikat untuk peserta (F-09 dan F-10) dihapus dari cakupan.

Dampaknya pada versi sebelumnya:

| Bagian       | Sebelumnya                            | Sekarang                                                                                    |
| ------------ | ------------------------------------- | ------------------------------------------------------------------------------------------- |
| Pengguna     | Admin, peserta, pihak luar            | Admin saja. Halaman verifikasi publik tetap sebagai tujuan QR code (lihat catatan di bawah) |
| Data peserta | Input manual atau impor Excel         | Peserta kursus dari API sistem utama. Jenis lain (magang, PKL, ujikom) menunggu konfirmasi  |
| Akses        | Aplikasi mandiri dengan login sendiri | Dibuka dari menu sistem utama. Mekanisme login menunggu konfirmasi                          |
| F-09, F-10   | Cari dan unduh oleh peserta           | Dihapus                                                                                     |
| Fitur baru   | -                                     | F-13, F-14, F-15 (integrasi)                                                                |

## Latar belakang dan tujuan

Sukarobot Academy menerbitkan beberapa jenis sertifikat, yaitu **kursus, magang, Praktik Kerja Lapangan (PKL), uji kompetensi (ujikom) DUDI, dan jenis lainnya**. Pengelolaan manual menimbulkan masalah berikut:

- Sertifikat mudah hilang dan sulit dicari kembali.
- Data peserta dan data pada sertifikat tidak sinkron.
- Belum ada cara langsung untuk memeriksa keaslian sertifikat.

Tujuan sistem:

1. Admin dapat menerbitkan, mengelola, dan mengarsipkan sertifikat di satu tempat.
2. Data peserta konsisten dengan sistem utama karena diambil lewat API, bukan diketik ulang.
3. Pihak luar dapat memeriksa keaslian sertifikat lewat **QR code atau kode verifikasi**.
4. Data peserta dan sertifikat konsisten lewat database terpusat.

## Pengguna

| Pengguna  | Akun                          | Yang dapat dilakukan                                                                                                                                 |
| --------- | ----------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Admin** | Ada (akses dari sistem utama) | Kelola peserta, jenis, dan template; terbitkan sertifikat; cari dan unduh semua sertifikat; batalkan dan terbitkan ulang; memantau sinkronisasi data |

Admin adalah satu-satunya pengguna sistem. Halaman verifikasi keaslian bersifat publik dan baca-saja karena menjadi tujuan QR code pada sertifikat. Halaman itu bukan pengguna dengan akun, dan tidak ada fitur untuk peserta.

## Jenis sertifikat

Jenis sertifikat dikelola admin lewat F-03, jadi daftarnya dapat bertambah tanpa mengubah kode. Jenis awal:

- Kursus
- Magang
- PKL
- Ujikom DUDI
- Jenis lain sesuai kebutuhan perusahaan (misalnya pelatihan)

Setiap jenis memiliki kode singkat (dipakai pada nomor sertifikat) dan template sendiri.

## Fitur (kebutuhan fungsional)

| Kode | Fitur                                                                                                                                                                   | Pengguna            | Status                                  |
| ---- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------- | --------------------------------------- |
| F-01 | Login dan logout admin                                                                                                                                                  | Admin               | Tersedia, perlu disesuaikan dengan F-15 |
| F-02 | Kelola data peserta; Kursus diterima dari Subot, Pelatihan Skillin dari LMS Skillin, jenis lain melalui input atau impor Excel | Admin | Tersedia, integrasi Kursus menunggu validasi staging |
| F-03 | Kelola jenis sertifikat                                                                                                                                                 | Admin               | Tersedia                                |
| F-04 | Kelola template sertifikat per jenis                                                                                                                                    | Admin               | Tersedia                                |
| F-05 | Terbitkan sertifikat (pilih peserta, jenis, periode; isi nilai, predikat, durasi)                                                                                       | Admin               | Tersedia                                |
| F-06 | Nomor sertifikat ditentukan admin dan harus unik; nomor batch berurutan                                                                                                   | Admin               | Tersedia                                |
| F-07 | Pembuatan PDF otomatis dengan QR code verifikasi                                                                                                                        | Sistem              | Tersedia                                |
| F-08 | Cari, lihat, dan unduh seluruh sertifikat                                                                                                                               | Admin               | Tersedia                                |
| F-09 | ~~Cari sertifikat oleh peserta~~                                                                                                                                        | -                   | Dihapus                                 |
| F-10 | ~~Unduh sertifikat oleh peserta~~                                                                                                                                       | -                   | Dihapus                                 |
| F-11 | Verifikasi keaslian: status valid, dibatalkan, atau tidak ditemukan                                                                                                     | Publik (tanpa akun) | Tersedia                                |
| F-12 | Batalkan sertifikat yang salah dan terbitkan ulang dengan nomor baru                                                                                                    | Admin               | Tersedia                                |
| F-13 | Menerima data peserta dari Subot lewat webhook dan API sinkronisasi                                                                                                      | Sistem              | Implementasi tersedia; perlu validasi staging |
| F-14 | Mengirim data sertifikat ke sistem utama lewat API                                                                                                                      | Sistem              | Rencana                                 |
| F-15 | Akses dari menu navigasi sistem utama langsung ke dashboard sertifikat                                                                                                  | Admin               | Rencana                                 |

## Integrasi data peserta Subot

Subot menjadi sumber data peserta Kursus. Rincian endpoint, payload, dan autentikasi tersedia pada bagian [Konfigurasi integrasi Subot](#konfigurasi-integrasi-subot). Akses admin dari menu Subot dan pengiriman data sertifikat kembali ke Subot masih menunggu implementasi terpisah.

```
  Sistem utama Sukarobot                    Modul sertifikat
 +-----------------------+   data siswa   +------------------------+
 | Data siswa/peserta    | -------------> | Tabel peserta          |
 | Menu navigasi         |                | Penerbitan & arsip     |
 |  -> "Sertifikat"      | <------------- | Data sertifikat        |
 +-----------------------+ data sertifikat+------------------------+
            |                                        ^
            +----- klik menu: masuk dashboard -------+
```

**Data masuk (F-13).** Subot mengirim webhook untuk pendaftaran kursus dan perubahan data siswa. Modul juga mengambil data awal melalui API cursor-paginated. UUID `student_id` disimpan sebagai `id_eksternal` dan menjadi kunci _upsert_; NIS bukan kunci integrasi. Pendaftaran `individu` dan `ekskul` disertakan, pendaftaran yang dibatalkan tidak memenuhi syarat, dan NIS boleh kosong.

**Rencana data keluar (F-14).** Setelah fitur ini dibuat, saat sertifikat diterbitkan atau dibatalkan, modul akan mengirim ke Subot: ID siswa, nomor sertifikat, jenis, status, tanggal terbit, dan link verifikasi. Dengan begitu Subot dapat menampilkan sertifikat milik siswa tanpa modul ini menyediakan halaman peserta.

**Akses (F-15).** Menu di sistem utama membuka modul ini. Bentuk autentikasinya, apakah satu login bersama (SSO atau token bertanda tangan dari sistem utama) atau login terpisah seperti sekarang, menunggu konfirmasi.

Prinsip integrasi yang berlaku atau direncanakan:

- Sistem utama menjadi sumber data peserta kursus. Kolom yang berasal dari API tidak diubah manual di modul ini, supaya tidak bertabrakan dengan data sumber.
- Pengiriman keluar berjalan lewat antrean dengan percobaan ulang bila gagal, dan setiap pengiriman tercatat di log sinkronisasi.
- Kegagalan sinkronisasi tidak menghalangi penerbitan sertifikat. Statusnya ditandai dan dapat dikirim ulang.
- Komunikasi antar sistem memakai HTTPS dan token khusus (bukan kata sandi admin).

## Alur singkat

**Admin:** buka menu Sertifikat dari sistem utama → dashboard → pastikan jenis dan template tersedia → pastikan data peserta sudah masuk dari sistem utama (atau tambah manual untuk jenis tertentu) → pilih peserta, jenis, periode, isi data pendukung → **Terbitkan** → sistem membuat nomor unik, token publik, QR, dan PDF → data sertifikat dikirim ke sistem utama. Jika ada kesalahan data: batalkan, lalu terbitkan ulang dengan nomor baru.

**Verifikasi:** pindai QR atau buka link atau kode verifikasi → sistem memeriksa token dan status → tampil valid (dengan data singkat), dibatalkan, atau tidak ditemukan.

## Teknologi

- **Backend:** Laravel (PHP 8.2+; Laravel terbaru memerlukan PHP 8.3+)
- **Database:** MySQL / MariaDB
- **Frontend:** Blade + Tailwind CSS (Vite)
- **PDF:** barryvdh/laravel-dompdf
- **QR code:** endroid/qr-code
- **Impor Excel:** maatwebsite/excel
- **Integrasi API (rencana):** HTTP Client bawaan Laravel, antrean (queue) untuk pengiriman keluar, dan autentikasi token untuk API masuk (misalnya Laravel Sanctum)

Semua berbasis gratis atau open source.

## Struktur database

Nama tabel dan kolom mengikuti ERD (bukan konvensi plural Laravel).

| Tabel                 | Fungsi                                                                                                        |
| --------------------- | ------------------------------------------------------------------------------------------------------------- |
| `admin`               | Akun admin (username, `password_hash`)                                                                        |
| `peserta`             | Nama, email, asal instansi                                                                                    |
| `jenis_sertifikat`    | Kursus, magang, PKL, ujikom DUDI, dan jenis lain                                                              |
| `peserta_jenis_sertifikat` | Hubungan peserta dengan jenis sertifikat sebelum sertifikat diterbitkan                                       |
| `template_sertifikat` | Template tiap jenis (berkas desain, konfigurasi posisi)                                                       |
| `sertifikat`          | Nomor, `token_publik`, `kode_verifikasi`, periode, nilai, predikat, status (`aktif`/`dibatalkan`), lokasi PDF |
| `nomor_urut`          | Tabel legacy dari penomoran otomatis; nomor penerbitan kini dimasukkan admin                                 |

Relasi utama: peserta ↔ jenis sertifikat melalui `peserta_jenis_sertifikat`, peserta → sertifikat, jenis → template, jenis → sertifikat, template → sertifikat, admin → sertifikat.

**Perubahan database integrasi yang sudah diterapkan dan direncanakan:**

| Tabel                     | Perubahan                                                                                                                                            |
| ------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| `peserta`                 | UUID eksternal unik, sumber/status sumber, status pendaftaran kursus, waktu pembaruan sumber/sinkronisasi; NIS disimpan sebagai teks agar angka nol di depan terjaga |
| `subot_webhook_events` (baru) | ID event unik dan waktu penerimaan untuk deduplikasi webhook                                                                                     |
| `sertifikat`              | Rencana F-14: tambah `status_sinkron` (`belum`, `terkirim`, `gagal`) dan `disinkronkan_pada`                                                          |
| `log_sinkronisasi` (baru) | Rencana: catatan arah, status, pesan galat, dan waktu sinkronisasi; belum diterapkan                                                                 |
| `admin`                   | Rencana F-15: disesuaikan dengan keputusan autentikasi, misalnya `password_hash` boleh kosong bila memakai login bersama                              |

F-13 mencakup penerimaan webhook dan sinkronisasi awal/berkala dari Subot. Pengiriman data sertifikat kembali ke Subot (F-14) belum diimplementasikan.

## Keamanan dan privasi

- Kata sandi admin disimpan ter-hash; hanya admin yang dapat mengubah data.
- **Email peserta** hanya tampil di halaman admin. Tidak dicetak di sertifikat dan tidak muncul di halaman publik, nama berkas, metadata PDF, atau URL.
- Link verifikasi dan QR memakai **token acak**, bukan nomor urut. Halaman verifikasi dibatasi jumlah percobaannya (rate limiting) dan memakai pesan gagal yang seragam.
- PDF disimpan di disk privat yang dipilih melalui `CERTIFICATE_PDF_DISK`; secara default disk-nya `local` (`storage/app/private`). PDF diberikan melalui route aplikasi admin atau verifikasi publik ber-token.
- Nomor sertifikat tidak dapat diubah setelah terbit; kesalahan ditangani dengan pembatalan dan penerbitan ulang.
- **API (rencana):** setiap permintaan antar sistem diautentikasi dengan token, dibatasi jumlahnya, divalidasi isinya, dan dicatat. Token disimpan di `.env`, bukan di kode.
- Situs diakses lewat HTTPS saat produksi.

## Cakupan

**Termasuk:** jenis sertifikat yang dapat dikelola admin, satu jenis pengguna (admin), integrasi data peserta dan sertifikat dengan sistem utama lewat API, halaman verifikasi publik, web responsif (komputer dan ponsel), keluaran berupa berkas PDF.

**Di luar cakupan:** halaman atau akun untuk peserta, pendaftaran peserta, pembayaran, absensi, LMS, aplikasi mobile khusus, pengiriman otomatis lewat email atau WhatsApp, dan pencetakan fisik. Integrasi hanya dengan sistem utama Sukarobot, bukan sistem lain.

## Menunggu konfirmasi perusahaan

**Integrasi**

- Spesifikasi API sistem utama: alamat, format data, autentikasi, dan kolom yang tersedia.
- Arah dan pemicu sinkronisasi: sistem utama mengirim (_push_) atau modul mengambil (_pull_), serta seberapa sering.
- Cara masuk admin: satu login bersama (SSO atau token) atau login terpisah.
- Bentuk akses: satu domain dengan jalur tersendiri, atau subdomain.
- Data apa yang dikirim balik ke sistem utama, dan bagaimana sistem utama menampilkannya kepada siswa.
- Aturan bila data di dua sistem berbeda (sistem mana yang dianggap benar).

**Data dan fitur**

- Asal data peserta untuk magang, PKL, dan ujikom: dari API juga, atau input manual dan impor Excel.
- Apakah email peserta masih wajib, karena tidak lagi dipakai sebagai kunci pencarian.
- Apakah halaman verifikasi publik tetap dipertahankan sebagai tujuan QR code.
- Data yang tampil di halaman verifikasi (nama lengkap atau disamarkan).
- Bentuk tanda tangan (gambar atau tanda tangan elektronik tersertifikasi).
- Format penomoran dan daftar kode jenis yang pasti.
- Migrasi data sertifikat lama.
- Ketersediaan hosting dan domain.

## Instalasi (pengembangan lokal)

Prasyarat: PHP dengan ekstensi `pdo_mysql`, `gd`, `mbstring`, `zip`, `intl`, `fileinfo`; Composer; Node.js (LTS); MySQL/MariaDB.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Buat database `sertifikat_sukarobot` (utf8mb4), lalu atur `.env`:

```
DB_CONNECTION=mysql
DB_DATABASE=sertifikat_sukarobot
DB_USERNAME=root
DB_PASSWORD=
SESSION_DRIVER=file
CACHE_STORE=file
FILESYSTEM_DISK=local
CERTIFICATE_PDF_DISK=local
QUEUE_CONNECTION=database
APP_TIMEZONE=Asia/Jakarta
ADMIN_USERNAME=admin
ADMIN_PASSWORD=          # wajib diisi
```

Jalankan migrasi dan seeder, lalu aplikasi:

```bash
php artisan migrate --seed
composer run dev
```

Buka `http://127.0.0.1:8000`.

Perintah `composer run dev` menjalankan server, Vite, log, dan worker antrean PDF sekaligus. Halaman hasil penerbitan juga otomatis menjalankan satu job PDF per request dan memperbarui status hingga semua PDF siap, sehingga pemrosesan tetap berjalan saat aplikasi lokal hanya dijalankan dengan `php artisan serve`. Worker sertifikat dapat dijalankan di terminal terpisah bila server dijalankan manual atau antrean ingin diproses di latar belakang:

```bash
php artisan queue:work certificate_pdfs --queue=certificate-pdfs --tries=3 --timeout=240
```

Untuk hosting, gunakan antrean database dengan `CERTIFICATE_PDF_QUEUE_DRIVER=database` dan jalankan worker sebagai proses layanan yang selalu aktif. Halaman hasil penerbitan juga memproses antrean satu per satu selama masih terbuka. Jika job gagal setelah tiga percobaan, periksa dengan `php artisan queue:failed`, lalu ulangi job tertentu dengan `php artisan queue:retry <uuid>`.

PDF memakai disk terpisah dari antrean. Untuk pengembangan, biarkan `CERTIFICATE_PDF_DISK=local`. Saat memakai object storage S3-compatible, ubah ke `CERTIFICATE_PDF_DISK=s3` dan isi kredensial serta bucket `AWS_*`; bucket dikonfigurasi privat. Sebelum berpindah disk, salin PDF yang sudah terbit ke disk tujuan dengan mempertahankan object key yang tersimpan di kolom `berkas_pdf`.

### Konfigurasi integrasi Subot

Atur URL API, token API, dan secret webhook khusus untuk setiap lingkungan. Jangan memakai kredensial produksi di staging.

```
SUBOT_API_BASE_URL=https://subot.example.test
SUBOT_API_TOKEN=             # Bearer token untuk sinkronisasi awal/berkala
SUBOT_OAUTH_AUTHORIZATION_URL=https://subot.example.test/oauth/authorize
SUBOT_OAUTH_TOKEN_URL=https://subot.example.test/oauth/token
SUBOT_OAUTH_IDENTITY_URL=https://subot.example.test/api/v1/certificate/me
SUBOT_OAUTH_ISSUER=https://subot.example.test
SUBOT_SSO_CLIENT_ID=         # Client ID public Authorization Code + PKCE
SUBOT_SSO_REDIRECT_URI=      # URL callback absolut, misalnya https://sertifikat.example.test/auth/subot/callback
SUBOT_SSO_SCOPE=sso:profile
SUBOT_API_OAUTH_CLIENT_ID=   # Client ID Client Credentials
SUBOT_API_OAUTH_CLIENT_SECRET=# Client secret Client Credentials
SUBOT_API_OAUTH_SCOPE="certificate:students:read certificate:catalog:read"
SUBOT_WEBHOOK_SECRET=        # secret HMAC yang sama dengan konfigurasi pengirim di Subot
SUBOT_WEBHOOK_TIMESTAMP_TOLERANCE=300
```

`SUBOT_SSO_REDIRECT_URI` harus sama persis dengan redirect URI yang didaftarkan pada client SSO Subot. Jangan memakai secret SSO sebagai secret API Client Credentials.

Untuk sertifikat Kursus, daftar kriteria berdasarkan level diatur pada `config/course-assessments.php`. Level yang belum dipetakan tidak dapat diterbitkan sebagai sertifikat Kursus. Tanggal tanda tangan diisi terpisah dari tanggal penerbitan dan dicetak pada halaman depan. Daftar trainer aktif yang memiliki tanda tangan JPG/PNG terbaca diambil melalui API sertifikat terautentikasi Manajemen Subot menggunakan `SUBOT_API_BASE_URL` dan `SUBOT_API_TOKEN`. Tanda tangan diambil saat penerbitan dan disalin ke penyimpanan privat aplikasi sertifikat sebagai snapshot; trainer yang tanda tangannya tidak dapat diakses tidak ditampilkan dan tidak dapat digunakan untuk menerbitkan sertifikat.

### Integrasi peserta bersertifikat LMS Skillin

LMS Skillin menyediakan daftar program yang memiliki sertifikat terbit dan daftar penerima sertifikatnya. Aplikasi ini menyimpan salinan data peserta dan program agar admin dapat memfilter peserta `SKILLIN` berdasarkan program.

Atur URL dasar LMS dan bearer token yang sama dengan `CERTIFICATE_MANAGEMENT_API_TOKEN` di LMS:

```
LMS_SKILLIN_API_BASE_URL=https://lms.example.test
LMS_SKILLIN_API_TOKEN=
LMS_SKILLIN_WEBHOOK_SECRET=
LMS_SKILLIN_WEBHOOK_TIMESTAMP_TOLERANCE=300
```

Set nilai `LMS_SKILLIN_WEBHOOK_SECRET` sama dengan `CERTIFICATE_MANAGEMENT_WEBHOOK_SECRET` pada LMS; gunakan secret acak yang panjang dan berbeda antar environment. Endpoint penerima adalah `POST /api/integrations/skillin/certificates`. Pengirim menandatangani timestamp dan raw body dengan HMAC-SHA256; timestamp lebih lama dari toleransi ditolak. Event UUID dideduplikasi agar pengiriman ulang tidak membuat data ganda.

Jalankan `php artisan config:clear` setelah mengubah `.env`, lalu `php artisan migrate` dan `php artisan db:seed --class=JenisSertifikatSeeder` pada aplikasi yang sudah berjalan. Sinkronkan data pertama kali dengan `php artisan skillin:sync-certified-participants`. Setelah itu sertifikat baru dikirim ke endpoint webhook segera setelah diterbitkan. Sinkronisasi terjadwal tetap berjalan setiap jam sebagai cadangan melalui Laravel Scheduler setelah `php artisan schedule:work` atau cron scheduler dikonfigurasi.

Di menu **Data Peserta → Pelatihan Skillin**, gunakan filter **Program**. Hanya peserta dengan sertifikat yang sudah tercatat di LMS yang diimpor; sinkronisasi tidak mengambil peserta yang hanya terdaftar atau sekadar memenuhi syarat kelulusan.

Kolom **Aksi** menyediakan pratinjau PDF di tab baru dan unduhan PDF. Jika **Semua Program** dipilih dan peserta memiliki beberapa sertifikat, admin memilih program/sertifikat dari dialog terlebih dahulu. PDF diminta dari endpoint LMS oleh backend saat dibutuhkan; token dan lokasi file tidak dikirim ke browser dan file PDF tidak disalin ke database aplikasi ini.

Pemetaan identitas lokal hanya dibuat oleh operator setelah issuer, subject, dan akun admin diverifikasi:

```bash
php artisan subot:sso-map-admin "<issuer>" "<subject>" <admin_id>
```

Command tersebut hanya berjalan pada environment `local`.

Endpoint webhook penerima:

```
POST /api/integrations/subot/students
```

Konfigurasikan URL lengkap endpoint tersebut pada Subot sebagai `CERTIFICATE_INTEGRATION_WEBHOOK_URL` dan gunakan secret yang sama pada `CERTIFICATE_INTEGRATION_WEBHOOK_SECRET` di Subot serta `SUBOT_WEBHOOK_SECRET` di aplikasi ini. Nilai `SUBOT_API_TOKEN` di aplikasi ini harus sama dengan `CERTIFICATE_INTEGRATION_API_TOKEN` di Subot. Gunakan nilai berbeda untuk staging dan produksi. Webhook diverifikasi dengan HMAC-SHA256 atas `timestamp + "." + raw body`; ID event dideduplikasi dan pembaruan yang lebih lama diabaikan. Payload siswa tidak disimpan dalam log event.

Sinkronisasi manual:

```bash
php artisan subot:sync-students
```

Sinkronisasi seluruh peserta dari Subot dan tabel kursus lokal dijadwalkan setiap jam untuk menangkap perubahan status pendaftaran, karena Subot belum mengirim event khusus untuk perubahan status. Halaman Data Peserta Kursus hanya menyegarkan data Subot untuk peserta pada halaman yang sedang dibuka, sehingga pemuatan halaman tidak perlu menunggu sinkronisasi seluruh siswa. Jalankan scheduler Laravel di server (`php artisan schedule:work` untuk pengembangan, atau scheduler/cron yang menjalankan `php artisan schedule:run` setiap menit di server). Untuk webhook masuk, aplikasi memproses dan menyimpan event secara sinkron sebelum mengirim respons `2xx`; worker queue pengirim webhook tetap dijalankan di sisi Subot.

API Subot perlu menyertakan status semua relasi pendaftaran yang relevan—termasuk yang dibatalkan—agar sinkronisasi berkala dapat menonaktifkan peserta yang pendaftarannya berubah menjadi batal. Sistem sertifikat hanya menganggap pendaftaran `individu` atau `ekskul` yang statusnya bukan dibatalkan sebagai peserta Kursus yang layak. Sebelum produksi, pastikan migrasi UUID sudah diterapkan di Subot dan kedua aplikasi berkomunikasi melalui HTTPS.

## Struktur folder penting

```
app/Models/              Admin, Peserta, JenisSertifikat, TemplateSertifikat, NomorUrut, Sertifikat
database/migrations/     Skema utama dan migrasi integrasi Subot
database/seeders/        Jenis sertifikat dan akun admin awal
storage/app/private/     PDF sertifikat (jika CERTIFICATE_PDF_DISK=local), template, dan berkas privat lain
docs/                    Dokumen requirement, use case, flowchart, ERD
```

## Status pengembangan

- [x] Perencanaan, analisis kebutuhan, dan perancangan (use case, flowchart, ERD)
- [x] Struktur database, model, dan seeder
- [x] F-01 Login dan logout admin
- [x] F-03, F-04 Jenis dan template sertifikat
- [x] F-02 Data peserta (CRUD, impor Excel)
- [x] F-06, F-05, F-07 Penomoran, penerbitan, PDF + QR
- [x] F-08, F-12 Arsip sertifikat admin, pencarian/filter, pembatalan dan alur terbit ulang
- [x] F-11 Verifikasi publik
- [ ] ~~F-09, F-10 Pencarian dan unduh peserta~~ (dihapus dari cakupan: tidak ada pengguna peserta)
- [x] Menerima spesifikasi API peserta Subot
- [x] F-13 Menerima data peserta kursus dari Subot (webhook dan sinkronisasi awal/berkala)
- [ ] F-14 Mengirim data sertifikat ke sistem utama
- [ ] F-15 Akses dari menu sistem utama dan penyesuaian login
- [x] Penyesuaian model dan migrasi data peserta untuk integrasi Subot
- [ ] Penyesuaian dokumen perancangan (use case, flowchart, ERD)
- [ ] Backup database berkala dan pengujian

### Login admin

Halaman login tersedia di `/login`. Akun admin awal dibuat melalui seeder dengan nilai `ADMIN_USERNAME` dan `ADMIN_PASSWORD` dari `.env`. Setelah berhasil masuk, admin diarahkan ke dashboard sementara; fitur pemulihan password belum tersedia dan admin perlu menghubungi administrator sistem. Mekanisme ini bersifat sementara sampai F-15 diputuskan.

### Penerbitan sertifikat

Nomor sertifikat dibuat dalam format `KODE/JJJJ/NNNN` (contoh: `MAGANG/2026/0001`), dengan urutan terpisah per jenis dan tahun terbit. PDF disimpan pada disk privat sesuai `CERTIFICATE_PDF_DISK`; latar template tetap berada di penyimpanan privat aplikasi. QR code mengarah ke halaman verifikasi publik yang hanya menampilkan status dan informasi sertifikat non-pribadi.

## Dokumentasi perancangan

Dokumen requirement, use case, flowchart, dan ERD disimpan di folder `docs/`. Setelah revisi ini, bagian berikut perlu diperbarui:

- **Requirement dan use case:** aktor peserta dan F-09, F-10 dihapus, lalu ditambahkan F-13 sampai F-15 dan sistem utama sebagai aktor eksternal.
- **Flowchart:** alur peserta dihapus. Alur admin ditambah langkah data peserta dari API dan pengiriman data ke sistem utama.
- **ERD:** tambahan kolom pada `peserta` dan `sertifikat`, serta tabel `log_sinkronisasi`.
