# Konco Space Admin Dashboard

Web admin dashboard untuk coffee shop **Konco Space**. Mengelola menu, stok bahan baku, diskon, order, pegawai, opname stok, dan laporan penjualan.

Bagian dari ekosistem Konco Space: backend REST API + admin web (repo ini) + Flutter customer/employee app. Kedua app mobile (`customer_app`, `employee_app`) konsumsi API ini lewat token Sanctum (`Authorization: Bearer`) — tidak ada koneksi DB langsung dari mobile.

Stack: **Laravel 13**, **PHP 8.4**, **Tailwind CSS v4**, **Vite**, **PostgreSQL/SQLite**.

> **Urutan menjalankan ekosistem:** jalankan **webadmin (repo ini) dulu** karena database + API ada di sini. Setelah `http://127.0.0.1:8000` hidup, baru jalankan `cofflow-employee` / `cofflow-customer`. Lihat [Quick Start](#quick-start-lokal).

---

## Fitur Utama

-   **Autentikasi role-based** — login admin via web session (Sanctum untuk mobile API).
-   **Navigasi sidebar bertingkat** — grup menu (Utama, Katalog & Stok, Pelanggan & Penjualan, Sistem) bisa dibuka-tutup. Diskon dan Membership punya dropdown submenu sendiri, jadi tidak ada lagi barisan tab di halamannya. Grup dan dropdown yang berisi halaman aktif terbuka otomatis.
-   **Dashboard analitik** — kartu ringkasan hari ini, chart penjualan 7 hari, top 5 menu 30 hari, **panel statistik per-candle** (klik bar di chart → drill down statistik harian).
-   **Manajemen Menu** — CRUD menu, upload foto via `ImageUploadService` (Supabase Storage dengan automatic local fallback), kategori, status aktif/nonaktif, editor **BOM** (Bill of Materials).
-   **Manajemen Condiment & Condiment BOM** — grup add-on (single/multi select) dengan **drag-to-reorder** opsi. Opsi condiment dapat memiliki resep bahan baku sendiri (**Condiment BOM**, misal: opsi _Large_ menambah potongan 50ml susu).
-   **Manajemen Stok & Audit Trail** — bahan baku, restock, highlight kritis (`current_stock < minimum_stock`). Setiap perubahan tercatat di tabel `stock_adjustments` (`type`: `manual`, `restock`, `order_deduct`, `order_restore`, `opname`) dengan delta dan user yang bertanggung jawab.
-   **Stock Restoration Guard** — pelacakan `stock_restored_at` pada pesanan untuk menjamin stok hanya dikembalikan tepat satu kali saat pesanan dibatalkan.
-   **Opname Stok** — kasir/admin catat stok fisik end-of-shift, admin review & approve untuk menyesuaikan `current_stock`. Variance tracking + reason code.
-   **Diskon** — 3 jenis: per-produk, kode promo, dan event discount (multi-menu), masing-masing diakses lewat dropdown **Diskon** di sidebar. Potongan khusus member per tier diatur di halaman Membership.
-   **Membership & Poin** — member customer mendapat poin dari pesanan aplikasi customer (lihat [Program Poin Member](#program-poin-member)). Poin hanya menjadi indikator tier, tidak ditukar, dan **direset ke 0 setiap awal tahun** (bisa dimatikan). **Tier dibuat sendiri oleh admin** (nama + minimal poin), customer yang belum mencapai tier mana pun berstatus _Tierless_. Dropdown **Membership** di sidebar berisi 6 submenu: Member, Riwayat Poin, Tier, Pengaturan Poin, Reward Poin (potongan % per tier), dan Benefit (keuntungan tiap tier).
<<<<<<< HEAD
-   **Order Monitor** — daftar order dengan filter status/tipe/tanggal. Tampilan terurut per hari secara kronologis (`DATE(created_at) ASC, queue_number ASC`) dengan format nomor antrean 3 digit (`#001`, `#002`, dst.) yang mereset setiap pergantian hari. **Admin bisa mengubah status pesanan ke status mana pun**, termasuk mundur, untuk mengoreksi salah pencet kasir; stok dan poin ikut disesuaikan otomatis (lihat [Ubah Status Pesanan](#ubah-status-pesanan-web-admin)).
-   **Pegawai** — kelola akun kasir/admin: tambah, edit, aktif/nonaktif, dan **hapus** (soft delete, riwayat tetap utuh; lihat [Hapus Pegawai](#hapus-pegawai)).
=======
-   **Order Monitor** — daftar order dengan filter status/tipe/tanggal. Tampilan terurut per hari secara kronologis (`DATE(created_at) ASC, queue_number ASC`) dengan format nomor antrean 3 digit (`#001`, `#002`, dst.) yang mereset setiap pergantian hari. **Admin bisa mengubah status pesanan** dari halaman detail (lihat [Ubah Status Pesanan](#ubah-status-pesanan-web-admin)).
-   **Info Toko & FAQ** — kontak toko, jam buka, dan pertanyaan umum yang tampil di halaman Bantuan aplikasi customer. Kontak yang dikosongkan tidak ditampilkan.
-   **Pegawai** — kelola akun kasir/admin, aktif/nonaktif.
>>>>>>> 602986c578dcb0d09e326f95c3b26733d07d7ea5
-   **Laporan** — laporan rentang tanggal: total order, revenue, per metode bayar, top 10 menu.
-   **Push Notification** — FCM alerts ke kasir/admin saat order baru, stok kritis, status berubah; ke customer saat status pesanan berubah, poin bertambah, dan naik tier.
-   **Payment Gateway** — integrasi Midtrans (QRIS + Virtual Account) dengan webhook signature verification.
-   **Scheduler** — pembatalan otomatis order QRIS/VA yang lewat batas bayar (tiap menit) dan reset poin tahunan (dicek harian). Lihat [Scheduler](#scheduler-tugas-otomatis).

---

## Arsitektur

### Pola: MVC + Service Layer + Observer

```
Request → Controller (thin) → Service (business logic) → Model → Database
                                    ↕
                              Observer (side effects: FCM, stock)
```

-   **Controller tipis** — hanya validasi input, delegasi ke service, dan return response.
-   **Service class** mengenkapsulasi business logic:

| Service           | Tanggung Jawab                                                                                                                                      |
| ----------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `StockService`    | Validasi stok, deduction (dengan `lockForUpdate` untuk mencegah race condition), restoration pada cancel, opname adjustment                         |
| `DiscountService` | Kalkulasi diskon multi-layer (produk, event, promo, potongan tier member), batch-load untuk optimasi query                                          |
| `LoyaltyService`  | Hitung poin, tentukan tier dari poin, award poin saat order selesai, tarik kembali poin saat order batal selesai, penyesuaian manual, reset tahunan |
| `MidtransService` | Payment gateway QRIS/VA, webhook signature verification (reject di production bila key kosong)                                                      |
| `FcmService`      | Push notification via Firebase + persist ke DB                                                                                                      |
| `QueueService`    | Generate queue number harian dengan atomic locking                                                                                                  |

-   **OrderObserver** — hook ke event `created`/`updated` untuk trigger FCM alerts, stock restoration saat cancel, dan award poin saat completed. Berlaku sama untuk perubahan status dari aplikasi kasir maupun dari web admin.
-   **Dual controller hierarchy**: `Api/` return JSON via `ApiResponse` trait; `Web/` return Blade views.
-   **Discount tidak stack** — saat banyak diskon eligible per item, hanya nilai terbesar yang dipakai.
-   **Status FSM aplikasi kasir** divalidasi di `StaffOrderController` (hanya maju):
    `pending → processing → ready → completed`, `pending|processing → cancelled` (restore stok).
    Web admin tidak dibatasi alur ini, supaya admin bisa mengoreksi kesalahan kasir.

### Concurrency & Data Integrity

-   **Stock deduction** menggunakan `lockForUpdate()` pada ingredients di dalam `DB::transaction()` — mencegah race condition saat concurrent orders.
-   **Queue number** menggunakan `lockForUpdate()` pada `MAX(queue_number)` — mencegah duplicate queue numbers.
-   **Order creation atomic** — validasi stok, create order, insert items, deduct stok semua di dalam satu transaction. Gagal di step manapun → rollback semua.
-   **Ubah status dari web admin** — baris order dikunci dengan `lockForUpdate()`, dan pemotongan stok ulang, penarikan poin, serta perubahan status berjalan dalam satu transaction. Kalau stok tidak cukup untuk memulihkan pesanan, semuanya dibatalkan.
-   **Poin member** — award poin, penarikan poin, dan reset tahunan berjalan di dalam transaction dengan `lockForUpdate()`. Award idempoten lewat `points_awarded_at`, reset idempoten lewat `loyalty_settings.last_reset_year`.
-   **Webhook signature** — di-reject di production bila server key tidak dikonfigurasi. Hanya bypass di local/testing.

### API Response Format

Semua endpoint menggunakan envelope konsisten:

```json
{ "success": true, "data": { ... }, "message": "OK" }
```

Error di-wrap secara global di `bootstrap/app.php`:

-   `ValidationException` → 422
-   `AuthenticationException` → 401
-   `ModelNotFoundException` → 404
-   Generic → 500

---

## Design System

Warna dan icon **mengikuti `cofflow-employee`** (acuan tema ketiga app). Brand tokens didefinisikan di [resources/css/app.css](resources/css/app.css) via Tailwind v4 `@theme`:

| Token         | Hex       | Sama dengan (employee) | Pakai untuk                                    |
| ------------- | --------- | ---------------------- | ---------------------------------------------- |
| `primary`     | `#3E2723` | `AppColors.primary`    | Espresso brown — header, sidebar, primary CTAs |
| `secondary`   | `#F5F5DC` | `AppColors.background` | Oatmeal cream — page background                |
| `accent`      | `#81C784` | `AppColors.accent`     | Matcha green — sukses, add buttons, today bar  |
| `accent-dark` | `#2E7D32` | —                      | Teks di atas `accent-50` supaya terbaca        |
| `alert`       | `#E57373` | `AppColors.alert`      | Cinnamon red — error, kritis, delete           |

Komponen reusable:

-   **`.btn-action`** + variants (`.btn-add` / `.btn-edit` / `.btn-delete` / `.btn-info`) — konsistensi tombol aksi. Ukurannya ringkas untuk tabel desktop (tinggi minimal `2rem`, font `0.75rem`), dan otomatis naik ke `2.5rem` di layar ≤ 640px supaya tetap nyaman disentuh di HP. Merah (`.btn-delete`) dipakai khusus aksi hapus/destruktif; aksi seperti Nonaktifkan dan Detail memakai `.btn-info`.
-   **`.btn-action-lg`** — tombol form utama (Simpan, Cari, Tambah, Kembali), sedikit lebih besar dari tombol tabel (tinggi minimal `2.375rem`, font `0.8125rem`).
-   **`.table-actions`** — wadah tombol aksi di kolom tabel (grid 2 kolom, lebar seragam lewat variabel `--table-action-width`).
-   **`.status-pill`** + variants (`.is-success` / `.is-danger` / `.is-warning` / `.is-info` / `.is-muted` / `.is-strong`) — badge status seragam di seluruh halaman. Tier member memakai `.is-strong`, status _Tierless_ memakai `.is-muted`. Status pesanan: Pending = `.is-warning`, Processing = `.is-info`, Ready = `.is-success`, Completed = `.is-strong`, Cancelled = `.is-danger`.
-   **Sidebar** ([resources/views/admin/partials/sidebar.blade.php](resources/views/admin/partials/sidebar.blade.php)) — semua menu didefinisikan di array `$navItems`. Setiap item punya `section` (grup), dan item yang berisi `children` + `default_tab` otomatis dirender sebagai dropdown yang submenunya menuju `?tab=<key>`. Dropdown memakai elemen `<details>` tanpa JavaScript. Class `.nav-section` dipakai untuk grup dan `.nav-group` untuk dropdown menu. Judul grup, menu, dan submenu memakai ukuran teks yang sama (`text-sm`).
-   **`<x-icon>`** ([resources/views/components/icon.blade.php](resources/views/components/icon.blade.php)) — icon **Material Icons (outlined)**, set yang sama dengan `Icons.*` di Flutter. Tanpa dependency tambahan.
    ```blade
    <x-icon name="dashboard" class="h-5 w-5" />
    <x-icon :name="$item['icon']" class="h-5 w-5 shrink-0" />
    ```
    Tambah icon baru: ambil isi `<svg>` dari `https://unpkg.com/@material-design-icons/svg/outlined/<nama>.svg`, lalu tambahkan ke array `$paths` dengan key = nama icon Flutter (mis. `receipt_long`).

Menambah dropdown baru di sidebar cukup dengan menambahkan `default_tab` dan `children` pada item di `$navItems`, misalnya:

```php
['section' => 'Sistem', 'route' => 'admin.report.index', 'match' => 'admin.report.*', 'label' => 'Laporan', 'icon' => 'assessment',
    'default_tab' => 'sales',
    'children' => ['sales' => 'Penjualan', 'stock' => 'Stok']],
```

Halaman tujuannya cukup membaca `$request->query('tab', '<default>')` di controller.

Typography: **Poppins** untuk display/heading, **Roboto** untuk body.

---

## Quick Start Lokal

### Prasyarat

| Tool          | Versi                                                                  | Cek           |
| ------------- | ---------------------------------------------------------------------- | ------------- |
| PHP           | **8.4** (minimal 8.3; `composer.lock` berisi Symfony 8 yang butuh 8.4) | `php -v`      |
| Ekstensi PHP  | `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `fileinfo`, `sodium`   | `php -m`      |
| Composer      | 2.x                                                                    | `composer -V` |
| Node.js + npm | 20+                                                                    | `node -v`     |
| Database      | SQLite (default, tanpa install) atau PostgreSQL 15                     | —             |

### Setup pertama kali (sekali saja)

Jalankan dari folder `cofflow-webadmin`:

```powershell
# 1. Install dependency PHP + JS
composer install
npm install

# 2. Buat file environment + app key
copy .env.example .env            # Linux/Mac: cp .env.example .env
php artisan key:generate

# 3. Buat database SQLite + isi data dummy
New-Item database\database.sqlite -ItemType File   # Linux/Mac: touch database/database.sqlite
php artisan migrate --seed

# 4. Link folder upload gambar + build CSS/JS
php artisan storage:link
npm run build
```

Pastikan `.env` berisi `APP_TIMEZONE=Asia/Jakarta`, supaya jam pesanan dan jadwal reset poin mengikuti WIB.

### Menjalankan (setiap kali)

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Buka **http://127.0.0.1:8000/login**. Biarkan terminal ini tetap terbuka — employee/customer app memanggil API di `http://127.0.0.1:8000/api`.

Opsional:

-   Saat mengedit Blade/CSS: jalankan `npm run dev` di terminal kedua untuk hot reload. Ini **bukan** pengganti `php artisan serve`. Tetap buka aplikasi di `http://127.0.0.1:8000`, bukan di alamat Vite (`:5173`).
-   Supaya tugas otomatis (pembatalan order kedaluwarsa, reset poin tahunan) ikut jalan: `php artisan schedule:work` di terminal lain. Lihat [Scheduler](#scheduler-tugas-otomatis).

Cek API hidup:

```powershell
Invoke-RestMethod http://127.0.0.1:8000/api/auth/login -Method Post -ContentType 'application/json' `
  -Headers @{Accept='application/json'} -Body '{"email":"kasir@cofflow.test","password":"password"}'
```

Harus mengembalikan `success: True` + `token`.

### Lanjut: jalankan employee app

Setelah server di atas hidup, buka terminal baru:

```powershell
cd ..\cofflow-employee
flutter run -d chrome --web-port 8080 --dart-define=API_BASE_URL=http://127.0.0.1:8000/api
```

Detail lain (emulator Android, device fisik) ada di README `cofflow-employee`.

### Backup database (SQLite)

Sebelum menjalankan migration yang mengubah tabel, salin dulu file database. Matikan `php artisan serve` sebelum menyalin.

```powershell
New-Item "$env:USERPROFILE\Documents\Backup Cofflow" -ItemType Directory -Force
Copy-Item database\database.sqlite "$env:USERPROFILE\Documents\Backup Cofflow\database-backup.sqlite"
```

`New-Item` wajib dijalankan dulu supaya folder tujuan ada. Kalau folder Documents ada di OneDrive dan perintah itu gagal, simpan saja salinan di folder `database` (`database\database-backup.sqlite`), karena `database/*.sqlite` tidak ikut ter-commit.

Mengembalikan:

```powershell
Copy-Item "$env:USERPROFILE\Documents\Backup Cofflow\database-backup.sqlite" database\database.sqlite -Force
```

### Troubleshooting

| Gejala                                                                                                               | Penyebab                                                      | Solusi                                                                                                                    |
| -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| `Composer detected issues in your platform: ... PHP version ">= 8.4.0"`                                              | PHP lokal lebih lama (mis. XAMPP 8.2)                         | Upgrade ke PHP 8.4. Darurat untuk dev saja: `composer install --ignore-platform-req=php --ignore-platform-req=ext-sodium` |
| `'php' is not recognized`                                                                                            | PHP tidak ada di PATH                                         | Tambah folder PHP ke PATH, mis. `$env:PATH = "C:\xampp\php;$env:PATH"`                                                    |
| `Class "...ServiceProvider" not found`                                                                               | `vendor/` tidak sinkron dengan `composer.lock`                | `composer install`, lalu `php artisan package:discover`                                                                   |
| `Vite manifest not found`                                                                                            | Asset belum di-build                                          | `npm run build`                                                                                                           |
| Browser menampilkan "This is the Vite development server..."                                                         | Yang dibuka alamat Vite (`:5173`), bukan aplikasi Laravel     | Jalankan `php artisan serve`, lalu buka `http://127.0.0.1:8000/login`                                                     |
| Halaman tampil tanpa style setelah ganti CSS                                                                         | Cache view/asset lama                                         | `npm run build` lalu `php artisan view:clear`                                                                             |
| Ukuran tombol / panah dropdown sidebar tidak berubah setelah edit `app.css`                                          | CSS belum di-build ulang, atau browser memakai cache lama     | `npm run build`, lalu refresh dengan Ctrl+F5. Kalau ada file `public/hot` tapi `npm run dev` tidak jalan, hapus file itu  |
| `Copy-Item : Could not find a part of the path ...\Backup Cofflow\...`                                               | Folder backup belum dibuat                                    | Jalankan `New-Item "$env:USERPROFILE\Documents\Backup Cofflow" -ItemType Directory -Force` dulu                           |
| Gambar menu tidak muncul                                                                                             | Belum ada symlink storage                                     | `php artisan storage:link`                                                                                                |
| Employee app: `Connection refused` / CORS                                                                            | Server webadmin belum jalan atau beda port                    | Jalankan `php artisan serve --host=127.0.0.1 --port=8000` dulu                                                            |
| Server mati / error saat simpan, ubah, hapus (PATCH/PUT/DELETE)                                                      | PHP 8.2 (mis. XAMPP) crash di request ini                     | Pakai PHP 8.4, mis. `& "$env:USERPROFILE\php84\php.exe" artisan serve --host=127.0.0.1 --port=8000`                       |
| Jam pesanan selisih 7 jam / reset poin jalan jam 07:05                                                               | Timezone belum diset                                          | Isi `APP_TIMEZONE=Asia/Jakarta` di `.env`, lalu `php artisan config:clear`                                                |
| `no such column: min_item_price` / tabel poin tidak ada                                                              | Migration baru belum dijalankan                               | `php artisan migrate` lalu `php artisan db:seed --class=LoyaltySeeder`                                                    |
| `no such table: membership_tiers` / submenu Tier error                                                               | Migration tier dinamis belum dijalankan                       | Backup database, lalu `php artisan migrate`                                                                               |
| Migration `create_membership_tiers` gagal di tengah, lalu `table "membership_tiers" already exists`                  | Percobaan pertama sempat membuat sebagian tabel sebelum gagal | Kembalikan database dari backup, cek `php artisan migrate:status` (harus _Pending_), lalu `php artisan migrate` lagi      |
| `no such column: users.deleted_at` / halaman apa pun error setelah update                                            | Migration soft delete pegawai belum dijalankan                | Backup database, lalu `php artisan migrate`                                                                               |
| `Route [...] not defined` (mis. `admin.membership.tiers.store`, `admin.orders.status.update`, `admin.staff.destroy`) | Route belum ditambahkan / cache route lama                    | Cek `routes/web.php`, lalu `php artisan route:clear`                                                                      |
| `View [admin.orders.partials.status-form] not found`                                                                 | File partial form ubah status belum dibuat                    | Buat `resources/views/admin/orders/partials/status-form.blade.php`, lalu `php artisan view:clear`                         |
| Tes `DEPR ... Implicitly marking parameter ... as nullable is deprecated`                                            | Parameter boleh-null ditulis tanpa `?` (PHP 8.4)              | Tulis tipe dengan `?`, mis. `?User $as = null`                                                                            |
| Poin tidak direset di awal tahun                                                                                     | Scheduler tidak jalan, atau toggle reset dimatikan            | Jalankan scheduler (lihat [Scheduler](#scheduler-tugas-otomatis)) dan cek **Membership → Pengaturan Poin**                |

### Login Seeded

| Email                   | Password   | Role     |
| ----------------------- | ---------- | -------- |
| `admin@cofflow.test`    | `password` | admin    |
| `kasir@cofflow.test`    | `password` | kasir    |
| `customer@cofflow.test` | `password` | customer |

Plus 5 customer dummy (`cust1@cofflow.test` … `cust5@cofflow.test`).

---

## Ubah Status Pesanan (Web Admin)

Admin bisa mengubah status pesanan langsung dari web: **Order Monitor → tombol Detail → kotak "Ubah Status"** di kolom kanan.

-   **Khusus akun admin.** Route-nya ada di grup `admin` (middleware `EnsureAdmin`), dan controller mengecek role sekali lagi. Kasir, owner, dan tamu yang mencoba akses diarahkan ke halaman login.
-   **Semua status bisa dipilih**, termasuk mundur, untuk mengoreksi salah pencet kasir (misalnya kasir menekan Ready padahal belum siap, atau menekan Cancelled). Status sekarang ditandai _(saat ini)_. Memilih status yang sama ditolak.
-   **Nama status sama di semua tempat** (filter, badge daftar, detail, riwayat, dropdown): Pending, Processing, Ready, Completed, Cancelled.
-   **Efek samping disesuaikan otomatis:**

    | Perubahan                                    | Yang terjadi                                                                                                                   |
    | -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
    | Antar Pending / Processing / Ready           | Hanya status yang berubah; customer dapat notifikasi                                                                           |
    | Ke **Cancelled**                             | Stok bahan dikembalikan (sekali saja)                                                                                          |
    | Dari **Cancelled** ke status lain (pulihkan) | Stok dipotong lagi. Kalau stok sudah tidak cukup, perubahan **ditolak** dengan pesan merah                                     |
    | Ke **Completed**                             | Poin member masuk                                                                                                              |
    | Dari **Completed** ke status lain            | Poin yang sudah masuk **ditarik kembali** (tercatat di Riwayat Poin); kalau di-Completed-kan lagi, poin masuk lagi tanpa dobel |

-   Perubahan yang berdampak (ke Cancelled, memulihkan pesanan Cancelled, keluar dari Completed) meminta **konfirmasi** dulu.
-   Setiap perubahan tercatat di **Riwayat Status** pesanan beserta nama admin dan catatan (opsional, default "Diubah dari web admin (X → Y)").
-   **Status pembayaran tidak ikut berubah.** Refund pesanan QRIS/VA yang sudah dibayar tetap diurus manual; pesanan yang dipulihkan tetap dengan status bayar sebelumnya. Pemakaian kode promo juga tidak diubah.
-   **Aplikasi kasir tetap memakai alur maju** (`StaffOrderController`). Koreksi salah pencet dilakukan admin lewat web.

Route: `PATCH /admin/orders/{order}/status` (`admin.orders.status.update`). Test: `php artisan test --filter=AdminOrderStatusTest`.

---

## Hapus Pegawai

Menu **Pegawai → tombol Hapus** (merah) di baris pegawai. Muncul konfirmasi dulu sebelum dihapus.

-   **Soft delete, bukan hapus permanen.** Data pegawai dipakai di banyak riwayat (pesanan yang ditangani, Riwayat Status, mutasi stok, opname, chat CS). Hapus permanen akan ditolak database, atau malah ikut menghapus riwayat mutasi stok. Dengan soft delete, baris user hanya diberi tanda `deleted_at`.
-   Setelah dihapus, pegawai:
    -   hilang dari daftar Pegawai;
    -   **tidak bisa login** lagi di web maupun aplikasi kasir (token Sanctum dicabut, `is_active` jadi false);
    -   **namanya tetap tampil** di semua riwayat (relasi `cashier`, `changedBy`, `adjustedBy`, `performedBy`, `reviewedBy`, `sender`, `creator` memakai `withTrashed()`).
-   **Email dibebaskan** (diganti menjadi `deleted-<id>-<email lama>`), jadi email yang sama bisa dipakai untuk akun pegawai baru.
-   Admin **tidak bisa menghapus akunnya sendiri** (baris akun sendiri menampilkan "Akun Anda").
-   Hanya akun **kasir/admin** yang bisa dihapus dari halaman ini; customer ditolak (404).
-   Pilihan lain yang tidak menghapus: **Nonaktifkan** (tombol abu-abu), bisa diaktifkan lagi kapan saja.

Route: `DELETE /admin/staff/{staff}` (`admin.staff.destroy`). Migration: `2026_12_19_000001_add_soft_deletes_to_users_table`. Test: `php artisan test --filter=StaffDeleteTest`.

---

## Scheduler (Tugas Otomatis)

Jadwal didefinisikan di `bootstrap/app.php` (`withSchedule`):

| Perintah               | Jadwal                          | Fungsi                                                                                       |
| ---------------------- | ------------------------------- | -------------------------------------------------------------------------------------------- |
| `orders:expire-unpaid` | Setiap menit (`* * * * *`)      | Batalkan order QRIS/VA yang lewat batas bayar dan kembalikan stok                            |
| `loyalty:reset-yearly` | Setiap hari 00:05 (`5 0 * * *`) | Reset poin semua member ke 0, **hanya sekali per tahun** (pemanggilan pertama di tahun baru) |

`loyalty:reset-yearly` sengaja dicek setiap hari, bukan hanya 1 Januari. Kalau server mati tepat pergantian tahun, reset tetap jalan begitu scheduler hidup lagi. Tahun reset terakhir dicatat di `loyalty_settings.last_reset_year`, jadi tidak akan mereset dua kali di tahun yang sama.

**Development:**

```powershell
php artisan schedule:work      # biarkan terminal ini terbuka
php artisan schedule:list      # cek daftar jadwal
```

**Production** — cukup satu cron yang memanggil scheduler Laravel setiap menit:

-   **VPS Linux:** `crontab -e`, lalu tambahkan
    ```bash
    * * * * * cd /var/www/cofflow-webadmin && php artisan schedule:run >> /dev/null 2>&1
    ```
-   **Shared hosting (cPanel):** menu _Cron Jobs_, interval _Once Per Minute_, perintah `cd /home/<user>/cofflow-webadmin && php artisan schedule:run`.
-   **Windows Server:** Task Scheduler, ulangi tiap 1 menit, program `php.exe`, argument `artisan schedule:run`, _Start in_ = folder project.
-   **Railway / Render / Laravel Cloud:** pakai fitur Cron Job/Scheduler platform dengan perintah `php artisan schedule:run` dan jadwal `* * * * *`.

Format cron 5 kolom: `menit jam tanggal bulan hari-minggu`. `*` berarti "setiap".

Perintah manual:

```powershell
php artisan loyalty:reset-yearly           # reset hanya kalau tahun ini belum direset
php artisan loyalty:reset-yearly --force   # paksa reset sekarang (untuk demo/data dummy saja)
```

---

## Dummy Data

`php artisan migrate --seed` mengisi:

-   **3 kategori** (Coffee, Non-Coffee, Snack)
-   **6 menu** dengan BOM lengkap
-   **5 bahan baku** dengan stok awal
-   **3 condiment group** (Ukuran, Tingkat Manis, Extra)
-   **~117 order** tersebar 7 hari terakhir (lebih banyak di hari recent):
    -   **Nomor Antrean Harian Terurut & Reset per Hari**: Nomor antrean (`queue_number`) diurutkan kronologis dari pagi ke malam dan mereset kembali ke `#001` setiap pergantian hari.
    -   **Bebas Duplikasi Antrean Aktif**: Hari-hari lampau dipastikan berstatus final (`completed` / `cancelled`), sedangkan status aktif (`pending`, `processing`, `ready`) hanya berada di hari ini sehingga tidak ada nomor antrean aktif ganda.
    -   Mix walk-in/preorder ~65/35
    -   Pakai promo code 18% probability
    -   Jam dibobotkan ke 12:00 & 18:00 (peak hour realistic)
-   **4 diskon** (1 produk untuk Latte, 2 promo code, 1 event Coffee Fest)
-   **Pengaturan poin + tier contoh + benefit** (`LoyaltySeeder`): tier **Silver** (minimal 50 poin, potongan 5%) dan **Gold** (minimal 150 poin, potongan 10%), hanya dibuat kalau belum ada tier sama sekali. Benefit contoh: Silver "Prioritas antrean saat ramai" dan Gold "Gratis kue saat ulang tahun". Semua customer mulai dari 0 poin (Tierless).
-   **2 opname stok** (1 approved kemarin, 1 pending hari ini)

Reset & re-seed:

```bash
php artisan migrate:fresh --seed
```

---

## Struktur Direktori

```
app/
├── Console/Commands/
│   ├── ExpireUnpaidOrders.php        # orders:expire-unpaid (scheduler, tiap menit)
│   └── ResetYearlyPoints.php         # loyalty:reset-yearly (scheduler, dicek harian)
├── Http/
│   ├── Controllers/
│   │   ├── Api/                      # Mobile REST API endpoints
│   │   │   ├── AuthController        # register, login, logout, me, changePassword, FCM token
│   │   │   ├── MenuController        # index, show, categories (public)
│   │   │   ├── OrderController       # store, quote, index, show, paymentStatus, destroy
│   │   │   ├── LoyaltyController     # summary poin/tier, riwayat poin
│   │   │   ├── NotificationController# CRUD notifikasi
│   │   │   ├── WebhookController     # Midtrans webhook handler
│   │   │   ├── AppInfoController     # info toko + FAQ untuk halaman Bantuan (public)
│   │   │   ├── Admin/                # Full admin API (menu, stok, diskon, analytics, staff)
│   │   │   └── Staff/                # Staff order management + queue (alur status maju)
│   │   └── Web/
│   │       ├── Admin/                # Web admin Blade controllers
│   │       │   ├── MembershipController   # member, tier, potongan, benefit
<<<<<<< HEAD
│   │       │   ├── OrderMonitorController # daftar & detail order, ubah status bebas (khusus admin)
│   │       │   └── StaffController        # pegawai: tambah, edit, aktif/nonaktif, hapus (soft delete)
=======
│   │       │   ├── HelpController         # info toko & FAQ halaman Bantuan
│   │       │   └── OrderMonitorController # daftar & detail order, ubah status (khusus admin)
>>>>>>> 602986c578dcb0d09e326f95c3b26733d07d7ea5
│   │       └── Auth/                 # Web login
│   └── Middleware/
│       ├── CheckRole.php             # API: variadic roles check
│       └── EnsureAdmin.php           # Web: session-based admin gate
├── Models/                           # Eloquent models (User + SoftDeletes, Menu, Order, OrderStatusLog, MembershipTier, TierBenefit, LoyaltySetting, StockAdjustment, dll)
├── Observers/
│   └── OrderObserver.php             # FCM trigger, restore stok saat cancel, award poin saat completed
├── Services/
│   ├── StockService.php              # Validasi + potong stok (Menu BOM + Condiment BOM, with locking), restorasi
│   ├── DiscountService.php           # Multi-layer discount calc + potongan tier member (batch-optimized)
│   ├── LoyaltyService.php            # Poin member, tier dinamis, benefit, tarik poin, penyesuaian, reset tahunan
│   ├── MidtransService.php           # Payment gateway + webhook verification
│   ├── FcmService.php                # Push notification + DB persist
│   ├── ImageUploadService.php        # Upload gambar menu
│   └── QueueService.php              # Daily queue number (atomic)
├── Traits/
│   └── ApiResponse.php               # Consistent JSON envelope
└── Providers/
    └── AppServiceProvider.php        # Observer registration
bootstrap/
└── app.php                           # Routing, middleware alias, error JSON API, jadwal scheduler
database/
├── factories/                        # Model factories untuk testing
│   ├── UserFactory.php
│   ├── MenuCategoryFactory.php
│   ├── MenuFactory.php
│   └── OrderFactory.php
├── migrations/                       # Skema lengkap (~30 file, termasuk soft delete users)
└── seeders/
    ├── DatabaseSeeder.php            # Master + base lookups & seeded users
    ├── DummyDataSeeder.php           # Order + diskon + opname dummy
    └── LoyaltySeeder.php             # Pengaturan poin, tier contoh (Silver/Gold), benefit contoh
resources/
├── css/app.css                       # Tailwind v4 @theme + button/status classes + dropdown sidebar
└── views/admin/                      # Blade templates per resource
    ├── layouts/app.blade.php         # Layout utama admin
    ├── partials/sidebar.blade.php    # Sidebar: grup + dropdown (definisi di $navItems)
    ├── help/index.blade.php          # Form info toko + kelola FAQ
    ├── membership/
    │   ├── index.blade.php           # Semua submenu Membership (member, riwayat, tier, pengaturan, reward, benefit)
    │   └── partials/
    │       ├── tier-fields.blade.php     # Form nama tier + minimal poin
    │       └── benefit-fields.blade.php  # Form benefit (pilih tier, judul, keterangan)
    ├── orders/
    │   ├── index.blade.php           # Daftar pesanan + filter
    │   ├── show.blade.php            # Detail pesanan + riwayat status
    │   └── partials/
    │       └── status-form.blade.php # Form ubah status pesanan (khusus admin)
    └── staff/
        └── index.blade.php           # Daftar pegawai + tambah, edit, nonaktifkan, hapus
routes/
├── api.php                           # REST API (mobile) — 4 tier auth
└── web.php                           # Admin dashboard (web)
tests/
├── Unit/
│   ├── DiscountServiceTest.php       # Kalkulasi diskon percentage/fixed
│   ├── DiscountValidationTest.php    # Validasi aturan diskon
│   └── QueueServiceTest.php          # Queue number: first-of-day, increment, reset
└── Feature/
    ├── AuthApiTest.php               # Register, login, me, logout
    ├── MenuApiTest.php               # Menu index, show, categories
    ├── OrderApiTest.php              # Create, index, show, payment status
    ├── OrderValidationTest.php       # Aturan walk-in, condiment
    ├── AdminOrderStatusTest.php      # Admin ubah status pesanan (maju/mundur, stok, poin, akses)
    ├── StaffDeleteTest.php           # Hapus pegawai (soft delete, riwayat, email, akses)
    ├── StockConcurrencyAndDeductionTest.php # Lock + potong stok Menu/Condiment BOM
    ├── ExpireUnpaidOrdersTest.php    # Auto-cancel order belum bayar + restore stok
    ├── SupportChatTest.php           # Chat CS customer ↔ admin
    ├── AppInfoTest.php               # Info toko & FAQ untuk halaman Bantuan
    └── LoyaltyPointsTest.php         # Poin, tier dinamis, potongan tier, benefit, reset tahunan
```

---

## Database Schema (Ringkas)

<<<<<<< HEAD
| Tabel                                                   | Deskripsi                                                                                                                                                          |
| ------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `users`                                                 | Akun dengan role (customer/kasir/admin), FCM token, status aktif, poin member (`lifetime_points`, disalin ke `points_balance`), `deleted_at` (soft delete pegawai) |
| `menus` + `menu_categories`                             | Menu dengan kategori, harga, status aktif, poin per item (opsional)                                                                                                |
| `condiment_groups` + `condiment_options`                | Add-on (single/multi select) dengan additional price                                                                                                               |
| `menu_condiment_groups`                                 | Pivot M:M menu ↔ condiment group                                                                                                                                   |
| `ingredients` + `bom_items`                             | Bahan baku + Bill of Materials per menu                                                                                                                            |
| `orders` + `order_items` + `order_item_condiments`      | Order dengan items, condiment snapshot, payment info, poin, potongan tier (`member_tier` = nama tier, `tier_discount`)                                             |
| `order_status_logs`                                     | Timeline perubahan status order (dari kasir maupun web admin), beserta user yang mengubah dan catatan                                                              |
| `product_discounts` / `promo_codes` / `event_discounts` | 3 jenis diskon                                                                                                                                                     |
| `notifications`                                         | In-app notification per user                                                                                                                                       |
| `stock_opnames` + `stock_opname_items`                  | Opname stok per shift                                                                                                                                              |
| `stock_adjustments`                                     | Riwayat mutasi stok (audit)                                                                                                                                        |
| `condiment_bom_items`                                   | BOM per condiment option                                                                                                                                           |
| `loyalty_settings`                                      | Pengaturan poin: aktif/nonaktif, harga minimal per poin, label tanpa tier, toggle reset tahunan, tahun reset terakhir                                              |
| `membership_tiers`                                      | Tier buatan admin: nama (unik), minimal poin (unik, ≥ 0), potongan %                                                                                               |
| `tier_benefits`                                         | Benefit per tier (`membership_tier_id`, ikut terhapus saat tiernya dihapus)                                                                                        |
| `point_transactions`                                    | Riwayat poin: `earn`, `adjust` (termasuk koreksi saat pesanan batal selesai), `reset`, `redeem` (data lama)                                                        |
| `point_rewards` / `user_vouchers`                       | Peninggalan sistem tukar poin. Tidak dipakai lagi, dipertahankan supaya pesanan lama tetap bisa dibuka                                                             |
=======
| Tabel                                                   | Deskripsi                                                                                                                      |
| ------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| `users`                                                 | Akun dengan role (customer/kasir/admin), FCM token, status aktif, poin member (`lifetime_points`, disalin ke `points_balance`) |
| `menus` + `menu_categories`                             | Menu dengan kategori, harga, status aktif, poin per item (opsional)                                                            |
| `condiment_groups` + `condiment_options`                | Add-on (single/multi select) dengan additional price                                                                           |
| `menu_condiment_groups`                                 | Pivot M:M menu ↔ condiment group                                                                                               |
| `ingredients` + `bom_items`                             | Bahan baku + Bill of Materials per menu                                                                                        |
| `orders` + `order_items` + `order_item_condiments`      | Order dengan items, condiment snapshot, payment info, poin, potongan tier (`member_tier` = nama tier, `tier_discount`)         |
| `order_status_logs`                                     | Timeline perubahan status order (dari kasir maupun web admin), beserta user yang mengubah dan catatan                          |
| `product_discounts` / `promo_codes` / `event_discounts` | 3 jenis diskon                                                                                                                 |
| `notifications`                                         | In-app notification per user                                                                                                   |
| `store_settings`                                        | Info toko untuk halaman Bantuan (satu baris): nama, jam buka, alamat, kontak                                                   |
| `faqs`                                                  | Pertanyaan umum: pertanyaan, jawaban, urutan, tampil/sembunyi                                                                  |
| `stock_opnames` + `stock_opname_items`                  | Opname stok per shift                                                                                                          |
| `stock_adjustments`                                     | Riwayat mutasi stok (audit)                                                                                                    |
| `condiment_bom_items`                                   | BOM per condiment option                                                                                                       |
| `loyalty_settings`                                      | Pengaturan poin: aktif/nonaktif, harga minimal per poin, label tanpa tier, toggle reset tahunan, tahun reset terakhir          |
| `membership_tiers`                                      | Tier buatan admin: nama (unik), minimal poin (unik, ≥ 0), potongan %                                                           |
| `tier_benefits`                                         | Benefit per tier (`membership_tier_id`, ikut terhapus saat tiernya dihapus)                                                    |
| `point_transactions`                                    | Riwayat poin: `earn`, `adjust`, `reset`, `redeem` (data lama)                                                                  |
| `point_rewards` / `user_vouchers`                       | Peninggalan sistem tukar poin. Tidak dipakai lagi, dipertahankan supaya pesanan lama tetap bisa dibuka                         |
>>>>>>> 602986c578dcb0d09e326f95c3b26733d07d7ea5

### Catatan Arsitektur

-   **Business logic dibungkus Service**, bukan di Controller. Contoh: `StockService::validateAndDeductForOrder`, `StockService::restoreForOrder`, `StockService::recordAdjustment`, `StockService::applyOpnameAdjustment`, `DiscountService::calculateOrderTotal`, `LoyaltyService::tierForOrder`, `LoyaltyService::revokeForOrder`, `LoyaltyService::resetYearly`.
-   **OrderController** memotong stok (Menu BOM + Condiment BOM) di dalam transaksi setelah order item dibuat. **OrderObserver** menangani restore stok saat cancel (termasuk melepas voucher lama pada pesanan lama), award poin saat completed, dan FCM. Daftarnya di `AppServiceProvider::boot`.
-   **Tier tidak disimpan di user**, selalu dihitung dari poin saat itu lewat `LoyaltySetting::tierFor($points)` (tier dengan minimal poin tertinggi yang sudah tercapai). Daftar tier di-cache per request. Karena itu tier langsung ikut berubah saat admin mengubah threshold, saat poin bertambah, dan saat reset tahunan.
-   **Stock Audit & Concurrency** — setiap mutasi stok mencatat riwayat di `stock_adjustments`. Restorasi stok dilindungi kolom `stock_restored_at` untuk idempoten.
-   **Discount tidak stack** — saat banyak diskon eligible per item, hanya nilai terbesar yang dipakai.
-   **Status transitions aplikasi kasir** divalidasi di `StaffOrderController` API (hanya maju):
    `pending → processing → ready → completed`, `pending|processing → cancelled` (restore stok).
-   **Ubah status dari web admin** — `OrderMonitorController::updateStatus` mengizinkan semua perpindahan status. Sebelum status diubah: kalau asalnya Cancelled dan stok pernah dikembalikan, stok dipotong lagi (`validateAndDeductForOrder`) dan `stock_restored_at` dikosongkan; kalau asalnya Completed, poin ditarik lewat `LoyaltyService::revokeForOrder` dan `points_awarded_at` dikosongkan. Setelah itu `OrderObserver` mengurus efek status tujuan (restore stok, award poin, notifikasi). Nama status ada di `STATUS_LABELS` dan warna badge di `STATUS_VARIANTS`.
-   **Soft delete pegawai** — `User` memakai `SoftDeletes`. Query user biasa (login web, login API, daftar pegawai) otomatis mengabaikan user yang dihapus, sedangkan relasi riwayat (`Order::cashier`, `OrderStatusLog::changedBy`, `StockAdjustment::adjustedBy`, `StockOpname::performedBy/reviewedBy`, `SupportMessage::sender`, `PointTransaction::creator`) memakai `withTrashed()` supaya nama tetap tampil.
-   **Halaman bertab (Diskon, Membership)** tetap memakai query `?tab=` di controller (`DiscountController`, `MembershipController`). Navigasi antar-tab sekarang hanya lewat dropdown sidebar, tidak ada barisan tab di dalam halaman.

---

## Endpoint API (Ringkas)

Base URL: `https://{host}/api`. Format response konsisten:

```json
{ "success": true, "data": { ... }, "message": "OK" }
```

### Public (tanpa auth)

-   `POST /auth/register`, `POST /auth/login` (throttle: 10/menit). Pegawai yang sudah dihapus tidak bisa login (401).
-   `GET /menus`, `GET /categories`
-   `GET /app-info` — info toko dan FAQ aktif untuk halaman Bantuan aplikasi customer
-   `POST /webhook/midtrans` (signature-verified)

### Auth (semua role)

-   `POST /auth/logout`, `GET /auth/me`, `POST /auth/change-password`
-   `POST /auth/fcm-token`
-   `POST /orders`, `GET /orders`, `GET /orders/{id}`, `GET /orders/{id}/payment-status`
-   `POST /orders/quote` — hitung total sebelum pesan. Body opsional `order_type` (default `preorder`). Mengembalikan `member_tier`, `tier_discount_percent`, `tier_discount`, `promo_applied` (kode promo yang benar-benar dipakai, atau `null` kalau kalah dari potongan tier), dan `estimated_points`.
-   `GET /notifications`, `POST /notifications/{id}/read`, `POST /notifications/read-all`

### Customer (loyalty)

-   `GET /loyalty` — ringkasan member:

    ```json
    {
        "points": 250,
        "tier": "Silver",
        "has_tier": true,
        "discount_percent": 5,
        "next_tier": "Gold",
        "next_tier_at": 400,
        "points_to_next_tier": 150,
        "yearly_reset": true,
        "points_reset_at": "2027-01-01",
        "tiers": [
            {
                "id": 1,
                "name": "Silver",
                "threshold": 200,
                "discount_percent": 5,
                "benefits": []
            },
            {
                "id": 2,
                "name": "Gold",
                "threshold": 400,
                "discount_percent": 10,
                "benefits": [
                    {
                        "id": 1,
                        "title": "Gratis kue saat ulang tahun",
                        "description": "..."
                    }
                ]
            }
        ]
    }
    ```

    `tier` berisi nama tier, atau label tanpa tier (default `Tierless`) kalau belum mencapai tier mana pun. Hanya benefit aktif yang dikirim.

-   `GET /loyalty/history` — riwayat poin (`earn`, `adjust`, `reset`)
-   `GET /loyalty/rewards` dan `GET /loyalty/vouchers` — **deprecated**, selalu mengembalikan list kosong
-   `POST /loyalty/rewards/{id}/redeem` — **deprecated**, mengembalikan 410 (poin tidak bisa ditukar lagi)

### Staff (kasir/admin)

-   `GET /staff/orders`, `GET /staff/orders/{id}`, `PATCH /staff/orders/{id}/status` (alur maju)
-   `GET /staff/queue/active`, `GET /staff/queue/estimate`

### Admin only

-   CRUD: categories, menus (+ BOM + condiment attach), condiments, ingredients (+ restock), discounts
-   `GET /admin/analytics/*` — summary, weekly sales, top menus, peak hours, report
-   CRUD staff management

Fitur khusus web admin memakai route web (session), bukan API: ubah status pesanan `PATCH /admin/orders/{order}/status` dan hapus pegawai `DELETE /admin/staff/{staff}`.

---

## Skrip Berguna

```bash
php artisan migrate:fresh --seed          # Reset DB + seed dummy
php artisan migrate:status                # Cek migration yang sudah/belum jalan
php artisan route:list                    # Daftar routes
php artisan route:list --name=admin       # Filter admin routes
php artisan tinker                        # REPL untuk eksplorasi model
php artisan config:cache                  # Cache config untuk production
php artisan config:clear                  # Clear config cache
php artisan route:clear                   # Clear cache route setelah edit routes/web.php
php artisan view:clear                    # Hapus cache Blade setelah edit view
php artisan schedule:work                 # Jalankan scheduler (development)
php artisan schedule:list                 # Daftar jadwal tugas otomatis
php artisan loyalty:reset-yearly --force  # Paksa reset poin semua member (data dummy saja)
npm run build                             # Build production assets (wajib setelah edit app.css)
npm run dev                               # Vite dev (hot reload)
php artisan test                          # Jalankan semua test
php artisan test --testsuite=Unit         # Unit test saja
php artisan test --testsuite=Feature      # Feature test saja
```

---

## Test

### Jalankan Test

```bash
php artisan test
```

> **Prasyarat:** Feature tests membutuhkan database test. Pastikan `phpunit.xml` sudah dikonfigurasi dengan `DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:` untuk CI, atau gunakan database terpisah.

<<<<<<< HEAD
Total saat ini: **82 test**.

### Test Coverage

| File                                                 | Jumlah | Tipe      | Cakupan                                                                                                                                                                                                                                                                                               |
| ---------------------------------------------------- | ------ | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `tests/Unit/DiscountServiceTest.php`                 | 6      | Unit      | Kalkulasi diskon percentage/fixed, edge cases (zero, exceeds base)                                                                                                                                                                                                                                    |
| `tests/Unit/DiscountValidationTest.php`              | 3      | Unit      | Validasi aturan diskon                                                                                                                                                                                                                                                                                |
| `tests/Unit/QueueServiceTest.php`                    | 3      | Unit (DB) | Queue number: first-of-day, increment, daily reset                                                                                                                                                                                                                                                    |
| `tests/Feature/AuthApiTest.php`                      | 8      | Feature   | Register (201), login, me, logout dengan token asli, validasi duplicate email/password pendek                                                                                                                                                                                                         |
| `tests/Feature/MenuApiTest.php`                      | 6      | Feature   | Menu index, show, categories, 404, public access tanpa auth                                                                                                                                                                                                                                           |
| `tests/Feature/OrderApiTest.php`                     | 8      | Feature   | Create order (cash, 201), auth required, validasi, index own orders, show, payment status                                                                                                                                                                                                             |
| `tests/Feature/AdminOrderStatusTest.php`             | 7      | Feature   | Admin ubah status pesanan dari web: semua status tampil, maju/mundur dan tercatat di riwayat, status sama ditolak, Completed memberi poin dan batal Completed menarik poin, batal/pulihkan Cancelled mengembalikan/memotong stok, pemulihan ditolak kalau stok kurang, kasir/tamu tidak bisa mengubah |
| `tests/Feature/StaffDeleteTest.php`                  | 4      | Feature   | Hapus pegawai: soft delete + token dicabut + nama tetap di riwayat, tidak bisa login dan email bisa dipakai ulang, tidak bisa hapus akun sendiri, customer tidak bisa dihapus dan kasir tidak punya akses                                                                                             |
| `tests/Feature/OrderValidationTest.php`              | 4      | Feature   | Walk-in hanya kasir/admin, validasi condiment                                                                                                                                                                                                                                                         |
| `tests/Feature/StockConcurrencyAndDeductionTest.php` | 3      | Feature   | Lock + potong stok Menu BOM & Condiment BOM                                                                                                                                                                                                                                                           |
| `tests/Feature/ExpireUnpaidOrdersTest.php`           | 2      | Feature   | Auto-cancel order belum bayar + restore stok                                                                                                                                                                                                                                                          |
| `tests/Feature/SupportChatTest.php`                  | 5      | Feature   | Chat CS customer ↔ admin                                                                                                                                                                                                                                                                              |
| `tests/Feature/LoyaltyPointsTest.php`                | 21     | Feature   | Poin member, tier dinamis sesuai threshold admin, label tanpa tier, validasi threshold (≥ 0, angka bulat, tidak kembar), potongan tier (preorder vs walk-in, tier vs kode promo), benefit per tier di API, penyesuaian poin naik/turun tier, reset tahunan sekali per tahun dan bisa dimatikan        |
=======
Total saat ini: **81 test**.

### Test Coverage

| File                                                 | Jumlah | Tipe      | Cakupan                                                                                                                                                                                                                                                                                        |
| ---------------------------------------------------- | ------ | --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `tests/Unit/DiscountServiceTest.php`                 | 6      | Unit      | Kalkulasi diskon percentage/fixed, edge cases (zero, exceeds base)                                                                                                                                                                                                                             |
| `tests/Unit/DiscountValidationTest.php`              | 3      | Unit      | Validasi aturan diskon                                                                                                                                                                                                                                                                         |
| `tests/Unit/QueueServiceTest.php`                    | 3      | Unit (DB) | Queue number: first-of-day, increment, daily reset                                                                                                                                                                                                                                             |
| `tests/Feature/AuthApiTest.php`                      | 8      | Feature   | Register (201), login, me, logout dengan token asli, validasi duplicate email/password pendek                                                                                                                                                                                                  |
| `tests/Feature/MenuApiTest.php`                      | 6      | Feature   | Menu index, show, categories, 404, public access tanpa auth                                                                                                                                                                                                                                    |
| `tests/Feature/OrderApiTest.php`                     | 8      | Feature   | Create order (cash, 201), auth required, validasi, index own orders, show, payment status                                                                                                                                                                                                      |
| `tests/Feature/AdminOrderStatusTest.php`             | 5      | Feature   | Admin ubah status pesanan dari web: form tampil, alur valid dan tercatat di riwayat (poin masuk saat selesai), transisi tidak valid ditolak, pembatalan mengembalikan stok sekali saja, kasir/tamu tidak bisa mengubah                                                                         |
| `tests/Feature/OrderValidationTest.php`              | 4      | Feature   | Walk-in hanya kasir/admin, validasi condiment                                                                                                                                                                                                                                                  |
| `tests/Feature/StockConcurrencyAndDeductionTest.php` | 3      | Feature   | Lock + potong stok Menu BOM & Condiment BOM                                                                                                                                                                                                                                                    |
| `tests/Feature/ExpireUnpaidOrdersTest.php`           | 2      | Feature   | Auto-cancel order belum bayar + restore stok                                                                                                                                                                                                                                                   |
| `tests/Feature/SupportChatTest.php`                  | 5      | Feature   | Chat CS customer ↔ admin                                                                                                                                                                                                                                                                       |
| `tests/Feature/AppInfoTest.php`                      | 5      | Feature   | Info toko & FAQ: API publik, form admin, FAQ tersembunyi, hak akses                                                                                                                                                                                                                            |
| `tests/Feature/LoyaltyPointsTest.php`                | 21     | Feature   | Poin member, tier dinamis sesuai threshold admin, label tanpa tier, validasi threshold (≥ 0, angka bulat, tidak kembar), potongan tier (preorder vs walk-in, tier vs kode promo), benefit per tier di API, penyesuaian poin naik/turun tier, reset tahunan sekali per tahun dan bisa dimatikan |
>>>>>>> 602986c578dcb0d09e326f95c3b26733d07d7ea5

### Factories

| Factory               | Model          | Default                                      |
| --------------------- | -------------- | -------------------------------------------- |
| `MenuCategoryFactory` | `MenuCategory` | Random name + slug                           |
| `MenuFactory`         | `Menu`         | Random name, price 10k-80k, is_active = true |
| `OrderFactory`        | `Order`        | pending, cash, unpaid, random queue number   |
| `UserFactory`         | `User`         | (bawaan Laravel)                             |

---

## Integrasi Eksternal

### Supabase (Storage + Postgres opsional)

1. Buat project di [supabase.com](https://supabase.com) → Settings → API → copy `Project URL` + `secret key` (atau `service_role` key di project lama).
2. Storage → **New bucket**: `koncospace-images`, public ON.
3. SQL Editor → jalankan policy:

    ```sql
    CREATE POLICY "public_read" ON storage.objects
    FOR SELECT USING (bucket_id = 'koncospace-images');

    CREATE POLICY "auth_upload" ON storage.objects
    FOR INSERT WITH CHECK (bucket_id = 'koncospace-images');
    ```

4. Isi `.env`:
    ```env
    SUPABASE_URL=https://xxxxxxx.supabase.co
    SUPABASE_KEY=sb_secret_...
    SUPABASE_BUCKET=koncospace-images
    ```
5. **Opsional** — switch DB dari SQLite ke Supabase Postgres (Settings → Database → Connection string):
    ```env
    DB_CONNECTION=pgsql
    DB_HOST=db.xxxxxxx.supabase.co
    DB_PORT=5432
    DB_DATABASE=postgres
    DB_USERNAME=postgres
    DB_PASSWORD=...
    ```
    Lalu `php artisan migrate --seed`.

### Firebase Cloud Messaging

1. Buat project di [Firebase Console](https://console.firebase.google.com) → Project Settings → **Service accounts** tab.
2. Klik **Generate new private key** (bahasa apapun — JSON yang di-download identik).
3. Pindahkan ke `storage/app/firebase-credentials.json`:
    ```powershell
    Move-Item "$env:USERPROFILE\Downloads\*firebase-adminsdk*.json" "storage\app\firebase-credentials.json"
    ```
4. Pastikan **Cloud Messaging API (V1)** Enabled di Project Settings → Cloud Messaging.
5. Install SDK + isi `.env`:
    ```bash
    composer require kreait/laravel-firebase
    ```
    ```env
    FIREBASE_CREDENTIALS=storage/app/firebase-credentials.json
    FIREBASE_PROJECT_ID=koncospace-backend
    ```
6. `FcmService::dispatch` ([app/Services/FcmService.php](app/Services/FcmService.php)) sudah ter-wire ke `kreait/laravel-firebase`. Notifikasi otomatis persist ke DB + kirim FCM bila `user.fcm_token` terisi.

### Midtrans

```env
MIDTRANS_SERVER_KEY=SB-Mid-server-xxxxx
MIDTRANS_CLIENT_KEY=SB-Mid-client-xxxxx
MIDTRANS_IS_PRODUCTION=false
```

> **Penting:** Webhook signature di-reject di production bila `MIDTRANS_SERVER_KEY` kosong. Pastikan key sudah diisi sebelum deploy. Di local/testing, signature bypass otomatis aktif untuk kemudahan development.

Semua konfigurasi Midtrans dibaca via `config('services.midtrans.*')`, bukan `env()` langsung — aman setelah `php artisan config:cache`.

### Cloudflare Tunnel (expose lokal ke mobile app)

Mobile app (employee/customer) butuh HTTPS endpoint untuk hit Laravel API. `cloudflared` tunnel = cara cepat tanpa deploy.

**Penting:** tunnel hanya forward traffic, BUKAN runtime PHP. Laravel tetap harus jalan di `localhost:8000` (via `php artisan serve`, Laragon, Herd, atau Valet). Kalau tidak ada yang listen di port itu → tunnel balas `502 Bad Gateway`.

Minimum setup = 2 terminal:

-   Terminal 1: `php artisan serve` (atau Laragon/Herd auto-jalan)
-   Terminal 2: `cloudflared tunnel --url http://localhost:8000`

Vite (`npm run dev`) opsional — hanya perlu kalau lagi edit Blade/CSS dengan hot reload. Bukan pengganti `artisan serve`.

#### Langkah

1. Install [cloudflared](https://developers.cloudflare.com/cloudflare-one/connections/connect-networks/downloads/) lalu start tunnel:

    ```powershell
    cloudflared tunnel --url http://localhost:8000
    ```

    Output cetak URL seperti `https://xxxx-xxxx-xxxx.trycloudflare.com`. Copy.

2. Update `.env`:

    ```env
    APP_URL=https://xxxx-xxxx-xxxx.trycloudflare.com
    SANCTUM_STATEFUL_DOMAINS=xxxx-xxxx-xxxx.trycloudflare.com
    SESSION_DOMAIN=.trycloudflare.com
    FRONTEND_URL=https://xxxx-xxxx-xxxx.trycloudflare.com
    ```

    Lalu:

    ```powershell
    php artisan config:clear
    php artisan route:clear
    ```

3. Trust proxy header dari Cloudflare biar Laravel kenali request sebagai HTTPS (hindari mixed-content + redirect loop). Edit [bootstrap/app.php](bootstrap/app.php) — di dalam `withMiddleware`:

    ```php
    $middleware->trustProxies(at: '*');
    ```

4. Point mobile app ke tunnel URL via `--dart-define`:

    ```bash
    flutter run --dart-define=API_BASE_URL=https://xxxx-xxxx-xxxx.trycloudflare.com/api
    ```

5. Smoke test:
    ```powershell
    curl -sf -o $null -w "Status: %{http_code}`n" https://xxxx-xxxx-xxxx.trycloudflare.com/up
    ```

#### Named tunnel (URL stabil — butuh domain sendiri)

Quick tunnel (`--url`) ganti hostname tiap restart. Untuk URL tetap (mis. `api.koncospace.my.id`) pakai named tunnel. Butuh akun Cloudflare + domain yang sudah di-manage Cloudflare.

**JANGAN bikin A record manual dengan isi IPv4.** Tunnel tidak punya IP tetap. DNS record yang benar = CNAME ke `<tunnel-id>.cfargotunnel.com`, dan `cloudflared` yang bikin otomatis (langkah 4 di bawah).

1. **Pastikan domain Active dulu.** Kalau di dashboard status masih `pending`, Cloudflare belum pegang DNS-mu dan tidak ada record yang jalan. Buka **Overview** → Cloudflare kasih 2 nameserver (mis. `xena.ns.cloudflare.com`). Login ke registrar tempat beli domain → ganti nameserver mereka dengan 2 dari Cloudflare. Tunggu sampai status berubah jadi **Active** (bisa beberapa menit–jam).

2. Login tunnel (browser kebuka, pilih domain-nya):

    ```powershell
    cloudflared tunnel login
    ```

3. Buat tunnel — catat tunnel ID + path file credentials `.json` yang dicetak:

    ```powershell
    cloudflared tunnel create koncospace
    ```

4. Bikin DNS record otomatis (ini pengganti dialog "Add record" manual):

    ```powershell
    cloudflared tunnel route dns koncospace api.koncospace.my.id
    ```

    CNAME `api` muncul sendiri di DNS Records.

5. Buat `C:\Users\<user>\.cloudflared\config.yml`:

    ```yaml
    tunnel: koncospace
    credentials-file: C:\Users\<user>\.cloudflared\<TUNNEL-ID>.json
    ingress:
        - hostname: api.koncospace.my.id
          service: http://localhost:8000
        - service: http_status:404
    ```

6. Pastikan Laravel jalan (`php artisan serve`), lalu jalankan tunnel:

    ```powershell
    cloudflared tunnel run koncospace
    ```

7. Update `.env` (lihat langkah 2 di atas) pakai `api.koncospace.my.id`, lalu `php artisan config:clear`.

#### Catatan

-   Quick tunnel (`--url`) = hostname random tiap restart. Named tunnel (di atas) = URL tetap.
-   Tiap rotate hostname → update `.env` + restart `php artisan serve` + rebuild/restart mobile app.
-   Webhook eksternal (Midtrans callback, FCM token registration) ikut pakai URL tunnel baru.

### Verifikasi

```bash
php artisan config:clear
php artisan tinker
>>> config('services.supabase')
>>> config('services.firebase')
>>> app('firebase.messaging')      # Kreait\Firebase\Messaging instance
```

### File yang TIDAK boleh ter-commit

-   `.env`
-   `storage/app/firebase-credentials.json`
-   `database/database.sqlite` dan file backup database (`database/*.sqlite`)

Jangan paste private key / secret di chat, log, atau commit message. Rotate kalau bocor (Firebase: IAM → delete key; Supabase: Settings → API → rotate).

---

## Program Poin Member

Poin hanya satu angka dan fungsinya menentukan **tier**. Poin tidak ditukar dengan apa pun dan **direset ke 0 setiap awal tahun**. Keuntungan member berupa **potongan harga persen per tier** dan **benefit** yang diatur admin.

### Perolehan poin (**Membership → Pengaturan Poin**)

-   Hanya pesanan **preorder dari aplikasi customer** yang dapat poin. Walk-in di kasir tidak.
-   **1 poin per produk** yang harga menunya ≥ **Rp 10.000** (`min_item_price`). Produk di bawah itu 0 poin.
-   Admin bisa isi **Poin member per item** di form menu untuk mengganti nilai otomatis.
-   Opsi tambahan (condiment), diskon produk/event, kode promo, dan potongan tier **tidak** mengubah jumlah poin.
-   Poin masuk saat pesanan berstatus **completed** (sekali saja, dicatat di `points_awarded_at`) dan customer dapat notifikasi. Berlaku sama baik status diubah oleh kasir maupun oleh admin di web. Pesanan yang dibatalkan tidak menambah poin.
-   Kalau admin mengubah pesanan Completed ke status lain (koreksi), poin pesanan itu **ditarik kembali** dan tercatat di Riwayat Poin sebagai penyesuaian "Koreksi: pesanan #... tidak jadi selesai". Poin tidak turun di bawah 0.
-   Penyesuaian manual admin (plus atau minus, wajib beserta alasan) dilakukan di **Membership → Member**. Poin tidak bisa turun di bawah 0.

### Tier (**Membership → Tier**)

-   Tier **dibuat sendiri oleh admin**: nama dan minimal poin. Jumlah tier bebas, boleh juga tidak ada tier sama sekali.
-   Minimal poin wajib **angka bulat ≥ 0** dan **tidak boleh sama** dengan tier lain. Nama tier juga harus unik.
-   Customer masuk ke tier dengan **minimal poin tertinggi yang sudah tercapai**. Contoh dengan Silver 200 dan Gold 400:

    | Poin customer | Tier     |
    | ------------- | -------- |
    | 100           | Tierless |
    | 250           | Silver   |
    | 428           | Gold     |

-   Customer di bawah tier terendah berstatus **Tierless**. Label ini bisa diganti di **Pengaturan Poin** (misalnya "Member Baru").
-   Tier tidak disimpan di data customer, tapi dihitung dari poin saat itu. Jadi tier langsung ikut berubah saat poin bertambah, saat penyesuaian admin, saat threshold diubah, dan saat reset tahunan.
-   Customer mendapat notifikasi saat naik tier.
-   Menghapus tier ikut menghapus benefit tier tersebut.

### Potongan per tier (**Membership → Reward Poin**)

-   Admin mengisi persen potongan (0–100) untuk setiap tier. Tierless selalu 0%. Default seeder: Silver 5%, Gold 10%.
-   Berlaku hanya untuk pesanan preorder customer ketika program poin aktif.
-   Dihitung dari subtotal setelah diskon produk/event.
-   **Tidak digabung** dengan kode promo: sistem memakai potongan yang lebih besar. Jika potongan tier yang menang, kode promo tidak disimpan di pesanan dan `used_count` promo tidak bertambah.
-   Nama tier saat pesan dan nilai potongannya disimpan di kolom `member_tier` dan `tier_discount` pada pesanan, dan tampil di detail order admin.

### Benefit tier (**Membership → Benefit**)

-   Teks keuntungan per tier selain potongan harga, misalnya "Gratis kue saat ulang tahun" untuk Gold. Admin bisa tambah, ubah, nonaktifkan, dan hapus.
-   Benefit aktif tampil di aplikasi customer lewat `GET /loyalty`. Pemberiannya dilakukan manual oleh staf.

### Reset poin tahunan (**Membership → Pengaturan Poin**)

-   Kalau toggle **Reset poin tiap tahun** aktif, poin semua customer dijadikan 0 di awal tahun. Karena tier mengikuti poin, semua customer kembali Tierless lalu naik lagi sepanjang tahun.
-   Dijalankan otomatis oleh scheduler (`loyalty:reset-yearly`, dicek setiap hari 00:05 WIB, hanya mereset sekali per tahun). Lihat [Scheduler](#scheduler-tugas-otomatis).
-   Setiap reset tercatat di **Riwayat Poin** dengan jenis _Reset tahunan_.
-   Pesanan yang dibuat akhir Desember tapi selesai di Januari dihitung ke poin tahun baru.
-   Tahun pertama setelah fitur ini dipasang tidak direset. Reset pertama terjadi pada 1 Januari berikutnya.

### Catatan perubahan

-   Tier tetap Bronze/Silver/Gold diganti tier dinamis buatan admin. Saat migrasi, Silver dan Gold lama otomatis menjadi tier awal dengan threshold dan potongan yang sama, Bronze menjadi Tierless, dan benefit lama tetap terpasang di tiernya.
-   Fitur tukar poin dan voucher sudah dihapus. Tabel `point_rewards` dan `user_vouchers` dipertahankan agar pesanan lama tetap valid. Endpoint lama `/loyalty/rewards` dan `/loyalty/vouchers` mengembalikan list kosong, dan redeem mengembalikan 410.

Tabel: `loyalty_settings`, `membership_tiers`, `tier_benefits`, `point_transactions`, plus kolom poin di `users` dan kolom `member_tier`, `tier_discount` di `orders`. Test: `php artisan test --filter=LoyaltyPointsTest`.

---

## Info Toko & FAQ

Isi halaman **Bantuan** di aplikasi customer, diatur lewat **Sistem → Info Toko & FAQ**.

-   **Info toko:** nama, jam buka, alamat, WhatsApp, telepon, email, dan Instagram. Awalnya kosong. Kontak yang kosong tidak ditampilkan di aplikasi.
-   **Format otomatis:** WhatsApp `0812...` atau `+62 812...` disimpan sebagai `62812...`, dan `@` pada Instagram dihapus.
-   **FAQ:** migrasi mengisi 16 pertanyaan awal. Admin bisa menambah, mengubah, mengurutkan, menyembunyikan, atau menghapusnya.
-   **Perlu diperbarui manual:** jawaban FAQ berupa teks biasa. Kalau batas waktu pembayaran (QRIS 15 menit, VA 24 jam) atau metode pembayaran berubah, ubah juga jawabannya.

Test: `php artisan test --filter=AppInfoTest`.

---

## Keamanan

-   **Auth API:** Sanctum bearer tokens, rate-limited login (10/menit).
-   **Auth Web:** Session-based, `EnsureAdmin` middleware cek `is_active` + role.
-   **Ubah status pesanan di web:** khusus role admin (middleware `EnsureAdmin` + pengecekan ulang di controller), dilindungi CSRF, konfirmasi untuk perubahan berdampak, dan setiap perubahan tercatat di `order_status_logs` beserta nama admin.
-   **Hapus pegawai:** khusus admin, tidak bisa menghapus akun sendiri, hanya role kasir/admin. Akun yang dihapus langsung tidak bisa login (soft delete + `is_active` false + semua token Sanctum dicabut), tanpa menghilangkan jejak audit.
-   **Password change:** Invalidasi semua token lama + issue token baru.
-   **Webhook:** Midtrans signature verification — **webhook ditolak bila server key kosong**.
-   **Config:** Semua service credential dibaca via `config()`, aman setelah `config:cache`.
-   **Stock:** Deduction menggunakan `lockForUpdate()` di dalam transaction — data integrity terjaga saat concurrent access.
-   **Debug logging:** `LogInterceptor` hanya aktif di debug mode.

---

## Lisensi

Kode internal proyek Konco Space. Tidak untuk distribusi publik tanpa izin.

Framework Laravel di-license di bawah [MIT](https://opensource.org/licenses/MIT).
