# TOKO GEAR

Aplikasi web e-commerce sederhana berbasis **PHP** dan **MySQL (PDO)** untuk pengelolaan katalog produk multi-varian, keranjang belanja, proses checkout, unggah bukti pembayaran, serta manajemen pesanan oleh admin.

## Fitur Utama

* **Katalog & Varian Produk:** Menampilkan produk beserta variasi (label, SKU unik, harga, dan stok) serta status aktif produk.
* **Keranjang Belanja:** Menambah item varian ke keranjang dan mengelola jumlah item sebelum checkout.
* **Checkout & Penguncian Stok:** Menggunakan transaksi database (`PDO` transaction & `FOR UPDATE`) untuk validasi stok, membuat kode pesanan unik, memotong stok varian secara aman, dan mengosongkan keranjang.
* **Riwayat Pesanan & Bukti Pembayaran:** Pelanggan dapat melihat daftar pesanan, detail item/ongkir/total, status pesanan, serta mengunggah bukti bayar (JPG, PNG, WEBP).
* **Panel Admin:** Mengelola produk/varian baru (`Admin Produk`) serta memantau bukti bayar, memperbarui status pesanan (`pending`, `paid`, `packed`, `shipped`, `done`, `cancelled`), dan mengisi nomor resi (`Admin Order`).

## Teknologi yang Digunakan

* **Backend:** PHP (PDO)
* **Database:** MySQL / MariaDB (`utf8mb4`)
* **Frontend:** HTML, CSS, JavaScript
* **Lingkungan Pengembangan Lokal:** XAMPP (Apache & MySQL)

## Struktur Folder

```text
toko-gear/
├── admin/          # Halaman kelola produk & pesanan admin
├── assets/         # File CSS & JavaScript
├── auth/           # Login, registrasi, dan logout
├── cart/           # Aksi dan halaman keranjang belanja
├── checkout/       # Proses checkout & upload bukti pembayaran
├── config/         # Koneksi database (db.php) & skema SQL (database.sql)
├── includes/       # Helper layout, autentikasi, dan CSRF
├── orders/         # Daftar pesanan ("Pesanan Saya") & detail pesanan
├── uploads/        # Penyimpanan file unggahan (mis. bukti pembayaran)
├── index.php       # Halaman utama / katalog
└── product.php     # Halaman detail produk & pemilihan varian
