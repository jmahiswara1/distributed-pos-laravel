# Sistem POS Terdistribusi & Laporan Kasir

Satu codebase Laravel untuk menjalankan Point of Sale (POS) dalam dua mode:

- `central`: pusat master data, konsolidasi laporan, dan penerima sinkronisasi transaksi.
- `branch`: POS kasir offline-first dengan database lokal cabang yang tetap bisa dipakai saat koneksi pusat putus.

Stack utama:

- Laravel 12
- Breeze + Inertia + Vue 3 + TypeScript
- MySQL untuk pusat dan cabang
- Queue database untuk v1
- PWA web untuk kasir
- Dompdf untuk ekspor PDF
- XLSX writer internal untuk ekspor Excel multi-sheet
- Docker Compose untuk demo pusat + cabang

## Fitur V1

- Login berbasis role `superadmin_pusat`, `manager_cabang`, `kasir`
- Master data pusat untuk cabang, kategori, produk, user, harga, dan terminal
- POS cabang untuk buka shift, transaksi, diskon manual, void, cash in/out, dan tutup shift
- Sinkronisasi hybrid outbox/inbox antara cabang dan pusat
- Laporan cabang dan pusat
- Ekspor PDF dan Excel
- Struk HTML 80mm untuk print browser

## Arsitektur Singkat

1. Pusat menjalankan mode `central` dan menjadi sumber perubahan master data.
2. Tiap cabang menjalankan mode `branch` dengan MySQL lokal sendiri.
3. Transaksi selalu dicatat dulu ke database cabang.
4. Saat koneksi tersedia, cabang mengirim batch transaksi ke pusat dan menarik master data terbaru.

## Prasyarat

- PHP 8.2+
- Composer
- Node.js 20+ dan npm
- MySQL 8.0+ atau MariaDB kompatibel
- Ekstensi PHP minimal: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `dom`

## Struktur Mode Deploy

Contoh topologi awal:

- `sistem_pos_central` untuk server pusat
- `sistem_pos_branch_001` untuk cabang BR-001
- `sistem_pos_branch_002` untuk cabang BR-002

Contoh SQL bootstrap ada di [database/mysql/bootstrap.sql](/E:/Project/sistem-pos/database/mysql/bootstrap.sql).

## Quick Start

1. Install dependency PHP dan frontend.

```powershell
composer install
npm install
```

2. Salin file environment.

```powershell
Copy-Item .env.example .env
```

3. Sesuaikan mode instance dan koneksi database di `.env`.

4. Generate app key, migrate, dan seed data demo.

```powershell
php artisan key:generate
php artisan migrate --seed
```

5. Jalankan worker queue dan server aplikasi.

```powershell
php artisan queue:work
php artisan serve --host=0.0.0.0 --port=8000
```

6. Saat development frontend, jalankan:

```powershell
npm run dev
```

Untuk build produksi:

```powershell
npm run build
```

## Docker

Repo ini sekarang sudah punya setup Docker demo lokal untuk menjalankan pusat dan satu cabang BR-001 sekaligus.

File utama:

- [Dockerfile](/E:/Project/sistem-pos/Dockerfile)
- [docker-compose.yml](/E:/Project/sistem-pos/docker-compose.yml)
- [central.env](/E:/Project/sistem-pos/docker/env/central.env)
- [branch.env](/E:/Project/sistem-pos/docker/env/branch.env)

Layanan yang disediakan:

- `central-app` di `http://localhost:8080`
- `branch-app` di `http://localhost:8081`
- `central-db` MySQL di port host `33060`
- `branch-db` MySQL di port host `33061`
- worker queue untuk pusat dan cabang

Jalankan semua service:

```powershell
docker compose up --build
```

Mode ini akan otomatis:

- menunggu MySQL siap
- menjalankan `php artisan migrate --force`
- menjalankan `php artisan db:seed --force`
- membuat symlink `storage`

Jadi setelah stack hidup, akun demo langsung bisa dipakai:

- pusat: `admin@pos.test` / `password`
- cabang manager: `manager@branch.test` / `password`
- cabang kasir: `cashier@branch.test` / `password`

Catatan Docker:

- `branch-app` diarahkan ke pusat lewat `POS_CENTRAL_URL=http://central-app:8000`
- env Docker memakai `APP_KEY` demo statis, jadi ganti untuk environment non-demo
- setup ini cocok untuk demo lokal dan QA, belum ditujukan sebagai hardening produksi final

## Setup MySQL

Jalankan bootstrap database:

```powershell
mysql -u root -p < database/mysql/bootstrap.sql
```

Lalu pakai database terpisah untuk pusat dan tiap cabang. Minimal:

- pusat memakai `sistem_pos_central`
- cabang BR-001 memakai `sistem_pos_branch_001`
- cabang BR-002 memakai `sistem_pos_branch_002`

Disarankan membuat user MySQL terpisah per instance agar akses lebih aman.

## Contoh `.env` Pusat

```dotenv
APP_NAME="Sistem POS Central"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
APP_FALLBACK_LOCALE=id
APP_FAKER_LOCALE=id_ID

APP_INSTANCE_MODE=central
POS_INSTANCE_ID=pos-central-jakarta
POS_BRANCH_CODE=BR-001
POS_CENTRAL_URL=
POS_VOID_LIMIT=500000
POS_ALLOW_SELF_REGISTRATION=false

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sistem_pos_central
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
```

Catatan:

- `POS_BRANCH_CODE` tidak dipakai aktif di pusat, tetapi aman bila tetap terisi.
- Login pusat tersedia di `/login`, dashboard pusat di `/dashboard`, master data di `/central/master-data`.

## Contoh `.env` Cabang

```dotenv
APP_NAME="Sistem POS Branch BR-001"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://127.0.0.1:8001
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
APP_FALLBACK_LOCALE=id
APP_FAKER_LOCALE=id_ID

APP_INSTANCE_MODE=branch
POS_INSTANCE_ID=pos-branch-br001
POS_BRANCH_CODE=BR-001
POS_CENTRAL_URL=http://127.0.0.1:8000
POS_VOID_LIMIT=500000
POS_ALLOW_SELF_REGISTRATION=false

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sistem_pos_branch_001
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
```

Catatan:

- `POS_BRANCH_CODE` harus sama dengan `branches.code` di database cabang.
- `POS_CENTRAL_URL` wajib diisi pada mode cabang agar sinkronisasi bisa mengirim ke pusat.
- Cabang POS tersedia di `/branch/pos`, dashboard cabang di `/dashboard`.

## Sinkronisasi Demo

Untuk setup lokal cepat, jalankan `php artisan migrate --seed` di pusat dan cabang. Seeder akan membuat data berikut:

- cabang `BR-001` dengan token `sync-token-branch-001`
- cabang `BR-002` dengan token `sync-token-branch-002`
- terminal `BR-001-T1` dan `BR-002-T1`

Dengan begitu, branch BR-001 bisa langsung diset:

- `POS_BRANCH_CODE=BR-001`
- `POS_CENTRAL_URL=http://127.0.0.1:8000`

Jika Anda tidak memakai data seed, pastikan:

1. Cabang dibuat di pusat.
2. `branches.code` sama antara pusat dan cabang.
3. `branches.sync_token` sama antara pusat dan cabang.
4. Branch database memiliki user kasir/manager yang sesuai.

## Akun Demo

- Pusat: `admin@pos.test` / `password`
- Cabang manager: `manager@branch.test` / `password`
- Cabang kasir: `cashier@branch.test` / `password`

Registrasi mandiri dimatikan secara default. Aktifkan hanya jika dibutuhkan dengan `POS_ALLOW_SELF_REGISTRATION=true`.

## Variabel Environment Penting

| Variable | Keterangan |
| --- | --- |
| `APP_INSTANCE_MODE` | Mode aplikasi: `central` atau `branch` |
| `POS_INSTANCE_ID` | ID unik instance untuk audit dan sinkronisasi |
| `POS_BRANCH_CODE` | Kode cabang aktif di mode `branch` |
| `POS_CENTRAL_URL` | Base URL server pusat untuk sinkronisasi cabang |
| `POS_VOID_LIMIT` | Batas nominal void yang memerlukan override |
| `POS_ALLOW_SELF_REGISTRATION` | Mengaktifkan halaman register Breeze |
| `POS_SYNC_TOKEN_HEADER` | Header alternatif token sinkronisasi |
| `POS_SYNC_BRANCH_HEADER` | Header kode cabang untuk API sinkronisasi |

## Perintah Penting

Menjalankan test:

```powershell
php artisan test
```

Menjalankan queue worker:

```powershell
php artisan queue:work
```

Melihat route laporan:

```powershell
php artisan route:list --name=reports
```

## URL Penting

- `/login`
- `/dashboard`
- `/central/master-data`
- `/central/reports`
- `/branch/pos`
- `/branch/reports`

## Catatan Produksi

- Gunakan MySQL lokal terpisah di tiap cabang, bukan berbagi database antarcabang.
- Jalankan queue worker sebagai service permanen.
- Gunakan HTTPS/TLS untuk akses ke pusat.
- Rotasi `sync_token` bila perangkat cabang diganti.
- Batasi akses web cabang hanya di LAN toko bila dipakai untuk kasir.
