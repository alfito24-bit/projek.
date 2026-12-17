SIPERPUS CEFADA - FONDASI BACKEND AWAL
======================================
Teknologi: PHP Native + MySQL/MariaDB + HTML/CSS/JavaScript
Tema: Sistem Manajemen Perpustakaan Berbasis Web

YANG SUDAH DITAMBAHKAN PADA VERSI INI
- Database schema melalui database.sql (users, anggota, kategori, buku, peminjaman).
- Login yang benar-benar memeriksa username dan password di database.
- Password contoh disimpan sebagai hash dan dicek dengan password_verify().
- Session, logout, dan pembatasan akses berdasarkan role.
- Anggota login dengan NISN sebagai username; password awal akun demo juga NISN.
- Dashboard anggota/petugas, katalog buku, dan riwayat anggota membaca data dari database.
- Halaman Kelola Data, Transaksi, dan Laporan masih berupa UI awal/demo; CRUD dan transaksi nyata akan dikerjakan berikutnya.

CARA MENJALANKAN DI LARAGON (WINDOWS)
1. Extract folder siperpus_lanjutan ke C:\laragon\www\
   Agar alamat folder menjadi C:\laragon\www\siperpus_lanjutan\
2. Buka Laragon, klik Start All (pastikan Apache dan MySQL berjalan).
3. Buka http://localhost/phpmyadmin
4. Pilih Import, pilih file database.sql dari folder project, lalu klik Go/Kirim.
   File SQL sudah membuat database db_perpustakaan dan tabel awal.
5. Buka http://localhost/siperpus_lanjutan/

AKUN DEMO
Petugas:
  Username: admin
  Password: admin123

Anggota/siswa demo:
  Username/NISN: 0098765432
  Password awal: 0098765432

CATATAN KEAMANAN DAN PENGEMBANGAN
- Akun di atas hanya untuk uji coba. Ganti password demo setelah pengujian.
- Password tidak disimpan sebagai teks biasa; password hash dibuat dengan password_hash().
- Untuk anggota baru, username adalah NISN dan password awal bisa dibuat sama dengan NISN, tetapi tetap harus disimpan dalam bentuk hash.
- Koneksi database ada di config/database.php. Default Laragon: user root, password kosong. Sesuaikan jika MySQL di komputer memiliki password.
- Kategori contoh dapat diubah sesuai hasil konfirmasi dengan guru perpustakaan.
- Baris peminjaman saat ini mewakili satu judul buku per transaksi agar database tetap sederhana. Jika satu transaksi boleh berisi banyak judul sekaligus, model perlu dikembangkan dengan tabel detail_peminjaman.
- Besaran denda belum ditetapkan di kode karena harus mengikuti aturan resmi perpustakaan.
- Jangan langsung mengisi data siswa asli untuk demo publik. Gunakan data dummy sampai ada izin sekolah.

TAHAP SELANJUTNYA
1. CRUD buku, kategori, dan anggota yang tersimpan ke MySQL.
2. Proses peminjaman/pengembalian dan update stok dengan validasi transaksi.
3. Perhitungan denda sesuai aturan perpustakaan.
4. Laporan dinamis dan ekspor.
5. Uji keamanan, validasi input, dan backup database.
