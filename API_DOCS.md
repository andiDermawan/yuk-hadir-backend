# Dokumentasi REST API — YUKHADIR! Backend (CodeIgniter 4 + MySQL)

Dokumentasi teknis resmi untuk integrasi **Frontend Flutter Android (Google ML Kit + TensorFlow Lite)** dengan **Backend API CodeIgniter 4.7**.

> File pendukung di repositori:
> - Spesifikasi OpenAPI 3.0.3: `docs/openapi.yaml`
> - Postman Collection v2.1: `docs/yuk-hadir.postman_collection.json`

---

## 1. Informasi Umum & Konvensi

| Item | Nilai |
| :--- | :--- |
| **Base URL (Lokal)** | `http://localhost:8080` |
| **Prefix API** | `/api` |
| **Format Data** | `application/json` (kecuali upload lampiran surat: `multipart/form-data`) |
| **Timezone Server** | `Asia/Makassar` (`WITA`, `UTC+08:00`) |
| **Autentikasi** | Bearer Token JWT (`HS256`) + validasi revokasi di database |
| **Status Presensi Resmi** | Hanya 4 nilai kanonik: `hadir`, `izin`, `sakit`, `tanpa_keterangan` |

### Header Permintaan
```http
Accept: application/json
Content-Type: application/json
Authorization: Bearer <access_token>
X-Device-Id: <device_id>   # Opsional di header (divalidasi jika dikirim; wajib di body login mahasiswa)
```

### Format Envelope Respons Standar
Semua endpoint JSON mengembalikan `server_time` dan `server_time_display` berbasis waktu server (`Asia/Makassar`).

**Sukses (`200 OK` / `201 Created`)**
```json
{
  "success": true,
  "message": "OK",
  "server_time": "2026-12-15T15:55:00+08:00",
  "server_time_display": "15.55 WITA",
  "data": {}
}
```

**Gagal (`4xx` / `5xx`)**
```json
{
  "success": false,
  "code": "DEVICE_MISMATCH",
  "message": "Akun mahasiswa hanya bisa dipakai di 1 HP aktif.",
  "server_time": "2026-12-15T15:55:00+08:00",
  "server_time_display": "15.55 WITA",
  "errors": null
}
```
*(Key `errors` hanya disertakan bila ada detail tambahan, misalnya data jarak `geofence` pada `OUTSIDE_RADIUS` atau sisa percobaan pada `FACE_VERIFICATION_FAILED`.)*

---

## 2. Akun Demo (`DemoSeeder`)

Password untuk seluruh akun demo: `password123`

| Role | `identity_number` | Nama | Keterangan |
| :--- | :--- | :--- | :--- |
| `admin` | `ADMIN01` | Bagian Akademik | Reset device, reset password, master data |
| `lecturer` | `19850101` | Dr. Ahmad Fauzi, M.Kom. | Mengampu TI-501, TI-502, TI-503, TI-504 |
| `student` | `2201001` | Mahasiswa Contoh | Prodi TI, Semester 5, Kelas A |
| `student` | `2201002` – `2201005` | Siti, Budi, Dewi, Rizky | Prodi TI, Semester 5, Kelas A |

---

## 3. Alur Integrasi Flutter (ML Kit + TFLite)

1. **Login & Device Binding (`POST /api/auth/login`)**:
   - Mahasiswa mengirim `identity_number`, `password`, `device_id` unik perangkat Android, dan `device_name`.
   - Login pertama otomatis mengikat 1 akun <-> 1 HP. Jika mismatch, tampilkan layar **Perangkat tidak cocok** (`code: DEVICE_MISMATCH`).
2. **Registrasi Wajah On-Device (`POST /api/face/register`)**:
   - Aplikasi memandu 3 pose (depan, kiri, kanan) memakai **Google ML Kit Face Detection** (`headEulerAngleY`) dan mengekstrak embedding lewat **TensorFlow Lite** secara lokal.
   - Kirim `consent_agreed: true`, `model_version`, `face_template_hash`, dan (opsional) `embedding_vector` sebagai cadangan terenkripsi di server. Tidak perlu upload foto mentah.
   - Jika mahasiswa ganti HP dan login ulang setelah di-reset akademik, aplikasi memanggil `GET /api/face/template` untuk memulihkan vektor embedding ke penyimpanan lokal HP baru.
3. **Presensi (Geofence + Liveness 60 Detik + Matching Lokal)**:
   - **Langkah A (`POST /api/sessions/{sessionId}/preflight`)**: Kirim koordinat GPS & status keamanan (`is_mock_location`, `is_rooted`). Jika lolos, server mengembalikan `challenge_token` (berlaku 60 detik), `liveness_actions` (2 aksi acak dari `blink`, `turn_left`, `turn_right`, `nod`), `max_attempts: 3`, dan `min_face_similarity: 75`.
   - **Langkah B (On-Device)**: Jalankan tantangan liveness via ML Kit dan bandingkan wajah kamera dengan embedding lokal via TFLite.
   - **Langkah C1 (Jika gagal di HP)**: Panggil `POST /api/sessions/{sessionId}/verify-failed` agar sisa percobaan (`remaining_attempts`) sinkron dengan server.
   - **Langkah C2 (Jika cocok di HP)**: Panggil `POST /api/sessions/{sessionId}/submit` dengan JSON ringan (`face_verified: true`, `face_similarity_score`, `liveness_passed: true`, `completed_actions`). Server mencatat status `hadir`, `is_late` (berdasarkan jam server), dan kode bukti `YH-YYYYMMDD-HHMM-XXXX`.

---

## 4. Daftar Lengkap Endpoint API (40 Endpoint)

### Modul 1 — Health & Waktu Server

#### `GET /api/health`
Cek kesehatan server dan waktu server saat ini.
- **Auth**: Publik
- **Response `200 OK`**:
```json
{
  "success": true,
  "message": "Service is running",
  "server_time": "2026-12-15T15:55:00+08:00",
  "server_time_display": "15.55 WITA",
  "data": {
    "status": "healthy",
    "app": "YUKHADIR! Backend API",
    "timezone": "Asia/Makassar",
    "unix_timestamp": 1797321300,
    "today_date": "2026-12-15",
    "day_of_week": 2,
    "day_name": "Selasa"
  }
}
```

#### `GET /api/server-time`
Mengambil waktu server resmi (`Asia/Makassar`).
- **Auth**: Publik
- **Response `200 OK`**:
```json
{
  "success": true,
  "message": "Server time retrieved",
  "server_time": "2026-12-15T15:55:00+08:00",
  "server_time_display": "15.55 WITA",
  "data": {
    "timezone": "Asia/Makassar",
    "unix_timestamp": 1797321300,
    "date": "2026-12-15",
    "time": "15:55:00",
    "day_of_week": 2,
    "day_name": "Selasa"
  }
}
```

---

### Modul 2 — Autentikasi & Profil

#### `POST /api/auth/login`
Login untuk Mahasiswa, Dosen, atau Admin. Mahasiswa wajib mengirim `device_id`.
- **Auth**: Publik
- **Request Body**:
```json
{
  "identity_number": "2201001",
  "password": "password123",
  "device_id": "A1B2-C3D4",
  "device_name": "Pixel 7 Android 14"
}
```
*(Alias `nim` diterima menggantikan `identity_number`.)*
- **Response `200 OK`**:
```json
{
  "success": true,
  "message": "Login berhasil",
  "server_time": "2026-12-15T15:55:00+08:00",
  "server_time_display": "15.55 WITA",
  "data": {
    "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
    "token_type": "Bearer",
    "expires_in": 86400,
    "expires_at": "2026-12-16 15:55:00",
    "user": {
      "id": 3,
      "identity_number": "2201001",
      "role": "student",
      "full_name": "Mahasiswa Contoh",
      "prodi": "Teknologi Informasi",
      "semester_active": "5 (Ganjil 2026/2027)",
      "class_name": "A",
      "academic_advisor_name": "Dr. Ahmad Fauzi, M.Kom.",
      "reminder_enabled": true
    },
    "device": {
      "device_id": "A1B2-C3D4",
      "device_name": "Pixel 7 Android 14",
      "is_bound": true,
      "bound_at": "2026-12-15 15:55:00"
    },
    "face_registered": false,
    "face_status": "unregistered"
  }
}
```
- **Error**: `401 INVALID_CREDENTIALS`, `403 ACCOUNT_INACTIVE`, `403 DEVICE_MISMATCH`, `422 VALIDATION_ERROR`, `422 DEVICE_ID_REQUIRED`.

#### `POST /api/auth/logout`
Mencabut JWT token aktif di database.
- **Auth**: Bearer Token (Semua role)
- **Response `200 OK`**: `data: null`, `message: "Berhasil keluar"`.

#### `POST /api/auth/change-password`
Mengubah kata sandi akun yang sedang login.
- **Auth**: Bearer Token (Semua role)
- **Request Body**:
```json
{
  "current_password": "password123",
  "new_password": "passwordbaru123",
  "new_password_confirmation": "passwordbaru123"
}
```
- **Error**: `400 INVALID_CURRENT_PASSWORD`, `422 VALIDATION_ERROR`, `422 PASSWORD_CONFIRMATION_MISMATCH`.

#### `GET /api/me`
Mengambil profil pengguna, info perangkat terikat, dan status biometrik wajah (untuk layar **Profil**).
- **Auth**: Bearer Token (Semua role)
- **Response `200 OK`**:
```json
{
  "success": true,
  "message": "Profil berhasil diambil",
  "server_time": "2026-12-15T15:55:00+08:00",
  "server_time_display": "15.55 WITA",
  "data": {
    "user": {
      "id": 3,
      "identity_number": "2201001",
      "role": "student",
      "full_name": "Mahasiswa Contoh",
      "prodi": "Teknologi Informasi",
      "semester_active": "5 (Ganjil 2026/2027)",
      "class_name": "A",
      "academic_advisor_name": "Dr. Ahmad Fauzi, M.Kom.",
      "reminder_enabled": true
    },
    "device": {
      "device_id": "A1B2-C3D4",
      "device_name": "Pixel 7 Android 14",
      "is_bound": true,
      "bound_at": "2026-12-15 15:55:00"
    },
    "face": {
      "status": "registered",
      "is_locked": true,
      "model_version": "mobilefacenet-v1",
      "consent_agreed_at": "2026-12-15 15:56:00"
    }
  }
}
```

#### `PATCH /api/me/settings`
Mengubah preferensi pengingat kelas (15 menit sebelum mulai).
- **Auth**: Bearer Token (Semua role)
- **Request Body**:
```json
{
  "reminder_enabled": true
}
```
- **Response `200 OK`**: `data: { "reminder_enabled": true }`.

---

### Modul 3 — Pendaftaran Wajah On-Device (`role: student`)

#### `GET /api/face/status`
Cek status pendaftaran wajah mahasiswa.
- **Auth**: Student
- **Response `200 OK`**:
```json
{
  "success": true,
  "message": "Status data wajah",
  "server_time": "2026-12-15T15:55:00+08:00",
  "server_time_display": "15.55 WITA",
  "data": {
    "status": "registered",
    "is_registered": true,
    "is_locked": true,
    "model_version": "mobilefacenet-v1",
    "has_encrypted_backup": true,
    "consent_agreed_at": "2026-12-15 15:56:00",
    "reregister_requested_at": null
  }
}
```

#### `POST /api/face/register`
Menyimpan persetujuan dan metadata/template wajah ringan setelah pemindaian 3 pose selesai di perangkat.
- **Auth**: Student
- **Request Body**:
```json
{
  "consent_agreed": true,
  "model_version": "mobilefacenet-v1",
  "face_template_hash": "sha256-optional",
  "embedding_vector": [0.0124, -0.0451, 0.0892]
}
```
*(Field `face_template_hash` dan `embedding_vector` bersifat opsional; bila `embedding_vector` dikirim, server mengenkripsinya sebelum disimpan.)*
- **Response `200 OK`**:
```json
{
  "success": true,
  "message": "Wajah berhasil didaftarkan",
  "server_time": "2026-12-15T15:56:00+08:00",
  "server_time_display": "15.56 WITA",
  "data": {
    "status": "registered",
    "is_locked": true,
    "model_version": "mobilefacenet-v1",
    "has_encrypted_backup": true,
    "consent_agreed_at": "2026-12-15 15:56:00"
  }
}
```
- **Error**: `422 CONSENT_REQUIRED`, `422 VALIDATION_ERROR`, `409 FACE_ALREADY_LOCKED`.

#### `GET /api/face/template`
Mengambil cadangan vektor embedding terdekripsi milik mahasiswa pada HP terikat (misalnya setelah install ulang aplikasi).
- **Auth**: Student
- **Response `200 OK`**:
```json
{
  "success": true,
  "message": "Template wajah berhasil diambil",
  "server_time": "2026-12-15T15:57:00+08:00",
  "server_time_display": "15.57 WITA",
  "data": {
    "model_version": "mobilefacenet-v1",
    "face_template_hash": "c3f1...",
    "embedding_vector": [0.0124, -0.0451, 0.0892]
  }
}
```
- **Error**: `404 FACE_NOT_REGISTERED`.

#### `POST /api/face/reregister-request`
Mengajukan permintaan daftar ulang wajah ke bagian akademik.
- **Auth**: Student
- **Request Body**:
```json
{
  "reason": "Ganti kacamata baru / pencahayaan registrasi lama kurang baik"
}
```
- **Response `200 OK`**: `status: "pending_reregistration"`.
- **Error**: `400 FACE_NOT_REGISTERED`.

---

### Modul 4 — Dashboard, Jadwal, Mata Kuliah, Riwayat & Notifikasi (`role: student`)

#### `GET /api/student/dashboard`
Mengambil ringkasan beranda mahasiswa: sesi aktif yang sedang dibuka dosen, statistik 4 status presensi, jadwal hari ini, status wajah, dan jumlah notifikasi belum dibaca.
- **Auth**: Student
- **Response `200 OK`**:
```json
{
  "success": true,
  "message": "Dashboard mahasiswa berhasil diambil",
  "server_time": "2026-12-15T15:55:00+08:00",
  "server_time_display": "15.55 WITA",
  "data": {
    "student": {
      "id": 3,
      "identity_number": "2201001",
      "full_name": "Mahasiswa Contoh",
      "prodi": "Teknologi Informasi",
      "semester_active": "5 (Ganjil 2026/2027)",
      "class_name": "A"
    },
    "face_status": {
      "status": "registered",
      "is_registered": true,
      "is_locked": true
    },
    "stats": {
      "hadir": 1,
      "izin": 1,
      "sakit": 1,
      "tanpa_keterangan": 1
    },
    "active_sessions": [
      {
        "session_id": 5,
        "course_id": 1,
        "course_code": "TI-501",
        "course_name": "Pemrograman Mobile",
        "class_name": "A",
        "meeting_number": 13,
        "opened_at": "2026-12-15 15:50:00",
        "expires_at": "2026-12-15 16:35:00",
        "remaining_minutes": 40,
        "already_attended": false,
        "attendance_status": null,
        "location": {
          "id": 1,
          "code": "LAB-1",
          "building_name": "Gedung Teknik",
          "room_name": "Lab 1",
          "latitude": -3.29861,
          "longitude": 114.58911,
          "radius_meters": 100
        }
      }
    ],
    "today_schedules": [],
    "today_date": "2026-12-15",
    "day_name": "Selasa",
    "unread_notifications_count": 2
  }
}
```

#### `GET /api/student/schedules`
Daftar jadwal kuliah mahasiswa per tanggal atau hari.
- **Auth**: Student
- **Query Params** (opsional):
  - `date`: `YYYY-MM-DD` (default hari ini waktu server)
  - `day_of_week`: `1` (Senin) s.d. `7` (Minggu)
- **Response `200 OK`**:
```json
{
  "success": true,
  "message": "Jadwal kuliah berhasil diambil",
  "server_time": "2026-12-15T15:55:00+08:00",
  "server_time_display": "15.55 WITA",
  "data": {
    "date": "2026-12-15",
    "day_of_week": 2,
    "day_name": "Selasa",
    "schedules": [
      {
        "schedule_id": 4,
        "course_id": 4,
        "course_code": "TI-504",
        "course_name": "Jaringan Komputer",
        "class_name": "A",
        "sks": 3,
        "day_of_week": 2,
        "day_name": "Selasa",
        "start_time": "08:00",
        "end_time": "09:40",
        "status": "selesai",
        "open_session_id": null,
        "location": {
          "id": 1,
          "code": "LAB-1",
          "building_name": "Gedung Teknik",
          "room_name": "Lab 1",
          "latitude": -3.29861,
          "longitude": 114.58911,
          "radius_meters": 100
        }
      }
    ]
  }
}
```

#### `GET /api/student/courses/{courseId}`
Detail perkuliahan, dosen pengampu, lokasi geofence, progres kehadiran (minimal 75%), dan sesi terbuka jika ada.
- **Auth**: Student
- **Error**: `403 NOT_ENROLLED`, `404 COURSE_NOT_FOUND`.

#### `GET /api/student/attendances`
Riwayat presensi mahasiswa.
- **Auth**: Student
- **Query Params** (opsional):
  - `status`: `all` (default) | `hadir` | `izin` | `sakit` | `tanpa_keterangan`
  - `course_id`: ID mata kuliah
- **Error**: `422 INVALID_STATUS`.

#### `GET /api/student/attendances/{id}`
Detail lengkap satu catatan presensi (untuk layar **Detail presensi**).
- **Auth**: Student
- **Error**: `404 ATTENDANCE_NOT_FOUND`.

#### `GET /api/notifications`
Daftar 50 notifikasi terbaru milik pengguna yang sedang login.
- **Auth**: Bearer Token (Semua role)

#### `PATCH /api/notifications/{id}/read`
Menandai satu notifikasi sebagai sudah dibaca (`is_read: true`).
- **Auth**: Bearer Token (Semua role)
- **Error**: `404 NOTIFICATION_NOT_FOUND`.

---

### Modul 5 — Alur Presensi On-Device (`role: student`)

#### `POST /api/sessions/{sessionId}/preflight`
Validasi awal sebelum kamera verifikasi wajah dibuka: sesi aktif, enrollment, wajah terdaftar, keamanan perangkat (anti-Fake GPS / anti-root), dan geofence Haversine. Mengembalikan `challenge_token` berumur **60 detik** dengan 2 instruksi liveness acak.
- **Auth**: Student
- **Request Body**:
```json
{
  "latitude": -3.29862,
  "longitude": 114.58912,
  "gps_accuracy": 12.0,
  "is_mock_location": false,
  "is_rooted": false
}
```
- **Response `200 OK`**:
```json
{
  "success": true,
  "message": "Preflight berhasil. Lanjutkan verifikasi wajah di perangkat.",
  "server_time": "2026-12-15T15:58:00+08:00",
  "server_time_display": "15.58 WITA",
  "data": {
    "challenge_token": "8e4f9b...",
    "expires_in_seconds": 60,
    "expires_at": "2026-12-15 15:59:00",
    "max_attempts": 3,
    "remaining_attempts": 3,
    "liveness_actions": ["blink", "turn_left"],
    "min_face_similarity": 75,
    "geofence": {
      "inside": true,
      "distance_meters": 1.57,
      "radius_meters": 100,
      "gps_accuracy_meters": 12.0,
      "building_name": "Gedung Teknik",
      "room_name": "Lab 1"
    },
    "session": {
      "id": 5,
      "course_name": "Pemrograman Mobile",
      "meeting_number": 13,
      "opened_at": "2026-12-15 15:50:00",
      "on_time_deadline_at": "2026-12-15 16:05:00",
      "expires_at": "2026-12-15 16:35:00"
    }
  }
}
```
- **Error**: `404 SESSION_NOT_FOUND`, `409 SESSION_CLOSED`, `403 NOT_ENROLLED`, `409 ALREADY_ATTENDED`, `403 FACE_NOT_REGISTERED`, `403 DEVICE_SECURITY_VIOLATION`, `422 GPS_REQUIRED`, `422 OUTSIDE_RADIUS`.

#### `POST /api/sessions/{sessionId}/verify-failed`
Mencatat percobaan verifikasi wajah yang gagal di perangkat (maksimal 3x percobaan per challenge token).
- **Auth**: Student
- **Request Body**:
```json
{
  "challenge_token": "8e4f9b..."
}
```
- **Response `200 OK`**:
```json
{
  "success": true,
  "message": "Percobaan gagal dicatat",
  "server_time": "2026-12-15T15:58:20+08:00",
  "server_time_display": "15.58 WITA",
  "data": {
    "attempts_used": 1,
    "max_attempts": 3,
    "remaining_attempts": 2
  }
}
```
- **Error**: `422 VALIDATION_ERROR`, `404 CHALLENGE_NOT_FOUND`, `409 CHALLENGE_ALREADY_USED`, `410 CHALLENGE_EXPIRED`, `429 MAX_ATTEMPTS_EXCEEDED`.

#### `POST /api/sessions/{sessionId}/submit`
Mengirim hasil verifikasi akhir dari perangkat (Google ML Kit liveness + TFLite similarity score) untuk mencatat kehadiran.
- **Auth**: Student
- **Request Body**:
```json
{
  "challenge_token": "8e4f9b...",
  "device_id": "A1B2-C3D4",
  "latitude": -3.29862,
  "longitude": 114.58912,
  "gps_accuracy": 12.0,
  "is_mock_location": false,
  "is_rooted": false,
  "face_verified": true,
  "face_similarity_score": 91.5,
  "liveness_passed": true,
  "completed_actions": ["blink", "turn_left"]
}
```
- **Response `201 Created`**:
```json
{
  "success": true,
  "message": "Presensi berhasil dicatat",
  "server_time": "2026-12-15T15:58:35+08:00",
  "server_time_display": "15.58 WITA",
  "data": {
    "id": 12,
    "attendance_code": "YH-20261215-1558-9A2F",
    "session_id": 5,
    "meeting_number": 13,
    "status": "hadir",
    "status_label": "Hadir",
    "is_late": false,
    "recorded_at": "2026-12-15 15:58:35",
    "recorded_at_display": "15.58 WITA",
    "distance_meters": 1.57,
    "face_similarity_score": 91.5,
    "course": {
      "id": 1,
      "code": "TI-501",
      "name": "Pemrograman Mobile",
      "class_name": "A"
    },
    "location": {
      "building_name": "Gedung Teknik",
      "room_name": "Lab 1"
    }
  }
}
```
- **Error**: `403 DEVICE_MISMATCH`, `403 DEVICE_SECURITY_VIOLATION`, `404 CHALLENGE_NOT_FOUND`, `409 CHALLENGE_ALREADY_USED`, `410 CHALLENGE_EXPIRED`, `429 MAX_ATTEMPTS_EXCEEDED`, `409 SESSION_CLOSED`, `409 ALREADY_ATTENDED`, `422 GPS_REQUIRED`, `422 OUTSIDE_RADIUS`, `422 FACE_VERIFICATION_FAILED`.

---

### Modul 6 — Pengajuan Surat Izin / Sakit

#### `GET /api/student/leaves`
Daftar pengajuan surat izin/sakit milik mahasiswa.
- **Auth**: Student

#### `GET /api/student/leaves/eligible-sessions`
Daftar maksimal 30 sesi terbaru dari mata kuliah yang diikuti mahasiswa (untuk dropdown form pengajuan surat).
- **Auth**: Student

#### `POST /api/student/leaves`
Mengajukan surat izin atau sakit (`multipart/form-data`).
- **Auth**: Student
- **Form Fields**:
  - `session_id` (int, wajib)
  - `type`: `izin` | `sakit` (wajib)
  - `reason` (string, wajib)
  - `attachment` (file opsional: `pdf`, `jpg`, `jpeg`, `png`, maks. `5 MB`)
- **Response `201 Created`**:
```json
{
  "success": true,
  "message": "Pengajuan surat berhasil dikirim",
  "server_time": "2026-12-15T16:00:00+08:00",
  "server_time_display": "16.00 WITA",
  "data": {
    "id": 4,
    "session_id": 5,
    "course_id": 1,
    "type": "sakit",
    "reason": "Demam tinggi, disarankan istirahat oleh dokter.",
    "status": "pending",
    "attachment_original_name": "surat-dokter.pdf",
    "created_at": "2026-12-15 16:00:00"
  }
}
```
- **Error**: `422 VALIDATION_ERROR`, `404 SESSION_NOT_FOUND`, `403 NOT_ENROLLED`, `409 DUPLICATE_LEAVE_REQUEST`, `422 INVALID_UPLOAD`, `422 INVALID_FILE_TYPE`, `422 FILE_TOO_LARGE`.

#### `GET /api/leaves/{id}/attachment`
Mengunduh/melihat file lampiran surat. Hanya boleh diakses oleh mahasiswa pemilik surat, dosen pengampu mata kuliah terkait, atau admin.
- **Auth**: Bearer Token (`student` pemilik / `lecturer` pengampu / `admin`)
- **Response**: Binary file download.
- **Error**: `404 ATTACHMENT_NOT_FOUND`, `403 FORBIDDEN`, `404 FILE_MISSING`.

---

### Modul 7 — Dosen (`role: lecturer`, dan `/api/locations` untuk `lecturer,admin`)

#### `GET /api/lecturer/classes/today`
Daftar kelas yang diampu dosen, status jadwal hari ini, status sesi presensi, serta `pending_leaves_count` (untuk badge `Surat (N)`).
- **Auth**: Lecturer

#### `GET /api/locations`
Daftar lokasi gedung/ruang aktif untuk dropdown saat membuka sesi presensi.
- **Auth**: Lecturer atau Admin

#### `POST /api/lecturer/sessions`
Membuka sesi presensi baru menggunakan waktu server.
- **Auth**: Lecturer
- **Request Body**:
```json
{
  "course_id": 1,
  "location_id": 1,
  "duration_minutes": 45,
  "on_time_tolerance_minutes": 15
}
```
- **Response `201 Created`**: Mengembalikan `session_id`, `meeting_number`, `opened_at`, `on_time_deadline_at`, `expires_at`, dan detail lokasi.
- **Error**: `422 VALIDATION_ERROR`, `403 FORBIDDEN`, `404 LOCATION_NOT_FOUND`, `409 SESSION_ALREADY_OPEN`.

#### `GET /api/lecturer/sessions/{sessionId}/monitor`
Memantau daftar mahasiswa pada sesi presensi secara real-time (otomatis menutup sesi jika sudah melewati `expires_at`). Mengembalikan ringkasan jumlah per status (`hadir`, `izin`, `sakit`, `tanpa_keterangan`, `belum`) serta daftar mahasiswa lengkap dengan `face_similarity_score` dan `distance_meters`.
- **Auth**: Lecturer
- **Error**: `404 SESSION_NOT_FOUND`, `403 FORBIDDEN`.

#### `POST /api/lecturer/sessions/{sessionId}/manual-attendance`
Mencatat atau mengubah presensi mahasiswa secara manual (wajib alasan; tercatat permanen di `attendance_audit_logs`).
- **Auth**: Lecturer
- **Request Body**:
```json
{
  "student_id": 5,
  "status": "hadir",
  "reason": "Kamera HP mahasiswa bermasalah saat perkuliahan"
}
```
- **Response `200 OK`**: Mengembalikan `attendance_record_id`, `previous_status`, `status`, `status_label`, `reason`, `recorded_at`.
- **Error**: `404 SESSION_NOT_FOUND`, `403 FORBIDDEN`, `422 VALIDATION_ERROR`, `404 STUDENT_NOT_ENROLLED`.

#### `POST /api/lecturer/sessions/{sessionId}/close`
Menutup sesi presensi lebih awal. Mahasiswa terdaftar yang belum memiliki data presensi otomatis diisi `tanpa_keterangan`.
- **Auth**: Lecturer
- **Response `200 OK`**: Mengembalikan `session_id`, `status: "closed"`, `closed_at`, `finalized_absent_count`.
- **Error**: `404 SESSION_NOT_FOUND`, `403 FORBIDDEN`.

#### `GET /api/lecturer/leaves`
Daftar surat izin/sakit untuk mata kuliah yang diampu dosen (diurutkan `pending` teratas) beserta `pending_count`.
- **Auth**: Lecturer

#### `GET /api/lecturer/leaves/{leaveId}`
Detail surat izin/sakit beserta URL lampiran.
- **Auth**: Lecturer
- **Error**: `404 LEAVE_NOT_FOUND`, `403 FORBIDDEN`.

#### `POST /api/lecturer/leaves/{leaveId}/review`
Menyetujui atau menolak surat izin/sakit. Bila `approved`, otomatis memperbarui/membuat `attendance_records` dengan status `izin` atau `sakit` dan mengirim notifikasi ke mahasiswa.
- **Auth**: Lecturer
- **Request Body**:
```json
{
  "decision": "approved",
  "note": "Disetujui, harap segera pulih."
}
```
*(Nilai `decision`: `approved` atau `rejected`; alias `approve`/`reject` juga diterima.)*
- **Error**: `404 LEAVE_NOT_FOUND`, `403 FORBIDDEN`, `422 VALIDATION_ERROR`.

---

### Modul 8 — Admin / Bagian Akademik (`role: admin`)

#### `POST /api/admin/users/{userId}/reset-device`
Menonaktifkan ikatan perangkat lama dan mencabut semua token aktif mahasiswa agar bisa login dari HP baru.
- **Auth**: Admin
- **Error**: `404 USER_NOT_FOUND`.

#### `POST /api/admin/users/{userId}/reset-password`
Mereset kata sandi pengguna dan mencabut semua token aktif.
- **Auth**: Admin
- **Request Body**: `{ "new_password": "passwordbaru123" }`
- **Error**: `404 USER_NOT_FOUND`, `422 VALIDATION_ERROR`.

#### `POST /api/admin/face-requests/{userId}/approve`
Menyetujui permintaan daftar ulang wajah (`is_locked = false`, `status = unregistered`) agar mahasiswa dapat mendaftarkan wajah ulang.
- **Auth**: Admin
- **Error**: `404 FACE_PROFILE_NOT_FOUND`.

#### `DELETE /api/admin/users/{userId}/face`
Menghapus data biometrik wajah mahasiswa (`status = deleted`).
- **Auth**: Admin
- **Error**: `404 FACE_PROFILE_NOT_FOUND`.

#### Master Data (`role: admin`)
- `GET /api/admin/users?role=student|lecturer|admin` — Daftar pengguna.
- `POST /api/admin/users` — Tambah pengguna (`identity_number`, `password`, `role`, `full_name`, opsional `prodi`, `semester_active`, `class_name`, `academic_advisor_name`).
- `GET /api/admin/locations` — Daftar seluruh lokasi.
- `POST /api/admin/locations` — Tambah lokasi (`code`, `building_name`, `room_name`, `latitude`, `longitude`, `radius_meters`).
- `GET /api/admin/courses` — Daftar mata kuliah.
- `POST /api/admin/courses` — Tambah mata kuliah (`code`, `name`, `lecturer_id`, opsional `sks`, `class_name`, `semester_label`, `default_location_id`, `min_attendance_pct`, `total_planned_meetings`).
- `POST /api/admin/courses/{courseId}/enrollments` — Daftarkan mahasiswa ke kelas (`student_id`).
- `POST /api/admin/courses/{courseId}/schedules` — Tambah jadwal mingguan (`day_of_week` 1–7, `start_time` `HH:MM:SS`, `end_time` `HH:MM:SS`, `location_id`).

---

## 5. Referensi Kode Error

| Code | HTTP | Keterangan |
| :--- | :--- | :--- |
| `TOKEN_MISSING` | 401 | Header `Authorization: Bearer ...` tidak ada |
| `TOKEN_INVALID` | 401 | Format atau signature JWT tidak valid |
| `TOKEN_EXPIRED` | 401 | Masa berlaku token login telah habis |
| `TOKEN_REVOKED` | 401 | Token sudah dicabut (logout / reset admin) |
| `INVALID_CREDENTIALS` | 401 | NIM/NIDN atau kata sandi salah |
| `ACCOUNT_INACTIVE` | 403 | Akun dinonaktifkan |
| `FORBIDDEN` | 403 | Role atau kepemilikan resource tidak sesuai |
| `DEVICE_MISMATCH` | 403 | Perangkat tidak cocok dengan akun terikat (aturan 1:1) |
| `DEVICE_SECURITY_VIOLATION` | 403 | Fake GPS atau perangkat root terdeteksi |
| `NOT_ENROLLED` | 403 | Mahasiswa tidak terdaftar di mata kuliah |
| `FACE_NOT_REGISTERED` | 400/403/404 | Wajah belum terdaftar atau masih pending daftar ulang |
| `USER_NOT_FOUND` / `COURSE_NOT_FOUND` / `SESSION_NOT_FOUND` / `LOCATION_NOT_FOUND` / `ATTENDANCE_NOT_FOUND` / `LEAVE_NOT_FOUND` / `NOTIFICATION_NOT_FOUND` / `CHALLENGE_NOT_FOUND` / `FACE_PROFILE_NOT_FOUND` / `STUDENT_NOT_ENROLLED` / `LECTURER_NOT_FOUND` / `ATTACHMENT_NOT_FOUND` / `FILE_MISSING` | 404/500 | Resource tidak ditemukan |
| `FACE_ALREADY_LOCKED` / `ALREADY_ATTENDED` / `SESSION_CLOSED` / `SESSION_ALREADY_OPEN` / `CHALLENGE_ALREADY_USED` / `DUPLICATE_LEAVE_REQUEST` / `DUPLICATE_IDENTITY` / `DUPLICATE_LOCATION` / `ALREADY_ENROLLED` | 409 | Konflik status atau duplikasi data |
| `CHALLENGE_EXPIRED` | 410 | Token challenge 60 detik sudah kadaluarsa |
| `VALIDATION_ERROR` / `DEVICE_ID_REQUIRED` / `CONSENT_REQUIRED` / `GPS_REQUIRED` / `OUTSIDE_RADIUS` / `FACE_VERIFICATION_FAILED` / `INVALID_STATUS` / `PASSWORD_CONFIRMATION_MISMATCH` / `INVALID_CURRENT_PASSWORD` / `INVALID_UPLOAD` / `INVALID_FILE_TYPE` / `FILE_TOO_LARGE` | 400/422 | Validasi input, lokasi di luar radius, atau verifikasi wajah gagal |
| `MAX_ATTEMPTS_EXCEEDED` | 429 | Percobaan gagal verifikasi wajah melebihi batas (3x) |
| `ENCRYPTION_ERROR` / `DECRYPTION_ERROR` | 500 | Error enkripsi/dekripsi template wajah (`encryption.key`) |

---

## 6. Contoh Cepat Pengujian via `curl`

```bash
# 1. Cek server time
curl -s http://localhost:8080/api/server-time | jq

# 2. Login sebagai dosen
TOKEN_DOSEN=$(curl -s -X POST http://localhost:8080/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"identity_number":"19850101","password":"password123"}' | jq -r '.data.access_token')

# 3. Dosen buka sesi presensi
curl -s -X POST http://localhost:8080/api/lecturer/sessions \
  -H "Authorization: Bearer $TOKEN_DOSEN" \
  -H "Content-Type: application/json" \
  -d '{"course_id":1,"location_id":1,"duration_minutes":45,"on_time_tolerance_minutes":15}' | jq

# 4. Login sebagai mahasiswa (bind device A1B2-C3D4)
TOKEN_MHS=$(curl -s -X POST http://localhost:8080/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"identity_number":"2201001","password":"password123","device_id":"A1B2-C3D4","device_name":"Pixel 7"}' | jq -r '.data.access_token')

# 5. Registrasi wajah on-device
curl -s -X POST http://localhost:8080/api/face/register \
  -H "Authorization: Bearer $TOKEN_MHS" \
  -H "Content-Type: application/json" \
  -d '{"consent_agreed":true,"model_version":"mobilefacenet-v1","embedding_vector":[0.11,0.22,0.33]}' | jq
```
