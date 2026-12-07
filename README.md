# Inventara — Admin Peminjaman Barang

Panel admin berbasis PHP dan MySQL yang menggunakan tabel dari `db_peminjaman_barang.sql`.

## Menjalankan di XAMPP

1. Jalankan Apache dan MySQL dari XAMPP.
2. Buat database bernama `db_peminjaman_barang` lewat phpMyAdmin, lalu impor file SQL yang disertakan.
3. Jalankan `database/upgrade_asset_labels.sql` dan `database/upgrade_unit_codes.sql` satu kali di database tersebut. Migrasi pertama menambahkan foto/lokasi/tahun/jenis label dan urutan kode permanen; migrasi kedua menyiapkan satu kode unik untuk setiap unit fisik.
4. Pastikan nilai koneksi pada `config.php` sesuai dengan MySQL lokal Anda (bawaan XAMPP: `root`, password kosong).
5. Buka `http://localhost/peminjaman_barang/`.

Akun contoh pada dump: **username `admin`**, **password `admin123`**. Ganti password setelah masuk dengan menyesuaikan data akun di database. Halaman login hanya menerima akun ber-role `admin` dengan status aktif.

## Menu

Setiap fitur berada di foldernya sendiri di `features/`. Data barang, kategori, dan pengguna memiliki halaman daftar, tambah, edit, dan hapus. Kode aset memakai prefix seperti `PC-0007`; nomornya dibuat dari tabel urutan terpisah agar tidak dipakai ulang setelah barang dihapus. Untuk label per unit, masukkan satu perangkat per data dengan stok satu. Persediaan massal dapat memakai label kelompok; kabel/adaptor dapat memakai label bendera. Lokasi, tahun perolehan, dan kode kelompok/meja disimpan terpisah dari kode aset.

Form barang menerima foto JPG, PNG, atau WEBP hingga 3 MB. Tiap stok unit mempunyai kode berbeda yang tersimpan permanen. Tombol **Cetak semua label F4** menyusun seluruh label inventaris pada kertas F4/Folio, hingga 48 label per halaman; setiap label berukuran tetap 50 × 25 mm dan QR-nya menuju detail unit. Tombol cetak per barang juga tersedia. Gunakan stiker polyester atau vinyl berlaminasi dan skala cetak 100%. QR dibuat dari pustaka CDN, sehingga perlu internet ketika membuat/menampilkan label. Untuk memindai dari ponsel, buka aplikasi lewat alamat IP komputer di jaringan lokal, bukan `localhost`, sebelum mencetak label. Foto disimpan di `uploads/barang/`.

Peminjaman mendukung pengajuan, perubahan data saat menunggu, persetujuan/penolakan, dan penghapusan untuk status yang belum disetujui. Pengembalian diproses melalui prosedur database agar denda dan stok dihitung sesuai skema. Laporan bersifat baca saja dan dapat dicetak melalui dialog cetak browser. Penghapusan data yang masih terhubung ke transaksi akan ditolak database.
