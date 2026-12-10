# AMS — Audit Management System

Aplikasi pengelolaan audit internal untuk **Internal Audit PT Citilink Indonesia**, dibangun dengan Laravel 12.

Alur kerja penugasan audit mengikuti Internal Audit Manual (IAM):

```
Risk Assessment → Annual Audit → SPT → Audit Program → KKP → DTS → LHA → Exsum → MTL / BATL → Closed
```

## Modul

| Modul | Keterangan |
| --- | --- |
| Risk Assessment | Register risiko per Group Divisi, dashboard, impor Excel, audit trail |
| Annual Audit | Rencana audit tahunan, tim audit per audit, progres per tahap |
| SPT | Surat Perintah Tugas (DA-001/002/003SPT), review Penyelia, persetujuan Penanggungjawab, unggah SPT bertanda tangan |
| Audit Program | Program audit (DA-004AP), review & persetujuan |
| KKP | Kertas Kerja Pemeriksaan (DA-005KKP), rich text, lampiran, ringkasan otomatis |
| DTS / Temuan | Daftar Temuan Sementara dan rekomendasi |
| LHP | Laporan Hasil Pemeriksaan |
| Tindak Lanjut (MTL) & BATL | Pemantauan tindak lanjut dan berita acara |
| Bank Audit, Dokumen, Laporan | Arsip, dokumen audit, laporan & ekspor |
| Kalender Kerja | Hari kerja, libur nasional & cuti bersama, kalkulator hari kerja |
| Backend (Super Admin) | Manajemen user, Group Divisi, Direktorat, perubahan struktur, role |

## Teknologi

- PHP 8.2+, Laravel 12, MySQL 8 (pengujian memakai SQLite in-memory)
- Blade, Tailwind CSS 3, Alpine.js, Vite
- spatie/laravel-permission, maatwebsite/excel, barryvdh/laravel-dompdf, HTMLPurifier
- TinyMCE 7 (di-host sendiri di `public/vendor/tinymce`)

## Instalasi lokal

Kebutuhan: PHP 8.2+ (ekstensi `pdo_mysql`, `mbstring`, `gd`, `zip`, `fileinfo`), Composer, Node.js 20+, MySQL.

```bash
composer install
npm install

cp .env.example .env
php artisan key:generate
# Atur DB_* di .env, lalu:
php artisan migrate --seed

npm run build                 # atau `npm run dev` saat pengembangan
php artisan office:install    # mesin editor Word/Excel menu Documents (unduh ±600 MB, terpasang ±240 MB di public/vendor/onlyoffice)
php artisan serve
```

Siapkan kalender kerja (dibutuhkan untuk menghitung tanggal SPT & Audit Program):

```bash
php artisan calendar:generate 2026 2027
php artisan calendar:sync-holidays
```

> Daftar libur nasional ada di `database/data/national_holidays.php`. Tambahkan tahun baru di sana, lalu jalankan `calendar:sync-holidays`.

## Konfigurasi penting (`.env`)

| Variabel | Fungsi |
| --- | --- |
| `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET`, `MICROSOFT_TENANT_ID` | Login akun Microsoft (lihat bagian di bawah). |
| `MICROSOFT_REDIRECT_URI` | Bawaan `${APP_URL}/auth/microsoft/callback`; harus sama dengan Redirect URI di Azure. |
| `AUTH_PASSWORD_LOGIN` | `true` = form login email & password (darurat) ikut tampil. **Set `false` di produksi.** |
| `VP_OTP_PHONE` | Nomor VP penerima OTP otorisasi perubahan email. **Wajib diisi.** |
| `VP_OTP_SMS_DRIVER` | `log` (pengembangan), `whatsapp_cloud`, atau `generic_http` |
| `WHATSAPP_CLOUD_*` | Kredensial WhatsApp Cloud API bila driver `whatsapp_cloud` |

Berkas unggahan (SPT bertanda tangan, lampiran KKP, foto profil) disimpan di disk privat `storage/app/private` dan disajikan lewat route, jadi `storage:link` tidak diperlukan. Pastikan folder `storage/` ikut dicadangkan.

## Login akun Microsoft (Entra ID)

Semua user masuk dengan akun Microsoft. Hanya akun yang terdaftar di **Backend → Manajemen User → Akun Microsoft** yang dapat masuk; tidak ada pendaftaran mandiri. Saat login pertama, akun AMS diikat ke object ID Entra akun tersebut, sehingga akun lain yang kelak memakai alamat yang sama tidak bisa masuk. Bila Akun Microsoft seorang user diganti, ikatan lama dilepas otomatis.

Langkah pendaftaran aplikasi (dilakukan admin Azure / IT Citilink):

1. Portal Azure → **Microsoft Entra ID → App registrations → New registration**.
   - Name: `AMS Citilink Internal Audit`
   - Supported account types: **Accounts in this organizational directory only** (single tenant)
   - Redirect URI: **Web** → `https://<domain-ams>/auth/microsoft/callback` (lokal: `http://localhost:8000/auth/microsoft/callback`)
2. Salin **Application (client) ID** → `MICROSOFT_CLIENT_ID`, dan **Directory (tenant) ID** → `MICROSOFT_TENANT_ID`.
3. **Certificates & secrets → New client secret**, salin *Value* → `MICROSOFT_CLIENT_SECRET` (catat tanggal kedaluwarsanya).
4. **API permissions**: pastikan `Microsoft Graph → User.Read` (delegated) ada, lalu *Grant admin consent*.
5. Jalankan `php artisan config:clear` (atau `php artisan optimize` di server).

Akun bawaan setelah migrasi `2026_11_02_000001`:

- Super Admin → `admin.da@citilink.co.id` (akun Microsoft yang sudah ada). Administrator → `admin.ams@citilink.co.id`, **harus dibuat oleh IT di Entra ID** (atau diganti ke akun lain di Manajemen User).
- User lain → akun dummy `nama@ams-dummy.onmicrosoft.com`. **Ganti per user** dengan akun Microsoft aslinya di Manajemen User.

Selama App Registration belum siap, set `AUTH_PASSWORD_LOGIN=true` agar tetap bisa masuk dengan email & password.

## Database Supabase (PostgreSQL)

Aplikasi berjalan di MySQL maupun PostgreSQL/Supabase. Untuk Supabase:

1. Dashboard Supabase → **Connect** → bagian **Session pooler** (bukan *Direct connection*, yang umumnya hanya IPv6). Isi `.env`: `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT=5432`, `DB_DATABASE=postgres`, `DB_USERNAME=postgres.<project-ref>`, `DB_PASSWORD`, `DB_SSLMODE=require`.
2. PHP butuh ekstensi `pdo_pgsql` (XAMPP: aktifkan `extension=pdo_pgsql` dan `extension=pgsql` di `php.ini`).
3. Buat struktur tabel: `php artisan migrate --force`.
4. Pindahkan data dari MySQL lama (opsional): `php artisan db:import-mysql` (opsi `--host`, `--database`, `--username`, `--password` untuk MySQL sumber). Isi tabel tujuan diganti seluruhnya, jumlah baris dicocokkan di akhir.

**Pilih region Supabase terdekat dengan server aplikasi** (untuk pengguna/server di Indonesia: *Southeast Asia (Singapore)*). Setiap halaman menjalankan belasan query; dengan database di benua lain tiap query butuh ratusan milidetik dan halaman bisa memakan beberapa detik.

Agar perpindahan menu tetap cepat:

- `SESSION_DRIVER=file` dan `CACHE_STORE=file` (bawaan `.env.example`): sesi login & cache tidak menambah 3–4 query database di setiap halaman. Pakai `database`/`redis` hanya bila aplikasi berjalan di lebih dari satu server.
- Server aplikasi sebaiknya satu region dengan Supabase (Singapore), sehingga tiap query hanya beberapa milidetik.
- Di produksi jalankan `php artisan optimize` (cache config, route, view).

## Deploy ke server

```bash
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build       # juga menyalin TinyMCE ke public/vendor/tinymce
php artisan migrate --force
php artisan optimize          # cache config, route, view, event
```

Di `.env` produksi pastikan: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` sesuai domain, `APP_KEY` terisi, `MICROSOFT_*` terisi, dan `AUTH_PASSWORD_LOGIN=false`.

### Keamanan setelah deploy

- Migrasi `2026_10_19_000001_create_super_admin_account` dan `DatabaseSeeder` membuat akun dengan password **`password`** (antara lain `superadmin@ams.com` dan `admin@ams.com`). Password ini hanya berlaku untuk login darurat; dengan `AUTH_PASSWORD_LOGIN=false` tidak bisa dipakai. Bila login darurat diaktifkan, **ganti semua password tersebut dulu**. Jangan menjalankan `db:seed` di produksi kecuali memang diperlukan.
- Dokumen referensi internal (`docs/`, template DA-00xSPT, IAM, data MTL) sengaja tidak ikut repository (lihat `.gitignore`).

## Pengujian & gaya kode

```bash
php artisan test              # seluruh tes fitur (SQLite in-memory)
vendor/bin/pint               # merapikan gaya kode PHP (preset Laravel, lihat pint.json)
vendor/bin/pint --test        # cek saja tanpa mengubah
```

## Struktur folder utama

```
app/
  Console/Commands/     Perintah artisan kalender kerja
  Http/Controllers/     Controller per modul (Backend/ untuk Super Admin)
  Models/               Model Eloquent (Concerns/ berisi trait bersama)
  Services/             Layanan: kalkulator hari kerja, OTP VP, ringkasan KKP
  Support/              Helper domain: risiko, teks SPT, rich text, laporan
config/                 audit.php, risk.php, organization.php, findings.php, ai.php
database/
  data/                 Data statis (libur nasional)
  migrations/ seeders/
resources/views/
  layouts/              app.blade.php (kerangka) + partials/ (sidebar, header, modal, skrip)
  <modul>/              View per modul, partial di <modul>/partials
tests/Feature/          Tes fitur per modul
```
