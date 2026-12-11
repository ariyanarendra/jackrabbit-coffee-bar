# Panduan demo TA03 Jackrabbit Coffee Bar

Panduan ini menjalankan demo lokal untuk tiga peran. Kasir membuat pesanan, petugas memprosesnya, dan pemilik melihat hasil serta riwayat statusnya.

## Siapkan demo di Ubuntu atau WSL

1. Jalankan Docker Desktop dengan integrasi WSL, lalu buka checkout Jackrabbit yang dipakai untuk TA03. Jalankan perintah dari root repo di filesystem Ubuntu.
2. Periksa Docker dan Compose dengan `docker info` dan `docker compose version`. Jika image `sail-8.5/app` belum tersedia, pasang PHP CLI dan Composer sesuai [panduan penyiapan Laravel di README](../README.md#17-menjalankan-layanan-pemesanan-dari-nol), lalu buat image satu kali.

   ```bash
   composer --working-dir=layanan-pemesanan install --no-interaction --prefer-dist
   docker build --build-arg "WWWGROUP=$(id -g)" \
     -t sail-8.5/app layanan-pemesanan/vendor/laravel/sail/runtimes/8.5
   ```

3. Jalankan stack dan lihat kata sandi akun uji di terminal lokal.

   ```bash
   bash checkpoint-02.sh
   bash checkpoint-02.sh akun
   ```

   Skrip memasang dependensi yang belum tersedia, menjalankan migration pada tiga layanan, dan menyiapkan akun uji. Migration Operasional membuat tabel `riwayat_status_operasional`. Kata sandi dibuat lokal dan disimpan di `.env.cp2`. Gunakan kata sandi demo di laptop dan sisihkan dari screenshot serta laporan.

| Layanan | Alamat lokal |
| --- | --- |
| UI dan API Pemesanan | http://localhost:8091 |
| Keycloak | http://localhost:8092 |
| API Inventori | http://localhost:8093 |
| API Operasional | http://localhost:8094 |

### Jika Keycloak sudah pernah dipakai untuk demo CP2

Keycloak mempertahankan realm `jackrabbit` yang sudah ada. Jika role atau akun petugas belum tersedia di realm aktif, lakukan pengaturan ini satu kali di [Admin Console](http://localhost:8092/admin/master/console/).

1. Pada realm **jackrabbit**, buka **Realm roles** dan buat role `petugas-operasional` jika belum tersedia.
2. Buka **Client scopes**. Pada scope `operasional:baca`, tambahkan role `petugas-operasional` bersama `pemilik` yang sudah ada. Pada scope `operasional:tulis`, tetapkan role `petugas-operasional`.
3. Buka **Clients** → **jackrabbit-web** → **Client scopes**, lalu tambahkan `operasional:tulis` sebagai scope **Default** jika belum terpasang.
4. Buka **Clients** → **operasional** → **Service account roles**, lalu tambahkan `petugas-operasional`. Pertahankan role `pemilik` yang sudah ada pada akun layanan itu.
5. Jalankan lagi `bash checkpoint-02.sh` agar skrip menyiapkan akun `petugas-demo`. Keluar dan masuk kembali melalui aplikasi agar sesi memakai token yang baru.

## Akun uji

| Akun | Peran | Tampilan dan izin |
| --- | --- | --- |
| `ari` | Kasir | Membuka Kasir, membaca katalog, dan membuat serta mengonfirmasi pesanan. |
| `melan` | Kasir cadangan | Memiliki izin Kasir seperti Ari selama akunnya aktif. |
| `petugas-demo` | Petugas operasional | Membuka Antrean, mencari pesanan, melihat detail, dan memajukan status. |
| `tia` | Pemilik | Membuka Buku transaksi serta membaca detail dan riwayat. Perubahan status memerlukan scope `operasional:tulis`. |
| `mina` | Pegawai tanpa izin transaksi | Bisa masuk, tetapi API transaksi mengembalikan `403` saat aksesnya tidak diizinkan. |

## Alur demo dengan satu kode pesanan

1. **Kasir.** Buka [Jackrabbit](http://localhost:8091/), pilih **Masuk dengan Keycloak**, lalu masuk sebagai `ari`. Catat stok awal satu menu yang tersedia. Tambahkan satu item, isi nama pelanggan `Demo TA03`, dan klik **Konfirmasi pesanan**. Tunjukkan kartu konfirmasi, total, dan stok setelah katalog dimuat ulang. Catat kode `PSN-...` yang muncul.
2. **Petugas.** Klik **Keluar** dan masuk sebagai `petugas-demo`. Cari kode yang sama di **Antrean Operasional**. Jika transaksi baru belum muncul, tunggu relay dan consumer memproses event, lalu klik **Muat ulang**. Buka rincian untuk mencocokkan item dan total. Pada baris yang sama, klik **Mulai proses** → **Tandai siap diambil** → **Selesaikan**. Baris itu keluar dari antrean aktif setelah status selesai.
3. **Pemilik.** Klik **Keluar** dan masuk sebagai `tia`. Di **Buku transaksi**, pilih **Semua tanggal** atau terapkan tanggal transaksi yang sesuai dalam WIB. Cari kode yang sama, klik **Lihat detail**, lalu tunjukkan item, total, status **selesai**, dan riwayat. Pesanan baru menampilkan waktu masuk antrean serta ketiga perubahan status beserta akun petugas dan waktunya.
4. **Jelaskan integrasinya.** UI memakai Authorization Code dengan PKCE melalui Keycloak. Saat konfirmasi, Pemesanan memanggil Inventori secara sinkron untuk mengurangi stok. Pemesanan menyimpan event `PesananDikonfirmasi` di transactional outbox. Relay mengirimnya lewat RabbitMQ dan consumer Operasional membuat entri antrean. Operasional menyimpan perubahan status serta catatan pelakunya dalam satu transaksi database.

Untuk dokumentasi hasil, ambil bukti kartu konfirmasi Kasir, pesanan di Antrean, dan detail terakhir dari akun pemilik. Pakai kode yang sama pada ketiga bukti.

## Pemeriksaan sebelum presentasi

```bash
docker compose --env-file .env.cp2 -f compose.checkpoint-02.yaml ps
docker compose --env-file .env.cp2 -f compose.checkpoint-02.yaml \
  exec -T operasional php artisan migrate:status
curl -sS -o /dev/null -w 'Tanpa token: HTTP %{http_code}\n' \
  http://localhost:8094/api/v1/pesanan
```

Ketiga layanan aplikasi dan RabbitMQ harus sehat. Relay dan consumer harus berstatus berjalan. Migration riwayat harus berstatus `Ran`. Permintaan tanpa token harus menghasilkan HTTP `401`.

Untuk menunjukkan kondisi galat di UI, gunakan transaksi uji terpisah sebagai Ari. Tambahkan jumlah melebihi stok, lalu klik **Konfirmasi pesanan**. UI menampilkan alasan penolakan. Jika pesanan tertunda muncul, gunakan **Batalkan pesanan tertunda**. Untuk bukti `403` dan penolakan lompatan status `409`, siapkan hasil pengujian Layanan Operasional.

Jika transaksi terkonfirmasi tetapi belum terlihat di Antrean setelah **Muat ulang**, periksa log relay dan consumer.

```bash
docker compose --env-file .env.cp2 -f compose.checkpoint-02.yaml \
  logs --tail=40 relay consumer
```

### Jalankan tes dengan database sementara

```bash
(
  set -e
  for layanan in inventori pemesanan operasional; do
    docker compose --env-file .env.cp2 -f compose.checkpoint-02.yaml \
      exec -T \
      -e APP_ENV=testing \
      -e DB_CONNECTION=sqlite \
      -e DB_DATABASE=:memory: \
      -e CACHE_STORE=array \
      -e SESSION_DRIVER=array \
      "$layanan" php artisan test
  done
)
```

Tes mencakup izin akses, pengurangan stok berulang, penanganan kegagalan, perubahan status, dan respons riwayat. Database demo tetap tersedia saat tes selesai.

Untuk menghentikan demo setelah latihan:

```bash
bash checkpoint-02.sh berhenti
```
