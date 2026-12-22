# YUKHADIR! Backend

Backend REST API dan panel administrasi akademik untuk sistem presensi perkuliahan **YUKHADIR!**, dibangun dengan **CodeIgniter 4.7** (PHP 8.2+) dan **MySQL / TiDB Cloud Serverless**.

Backend ini melayani aplikasi mobile Flutter (`/api/v1/*`), API operasional admin & extended (`/api/*`), panel web Bagian Akademik (`/admin`), serta dokumentasi **Swagger UI interaktif** (`/docs`).

> **Dokumentasi terkait:**
> - **Referensi API (berbasis Swagger/OpenAPI 3.0.3):** [API_DOCS.md](./API_DOCS.md)
> - **Panduan Deploy Docker & Render:** [DEPLOY_RENDER.md](./DEPLOY_RENDER.md)
> - **Swagger UI Interaktif:** `GET /docs` atau `GET /swagger`
> - **Spesifikasi OpenAPI 3.0.3 YAML:** [docs/openapi.yaml](./docs/openapi.yaml) (`GET /docs/openapi.yaml`)
> - **Postman Collection v2.1:** [docs/yuk-hadir.postman_collection.json](./docs/yuk-hadir.postman_collection.json)

---

## Fitur & Arsitektur Keamanan Utama

- **Waktu Server Wajib (`Asia/Makassar` / WITA `+08:00`)**
  Seluruh perhitungan batas keterlambatan, penutupan sesi presensi, dan masa berlaku *challenge token* dikendalikan terpusat dari waktu server (`App\Libraries\ServerTime`).
- **On-Device Face Recognition + Ephemeral Challenge**
  Pengenalan wajah (Google ML Kit + TensorFlow Lite MobileFaceNet) dan deteksi *liveness* diproses di perangkat pengguna. Server hanya menyimpan *embedding* wajah terenkripsi, menerbitkan `challenge_token` sekali pakai (berlaku **60 detik**), serta memvalidasi skor kemiripan, *liveness*, dan geofence.
- **Geofence Haversine & Anti-Spoofing**
  Validasi jarak lokasi terhadap koordinat ruangan/kampus menggunakan rumus Haversine (`App\Libraries\GeofenceService`), batas akurasi GPS (≤ 50 meter), serta penolakan *mock location* / perangkat *root*.
- **Device Binding 1:1 Mahasiswa**
  Satu akun mahasiswa hanya dapat terikat pada satu perangkat aktif, dan satu perangkat hanya dapat digunakan oleh satu mahasiswa.
- **JWT HS256 & Persistensi Sesi Atomik**
  Autentikasi menggunakan JWT HS256 (`App\Libraries\JwtService`) yang dicatat di tabel `personal_access_tokens`. Proses *login* (termasuk *device binding* mahasiswa dan penyimpanan token) berjalan dalam satu transaksi database atomik; jika penyimpanan gagal, server langsung me-*rollback* dan mengembalikan `500 SESSION_PERSIST_FAILED` alih-alih menerbitkan token yang tidak tercatat.
- **Model 4 Status Presensi**
  Database menyimpan 4 status utama: `hadir`, `izin`, `sakit`, dan `tanpa_keterangan`. `V1Serializer` memetakannya ke kontrak Flutter menjadi `HADIR`, `TERLAMBAT`, `IZIN`, `SAKIT`, `ALPA`, dan `BELUM_ABSEN`.
- **Panel Web Bagian Akademik (`/admin`)**
  Dibangun dengan CodeIgniter Views + proteksi sesi & CSRF (`AdminWebFilter`), mencakup:
  - Dashboard ringkasan statistik & audit log biometrik terbaru.
  - Review pengajuan reset wajah (Setujui / Tolak / Hapus biometrik + `face_audit_logs`).
  - Manajemen pengguna (tambah akun, pencarian berdasarkan NIM/NIDN/nama/email/`device_id`, reset ikatan HP, reset kata sandi).
  - Master data akademik (lokasi geofence, mata kuliah & lokasi default, *enrollment* mahasiswa, tambah/ubah/hapus jadwal kuliah).
- **Rate Limiting (`ThrottleFilter`)**
  Pembatasan laju permintaan berbasis IP untuk endpoint `login` (10 req/menit) dan endpoint sensitif (ganti sandi, *challenge*, presensi, pengajuan surat).

---

## Tech Stack

| Komponen | Teknologi |
| :--- | :--- |
| Bahasa & Runtime | PHP `^8.2` (ekstensi: `intl`, `mysqli`, `pdo_mysql`, `mbstring`, `json`) |
| Framework | CodeIgniter `^4.7` |
| Database | MySQL 8+ / TiDB Cloud Serverless (`utf8mb4`, InnoDB) |
| Autentikasi & Kriptografi | HS256 JWT (`JwtService`), `bcrypt`, CI4 `Encrypter` untuk *embedding* wajah |
| Dokumentasi API | OpenAPI 3.0.3 (`docs/openapi.yaml`), Swagger UI (`/docs`), Postman v2.1 |
| Kontainer & Deploy | Docker multi-stage (`composer:2` + `php:8.3-apache`), Render Blueprint (`render.yaml`) |
| Pengujian | PHPUnit `^10.5.16` |

---

## Struktur Direktori

```text
yuk-hadir-backend/
├── app/
│   ├── Commands/            # CLI Spark: admin:bootstrap, app:prune
│   ├── Config/              # Konfigurasi App, Database (auto-TLS), Routes, Filters, Exceptions, dll.
│   ├── Controllers/
│   │   ├── Admin/           # Web Admin Panel (/admin/*)
│   │   ├── Api/             # Legacy/Extended & Admin REST API (/api/*)
│   │   │   └── V1/          # Kontrak utama Flutter (/api/v1/*)
│   │   └── SwaggerController.php
│   ├── Database/
│   │   ├── Migrations/      # 16 file migrasi skema database
│   │   └── Seeds/           # UlmSeeder (data realistis ULM) & DemoSeeder
│   ├── Filters/             # AuthFilter, AdminWebFilter, RoleFilter, ThrottleFilter
│   ├── Libraries/           # ServerTime, JwtService, GeofenceService, FaceResetService, V1Serializer, dll.
│   ├── Models/              # Model Eloquent/CI4 untuk seluruh tabel
│   └── Views/
│       └── admin/           # Tampilan Panel Web Akademik
├── docker/                  # Konfigurasi Apache, php.ini produksi, entrypoint.sh
├── docs/
│   ├── openapi.yaml         # Spesifikasi OpenAPI 3.0.3 (74 endpoint)
│   └── yuk-hadir.postman_collection.json
├── public/                  # Document root web server (index.php, assets/admin.*)
├── tests/unit/              # Unit test PHPUnit (termasuk OpenApiSyncTest)
├── API_DOCS.md              # Dokumentasi API lengkap berbasis Swagger
├── DEPLOY_RENDER.md         # Panduan deployment Render + Docker + TiDB/Aiven
├── Dockerfile
├── env                      # Template environment variables
└── render.yaml
```

---

## Instalasi & Setup Lokal

### 1. Prasyarat
- PHP `>= 8.2` dengan ekstensi `intl`, `mysqli`, `mbstring`, `json` aktif.
- Composer 2.
- Server MySQL 8+ (atau TiDB Cloud Serverless).

### 2. Instalasi Dependensi & Konfigurasi `.env`
```bash
git clone <url-repo-backend> yuk-hadir-backend
cd yuk-hadir-backend
composer install
cp env .env
```

Generate `encryption.key` dan `jwt.secret` yang kuat (minimal 32 karakter):
```bash
php -r "echo 'hex2bin:' . bin2hex(random_bytes(32)) . PHP_EOL;"
```

Sesuaikan `.env` lokal Anda (minimal `app.baseURL`, `database.default.*`, `encryption.key`, dan `jwt.secret`).

### 3. Migrasi & Seeding Database
```bash
php spark migrate

# Pilih salah satu seeder data uji (UlmSeeder idempoten untuk data realistis ULM):
php spark db:seed UlmSeeder
# atau:
# php spark db:seed DemoSeeder
```

Opsional — membuat akun admin awal dari environment variables:
```bash
BOOTSTRAP_ADMIN_IDENTIFIER=ADMIN01 \
BOOTSTRAP_ADMIN_PASSWORD=PasswordKuat123! \
php spark admin:bootstrap
```

### 4. Jalankan Server Pengembangan
```bash
php spark serve
```

Akses utama:
- Health Check: `http://localhost:8080/api/v1/health`
- Swagger UI: `http://localhost:8080/docs`
- Panel Web Admin: `http://localhost:8080/admin/login`

---

## Konfigurasi Environment Variables

Backend mendukung penamaan `.env` standar CI4 (`database.default.*`, `jwt.secret`, `app.baseURL`) maupun variabel huruf kapital untuk cloud/Docker (seperti Render).

| Variabel Cloud / `.env` | Wajib (Produksi) | Default / Contoh | Keterangan |
| :--- | :---: | :--- | :--- |
| `CI_ENVIRONMENT` | Ya | `production` | Mode runtime (`production` / `development`) |
| `APP_BASE_URL` / `app.baseURL` | Ya | `https://api.domain.ac.id/` | URL publik backend (di Render bisa fallback ke `RENDER_EXTERNAL_URL`) |
| `FORCE_HTTPS` / `app.forceGlobalSecureRequests` | Tidak | `false` di Render | Set `false` bila TLS diakhiri di reverse proxy agar tidak *infinite redirect* |
| `COOKIE_SECURE` | Tidak | `true` di Render | Menandai cookie sesi/CSRF hanya dikirim lewat HTTPS |
| `TRUSTED_PROXIES` | Tidak | otomatis saat `RENDER=true` | Daftar CIDR reverse proxy tepercaya untuk `X-Forwarded-For` |
| `DB_HOST` / `database.default.hostname` | Ya | `localhost` | Host server MySQL / TiDB Cloud |
| `DB_PORT` / `database.default.port` | Tidak | `3306` (`4000` TiDB) | Port database |
| `DB_NAME` / `database.default.database` | Ya | `yuk_hadir` | Nama database (juga menerima `DB_DATABASE`) |
| `DB_USERNAME` / `database.default.username` | Ya | — | Username database (juga menerima `DB_USER`) |
| `DB_PASSWORD` / `database.default.password` | Ya | — | Password database |
| `DB_SSL` | Tidak | `true` di cloud | Mengaktifkan TLS MySQLi (array config). Host `.tidbcloud.com`, `.aivencloud.com`, `.psdb.cloud`, dan `.mysql.database.azure.com` **otomatis mengaktifkan TLS** kecuali `DB_SSL=false` |
| `DB_SSL_CA` / `DB_SSL_CA_PEM` | Tidak | CA bundle sistem | Path file CA atau isi PEM CA (dimaterialisasi oleh `docker/entrypoint.sh` ke `/tmp/mysql-ca.pem`) |
| `DB_SSL_VERIFY` | Tidak | `true` | Verifikasi sertifikat TLS server database |
| `JWT_SECRET` / `jwt.secret` | Ya | min. 32 karakter | Secret HS256; wajib kuat di mode `production` |
| `JWT_TTL` / `jwt.ttl` | Tidak | `86400` | Masa aktif token JWT dalam detik (24 jam) |
| `ENCRYPTION_KEY` / `encryption.key` | Ya | `hex2bin:<64-hex>` | Kunci enkripsi *embedding* wajah di database |
| `CORS_ALLOWED_ORIGINS` / `cors.allowedOrigins` | Tidak | — | Daftar origin CORS yang diizinkan (dipisah koma) |
| `RUN_MIGRATIONS` | Tidak | `false` (`true` di `render.yaml`) | Menjalankan `php spark migrate` saat startup container Docker |
| `RUN_SEEDER` | Tidak | — | Sementara: `UlmSeeder` atau `DemoSeeder` (hapus setelah sukses) |
| `SEED_DEMO_PASSWORD` | Tidak | `password123` | Kata sandi akun uji yang dibuat oleh seeder |
| `BOOTSTRAP_ADMIN_IDENTIFIER` | Tidak | — | ID login admin awal untuk `php spark admin:bootstrap` |
| `BOOTSTRAP_ADMIN_PASSWORD` | Tidak | — | Kata sandi admin awal (min. 8 karakter; hapus setelah login pertama) |
| `BOOTSTRAP_ADMIN_NAME` | Tidak | `Administrator YUKHADIR!` | Nama tampilan admin awal |
| `BOOTSTRAP_ADMIN_EMAIL` | Tidak | — | Email admin awal |

---

## Dokumentasi API & Swagger

Spesifikasi API resmi dikelola di [docs/openapi.yaml](./docs/openapi.yaml) (**OpenAPI 3.0.3**, mencakup **74 endpoint** dalam **14 tag**) dan dirangkum lengkap di [API_DOCS.md](./API_DOCS.md).

- **Swagger UI:** `GET /docs` atau `GET /swagger`
- **Raw OpenAPI YAML:** `GET /docs/openapi.yaml`
- **Postman Collection:** [docs/yuk-hadir.postman_collection.json](./docs/yuk-hadir.postman_collection.json)

Paritas antara `app/Config/Routes.php` dan `docs/openapi.yaml` diverifikasi otomatis oleh `tests/unit/OpenApiSyncTest.php`.

---

## Perintah CLI (`php spark`)

| Perintah | Fungsi |
| :--- | :--- |
| `php spark migrate` | Menjalankan seluruh migrasi database terbaru |
| `php spark db:seed UlmSeeder` | Mengisi dataset realistis Universitas Lambung Mangkurat (idempoten) |
| `php spark db:seed DemoSeeder` | Mengisi dataset demo umum |
| `php spark admin:bootstrap` | Membuat akun admin awal dari `BOOTSTRAP_ADMIN_*` jika belum ada |
| `php spark app:prune` | Membersihkan token kedaluwarsa/dicabut dan *challenge* lama |

Contoh jadwal cron harian untuk pembersihan artefak autentikasi:
```cron
0 2 * * * cd /path/to/yuk-hadir-backend && php spark app:prune >> writable/logs/prune.log 2>&1
```

---

## Deployment (Docker & Render)

Repository ini dilengkapi `Dockerfile` multi-stage (`composer:2` + `php:8.3-apache`), konfigurasi Apache dengan penerusan `Authorization` & `X-Forwarded-Proto`, serta Blueprint `render.yaml`.

Lihat panduan langkah demi langkah di [DEPLOY_RENDER.md](./DEPLOY_RENDER.md).

> **Penting untuk TiDB Cloud Serverless:** Buat seluruh skema tabel menggunakan `php spark migrate` (bukan impor dump `.sql` phpMyAdmin). TiDB tidak mendukung `ALTER TABLE ... MODIFY COLUMN` untuk menambahkan `AUTO_INCREMENT` pada kolom yang sudah ada, sehingga impor dump dapat memicu error `[1364] Field 'id' doesn't have a default value`.

---

## Pengujian

Jalankan seluruh unit test dengan PHPUnit:
```bash
vendor/bin/phpunit --no-coverage tests/unit
```

Cakupan test unit di `tests/unit/`:
- `OpenApiSyncTest` — paritas route API terhadap `docs/openapi.yaml`.
- `V1SerializerTest` — pemetaan model DB ke kontrak JSON Flutter.
- `DatabaseConfigTest` — resolusi TLS/SSL MySQLi otomatis & manual.
- `AuthFilterTest` — klasifikasi status token (`TOKEN_INVALID`, `TOKEN_REVOKED`, `TOKEN_EXPIRED`).
- `JwtServiceTest` — enkripsi, verifikasi, dan kedaluwarsa JWT HS256.
- `GeofenceServiceTest` — kalkulasi jarak Haversine & validasi radius.
- `ThrottleFilterTest` — *rate limiting*.
- `AdminWebFilterTest`, `AttendanceStatusTest`, `ServerTimeTest`, `HealthTest`.

---

## Lisensi

Proyek ini dirilis di bawah lisensi [MIT](./LICENSE).
