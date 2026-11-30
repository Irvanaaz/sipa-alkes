# SIPA Alkes – Sistem Peminjaman Alat Kesehatan

Stack: PHP native (PDO) + MySQL (XAMPP) + Bootstrap 5 + Chart.js

## Cara menjalankan (XAMPP)
1. Ekstrak folder `alkes` ke `C:\xampp\htdocs\alkes`
2. Buka XAMPP Control Panel → Start **Apache** dan **MySQL**
3. Buka `http://localhost/phpmyadmin` → tab **Import** → pilih `database.sql` → Go
4. Buka `http://localhost/alkes`

Jika password MySQL root Anda tidak kosong, ubah `DB_PASS` di `config.php`.

Database lama (dari versi sebelumnya) tidak perlu diimport ulang: kolom `foto` dan `gambar`
ditambahkan otomatis saat aplikasi pertama kali dibuka. Kategori dan kode alat lama juga
disesuaikan otomatis ke format baru (lihat bagian Kategori & kode alat).

## Halaman depan
`http://localhost/alkes` kini membuka **beranda publik** (tanpa login): ringkasan, 7 kategori, alat yang bisa
dipinjam, dan cara meminjam. Tombol **Masuk** ada di pojok kanan atas dan mengarah ke halaman login
(dipakai bersama oleh admin dan peminjam). Jika sudah login, tombolnya berubah menjadi **Buka dashboard**.

Beranda hanya membaca data stok (nama alat, kode, jumlah tersedia). Tidak ada data pengguna yang tampil.
File terkait: `index.php`, `assets/landing.css`, `includes/pub_head.php` (dipakai juga oleh login dan daftar).

## Akun
| Peran | Email | Password awal |
|-------|-------|---------------|
| Admin | irvanaziz898@gmail.com | Admin12345 |
| Atasan | atasan@alkes.local | Atasan12345 |
| Peminjam | daftar sendiri lewat halaman Daftar | – |

Ganti password (admin dan atasan) lewat **foto profil (kanan atas) → Pengaturan**.
Akun atasan dibuat otomatis jika belum ada (juga untuk database lama), jadi tidak perlu import ulang.

## Menu
| Menu | Admin | Peminjam |
|------|:-----:|:--------:|
| Dashboard | ringkasan, **4 grafik**, peringatan terlambat | status pengajuan saya |
| Persetujuan (khusus atasan: setujui lalu terbitkan invoice) | – | – |
| Invoice | semua invoice | invoice saya |
| Pengajuan | setujui / tolak | ajukan & batalkan |
| Stok | kartu bergambar, **pencarian langsung**, tambah / ubah / hapus + upload gambar | lihat, cari & **tambah ke keranjang** |
| Keranjang | – | kumpulkan beberapa alat, ajukan sekaligus |
| Pengembalian | **setujui** pengembalian yang sudah diajukan peminjam (ada alert konfirmasi) | **Kembalikan** (ada alert konfirmasi), lalu tunggu persetujuan admin |
| Database | daftar peminjam → klik nama untuk riwayat & keterlambatan, backup .sql | – |
| Laporan | filter periode, cetak, ekspor CSV | – |
| Profil | ubah data + **upload foto** | sama |
| Pengaturan | ubah password (ada tombol lihat password) | sama |

Profil dan Pengaturan ada di dropdown pojok kanan atas. Di layar lebar, sidebar tertutup (hanya ikon)
dan terbuka otomatis saat kursor diarahkan ke sana.

## Atasan dan invoice
Atasan adalah aktor ketiga. Tugasnya **menyetujui pengajuan** lalu **menerbitkan invoice**. Invoice bersifat administratif:
bukti peminjaman resmi **tanpa nominal biaya**. Atasan hanya melihat menu Dashboard, Persetujuan, dan Invoice.

Alur status: `Menunggu Admin` → (admin Teruskan) `Menunggu Atasan` → (atasan Setujui) `Disetujui, Menunggu Invoice`
→ (atasan Terbitkan Invoice) `Dipinjam` → alur pengembalian seperti biasa. Admin atau atasan dapat menolak (`Ditolak`).

- Admin tidak lagi langsung menyetujui. Tombolnya menjadi **Teruskan** ke atasan (stok belum berkurang).
- **Stok berkurang saat atasan menyetujui.** Peminjam masih bisa membatalkan selama status Menunggu Admin atau Menunggu Atasan.
- Invoice diterbitkan **per pengajuan** (satu kode `PJ-...`), memuat semua alatnya, dan hanya bisa diterbitkan setelah semua alat
  dalam pengajuan itu diputuskan. Nomor invoice berformat `INV-yymm-0001`.
- Halaman `invoice.php` menampilkan daftar dan versi cetak. Admin dan atasan melihat semua invoice, peminjam hanya miliknya.
- Notifikasi: admin meneruskan → atasan diberi tahu; atasan memutuskan atau menerbitkan invoice → peminjam dan admin diberi tahu.
- File baru: `persetujuan.php`, `invoice.php`. Tabel baru: `invoice`. Kolom baru: `peminjaman.invoice_id`, `peminjaman.catatan_atasan`.

## Kategori & kode alat
Kategori berupa 7 pilihan tetap, dan kode dibuat otomatis berdasarkan kategori:

| Kategori | Awalan | Contoh |
|----------|:------:|--------|
| Alat Kesehatan Diagnostik | DGN | DGN-001 |
| Alat Kesehatan Terapi & Perawatan | TRP | TRP-001 |
| Alat Bedah | BDH | BDH-001 |
| Alat Sterilisasi & Kebersihan | STR | STR-001 |
| Alat Kesehatan Laboratorium | LAB | LAB-001 |
| Alat Monitoring Pasien | MON | MON-001 |
| Alat Kesehatan Umum | UMM | UMM-001 |

Nomor naik sendiri per kategori. Jika kategori alat diganti, kodenya ikut berganti sesuai kategori baru.
Kategori lama dipetakan otomatis: Diagnostik -> Diagnostik, Terapi -> Terapi & Perawatan, Mobilitas -> Umum.

## Alur
1. Peminjam memasukkan satu atau beberapa alat ke **Keranjang**, lalu mengajukan sekaligus (satu tanggal, satu keperluan).
   Setiap alat tetap tercatat sebagai satu baris pengajuan, dikelompokkan dengan kode `PJ-yymmdd-XXXX`.
2. Admin mendapat **notifikasi** (lonceng di pojok kanan atas, toast, dan lencana angka di menu).
3. Admin setuju / tolak di menu Pengajuan (stok berkurang saat disetujui). Peminjam mendapat notifikasi hasilnya.
4. Setelah selesai, **peminjam** menekan **Kembalikan** di menu Pengembalian dan menjawab alert "Apakah Anda yakin?".
   Status menjadi *Pengembalian Diajukan*.
5. **Admin** memeriksa alat, lalu menekan **Setujui** (juga ada alert "Apakah Anda yakin?"). Baru saat itu stok bertambah
   kembali (jika dilaporkan rusak, unit dikeluarkan dari stok). Jika alat belum diterima, admin memilih **Belum diterima**
   dan status kembali ke *Dipinjam*.

Admin **tidak bisa** mengembalikan alat sebelum peminjam menekan Kembalikan. Aturan ini dicek di server, bukan hanya di tombol.
Keterlambatan dihitung sampai tanggal peminjam menekan Kembalikan, bukan sampai admin sempat menyetujui.

## Notifikasi
Lonceng di bilah atas memeriksa notifikasi baru tiap 12 detik (tanpa perlu muat ulang halaman). Admin diberi tahu saat:
ada pengajuan baru, dan saat peminjam mengajukan pengembalian. Peminjam diberi tahu saat pengajuan disetujui / ditolak
dan saat pengembalian disetujui / belum diterima. Bunyi "ting" untuk admin aktif setelah halaman diklik sekali
(aturan browser).

## Database lama
Tabel `keranjang`, tabel `notifikasi`, dan kolom `peminjaman.kode_pinjam` dibuat otomatis saat aplikasi dibuka
(login ulang bila perlu). Tidak perlu import ulang `database.sql`.

## Upload gambar
- Format JPG / PNG / WEBP, maksimal 2 MB
- Tersimpan di folder `uploads/` (jangan dihapus; folder ini sudah dilindungi `.htaccess`)
