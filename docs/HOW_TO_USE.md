# Panduan Penggunaan Albarkat ERP

**Albarkat ERP** adalah sistem ERP internal multi-cabang untuk operasional retail **Al-Barkat Oriental Carpets**. Sistem ini mencakup pencatatan penjualan dan invoice (**Beranda**), manajemen stok gudang dan transfer barang antar cabang (**Gudang**), analitik penjualan (**Statistik**), arus kas, pengeluaran, dan utang/piutang (**Keuangan**), manajemen akun pengguna (**HR**), pengelolaan cabang (**Cabang**), serta pengaturan akun pribadi.

---

## Daftar Isi

1. [Peran Pengguna & Matriks Hak Akses](#peran-pengguna--matriks-hak-akses)
2. [Masuk ke Sistem (`/login`)](#1-masuk-ke-sistem-login)
3. [Penjualan & Beranda — **Beranda** (`/sales`)](#2-penjualan--beranda--beranda-sales)
   - [Total Penjualan (Daftar Invoice & Export Excel)](#21-total-penjualan-daftar-invoice--export-excel)
   - [Total Pengeluaran (Ringkasan Pengeluaran)](#22-total-pengeluaran-ringkasan-pengeluaran)
   - [Pengumuman (Khusus Super Admin)](#23-pengumuman-khusus-super-admin)
   - [Input Penjualan (Membuat Invoice Baru)](#24-input-penjualan-membuat-invoice-baru)
   - [Detail Invoice, Pembayaran, Berbagi & Cetak (`/sales/{id}`)](#25-detail-invoice-pembayaran-berbagi--cetak-salesid)
4. [Statistik Penjualan — **Statistik** (`/sales/statistics`)](#3-statistik-penjualan--statistik-salesstatistics)
5. [Gudang & Inventaris — **Gudang** (`/gudang`)](#4-gudang--inventaris--gudang-gudang)
   - [Total Karpet (Katalog Master, Import & Export Excel)](#41-total-karpet-katalog-master-import--export-excel)
   - [Detail Produk & Ketersediaan Stok (`/gudang/products/{id}`)](#42-detail-produk--ketersediaan-stok-gudangproductsid)
   - [Barang Keluar (Log Pengeluaran & Pengiriman Stok)](#43-barang-keluar-log-pengeluaran--pengiriman-stok)
   - [Barang Masuk (Log Penerimaan Stok)](#44-barang-masuk-log-penerimaan-stok)
   - [Transfer Barang (Tab `+`)](#45-transfer-barang-tab-)
   - [Surat Jalan (`/gudang/surat-jalan/{id}`)](#46-surat-jalan-gudangsurat-jalanid)
6. [Keuangan — **Keuangan** (`/finance`)](#5-keuangan--keuangan-finance)
   - [Uang Masuk (Pemasukan & Status Setoran)](#51-uang-masuk-pemasukan--status-setoran)
   - [Uang Keluar (Pengeluaran Toko)](#52-uang-keluar-pengeluaran-toko)
   - [Uang Pending (Utang & Piutang)](#53-uang-pending-utang--piutang)
   - [Neraca (Laporan Kas Bulanan & Export Excel)](#54-neraca-laporan-kas-bulanan--export-excel)
7. [HR / Kelola Pengguna — **HR** (`/hr/users`)](#6-hr--kelola-pengguna--hr-hrusers)
8. [Kelola Cabang — **Cabang** (`/stores`)](#7-kelola-cabang--cabang-stores)
9. [Pengaturan Akun (`/settings/profile`)](#8-pengaturan-akun-settingsprofile)

---

## Peran Pengguna & Matriks Hak Akses

Setiap akun pengguna memiliki satu peran (*role*) dan dapat ditautkan ke cabang tertentu (`store_id`). Cabang yang ditandai sebagai **Utama** (`is_main`) memiliki visibilitas lintas cabang pada filter dan laporan.

| Peran | Menu Sidebar | Hak Akses & Cakupan Toko |
| :--- | :--- | :--- |
| **Super Admin** (`super_admin`) | **Beranda**, **Gudang**, **Statistik**, **Keuangan**, **HR**, **Cabang** | Akses penuh ke seluruh cabang: mengelola pengumuman, membuat/membatalkan invoice penjualan, mengelola katalog karpet & transfer stok, membuat/mengubah/menghapus data keuangan, serta mengelola pengguna (**HR**) dan cabang (**Cabang**). |
| **Admin Toko** (`admin_toko`) | **Beranda**, **Gudang**, **Statistik**, **Keuangan** | Operasional toko: melihat dan membuat invoice (**Input Penjualan**), melihat stok & riwayat transfer gudang, melihat statistik penjualan, serta mencatat pengeluaran atau utang/piutang (**Uang Keluar** / **Uang Pending**) untuk cabangnya. |
| **Admin Gudang** (`admin_gudang`) | **Beranda**, **Gudang**, **Statistik**, **Keuangan** | Operasional gudang: menambah/mengubah nama/menghapus merk karpet, mengelola varian, ketebalan, ukuran, dan harga, melakukan import/export master produk Excel, serta mencatat transfer stok (**Barang Keluar** / **Barang Masuk**). Tidak memiliki tab **Input Penjualan**, **HR**, maupun **Cabang**. |
| **Admin Keuangan** (`admin_acc`) | **Beranda**, **Gudang**, **Statistik**, **Keuangan** | Operasional keuangan: memverifikasi setoran tunai (**Telah disetorkan?**), mencatat pengeluaran serta **Utang**/**Piutang**, dan membuat laporan **Neraca**. Jika bertugas di cabang utama (`is_main`), juga dapat mengedit data pengeluaran dan uang pending yang sudah tersimpan. |

---

## 1. Masuk ke Sistem (`/login`)

Buka URL aplikasi dan Anda akan diarahkan ke halaman **Masuk** (`/login`).

![Halaman Login](./screenshots/01-login.png)

1. Masukkan **Username** dan **Password** akun Anda.
2. Centang **Remember me** jika ingin sesi login tetap tersimpan di browser.
3. Jika lupa kata sandi, klik **Forgot password?** untuk meminta tautan reset password.
4. Klik tombol **Masuk**. Setelah berhasil login, Anda akan langsung diarahkan ke halaman **Beranda** (`/sales`).

---

## 2. Penjualan & Beranda — **Beranda** (`/sales`)

**Beranda** merupakan pusat operasional harian untuk memantau daftar invoice, melihat ringkasan pengeluaran toko, mengelola pengumuman (khusus Super Admin), dan menginput transaksi penjualan baru. Bagi pengguna selain **Super Admin**, pengumuman aktif akan tampil di bagian atas halaman.

### 2.1 **Total Penjualan** (Daftar Invoice & Export Excel)

![Daftar Invoice Penjualan](./screenshots/02-sales-list.png)

- **Switch Nominal / Qty**: Klik sakelar vertikal di sisi kanan kartu **Total Penjualan** untuk mengganti tampilan angka ringkasan antara total nilai penjualan (`Rp ...`) dan total jumlah karpet terjual (`... Pcs`).
- **Panel Filter**:
  - **Cari No. Invoice**: Masukkan minimal **8 karakter** nomor invoice (misalnya prefiks tanggal `20261206` dari `202612060001SA`) untuk mencari di seluruh rentang waktu tanpa dibatasi filter tanggal. Pencarian kurang dari 8 karakter akan tetap mengikuti filter tanggal yang dipilih.
  - **Filter Toko**: Pengguna di cabang utama dapat memilih cabang tertentu atau menampilkan **Semua Toko**.
  - **Filter Tanggal**: Pilih **Hari Ini** (default), **7 Hari Terakhir**, **Bulan Ini**, atau **Kustom** (tanggal mulai & akhir), lalu klik **Terapkan Filter**.
  - **Status**: Saring invoice berstatus **Aktif**, dibatalkan, atau semua status.
- **Daftar Invoice & Export**:
  - Klik nomor invoice pada kolom **No. Invoice** untuk membuka halaman detail (`/sales/{id}`).
  - Klik **Export Penjualan** untuk mengunduh laporan penjualan hasil filter dalam format Excel (`.xlsx`).

### 2.2 **Total Pengeluaran** (Ringkasan Pengeluaran)

![Tab Pengeluaran di Beranda](./screenshots/03-sales-expenses.png)

- Klik kartu tab **Total Pengeluaran** untuk melihat daftar pengeluaran sesuai filter toko dan rentang tanggal yang aktif langsung dari **Beranda**.
- Pengguna yang berwenang dapat menghapus entri yang keliru melalui tombol **Hapus** pada kolom **Aksi** (untuk menambah atau mengedit pengeluaran beserta lampiran struk, gunakan menu [Keuangan → Uang Keluar](#52-uang-keluar-pengeluaran-toko)).

### 2.3 **Pengumuman** (Khusus Super Admin)

![Manajemen Pengumuman](./screenshots/04-sales-announcements.png)

- Tab ini hanya muncul untuk akun **Super Admin**.
- Isi **Judul Pengumuman**, tulis isi pesan pada editor teks **Konten Pengumuman**, dan pastikan kotak centang **Tampilkan pengumuman** aktif agar banner pengumuman tampil di **Beranda** pengguna cabang.
- Gunakan tombol simpan di bagian bawah formulir untuk menerbitkan/memperbarui pengumuman, atau klik **Hapus Pengumuman** untuk menghapusnya.

### 2.4 **Input Penjualan** (Membuat Invoice Baru)

![Form Input Penjualan](./screenshots/05-sales-create.png)

Tersedia untuk **Super Admin** dan **Admin Toko** (dapat juga diakses langsung melalui `/sales/create`; untuk input banyak invoice sekaligus dalam satu waktu, gunakan `/sales/create-bulk`):

1. **Toko & Tanggal**: Pilih cabang asal transaksi (jika memiliki akses lebih dari satu toko) dan tentukan **Tanggal Transaksi** (default hari ini).
2. **Data Pembeli**: Isi **Nama**, **No. WA**, dan **Alamat** pelanggan.
   - *Catatan Penting*: Jika keterangan pembayaran bukan **Lunas** (misalnya **DP** atau **Belum Lunas**), kolom **No. WA** dan **Alamat** wajib diisi.
3. **Detail Order**: Klik tombol **`+`** bergaris putus-putus untuk membuka dialog pemilihan produk, pilih **Merk**, **Varian**, **Ukuran**, dan jumlah (`Qty`) yang otomatis divalidasi terhadap stok toko yang tersedia. Anda juga dapat menyesuaikan harga jual atau menambahkan catatan per item.
4. **Pembayaran & Keterangan**: Pilih metode pembayaran (`Cash`, `Transfer`, `Debit`, `Credit Card`, atau `QRIS`), masukkan nominal yang dibayar, pilih keterangan pembayaran (`Lunas`, `DP`, dll.), lalu simpan untuk menerbitkan invoice.

### 2.5 Detail Invoice, Pembayaran, Berbagi & Cetak (`/sales/{id}`)

![Detail Invoice](./screenshots/06-sales-detail.png)

Klik nomor invoice di **Daftar Invoice** untuk membuka halaman detailnya:

- **Detail Invoice**: Menampilkan badge **Status Invoice** (`Lunas`, `Belum Lunas`, atau `Belum Bayar`), **Tanggal**, petugas pembuat (**Dibuat oleh**), informasi **Pelanggan**, **Catatan**, serta ringkasan tagihan (**Total Invoice**, **Total Dibayar**, dan **Sisa**).
- **Item Invoice & Riwayat Pembayaran**: Menampilkan rincian barang yang dibeli beserta riwayat setiap pembayaran (tanggal, metode, keterangan, nominal, dan pencatat).
- **Tambah Pembayaran**: Jika masih ada sisa tagihan (`Sisa > 0`), klik tombol **Tambah Pembayaran** di kanan atas untuk mencatat cicilan atau pelunasan (pilih **Metode Pembayaran**, isi **Jumlah** maksimal sebesar sisa tagihan, dan pilih **Keterangan**).
- **Berbagi & Cetak**:
  - **Share WhatsApp**: Membuka WhatsApp dengan tautan invoice cetak yang sudah ditandatangani secara aman (*signed URL*).
  - **Copy Link**: Menyalin tautan invoice cetak publik ke clipboard.
  - **Preview Invoice**: Menampilkan atau menyembunyikan pratinjau tampilan cetak langsung di halaman.
  - **Cetak Invoice**: Membuka dialog cetak browser dengan format kop surat resmi Al-Barkat.
- **Pembatalan Invoice**: Pengguna yang berwenang dapat membatalkan invoice aktif dari halaman detail (invoice yang dibatalkan tidak dihitung dalam total penjualan aktif).

---

## 3. Statistik Penjualan — **Statistik** (`/sales/statistics`)

![Halaman Statistik Penjualan](./screenshots/07-sales-statistics.png)

Buka menu **Statistik** di sidebar untuk memantau tren penjualan harian:

- **Kartu Ringkasan**: Menampilkan **TOTAL PENJUALAN**, **JUMLAH TERJUAL** (unit), **JUMLAH INVOICE**, dan **RATA-RATA / INVOICE** beserta rata-rata harian.
- **Filter**: Pengguna cabang utama dapat memilih **Toko** (`Semua Toko` atau cabang tertentu). Pilih rentang waktu **Hari Ini**, **7 Hari**, **Bulan Ini** (default), atau **Kustom**, lalu klik **Terapkan**.
- **Mode Grafik**: Gunakan tombol **Nilai** (nominal Rupiah) dan **Jumlah** (qty karpet terjual) di kanan atas kartu grafik untuk mengganti metrik grafik.
- *(Untuk laporan rincian metode pembayaran dan status lunas/belum lunas, tersedia juga halaman `/sales/report`.)*

---

## 4. Gudang & Inventaris — **Gudang** (`/gudang`)

Albarkat ERP mengelola katalog karpet dalam struktur tiga tingkat: **Merk** (Produk) → **Varian** (beserta ketebalan dan foto opsional) → **Ukuran** (beserta harga jual). Jumlah stok (`Qty`) dicatat terpisah untuk masing-masing cabang.

### 4.1 **Total Karpet** (Katalog Master, Import & Export Excel)

![Katalog Master Gudang](./screenshots/08-gudang-master.png)

- **Daftar Merk Karpet**: Cari merk karpet melalui baris filter pencarian dan pantau total stok (**Qty**) di seluruh toko.
- **Aksi Baris** (ikon di sisi kiri setiap baris):
  - **Lihat Detail** (ikon mata): Membuka halaman detail produk (`/gudang/products/{id}`).
  - **Ubah Nama Merk** (ikon pensil, khusus **Super Admin** & **Admin Gudang**): Mengganti nama **Merk**.
  - **Hapus Merk** (ikon tempat sampah, khusus **Super Admin** & **Admin Gudang**): Menghapus merk karpet.
- **Export Excel**: Mengunduh file `master_barang_<waktu>.xlsx` berisi daftar lengkap Merk, Varian, Ketebalan, Ukuran, Toko/Cabang, dan Qty.
- **Import Excel** (khusus **Super Admin** & **Admin Gudang**): Membuka dialog import massal:
  1. Unduh template `.xlsx` (berisi sheet **Template** dan sheet referensi **Daftar Toko**).
  2. Isi hingga **2.000 baris** pada kolom `MERK*`, `VARIAN*`, `KETEBALAN`, `UKURAN*`, `HARGA*`, `QTY`, dan `TOKO / CABANG` (isi nama atau kode toko; jika dikosongkan akan memakai toko akun Anda).
  3. Unggah file untuk melihat pratinjau validasi tiap baris (`new` / `skip` / `error`) sebelum menyimpan ke database.

### 4.2 Detail Produk & Ketersediaan Stok (`/gudang/products/{id}`)

![Detail Produk Gudang](./screenshots/09-gudang-product-detail.png)

- Menampilkan setiap varian dari merk terkait lengkap dengan foto karpet, **Ketebalan**, dan daftar **Ukuran & Harga**.
- **Pencarian Varian**: Gunakan kolom **Cari varian...** untuk menyaring daftar varian dengan cepat.
- **Cek Ketersediaan**: Klik tombol **Cek Ketersediaan** pada kartu varian untuk melihat rincian stok per ukuran di setiap cabang.
- **Edit Varian & Ukuran / Hapus Merk** (khusus **Super Admin** & **Admin Gudang**): Aktifkan mode edit untuk menambah varian baru, mengunggah/mengganti foto varian, menambah atau mengubah ukuran dan harga, maupun menghapus varian/ukuran.

### 4.3 **Barang Keluar** (Log Pengeluaran & Pengiriman Stok)

![Log Barang Keluar](./screenshots/10-gudang-stock-out.png)

- Menampilkan riwayat perpindahan stok keluar antar cabang (`TRF-OUT-...`) maupun pengeluaran barang dari transaksi penjualan ke pelanggan.
- **Filter**: Saring berdasarkan **Filter Toko**, pilihan tanggal (**Hari Ini**, **7 Hari Terakhir**, **Bulan Ini**, **Kustom**), atau **Cari No. Transaksi** (minimal **16 karakter**, misalnya `TRF-OUT-20261206`), lalu klik **Terapkan Filter**.
- **Detail & Surat Jalan**: Klik ikon panah (`>`) di kiri baris untuk melihat daftar item, jumlah, serta alamat pelanggan, atau klik ikon truk pada transaksi transfer untuk mencetak **Surat Jalan**.

### 4.4 **Barang Masuk** (Log Penerimaan Stok)

![Log Barang Masuk](./screenshots/11-gudang-stock-in.png)

- Mencatat stok masuk dari pembelian supplier (`TRF-IN-...`) maupun barang kiriman yang diterima cabang.
- Gunakan **Cari No. Transaksi**, **Cari Supplier**, **Filter Toko**, dan **Filter Tanggal**, lalu klik **Terapkan Filter**.
- Buka detail baris (`>`) untuk melihat daftar karpet yang masuk, nama supplier, dan tautan bukti pembayaran termin eksternal; klik tombol **Edit** (**Edit Barang Masuk**) untuk mengubah **Nama Supplier** atau menambah/menghapus tautan **Pembayaran (termin)**.

### 4.5 Transfer Barang (Tab `+`)

![Form Transfer Barang](./screenshots/12-gudang-transfer.png)

Klik tab kartu **`+`** di halaman **Gudang** untuk mencatat pergerakan stok:

1. Pilih jenis pergerakan: **Barang Keluar** (kirim stok ke cabang lain) atau **Barang Masuk** (terima stok masuk dari supplier).
2. Tentukan **Tanggal Transaksi**.
   - Untuk **Barang Keluar**: pilih cabang tujuan pada **Pilih Toko Cabang Tujuan**.
   - Untuk **Barang Masuk**: isi **Nama Supplier** (opsional) dan tambahkan tautan **Pembayaran (termin)** jika ada.
3. Klik **`+ Tambah Karpet`** untuk memilih merk, varian, ukuran, dan jumlah karpet (pengguna **Super Admin** dan **Admin Gudang** juga dapat membuat Merk, Varian, atau Ukuran baru langsung dari dialog ini).
4. Simpan formulir untuk memperbarui stok gudang secara otomatis dan membuat nomor transaksi (`TRF-OUT-...` atau `TRF-IN-...`).

### 4.6 **Surat Jalan** (`/gudang/surat-jalan/{id}`)

![Cetak Surat Jalan](./screenshots/13-gudang-surat-jalan.png)

- Menampilkan dokumen resmi **SURAT JALAN** setengah halaman dengan kop surat Al-Barkat, informasi penerima (**Kepada**, **Alamat**), metadata pengiriman (**Tanggal**, **No. Surat**, **No. Kendaraan**, **Driver**), tabel barang (**Nama Barang**, **Qty**, **Keterangan**), serta kolom tanda tangan (**Pengirim**, **Driver**, **Penerima**).
- Halaman ini memicu dialog cetak browser secara otomatis saat dibuka; Anda juga bisa menekan tombol **Cetak Surat Jalan** di sudut kanan atas kapan saja.

---

## 5. Keuangan — **Keuangan** (`/finance`)

Buka menu **Keuangan** di sidebar untuk memantau uang masuk, mencatat pengeluaran toko, mengelola utang/piutang, dan menyusun laporan kas bulanan.

### 5.1 **Uang Masuk** (Pemasukan & Status Setoran)

![Tab Uang Masuk Keuangan](./screenshots/14-finance-income.png)

- **Kartu Ringkasan**: Menampilkan **Total Uang Masuk** yang dirinci menjadi **Tunai** dan **Non-Tunai**. Klik sakelar vertikal di sisi kanan kartu **Total Uang Masuk** untuk melihat perbandingan **Belum Setor** vs **Sudah Setor**.
- **Panel Filter**: Saring berdasarkan **Filter Toko** (untuk pengguna cabang utama) dan **Filter Tanggal** (**Hari Ini**, **7 Hari Terakhir**, **Bulan Ini**, **Kustom**), lalu klik **Terapkan Filter**.
- **Telah disetorkan?**: Khusus pembayaran `Cash` / `Tunai`, geser sakelar dari **Belum** ke **Sudah** setelah uang tunai disetorkan. Metode non-tunai (`Transfer`, `Debit`, `Credit Card`, `QRIS`) otomatis berstatus **Sudah**.

### 5.2 **Uang Keluar** (Pengeluaran Toko)

![Tab Uang Keluar Keuangan](./screenshots/15-finance-expense.png)

- Klik **+ Tambah Pengeluaran** untuk mencatat pengeluaran baru:
  1. Pilih **Deskripsi** dari daftar pencarian (atau ketik nama kategori baru lalu klik **Tambah deskripsi baru** untuk menyimpannya langsung).
  2. Isi **Total**, **Tanggal Transaksi**, **Lampiran** (opsional, misalnya foto nota), dan **Keterangan**, kemudian klik **Simpan**.
- **Edit & Hapus**: **Super Admin** dan **Admin Keuangan** di cabang utama dapat mengubah data pengeluaran; **Super Admin** dapat menghapus entri melalui kolom **Aksi**.

### 5.3 **Uang Pending** (Utang & Piutang)

![Tab Uang Pending Keuangan](./screenshots/16-finance-pending.png)

- Gunakan tombol pilihan **Utang** dan **Piutang** untuk berpindah antar daftar kewajiban bayar dan tagihan tertunda.
- Klik tombol **`+`** berwarna hijau di sebelah kanan switcher untuk mencatat **Utang** atau **Piutang** baru lengkap dengan pilihan deskripsi yang dapat dibuat langsung, **Nominal**, **Tanggal Transaksi**, **Lampiran** opsional, dan **Keterangan**.
- Invoice penjualan yang berstatus belum lunas juga otomatis muncul pada daftar **Uang Pending** dengan tautan langsung ke detail invoice-nya.
- Klik tombol export di samping tombol **`+`** untuk mengunduh data pending.

### 5.4 **Neraca** (Laporan Kas Bulanan & Export Excel)

![Tab Neraca Keuangan](./screenshots/17-finance-neraca.png)

Klik tab kartu keempat (ikon export) di **Keuangan** untuk membuka **Neraca (Uang Masuk & Uang Keluar)**:

1. Tentukan **Tanggal Mulai**, **Tanggal Akhir** (default bulan berjalan), dan **Filter Toko (opsional)**.
2. Klik **Tampilkan** untuk memuat tabel **LAPORAN KAS BULANAN** yang menampilkan saldo awal (**SISA SALDO BULAN lalu**), **TANGGAL**, **NO BUKTI**, **KETERANGAN**, **UANG MASUK**, **PENGELUARAN TOKO**, dan **SALDO** berjalan.
3. Klik **Export Excel** untuk mengunduh laporan kas tersebut dalam format `.xlsx`.

---

## 6. HR / Kelola Pengguna — **HR** (`/hr/users`)

*(Khusus **Super Admin**)*

![Halaman Kelola Pengguna HR](./screenshots/18-hr-users.png)

- **Daftar Pengguna**: Menampilkan seluruh akun staf beserta **Nama**, **Email**, **Username**, **Toko** penugasan, dan badge **Peran** (**Super Admin**, **Admin Toko**, **Admin Gudang**, **Admin Keuangan**).
- **Tambah Pengguna**: Klik kartu ikon tambah pengguna di pojok kanan atas ringkasan **Total Pengguna** untuk membuat akun baru (wajib mengisi nama, email, username, password minimal 8 karakter + konfirmasi, peran, dan toko).
- **Edit & Hapus**: Gunakan ikon pensil dan tempat sampah di sisi kiri tiap baris untuk memperbarui profil pengguna, mengganti password, memindahkan toko/peran, atau menghapus akun.

---

## 7. Kelola Cabang — **Cabang** (`/stores`)

*(Khusus **Super Admin**)*

![Halaman Kelola Cabang](./screenshots/19-cabang-stores.png)

- **Ringkasan Cabang**: Menampilkan jumlah **Total Cabang**, **Cabang Utama**, dan **Cabang Cabang**.
- **+ Tambah Cabang**: Daftarkan cabang baru dengan mengisi **Nama Cabang**, **Kode** unik, **Telepon**, **Alamat**, **Email**, **Fax**, **Website**, serta penanda cabang utama (**Utama**). Data cabang ini otomatis digunakan sebagai kop surat saat mencetak **Invoice** dan **Surat Jalan**.
- **Edit & Hapus**: Klik ikon pensil untuk memperbarui informasi cabang. Sebagai pengaman, cabang **Utama** maupun cabang yang masih memiliki data produk tidak dapat dihapus.

---

## 8. Pengaturan Akun (`/settings/profile`)

Klik nama akun Anda di bagian kiri bawah sidebar untuk membuka menu akun dan masuk ke halaman **Pengaturan**:

![Halaman Pengaturan Profil](./screenshots/20-settings-profile.png)

- **Profil** (`/settings/profile`): Perbarui **Nama** dan **Alamat Email** lalu klik **Simpan**, atau hapus akun secara permanen di bagian **Delete account**.
- **Password** (`/settings/password`): Ganti kata sandi akun dengan memasukkan password lama dan konfirmasi password baru.
- **Tampilan** (`/settings/appearance`): Ubah tema antarmuka antara mode Terang (*Light*), Gelap (*Dark*), atau mengikuti sistem (*System*).
