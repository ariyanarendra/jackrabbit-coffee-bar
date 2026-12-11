# Demo Checkpoint 2 Jackrabbit Coffee Bar

## Menjalankan demo di Ubuntu

Gunakan Docker Desktop dengan integrasi WSL, lalu clone repo ke filesystem Ubuntu. Jika image lokal `sail-8.5/app` belum ada, siapkan PHP dan Composer sesuai bagian Menjalankan Layanan Pemesanan dari Nol pada README. Dari root repo, buat image satu kali dengan perintah berikut.

```bash
composer --working-dir=layanan-pemesanan install --no-interaction --prefer-dist
docker build --build-arg "WWWGROUP=$(id -g)" \
  -t sail-8.5/app layanan-pemesanan/vendor/laravel/sail/runtimes/8.5
```

Run pertama akan memasang dependency layanan yang belum tersedia dan membuat akun serta data demo.

Dari root checkout Checkpoint 2:

```bash
bash checkpoint-02.sh
bash checkpoint-02.sh akun
```

Perintah kedua menampilkan kata sandi demo di terminal lokal. Akun `ari` berperan kasir dan `tia` berperan pemilik. Keduanya disiapkan lewat impor realm untuk stack CP2. Startup juga menyiapkan `melan` sebagai kasir cadangan dan `mina` sebagai pegawai tanpa izin transaksi. File `.env.cp2` dan impor lokal diabaikan Git. Stack menyimpan stok dan transaksi saat dihentikan atau dinyalakan kembali.

| Layanan | Alamat di laptop |
| --- | --- |
| UI dan API Pemesanan | http://localhost:8091 |
| Keycloak | http://localhost:8092 |
| API Inventori | http://localhost:8093 |
| API Operasional | http://localhost:8094 |

## Alur presentasi 5 menit

1. **Autentikasi.** Buka UI di Chrome, pilih **Masuk dengan Keycloak**, lalu login dengan `ari`. Tunjukkan nama akun, role kasir, dan menu Kasir. Sebutkan bahwa Keycloak menyimpan hash password. UI memakai Authorization Code dengan PKCE dan mengirim access token sebagai Bearer ke API.
2. **POS.** Pilih menu yang stoknya tersedia, isi nama pelanggan, lalu klik **Konfirmasi pesanan**. Tunjukkan total dan catat kode pesanan yang muncul. Harga unit diambil dari Inventori dan diperiksa kembali oleh Pemesanan saat menyimpan.
3. **Buku transaksi.** Klik **Keluar**, lalu masuk sebagai `tia`. Tunjukkan bahwa peran pemilik membuka Buku transaksi. Terapkan tanggal transaksi dalam WIB, buka detail pesanan yang berkode sama, lalu tunjukkan item dan totalnya. Jika transaksi baru belum muncul, muat ulang daftar setelah relay memprosesnya.
4. **Akses dan galat.** Tunjukkan bukti `401` tanpa token dan `403` untuk role yang tidak berhak. Untuk demo stok kurang, masuk kembali sebagai Ari, tambahkan item melebihi stok, lalu konfirmasi. UI menampilkan alasan penolakan. Klik **Batalkan pesanan tertunda** agar keluar dari transaksi uji. Bukti token kedaluwarsa bisa diperlihatkan dari screenshot supaya demo tidak harus menunggu lima menit.
5. **Alur data.** POS → API Pemesanan → API Inventori untuk pengurangan stok → Transactional Outbox → RabbitMQ → consumer Operasional → Buku transaksi. UI membaca dan mengubah data lewat API.

## Uji tambahan dengan Melan dan Mina

1. Masuk sebagai `melan`. UI menampilkan Kasir dengan izin yang sama seperti Ari.
2. Keluar lalu masuk sebagai `mina`. Login berhasil, tetapi UI menampilkan pesan bahwa akun belum memiliki akses ke Kasir atau Buku transaksi. API profil menerima token Mina dan API transaksi menolak dengan HTTP 403.

## Pemeriksaan sebelum presentasi

```bash
docker compose --env-file .env.cp2 -f compose.checkpoint-02.yaml ps
curl -s -o /dev/null -w 'Tanpa token: HTTP %{http_code}\\n' \
  http://localhost:8091/api/v1/pesanan/PSN-000002
```

Tiga layanan aplikasi dan RabbitMQ harus sehat. Consumer dan relay harus berstatus Up. Permintaan tanpa token menghasilkan HTTP 401.

Untuk berhenti setelah latihan:

```bash
bash checkpoint-02.sh berhenti
```

## Peta akses demo

| Aksi | Kasir | Pemilik |
| --- | --- | --- |
| UI Kasir dan katalog Inventori | Ya | Tersembunyi di UI; scope baca Inventori tetap tersedia |
| Membuat dan mengonfirmasi pesanan | Ya | HTTP 403 |
| Buku transaksi Operasional dan detail | HTTP 403 | Ya |
| Akses API tanpa token | HTTP 401 | HTTP 401 |
