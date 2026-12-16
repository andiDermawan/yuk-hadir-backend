# Dokumentasi REST API — YUKHADIR! / Hadira Backend (CodeIgniter 4 + MySQL)

Dokumentasi teknis resmi backend CodeIgniter 4.7 yang **telah disinkronkan penuh** dengan klien Flutter (`RemoteApiService` & `ApiJsonMapper` di `yuk-hadir-frontend`).

> File & endpoint dokumentasi di repositori:
> - **Swagger UI Interaktif**: `GET /docs` atau `GET /swagger` (misal `http://localhost:8080/docs`)
> - **Spesifikasi OpenAPI 3.0.3**: `docs/openapi.yaml` (tersedia langsung di `GET /docs/openapi.yaml`)
> - **Postman Collection v2.1**: `docs/yuk-hadir.postman_collection.json`

---

## 1. Cara Menjalankan Frontend Flutter ke Backend Lokal

Di `yuk-hadir-frontend/lib/app/app_config.dart`, Flutter memakai `USE_MOCK_API` dan `API_BASE_URL`:
```bash
# Emulator Android -> 10.0.2.2 mengarah ke localhost host machine
flutter run --dart-define=USE_MOCK_API=false --dart-define=API_BASE_URL=http://10.0.2.2:8080/api/v1

# Perangkat fisik via USB / WiFi (ganti IP sesuai IP laptop)
flutter run --dart-define=USE_MOCK_API=false --dart-define=API_BASE_URL=http://192.168.1.10:8080/api/v1
```

---

## 2. Konvensi Utama

| Item | Nilai |
| :--- | :--- |
| **Base URL `/api/v1` (Flutter)** | `http://localhost:8080/api/v1` |
| **Base URL Extended/Admin** | `http://localhost:8080/api` |
| **Timezone Server** | `Asia/Makassar` (`WITA`, `UTC+08:00`) — wajib waktu server |
| **Format Timestamp `/api/v1`** | ISO-8601 (`2026-12-15T17:30:00+08:00`), field `server_time` di root JSON |
| **Autentikasi** | `Authorization: Bearer <access_token>` + `X-Device-Id: <device_id>` |
| **Status DB (4 status)** | `hadir`, `izin`, `sakit`, `tanpa_keterangan` (`ALPA` di `/api/v1` untuk kompatibilitas Flutter) |
| **Skor Kemiripan Wajah** | Skala `0.0` – `1.0` (threshold minimum default `0.75` sesuai `AppConfig.faceSimilarityThreshold`) |

### Format Error `/api/v1` (dibaca oleh `RemoteApiService._mapDioError`)
```json
{
  "code": "DEVICE_MISMATCH",
  "message": "Akun ini sudah terikat pada perangkat lain.",
  "server_time": "2026-12-15T17:30:00+08:00"
}
```

---

## 3. Akun Demo (`DemoSeeder`)

Password untuk semua akun demo: `password123`

| Role | `identifier` (NIM/NIDN) | Nama |
| :--- | :--- | :--- |
| `admin` | `ADMIN01` | Bagian Akademik |
| `dosen` | `19850101` | Dr. Ahmad Fauzi, M.Kom. |
| `dosen` | `0412088901` | Dr. Hendra Wijaya, M.Kom. |
| `mahasiswa` | `2201001` | Mahasiswa Contoh |
| `mahasiswa` | `220101001`, `220101002`, `220101003` | Budi, Siti, Dimas (sesuai demo Flutter) |

---

## 4. Kontrak API Utama `/api/v1` (Sinkron 100% dengan `RemoteApiService`)

### 4.1 Autentikasi, Profil & Pendaftaran Wajah

| Method | Endpoint | Auth | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/health` | Publik | Cek status layanan & `server_time` |
| `GET` | `/api/v1/server-time` | Publik | Ambil `server_time` |
| `POST` | `/api/v1/auth/login` | Publik | Login (`identifier`, `password`, `device_id` wajib untuk mahasiswa, `device_name`; akun `admin` ditolak `403 ROLE_NOT_SUPPORTED`) — *rate limit 10/menit* |
| `GET` | `/api/v1/me` | Auth | Profil user, `face_embedding`, `campus_locations` |
| `PATCH` | `/api/v1/me/settings` | Auth | Update preferensi pengingat kelas (`reminder_enabled`) |
| `POST` | `/api/v1/auth/change-password` | Auth | Ubah kata sandi & cabut sesi lain — *rate limit 20/menit* |
| `POST` | `/api/v1/auth/logout` | Auth | Cabut token aktif |
| `GET` | `/api/v1/notifications` | Auth | Daftar 50 notifikasi terbaru pengguna |
| `PATCH` | `/api/v1/notifications/{id}/read` | Auth | Tandai notifikasi sebagai sudah dibaca |
| `POST` | `/api/v1/face/enroll` | Student | Simpan centroid embedding (`model_version`, `sample_count`, `embedding`) & kunci wajah |
| `POST` | `/api/v1/face/reregister-request` | Student | Ajukan daftar ulang wajah (`reason` min 5 karakter) ke akademik |

#### Contoh Response `POST /api/v1/auth/login` (`200 OK`)
```json
{
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
  "user": {
    "id": "6",
    "role": "mahasiswa",
    "identifier": "220101001",
    "full_name": "Budi Santoso (Demo)",
    "email": "budi.demo@hadira.ac.id",
    "study_program": "Teknik Informatika",
    "active_semester": 4,
    "class_group": "TI-4A",
    "bound_device_id": "A1B2-C3D4",
    "has_face_profile": false,
    "face_is_locked": false,
    "face_status": "unregistered",
    "face_enrolled_at": null
  },
  "face_embedding": null,
  "campus_locations": [
    {
      "id": "1",
      "name": "Gedung Teknik · Lab 1",
      "latitude": -3.29861,
      "longitude": 114.58911,
      "radius_meters": 100.0
    }
  ],
  "server_time": "2026-12-15T17:30:00+08:00"
}
```

---

### 4.2 Mahasiswa — Jadwal, Presensi On-Device, Riwayat & Surat Izin

| Method | Endpoint | Auth | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/classes/today` | Student | Daftar kelas hari ini (`classes`) beserta `session` aktif & status hadir |
| `POST` | `/api/v1/sessions/{sessionId}/challenge` | Student | Terbitkan `challenge_token` sekali pakai (berlaku 60 detik) |
| `POST` | `/api/v1/sessions/{sessionId}/attend` | Student | Kirim hasil matching TFLite + liveness + GPS untuk mencatat `HADIR` |
| `GET` | `/api/v1/attendance/history` | Student | Ringkasan per matkul (`summaries`) dan riwayat presensi (`records`) |
| `GET` | `/api/v1/leaves` | Student | Daftar pengajuan surat mahasiswa (`leaves`) |
| `POST` | `/api/v1/leaves` | Student | Ajukan surat (`multipart/form-data`: `session_id`, `leave_type`, `reason`, `attachment`) |
| `GET` | `/api/v1/leaves/{id}/attachment` | Auth | Unduh lampiran surat (pemilik, dosen pengampu, atau admin) |

#### Contoh Payload `POST /api/v1/sessions/{sessionId}/attend`
```json
{
  "challenge_token": "8e4f9b...",
  "device_id": "A1B2-C3D4",
  "similarity_score": 0.915,
  "liveness_passed": true,
  "liveness_actions": ["BLINK", "TURN_LEFT"],
  "is_rooted": false,
  "location": {
    "latitude": -3.29862,
    "longitude": 114.58912,
    "accuracy": 12.0,
    "is_mock_location": false
  }
}
```

---

### 4.3 Dosen — Kelas, Sesi Presensi, Roster, Manual & Review Surat

| Method | Endpoint | Auth | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/lecturer/classes/today` | Lecturer | Daftar kelas yang diampu dosen (`classes`) |
| `POST` | `/api/v1/lecturer/sessions/open` | Lecturer | Buka sesi (`class_id`, `location_id`, `duration_minutes`, `late_tolerance_minutes`) |
| `POST` | `/api/v1/lecturer/sessions/{sessionId}/close` | Lecturer | Tutup sesi & tandai yang belum presensi sebagai `tanpa_keterangan` (`ALPA`) |
| `GET` | `/api/v1/lecturer/sessions/{sessionId}/records` | Lecturer | Daftar hadir mahasiswa (`roster`) pada sesi tersebut |
| `POST` | `/api/v1/lecturer/sessions/{sessionId}/manual-attend` | Lecturer | Catat presensi manual (`student_id`, `status`: `HADIR`\|`TERLAMBAT`\|`IZIN`\|`SAKIT`\|`ALPA`, `note` wajib -> log audit) |
| `GET` | `/api/v1/lecturer/leaves` | Lecturer | Daftar surat izin/sakit (`?status=PENDING\|APPROVED\|REJECTED`) |
| `PATCH` | `/api/v1/lecturer/leaves/{leaveId}/review` | Lecturer | Review surat (`decision`: `APPROVED`\|`REJECTED`, `review_note`) |

---

## 5. Endpoint Tambahan / Admin (`/api/...`)

Selain `/api/v1/...`, endpoint berikut tetap tersedia di prefix `/api`:
- **Admin / Bagian Akademik (`role: admin`)**:
  - `GET /api/admin/face-requests?status=pending_reregistration&q=...` — Daftar pengajuan daftar ulang / profil wajah
  - `GET /api/admin/face-audit-logs?limit=50` — Riwayat audit reset wajah
  - `POST /api/admin/face-requests/{userId}/approve` — Setujui daftar ulang wajah (hapus embedding lama, kirim notifikasi, catat audit log)
  - `POST /api/admin/face-requests/{userId}/reject` — Tolak daftar ulang wajah (`note` min 3 karakter, kembalikan status `registered`, kirim notifikasi, catat audit log)
  - `DELETE /api/admin/users/{userId}/face` — Hapus data biometrik wajah & catat audit log
  - `POST /api/admin/users/{userId}/reset-device` — Reset device binding mahasiswa
  - `POST /api/admin/users/{userId}/reset-password` — Reset kata sandi
  - `GET/POST /api/admin/users`, `GET/POST /api/admin/locations`, `GET/POST /api/admin/courses`, `POST /api/admin/courses/{courseId}/enrollments`, `POST /api/admin/courses/{courseId}/schedules`
- **Panel Web Admin CI4 (`/admin`)**:
  - `GET/POST /admin/login` — Login sesi web admin (`ADMIN01` / `password123`)
  - `GET /admin` — Dashboard ringkasan & log audit biometrik terbaru
  - `GET /admin/face-requests` — Review pengajuan reset wajah (Setujui / Tolak / Hapus + Log Audit)
  - `GET /admin/users` — Manajemen pengguna, tambah akun, reset perangkat HP (`DEVICE_MISMATCH`), & reset sandi
  - `GET /admin/academics` — Kelola lokasi geofence, mata kuliah, pendaftaran mahasiswa, & jadwal kuliah
- **Akun & Notifikasi (`/api/...`)**:
  - `POST /api/auth/change-password`, `PATCH /api/me/settings`, `GET /api/notifications`, `PATCH /api/notifications/{id}/read`, `GET /api/locations`

---

## 6. Referensi Kode Error (`/api/v1`)

| Code | HTTP | Penyebab |
| :--- | :--- | :--- |
| `INVALID_CREDENTIALS` | 401 | NIM/NIDN atau kata sandi salah |
| `TOKEN_MISSING` / `TOKEN_INVALID` / `TOKEN_EXPIRED` / `TOKEN_REVOKED` | 401 | Token tidak ada / tidak valid / habis masa berlaku / sudah dicabut (`AuthFilter`) |
| `ACCOUNT_INACTIVE` | 401 / 403 | Akun tidak aktif (`401` di `AuthFilter`, `403` saat login) |
| `ROLE_NOT_SUPPORTED` | 403 | Akun `admin` login melalui `/api/v1/auth/login` (khusus aplikasi mobile) |
| `DEVICE_ID_REQUIRED` | 422 | Mahasiswa tidak mengirim `device_id` saat login |
| `DEVICE_MISMATCH` | 403 | HP tidak sesuai device binding akun mahasiswa (aturan 1:1) |
| `FACE_LOCKED` | 403 | Profil wajah sudah terkunci (tidak bisa daftar ulang tanpa reset admin) |
| `FACE_NOT_REGISTERED` | 400 / 403 | Profil wajah belum terdaftar (`400` saat ajukan daftar ulang, `403` saat minta challenge) |
| `CHALLENGE_EXPIRED` | 403 | Token challenge 60 detik sudah habis atau sudah dipakai |
| `FACE_MISMATCH` | 403 | Skor kemiripan wajah di bawah threshold (`0.75`) |
| `MOCK_LOCATION_DETECTED` | 403 | Fake GPS terdeteksi |
| `OUTSIDE_CAMPUS_RADIUS` | 403 | Posisi di luar radius geofence kampus |
| `DEVICE_SECURITY_VIOLATION` | 403 | Perangkat terdeteksi root/jailbreak |
| `FORBIDDEN` | 403 | Role atau kepemilikan resource tidak sesuai |
| `VALIDATION_ERROR` | 422 | Parameter atau field wajib tidak valid / kosong |
| `INVALID_CURRENT_PASSWORD` | 400 | Kata sandi saat ini tidak cocok saat ganti password |
| `PASSWORD_CONFIRMATION_MISMATCH` | 422 | Konfirmasi kata sandi baru tidak cocok |
| `INVALID_EMBEDDING` | 400 | Vektor embedding wajah kosong / tidak valid |
| `SESSION_CLOSED` | 400 | Sesi sudah ditutup atau melewati `closes_at` |
| `GPS_REQUIRED` | 400 | Koordinat GPS (`latitude`/`longitude`) tidak dikirim atau tidak numerik |
| `LIVENESS_REQUIRED` | 400 | Aksi liveness (< 2 aksi valid atau `liveness_passed = false`) |
| `POOR_GPS_ACCURACY` | 400 | Akurasi GPS > 50 meter |
| `INVALID_ATTACHMENT` | 400 | Lampiran surat wajib PDF/JPG/PNG maksimal 5 MB |
| `NOTE_REQUIRED` | 400 | Catatan/alasan wajib diisi saat presensi manual |
| `SESSION_ALREADY_OPEN` | 409 | Sesi presensi untuk kelas tersebut masih aktif/terbuka |
| `ALREADY_ATTENDED` | 409 | Mahasiswa sudah tercatat di sesi tersebut |
| `ALREADY_PENDING` | 409 | Pengajuan daftar ulang wajah masih berstatus `pending_reregistration` |
| `DUPLICATE_LEAVE_REQUEST` | 409 | Pengajuan surat izin/sakit untuk sesi ini sudah ada |
| `RATE_LIMIT_EXCEEDED` | 429 | Terlalu banyak permintaan dalam 1 menit (`Retry-After` header disertakan) |
| `NOT_FOUND` / `SESSION_NOT_FOUND` / `ATTACHMENT_NOT_FOUND` / `FILE_MISSING` | 404 | Data, sesi, atau file lampiran tidak ditemukan |
| `ENCRYPTION_ERROR` / `LOCATION_NOT_FOUND` | 500 | Konfigurasi enkripsi server gagal atau referensi lokasi sesi hilang |

---

## 6A. Checklist Deployment Produksi

1. Set di `.env` server:
   - `CI_ENVIRONMENT = production`
   - `app.baseURL = 'https://api.domain-anda.ac.id/'`
   - `app.forceGlobalSecureRequests = true` *(set `false` / `FORCE_HTTPS=false` apabila TLS/HTTPS diakhiri di reverse proxy seperti Render agar tidak terjadi infinite redirect)*
   - `jwt.secret = '<minimal-32-karakter-acak>'` (wajib; `JwtService` menolak start tanpa secret kuat di production)
   - `encryption.key = 'hex2bin:<64-hex-chars>'`
   - `cors.allowedOrigins = 'https://admin.domain-anda.ac.id'` (opsional bila ada web admin)
2. Arahkan document root Nginx/Apache ke folder `public/`, pastikan `writable/` memiliki izin tulis, dan jadwalkan cron harian:
   ```bash
   0 2 * * * cd /path/to/yuk-hadir-backend && php spark app:prune >> writable/logs/prune.log 2>&1
   ```
3. Build Flutter dengan URL produksi:
   ```bash
   flutter build apk --release --dart-define=API_BASE_URL=https://api.domain-anda.ac.id/api/v1
   ```

---

## 7. Daftar Endpoint Legacy / Extended (`/api/...`)

Untuk kompatibilitas atau integrasi panel web/admin tambahan, rute berikut juga tersedia di prefix `/api`:

- **Publik & Profil**: `GET /api/health`, `GET /api/server-time`, `POST /api/auth/login`, `POST /api/auth/logout`, `GET /api/me`, `GET /api/leaves/{id}/attachment`
- **Mahasiswa**: `GET /api/face/status`, `POST /api/face/register`, `GET /api/face/template`, `POST /api/face/reregister-request`, `GET /api/student/dashboard`, `GET /api/student/schedules`, `GET /api/student/courses/{courseId}`, `GET /api/student/attendances`, `GET /api/student/attendances/{id}`, `POST /api/sessions/{sessionId}/preflight`, `POST /api/sessions/{sessionId}/verify-failed`, `POST /api/sessions/{sessionId}/submit`, `GET /api/student/leaves`, `GET /api/student/leaves/eligible-sessions`, `POST /api/student/leaves`
- **Dosen**: `GET /api/lecturer/classes/today`, `POST /api/lecturer/sessions`, `GET /api/lecturer/sessions/{sessionId}/monitor`, `POST /api/lecturer/sessions/{sessionId}/manual-attendance`, `POST /api/lecturer/sessions/{sessionId}/close`, `GET /api/lecturer/leaves`, `GET /api/lecturer/leaves/{leaveId}`, `POST /api/lecturer/leaves/{leaveId}/review`
