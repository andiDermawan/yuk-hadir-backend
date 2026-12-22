# Dokumentasi REST API — YUKHADIR! Backend (Berbasis Swagger / OpenAPI 3.0.3)

Referensi teknis resmi **YUKHADIR! Backend REST API** yang disusun langsung dari spesifikasi Swagger / OpenAPI 3.0.3 di [docs/openapi.yaml](./docs/openapi.yaml) (**74 endpoint** dalam **14 tag**), disinkronkan 100% dengan `app/Config/Routes.php` dan seluruh controller di `app/Controllers/Api/`.

> **Sumber & Akses Dokumentasi:**
> - **Swagger UI Interaktif:** `GET /docs` atau `GET /swagger` (lokal: `http://localhost:8080/docs`)
> - **Spesifikasi OpenAPI 3.0.3 (YAML):** [docs/openapi.yaml](./docs/openapi.yaml) (endpoint: `GET /docs/openapi.yaml`)
> - **Postman Collection v2.1:** [docs/yuk-hadir.postman_collection.json](./docs/yuk-hadir.postman_collection.json)
> - **Kembali ke README Backend:** [README.md](./README.md)

---

## 1. Cara Menggunakan Swagger UI

1. Buka `/docs` di browser (mis. `http://localhost:8080/docs` atau `https://yuk-hadir-backend.onrender.com/docs`).
2. Pastikan dropdown **Servers** memilih `/` (*Current Server*).
3. Panggil `POST /api/v1/auth/login` (atau `POST /api/auth/login` untuk akun `admin`) melalui **Try it out → Execute**, lalu salin nilai `access_token`.
4. Klik tombol **Authorize** di kanan atas → masukkan nilai `access_token` saja (tanpa awalan `Bearer `) pada skema **`BearerAuth`** → klik **Authorize**.
5. Untuk endpoint mahasiswa yang membutuhkan validasi perangkat, isi parameter header opsional **`X-Device-Id`** sesuai `device_id` saat login.

---

## 2. Arsitektur Namespace, Autentikasi & Format Respons

### 2.1 Tiga Namespace API
| Namespace | Prefix | Konsumen Utama | Format Respons |
| :--- | :--- | :--- | :--- |
| **API v1** | `/api/v1/*` | Aplikasi mobile Flutter (`RemoteApiService` & `V1Serializer`) | JSON *flat* + `server_time` (ISO-8601 WITA); error `{ code, message, server_time }` *(kecuali `/health`, `/server-time`, `/leaves/{id}/attachment`, & error filter)* |
| **Admin API** | `/api/admin/*` | Integrasi Bagian Akademik (`role: admin`) | Envelope standar `ApiSuccessEnvelope` / `ApiErrorEnvelope` |
| **Legacy / Extended API** | `/api/*` | Integrasi tambahan & kompatibilitas | Envelope standar `ApiSuccessEnvelope` / `ApiErrorEnvelope` |

### 2.2 Autentikasi & Header
- **`Authorization: Bearer <access_token>`** — wajib untuk seluruh endpoint selain `/health`, `/server-time`, dan `login`.
- **`X-Device-Id: <device_id>`** — opsional di header; untuk role `student`, jika dikirim nilainya harus cocok dengan `device_id` aktif yang terikat pada akun.
- **Timezone Server Wajib:** `Asia/Makassar` (`WITA`, `UTC+08:00`).
- **Format Status:** DB menyimpan 4 status (`hadir`, `izin`, `sakit`, `tanpa_keterangan`); API `/api/v1/*` memetakan menjadi `HADIR`, `TERLAMBAT`, `IZIN`, `SAKIT`, `ALPA`, atau `BELUM_ABSEN`.
- **Skor Kemiripan Wajah:** skala `0.0` – `1.0` (threshold minimum default `0.75`).

### 2.3 Aturan Keamanan Inti
1. **Waktu Server Wajib:** batas terlambat, penutupan sesi, dan *expiry challenge* selalu dihitung dari waktu server.
2. **Device Binding 1:1 Mahasiswa:** mahasiswa wajib mengirim `device_id` saat login (maks. 128 karakter); 1 akun = 1 HP aktif dan 1 HP = 1 mahasiswa.
3. **On-Device Face Recognition + Ephemeral Challenge:** pencocokan TFLite & deteksi *liveness* berjalan di perangkat, divalidasi dengan `challenge_token` sekali pakai (berlaku 60 detik) dan geofence Haversine (akurasi GPS ≤ 50 m).
4. **Rate Limiting:** `login` dibatasi **10 req/menit/IP**; endpoint sensitif (`change-password`, `challenge`, `attend`, `leaves`) dibatasi **20–30 req/menit/IP**.

---

## 3. Format Error

### 3.1 `V1ErrorResponse` (Error dari controller `/api/v1/*`)
```json
{
  "code": "DEVICE_MISMATCH",
  "message": "Akun ini sudah terikat pada perangkat lain. Hubungi admin untuk reset device binding.",
  "server_time": "2026-12-22T08:30:00+08:00"
}
```

### 3.2 `FilterErrorResponse` (Error dari middleware `AuthFilter`, `RoleFilter`, `ThrottleFilter`)
```json
{
  "success": false,
  "code": "TOKEN_INVALID",
  "message": "Sesi login tidak ditemukan di server. Silakan masuk kembali.",
  "server_time": "2026-12-22T08:30:00+08:00",
  "server_time_display": "08.30 WITA"
}
```
*(Untuk `429 RATE_LIMIT_EXCEEDED`, properti `retry_after_seconds` dan header `Retry-After` ikut disertakan.)*

### 3.3 `ApiSuccessEnvelope` & `ApiErrorEnvelope` (`/api/admin/*` dan `/api/*`)
```json
{
  "success": true,
  "message": "OK",
  "server_time": "2026-12-22T08:30:00+08:00",
  "server_time_display": "08.30 WITA",
  "data": {}
}
```

---

## 4. Bagian A — API v1 (`/api/v1/*`, 25 Endpoint)

### 4.1 `v1 · Health & Time` (2 endpoint)

| Method | Path | Auth | Ringkasan |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/health` | Publik | Cek kesehatan server (`ApiSuccessEnvelope` + `HealthData`) |
| `GET` | `/api/v1/server-time` | Publik | Ambil waktu server `Asia/Makassar` (`ApiSuccessEnvelope` + `ServerTimeData`) |

### 4.2 `v1 · Auth & Profile` (5 endpoint)

| Method | Path | Auth / Limit | Ringkasan |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/auth/login` | Publik · 10/mnt | Login `student`/`lecturer`, *device binding* 1:1, & buat JWT (`admin` ditolak `403 ROLE_NOT_SUPPORTED`) |
| `GET` | `/api/v1/me` | Auth | Profil user, `face_embedding` terdekripsi, dan `campus_locations` |
| `PATCH` | `/api/v1/me/settings` | Auth | Perbarui preferensi pengingat kelas (`reminder_enabled`) |
| `POST` | `/api/v1/auth/logout` | Auth | Logout dan cabut token JWT aktif |
| `POST` | `/api/v1/auth/change-password` | Auth · 20/mnt | Ubah kata sandi dan cabut seluruh sesi token lain |

#### Contoh `POST /api/v1/auth/login`
Request:
```json
{
  "identifier": "2310817110001",
  "password": "password123",
  "device_id": "dev_0805bdb9-baaa-4eb5-9b5f-a63bf01e4bcc",
  "device_name": "POCO 2412DPC0AG"
}
```
Response `200 OK`:
```json
{
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
  "user": {
    "id": "6",
    "role": "mahasiswa",
    "identifier": "2310817110001",
    "full_name": "Ahmad Rifqi Maulana",
    "email": "2310817110001@mhs.ulm.ac.id",
    "study_program": "S1 Teknologi Informasi (FT ULM)",
    "active_semester": 5,
    "class_group": "TI-A",
    "bound_device_id": "dev_0805bdb9-baaa-4eb5-9b5f-a63bf01e4bcc",
    "has_face_profile": false,
    "face_is_locked": false,
    "face_status": "unregistered",
    "face_enrolled_at": null
  },
  "face_embedding": null,
  "campus_locations": [
    {
      "id": "1",
      "name": "Gedung Fakultas Teknik ULM (Banjarmasin) · Lab Rekayasa Perangkat Lunak",
      "latitude": -3.289184,
      "longitude": 114.594804,
      "radius_meters": 120.0
    }
  ],
  "server_time": "2026-12-22T08:30:00+08:00"
}
```

### 4.3 `v1 · Face Biometric` (2 endpoint)

| Method | Path | Auth | Ringkasan |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/face/enroll` | `student` | Simpan centroid *embedding* wajah on-device dan kunci profil wajah |
| `POST` | `/api/v1/face/reregister-request` | `student` | Ajukan permintaan daftar ulang wajah ke Bagian Akademik (`reason` min. 5 karakter) |

#### Contoh Request `POST /api/v1/face/enroll`
```json
{
  "model_version": "mobilefacenet_v1",
  "sample_count": 3,
  "embedding": [0.0123, -0.0456, 0.0789]
}
```

### 4.4 `v1 · Student` (4 endpoint)

| Method | Path | Auth | Parameter | Ringkasan |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/notifications` | Auth | — | Daftar 50 notifikasi terbaru pengguna |
| `PATCH` | `/api/v1/notifications/{id}/read` | Auth | `id` (path) | Tandai notifikasi sebagai sudah dibaca |
| `GET` | `/api/v1/classes/today` | `student` | `?day_of_week=1..7` | Daftar kelas mahasiswa hari ini (atau hari tertentu) beserta sesi aktif & status hadir |
| `GET` | `/api/v1/attendance/history` | `student` | — | Ringkasan per mata kuliah (`summaries`) dan riwayat presensi (`records`) |

### 4.5 `v1 · Attendance` (2 endpoint)

| Method | Path | Auth / Limit | Ringkasan |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/sessions/{sessionId}/challenge` | `student` · 30/mnt | Terbitkan `challenge_token` sekali pakai berlaku 60 detik |
| `POST` | `/api/v1/sessions/{sessionId}/attend` | `student` · 30/mnt | Kirim hasil verifikasi wajah TFLite, *liveness*, dan GPS untuk mencatat presensi |

#### Contoh Request `POST /api/v1/sessions/{sessionId}/attend`
```json
{
  "challenge_token": "8e4f9b...",
  "device_id": "dev_0805bdb9-baaa-4eb5-9b5f-a63bf01e4bcc",
  "similarity_score": 0.915,
  "liveness_passed": true,
  "liveness_actions": ["BLINK", "TURN_LEFT"],
  "is_rooted": false,
  "location": {
    "latitude": -3.28919,
    "longitude": 114.59481,
    "accuracy": 12.0,
    "is_mock_location": false
  }
}
```

### 4.6 `v1 · Leaves` (3 endpoint)

| Method | Path | Auth / Limit | Ringkasan |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/leaves/{id}/attachment` | Auth | Unduh lampiran surat izin/sakit (pemilik, dosen pengampu, atau admin) |
| `GET` | `/api/v1/leaves` | `student` | Daftar pengajuan surat izin/sakit mahasiswa |
| `POST` | `/api/v1/leaves` | `student` · 30/mnt | Ajukan surat (`multipart/form-data`: `session_id`, `leave_type`, `reason`, `attachment` PDF/JPG/PNG maks. 5 MB) |

### 4.7 `v1 · Lecturer` (7 endpoint)

| Method | Path | Auth | Parameter / Body Utama | Ringkasan |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/lecturer/classes/today` | `lecturer` | — | Daftar kelas yang diampu dosen |
| `POST` | `/api/v1/lecturer/sessions/open` | `lecturer` | `class_id`, `location_id`, `duration_minutes`, `late_tolerance_minutes` | Buka sesi presensi oleh dosen |
| `POST` | `/api/v1/lecturer/sessions/{sessionId}/close` | `lecturer` | `sessionId` (path) | Tutup sesi presensi & tandai yang belum absen sebagai `ALPA` |
| `GET` | `/api/v1/lecturer/sessions/{sessionId}/records` | `lecturer` | `sessionId` (path) | Daftar hadir mahasiswa (`roster`) pada sesi |
| `POST` | `/api/v1/lecturer/sessions/{sessionId}/manual-attend` | `lecturer` | `student_id`, `status`, `note` (wajib) | Catat/ubah presensi manual mahasiswa + log audit |
| `GET` | `/api/v1/lecturer/leaves` | `lecturer` | `?status=PENDING\|APPROVED\|REJECTED` | Daftar surat izin/sakit pada kelas yang diampu |
| `PATCH` | `/api/v1/lecturer/leaves/{leaveId}/review` | `lecturer` | `decision` (`APPROVED`\|`REJECTED`), `review_note` | Setujui atau tolak surat izin/sakit |

#### Contoh Payload Utama Dosen
`POST /api/v1/lecturer/sessions/open`:
```json
{
  "class_id": "1",
  "location_id": "1",
  "duration_minutes": 45,
  "late_tolerance_minutes": 15
}
```
`POST /api/v1/lecturer/sessions/{sessionId}/manual-attend`:
```json
{
  "student_id": "6",
  "status": "HADIR",
  "note": "Kamera mahasiswa bermasalah, diverifikasi langsung di kelas."
}
```
`PATCH /api/v1/lecturer/leaves/{leaveId}/review`:
```json
{
  "decision": "APPROVED",
  "review_note": "Surat keterangan dokter terverifikasi."
}
```

---

## 5. Bagian B — Admin API (`/api/admin/*`, 15 Endpoint)

Seluruh endpoint ini memerlukan JWT dengan `role: admin` (diperoleh melalui `POST /api/auth/login`). Untuk antarmuka web berbasis sesi, tersedia juga **Panel Web Admin CI4** di `/admin` (`GET /admin`, `/admin/face-requests`, `/admin/users`, `/admin/academics`).

### 5.1 `Admin · Face Reset & Audit` (5 endpoint)

| Method | Path | Ringkasan |
| :--- | :--- | :--- |
| `GET` | `/api/admin/face-requests` | Daftar profil & permintaan daftar ulang wajah (`?status=...&q=...`) |
| `GET` | `/api/admin/face-audit-logs` | Riwayat audit reset & penghapusan biometrik wajah (`?limit=50`) |
| `POST` | `/api/admin/face-requests/{userId}/approve` | Setujui permintaan daftar ulang wajah mahasiswa |
| `POST` | `/api/admin/face-requests/{userId}/reject` | Tolak permintaan daftar ulang wajah (`note` min. 3 karakter) |
| `DELETE` | `/api/admin/users/{userId}/face` | Hapus data biometrik wajah mahasiswa |

### 5.2 `Admin · Users & Master Data` (10 endpoint)

| Method | Path | Ringkasan |
| :--- | :--- | :--- |
| `POST` | `/api/admin/users/{userId}/reset-device` | Reset *device binding* mahasiswa & cabut token aktifnya |
| `POST` | `/api/admin/users/{userId}/reset-password` | Reset kata sandi pengguna & cabut semua token aktifnya |
| `GET` | `/api/admin/users` | Daftar pengguna beserta status device & biometrik wajah |
| `POST` | `/api/admin/users` | Tambah pengguna baru |
| `GET` | `/api/admin/locations` | Daftar seluruh lokasi kampus |
| `POST` | `/api/admin/locations` | Tambah lokasi kampus baru |
| `GET` | `/api/admin/courses` | Daftar mata kuliah |
| `POST` | `/api/admin/courses` | Tambah mata kuliah baru |
| `POST` | `/api/admin/courses/{courseId}/enrollments` | Daftarkan mahasiswa ke mata kuliah |
| `POST` | `/api/admin/courses/{courseId}/schedules` | Tambah jadwal mingguan mata kuliah |

---

## 6. Bagian C — Legacy / Extended API (`/api/*`, 34 Endpoint)

Endpoint extended dengan format envelope `ApiSuccessEnvelope` / `ApiErrorEnvelope`.

### 6.1 `Legacy · Health & Auth` (7 endpoint)

| Method | Path | Ringkasan |
| :--- | :--- | :--- |
| `GET` | `/api/health` | Cek kesehatan server |
| `GET` | `/api/server-time` | Ambil waktu server `Asia/Makassar` |
| `POST` | `/api/auth/login` | Login pengguna (`student`, `lecturer`, `admin`) dan ikat perangkat mahasiswa |
| `POST` | `/api/auth/logout` | Logout dan cabut token aktif |
| `POST` | `/api/auth/change-password` | Ubah kata sandi akun aktif |
| `GET` | `/api/me` | Ambil profil pengguna, device terikat, dan status wajah |
| `PATCH` | `/api/me/settings` | Perbarui preferensi pengingat kelas |

### 6.2 `Legacy · Face` (4 endpoint)

| Method | Path | Ringkasan |
| :--- | :--- | :--- |
| `GET` | `/api/face/status` | Cek status registrasi wajah mahasiswa |
| `POST` | `/api/face/register` | Simpan persetujuan dan metadata/template wajah on-device |
| `GET` | `/api/face/template` | Ambil cadangan vektor *embedding* terdekripsi untuk restore di HP terikat |
| `POST` | `/api/face/reregister-request` | Ajukan daftar ulang wajah ke bagian akademik |

### 6.3 `Legacy · Student & Attendance` (10 endpoint)

| Method | Path | Ringkasan |
| :--- | :--- | :--- |
| `GET` | `/api/notifications` | Daftar 50 notifikasi terbaru pengguna |
| `PATCH` | `/api/notifications/{id}/read` | Tandai notifikasi sebagai sudah dibaca |
| `GET` | `/api/student/dashboard` | Dashboard beranda mahasiswa (sesi aktif, statistik 4 status, jadwal hari ini) |
| `GET` | `/api/student/schedules` | Jadwal kuliah mahasiswa per tanggal atau hari |
| `GET` | `/api/student/courses/{courseId}` | Detail mata kuliah dan progres kehadiran |
| `GET` | `/api/student/attendances` | Riwayat presensi mahasiswa |
| `GET` | `/api/student/attendances/{id}` | Detail satu presensi |
| `POST` | `/api/sessions/{sessionId}/preflight` | Validasi GPS geofence dan keamanan HP, terbitkan challenge liveness 60 detik |
| `POST` | `/api/sessions/{sessionId}/verify-failed` | Catat kegagalan verifikasi wajah di perangkat (maks. 3x) |
| `POST` | `/api/sessions/{sessionId}/submit` | Kirim hasil verifikasi wajah & liveness on-device untuk mencatat hadir |

### 6.4 `Legacy · Leaves` (4 endpoint)

| Method | Path | Ringkasan |
| :--- | :--- | :--- |
| `GET` | `/api/leaves/{id}/attachment` | Unduh lampiran surat (pemilik, dosen pengampu, atau admin) |
| `GET` | `/api/student/leaves` | Daftar pengajuan surat izin/sakit mahasiswa |
| `POST` | `/api/student/leaves` | Ajukan surat izin/sakit dengan lampiran opsional (PDF/JPG/PNG maks. 5 MB) |
| `GET` | `/api/student/leaves/eligible-sessions` | Daftar sesi kuliah yang bisa dipilih saat mengajukan surat |

### 6.5 `Legacy · Lecturer` (9 endpoint)

| Method | Path | Ringkasan |
| :--- | :--- | :--- |
| `GET` | `/api/locations` | Daftar lokasi kampus aktif (akses `lecturer` & `admin`) |
| `GET` | `/api/lecturer/classes/today` | Daftar kelas yang diampu dosen dan jumlah surat menunggu tinjauan |
| `POST` | `/api/lecturer/sessions` | Buka sesi presensi baru |
| `GET` | `/api/lecturer/sessions/{sessionId}/monitor` | Monitor kehadiran mahasiswa pada suatu sesi |
| `POST` | `/api/lecturer/sessions/{sessionId}/manual-attendance` | Catat/ubah presensi mahasiswa secara manual (wajib alasan + log audit) |
| `POST` | `/api/lecturer/sessions/{sessionId}/close` | Tutup sesi presensi dan tandai mahasiswa belum hadir sebagai `tanpa_keterangan` |
| `GET` | `/api/lecturer/leaves` | Daftar surat izin/sakit pada kelas yang diampu dosen |
| `GET` | `/api/lecturer/leaves/{leaveId}` | Detail surat izin/sakit |
| `POST` | `/api/lecturer/leaves/{leaveId}/review` | Setujui atau tolak surat izin/sakit |

---

## 7. Ringkasan Skema Data Utama (`components.schemas`)

| Skema | Field Utama |
| :--- | :--- |
| `V1User` | `id`, `role` (`mahasiswa`/`dosen`/`admin`), `identifier`, `full_name`, `email`, `study_program`, `active_semester`, `class_group`, `bound_device_id`, `has_face_profile`, `face_is_locked`, `face_status`, `face_enrolled_at` |
| `V1Location` | `id`, `name`, `latitude`, `longitude`, `radius_meters` |
| `V1Session` | `id`, `class_id`, `status` (`OPEN`/`CLOSED`), `location` (`V1Location`), `opened_at`, `late_after_at`, `closes_at` |
| `V1TodayClass` | `class_id`, `course_code`, `course_name`, `class_group`, `semester`, `lecturer_name`, `schedule_time_label`, `location`, `enrolled_student_count`, `session` (nullable), `my_attendance_status`, `my_recorded_at` |
| `V1AttendanceRecord` | `id`, `session_id`, `course_code`, `course_name`, `meeting_label`, `location_name`, `status`, `method` (`FACE_BIOMETRIC`/`MANUAL_LECTURER`/`LEAVE_APPROVED`), `recorded_at`, `similarity_score`, `distance_meters`, `note` |
| `V1AttendanceSummary` | `course_code`, `course_name`, `total_meetings`, `hadir_count`, `terlambat_count`, `sakit_count`, `izin_count`, `alpa_count` |
| `V1RosterItem` | `student_id`, `nim`, `full_name`, `class_group`, `status`, `method`, `similarity_score`, `distance_meters`, `note`, `recorded_at` |
| `V1LeaveRequest` | `id`, `session_id`, `course_code`, `course_name`, `student_id`, `student_name`, `student_nim`, `leave_type` (`SAKIT`/`IZIN`), `reason`, `attachment_file_name`, `attachment_mime_type`, `attachment_size_bytes`, `status` (`PENDING`/`APPROVED`/`REJECTED`), `created_at`, `review_note`, `reviewed_by_name`, `reviewed_at`, `attachment_url` |
| `V1Notification` | `id`, `type`, `title`, `body`, `is_read`, `created_at` |
| `AttendanceStatus` | `hadir`, `izin`, `sakit`, `tanpa_keterangan` |
| `V1ErrorResponse` | `code`, `message`, `server_time` |
| `FilterErrorResponse` | `success`, `code`, `message`, `retry_after_seconds` (opsional), `server_time`, `server_time_display` |
| `ApiSuccessEnvelope` / `ApiErrorEnvelope` | `success`, `message`, `server_time`, `server_time_display`, `data` / (`code`, `errors`) |

---

## 8. Referensi Kode Error HTTP

| Code | HTTP | Keterangan |
| :--- | :---: | :--- |
| `INVALID_CREDENTIALS` | 401 | NIM/NIDN atau kata sandi salah |
| `TOKEN_MISSING` | 401 | Header `Authorization: Bearer` tidak ditemukan |
| `TOKEN_INVALID` | 401 | Signature/payload JWT tidak valid **atau** token tidak ditemukan di `personal_access_tokens` (`AuthFilter`) |
| `TOKEN_EXPIRED` | 401 | Masa aktif JWT telah berakhir |
| `TOKEN_REVOKED` | 401 | Token telah dicabut (`revoked_at` terisi karena logout / reset HP / reset sandi) |
| `ACCOUNT_INACTIVE` | 401 / 403 | Akun tidak aktif (`401` di `AuthFilter`, `403` saat login) |
| `ROLE_NOT_SUPPORTED` | 403 | Akun `admin` login ke `/api/v1/auth/login` (khusus aplikasi mobile) |
| `DEVICE_ID_REQUIRED` | 422 | Mahasiswa tidak mengirim `device_id` saat login |
| `DEVICE_MISMATCH` | 403 | HP tidak cocok dengan *device binding* akun atau sudah terikat ke mahasiswa lain |
| `FACE_LOCKED` | 403 | Profil wajah terkunci (butuh reset dari admin) |
| `FACE_NOT_REGISTERED` | 400 / 403 | Profil wajah belum terdaftar |
| `CHALLENGE_EXPIRED` | 403 | `challenge_token` 60 detik kedaluwarsa atau sudah dipakai |
| `FACE_MISMATCH` | 403 | Skor kemiripan wajah di bawah threshold (`0.75`) |
| `MOCK_LOCATION_DETECTED` | 403 | Lokasi palsu (*Fake GPS*) terdeteksi |
| `OUTSIDE_CAMPUS_RADIUS` | 403 | Posisi di luar radius geofence lokasi sesi |
| `DEVICE_SECURITY_VIOLATION` | 403 | Perangkat terdeteksi *root* / *jailbreak* |
| `FORBIDDEN` | 403 | Role atau kepemilikan resource tidak sesuai |
| `VALIDATION_ERROR` | 422 | Field wajib kosong, format salah, atau `device_id` > 128 karakter |
| `INVALID_CURRENT_PASSWORD` | 400 | Kata sandi lama tidak cocok |
| `PASSWORD_CONFIRMATION_MISMATCH` | 422 | Konfirmasi kata sandi baru tidak cocok |
| `INVALID_EMBEDDING` | 400 | Vektor *embedding* kosong atau bukan angka |
| `SESSION_CLOSED` | 400 | Sesi sudah ditutup atau melewati `closes_at` |
| `GPS_REQUIRED` / `POOR_GPS_ACCURACY` | 400 | Koordinat GPS tidak valid atau akurasi > 50 meter |
| `LIVENESS_REQUIRED` | 400 | Deteksi *liveness* tidak terpenuhi (< 2 aksi valid) |
| `INVALID_ATTACHMENT` | 400 | Lampiran wajib PDF/JPG/PNG maksimal 5 MB |
| `NOTE_REQUIRED` | 400 | Catatan/alasan wajib diisi saat presensi manual |
| `NOT_FOUND` / `SESSION_NOT_FOUND` / `ATTACHMENT_NOT_FOUND` / `FILE_MISSING` | 404 | Resource atau file lampiran tidak ditemukan |
| `SESSION_ALREADY_OPEN` / `ALREADY_ATTENDED` / `ALREADY_PENDING` / `DUPLICATE_LEAVE_REQUEST` | 409 | Konflik status atau duplikasi data |
| `RATE_LIMIT_EXCEEDED` | 429 | Melebihi batas permintaan per menit (`Retry-After` disertakan) |
| `SESSION_PERSIST_FAILED` | 500 | Gagal menyimpan *device binding* / token sesi ke database (transaksi di-*rollback*) |
| `DEVICE_RESET_FAILED` | 500 | Gagal mereset *device binding* karena kesalahan database (transaksi di-*rollback*) |
| `ENCRYPTION_ERROR` / `LOCATION_NOT_FOUND` | 500 | Gagal enkripsi *embedding* atau referensi lokasi sesi tidak ditemukan |

---

## 9. Akun Uji Seeder

Password default akun uji adalah `password123` (dapat diganti via `SEED_DEMO_PASSWORD`).

### 9.1 `UlmSeeder` (Dataset Universitas Lambung Mangkurat)
- **Admin:** `ADMIN01` (Bagian Akademik ULM)
- **Dosen (NIP):** `198405122010121001` (TI), `198709212014042002` (TI), `198203152008121003` (Ilkom), `198911042015042001` (Pilkom)
- **Mahasiswa (NIM):** `2310817110001` s.d. `2310817320006` (TI-A; `2310817310003` berstatus `pending_reregistration`), `2311016110001` s.d. `2311016310003` (ILKOM-A), `2310131110001` s.d. `2310131310003` (PILKOM-A)

### 9.2 `DemoSeeder`
- **Admin:** `ADMIN01`
- **Dosen:** `19850101`, `0412088901`
- **Mahasiswa:** `2201001`, `220101001`, `220101002`, `220101003`

---

## 10. Koneksi dari Frontend Flutter

Konfigurasi URL API di Flutter dilakukan melalui `--dart-define=API_BASE_URL=...`:
```bash
# Android Emulator ke backend lokal (default)
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8080/api/v1

# Perangkat fisik via LAN
flutter run --dart-define=API_BASE_URL=http://<IP_LAPTOP>:8080/api/v1

# Build rilis ke backend produksi (Render)
flutter build apk --release --dart-define=API_BASE_URL=https://yuk-hadir-backend.onrender.com/api/v1
```

---

## 11. Verifikasi Sinkronisasi Swagger

Pastikan setiap perubahan route di `app/Config/Routes.php` juga diperbarui di [docs/openapi.yaml](./docs/openapi.yaml), lalu jalankan:
```bash
vendor/bin/phpunit --no-coverage tests/unit
```
Pengujian `tests/unit/OpenApiSyncTest.php` akan memverifikasi bahwa seluruh endpoint API sinkron 100% dengan spesifikasi OpenAPI/Swagger.
