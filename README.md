# Inventara — Admin Peminjaman Barang

Panel inventaris berbasis PHP dan MySQL yang menggunakan tabel dari `db_peminjaman_barang.sql`. Autentikasi dan pemeriksaan role ditangani oleh `auth.php`.

## Menjalankan di XAMPP

1. Jalankan Apache dan MySQL dari XAMPP.
2. Buat database bernama `db_peminjaman_barang` lewat phpMyAdmin, lalu impor file SQL yang disertakan.
3. Jalankan `database/upgrade_asset_labels.sql` dan `database/upgrade_unit_codes.sql` satu kali di database tersebut. Migrasi pertama menambahkan foto/lokasi/tahun/jenis label dan urutan kode permanen; migrasi kedua menyiapkan satu kode unik untuk setiap unit fisik.
4. Pastikan nilai koneksi pada `config.php` sesuai dengan MySQL lokal Anda (bawaan XAMPP: `root`, password kosong).
5. Jalankan `database/seed_petugas.sql` satu kali jika ingin membuat akun petugas bawaan.
6. Buka `http://localhost/peminjaman_barang/`.

Akun contoh pada dump: **username `admin`**, **password `admin123`**. Ganti password setelah masuk dengan menyesuaikan data akun di database. Login menerima akun aktif ber-role `admin`, `petugas`, atau `peminjam`.

Akun petugas setelah menjalankan seed: **username `petugas`**, **password `petugas123`**. Petugas masuk ke beranda dan sidebar khusus, dengan akses ke peminjaman serta pengembalian.

Siswa dengan role `peminjam` dapat masuk melalui halaman login yang sama. Akun siswa dibuat atau dikelola oleh admin di menu **Pengguna**; setelah login, siswa dapat mencari katalog barang secara langsung, mengajukan maksimal tiga unit aktif, melihat riwayat/status pribadi, dan mencetak struk transaksi.

Untuk membatasi siswa ke maksimal **3 unit** aktif (bukan 3 transaksi), jalankan `database/upgrade_student_loan_unit_limit.sql` pada database `db_peminjaman_barang`.

## Menu

Halaman aplikasi dikelompokkan berdasarkan role: `admin/` untuk dashboard KPI, CRUD kategori/pengguna, log aktivitas, dan backup/restore; `petugas/` untuk dashboard KPI, CRUD barang, peminjaman, pengembalian, cetak label, dan laporan; `siswa/` untuk katalog, pengajuan, dan riwayat peminjaman. Admin juga dapat membuka fitur barang, label, peminjaman, pengembalian, serta laporan dari sidebar. Folder `assets/`, `database/`, dan `uploads/` berisi file bersama. Kode aset memakai prefix seperti `PC-0007`; nomornya dibuat dari tabel urutan terpisah agar tidak dipakai ulang setelah barang dihapus. Untuk label per unit, masukkan satu perangkat per data dengan stok satu. Persediaan massal dapat memakai label kelompok; kabel/adaptor dapat memakai label bendera. Lokasi, tahun perolehan, dan kode kelompok/meja disimpan terpisah dari kode aset.

Form barang menerima foto JPG, PNG, atau WEBP hingga 3 MB. Tiap stok unit mempunyai kode berbeda yang tersimpan permanen. Label satuan dan massal dapat dicetak pada kertas F4/Folio, hingga 48 label per halaman; setiap label berukuran 50 × 25 mm, memuat barcode CODE128 yang menyimpan kode aset saja. Pembuatan barcode memakai pustaka CDN, sehingga perlu internet saat membuka halaman cetak. Gunakan skala cetak 100%. Foto disimpan di `uploads/barang/`.

Peminjaman mendukung pengajuan, perubahan data saat menunggu, persetujuan/penolakan, dan penghapusan untuk status yang belum disetujui. Setelah disetujui, petugas mendapat struk peminjaman yang dapat dicetak; setelah pengembalian diproses, tersedia struk yang memuat kondisi dan denda. Pengembalian diproses melalui prosedur database agar denda dan stok dihitung sesuai skema. Laporan bersifat baca saja dan dapat dicetak melalui dialog cetak browser. Penghapusan data yang masih terhubung ke transaksi akan ditolak database.
