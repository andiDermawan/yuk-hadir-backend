# Panduan Deploy Backend YUKHADIR! ke Render (Docker)

Konfigurasi di repo ini sudah siap di-deploy ke **Render.com** menggunakan `Dockerfile` (`php:8.3-apache` + `intl` + `mysqli` + `pdo_mysql`) dan Blueprint `render.yaml`.

---

## 1. Siapkan Database MySQL Cloud (Gratis)
Render tidak menyediakan Managed MySQL gratis (hanya PostgreSQL), sedangkan proyek ini memakai **MySQL (`MySQLi`)**. Kamu bisa pakai layanan MySQL cloud gratis berikut:
- **TiDB Cloud Serverless** (tier gratis, mendukung TLS publik via CA sistem `/etc/ssl/certs/ca-certificates.crt`, cocok langsung dengan `DB_SSL=true`), **atau**
- **Aiven for MySQL** (tier gratis; catat `DB_HOST`, `DB_PORT` non-3306, dan salin **CA Certificate PEM** ke ENV `DB_SSL_CA_PEM` di Render).

Catat parameter koneksi MySQL berikut:
- `DB_HOST`
- `DB_PORT` (contoh: `4000` untuk TiDB Cloud atau port Aiven, atau `3306`)
- `DB_NAME` (pastikan database sudah dibuat, mis. `yuk_hadir`)
- `DB_USERNAME`
- `DB_PASSWORD`

---

## 2. Generate `ENCRYPTION_KEY`
Di terminal lokal, buat key enkripsi 32-byte format `hex2bin:`:
```bash
php -r "echo 'hex2bin:' . bin2hex(random_bytes(32)) . PHP_EOL;"
```
*(Untuk `JWT_SECRET`, `render.yaml` sudah mengatur `generateValue: true`, atau bisa diisi string acak minimal 32 karakter.)*

---

## 3. Push ke GitHub & Deploy ke Render
1. Push repository `yuk-hadir-backend` ini ke GitHub (pastikan file `.env` lokal tidak ikut ter-push — sudah terabaikan di `.gitignore`).
2. **Opsi A — Blueprint (`render.yaml`):**
   - Buka Dashboard Render → **New +** → **Blueprint** → pilih repo GitHub Anda.
   - Render otomatis membaca `render.yaml` (region `singapore`, `healthCheckPath: /api/health`).
   - Isi nilai yang bertanda `sync: false`:
     - `ENCRYPTION_KEY`
     - `DB_HOST`, `DB_NAME`, `DB_USERNAME`, `DB_PASSWORD` (sesuaikan juga `DB_PORT`, dan tambahkan `DB_SSL_CA_PEM` jika provider seperti Aiven memakai CA khusus)
     - `BOOTSTRAP_ADMIN_IDENTIFIER` (mis. `ADMIN01`) & `BOOTSTRAP_ADMIN_PASSWORD` (minimal 8 karakter, kuat)
   - Klik **Apply**.
3. **Opsi B — Manual Web Service (Docker):**
   - **New +** → **Web Service** → pilih repo GitHub → **Language: Docker**.
   - Atur **Health Check Path** = `/api/health`.
   - Masukkan seluruh Environment Variables seperti daftar di `render.yaml`.

Saat container start:
- `docker/entrypoint.sh` otomatis mengatur port Apache (`PORT`), menyiapkan izin `writable/`, menjalankan `php spark migrate` (karena `RUN_MIGRATIONS=true`), dan membuat akun admin awal via `php spark admin:bootstrap`.

---

## 4. Verifikasi & Pembersihan Pasca-Deploy
1. Uji health check di browser/curl:
   ```text
   GET https://<nama-service>.onrender.com/api/health
   ```
   Harus mengembalikan JSON `200 OK` dengan `"server_time"` zona `Asia/Makassar` (`+08:00`).
2. Buka Admin Panel di browser:
   ```text
   https://<nama-service>.onrender.com/admin/login
   ```
   Login menggunakan `BOOTSTRAP_ADMIN_IDENTIFIER` & `BOOTSTRAP_ADMIN_PASSWORD`.
3. **Keamanan Wajib:** Setelah berhasil login ke `/admin`, buka Render Dashboard → **Environment** → **hapus** `BOOTSTRAP_ADMIN_PASSWORD` (dan opsional ubah `RUN_MIGRATIONS` ke `false` setelah migrasi awal selesai agar startup berikutnya lebih cepat).
4. Input data kampus asli (koordinat GPS & radius di menu **Akademik & Lokasi**), dosen, mahasiswa, mata kuliah, dan jadwal lewat panel `/admin`.

---

## 4b. Opsional: Seeding Data Uji Universitas Lambung Mangkurat (ULM)
Jika ingin mengisi database dengan data uji realistis **Universitas Lambung Mangkurat** (lokasi & koordinat GPS Kampus Banjarmasin Kayutangi & Banjarbaru, 4 dosen, 12 mahasiswa TI/Ilkom/Pilkom, 8 mata kuliah, jadwal, dan sampel riwayat presensi/izin/reset wajah):
1. Di Render Dashboard → **Environment**, tambahkan sementara:
   - `RUN_SEEDER` = `UlmSeeder`
   - *(Opsional)* `SEED_DEMO_PASSWORD` = password default akun uji (default jika kosong: `password123`)
2. Tunggu deploy selesai — `UlmSeeder` idempoten (tidak menimpa akun `ADMIN01` yang sudah ada dan aman terhadap restart).
3. Setelah data tampil di `/admin`, **hapus** variabel `RUN_SEEDER` (dan `SEED_DEMO_PASSWORD`) dari Render Environment agar tidak berjalan setiap kali startup.

---

## 5. Catatan Penting Render Free Tier
- **Spin-down (Sleep):** Paket `free` Render akan menidurkan container setelah ~15 menit tanpa traffic; request pertama setelah tidur membutuhkan waktu bangun sekitar 30–50 detik.
- **Disk Sementara (*Ephemeral*):** Pada paket `free`, file di `writable/uploads/leaves/` (lampiran surat izin/sakit) akan hilang saat container redeploy atau restart. Jika masuk ke pemakaian jangka panjang yang menyimpan bukti surat izin, gunakan **Render Persistent Disk** (paket berbayar) yang di-mount ke `/var/www/html/writable/uploads` atau simpan lampiran ke object storage (S3/R2).
- **Build Rilis Flutter:**
  ```bash
  flutter build apk --release --dart-define=API_BASE_URL=https://<nama-service>.onrender.com/api/v1
  ```
