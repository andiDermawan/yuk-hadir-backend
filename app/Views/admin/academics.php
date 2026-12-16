<?= $this->extend('admin/layout') ?>

<?= $this->section('content') ?>
  <div class="page-header">
    <div>
      <h1>Data Akademik &amp; Lokasi Geofence</h1>
      <p class="page-sub">Kelola koordinat gedung kampus, mata kuliah, pendaftaran mahasiswa ke kelas, dan jadwal kuliah.</p>
    </div>
    <div class="btn-group">
      <button type="button" class="btn btn-outline" data-modal-open="create-location-modal">+ Lokasi Kampus</button>
      <button type="button" class="btn btn-primary" data-modal-open="create-course-modal">+ Mata Kuliah</button>
    </div>
  </div>

  <div class="two-col">
    <section class="card" aria-labelledby="locations-heading">
      <div class="card-title-row">
        <h2 id="locations-heading">Lokasi Geofence Kampus</h2>
      </div>
      <div tabindex="0" role="region" aria-labelledby="locations-heading" class="table-wrapper">
        <table>
          <thead>
            <tr>
              <th>Kode &amp; Ruangan</th>
              <th>Koordinat</th>
              <th>Radius</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($locations as $loc): ?>
              <tr>
                <th>
                  <?= esc($loc['building_name']) ?> · <?= esc($loc['room_name']) ?><br>
                  <span class="hint mono"><?= esc($loc['code']) ?></span>
                </th>
                <td data-label="Koordinat" class="mono"><?= esc($loc['latitude']) ?>, <?= esc($loc['longitude']) ?></td>
                <td data-label="Radius"><span class="pill pill-green"><?= (int) $loc['radius_meters'] ?> m</span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card" aria-labelledby="courses-heading">
      <div class="card-title-row">
        <h2 id="courses-heading">Daftar Mata Kuliah</h2>
      </div>
      <div tabindex="0" role="region" aria-labelledby="courses-heading" class="table-wrapper">
        <table>
          <thead>
            <tr>
              <th>Mata Kuliah</th>
              <th>Dosen &amp; Lokasi Default</th>
              <th>Mahasiswa</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($courses as $c): ?>
              <tr>
                <th>
                  <?= esc($c['name']) ?><br>
                  <span class="hint mono"><?= esc($c['code']) ?> · Kelas <?= esc($c['class_name']) ?></span>
                </th>
                <td data-label="Dosen &amp; Lokasi">
                  <?= esc($c['lecturer_name']) ?><br>
                  <span class="hint"><?= ! empty($c['building_name']) ? esc($c['building_name'] . ' · ' . $c['room_name']) : 'Belum ada lokasi default' ?></span>
                </td>
                <td data-label="Mahasiswa"><span class="pill pill-neutral"><?= (int) $c['enrolled_count'] ?> mhs</span></td>
                <td data-label="Aksi">
                  <div class="btn-group">
                    <button
                      type="button"
                      class="btn btn-sm btn-outline"
                      data-modal-open="edit-course-location-modal"
                      data-action="<?= site_url('admin/courses/' . (int) $c['id'] . '/default-location') ?>"
                      data-target-label="<?= esc($c['name'] . ' (' . $c['class_name'] . ')') ?>"
                      data-default-location-id="<?= (int) ($c['default_location_id'] ?? 0) ?>"
                    >
                      Ubah Lokasi
                    </button>
                    <button
                      type="button"
                      class="btn btn-sm btn-outline"
                      data-modal-open="enroll-modal"
                      data-action="<?= site_url('admin/courses/' . (int) $c['id'] . '/enroll') ?>"
                      data-target-label="<?= esc($c['name'] . ' (' . $c['class_name'] . ')') ?>"
                    >
                      + Mahasiswa
                    </button>
                    <button
                      type="button"
                      class="btn btn-sm btn-outline"
                      data-modal-open="schedule-modal"
                      data-action="<?= site_url('admin/courses/' . (int) $c['id'] . '/schedule') ?>"
                      data-target-label="<?= esc($c['name'] . ' (' . $c['class_name'] . ')') ?>"
                      data-location-id="<?= (int) ($c['default_location_id'] ?? 0) ?>"
                    >
                      + Jadwal
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <section class="card" aria-labelledby="schedules-heading">
    <div class="card-title-row">
      <h2 id="schedules-heading">Jadwal Perkuliahan Mingguan</h2>
    </div>
    <?php
      $dayNames = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
    ?>
    <div tabindex="0" role="region" aria-labelledby="schedules-heading" class="table-wrapper">
      <table>
        <thead>
          <tr>
            <th>Hari</th>
            <th>Mata Kuliah</th>
            <th>Jam</th>
            <th>Lokasi</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($schedules as $sch): ?>
            <?php
              $startHm = substr((string) $sch['start_time'], 0, 5);
              $endHm   = substr((string) $sch['end_time'], 0, 5);
            ?>
            <tr>
              <th><?= esc($dayNames[(int) $sch['day_of_week']] ?? '-') ?></th>
              <td data-label="Mata Kuliah">
                <?= esc($sch['course_name']) ?>
                <span class="hint mono">(<?= esc($sch['course_code']) ?> · <?= esc($sch['class_name']) ?>)</span>
              </td>
              <td data-label="Jam" class="mono"><?= esc($startHm) ?> - <?= esc($endHm) ?></td>
              <td data-label="Lokasi"><?= esc($sch['building_name']) ?> · <?= esc($sch['room_name']) ?></td>
              <td data-label="Aksi">
                <div class="btn-group">
                  <button
                    type="button"
                    class="btn btn-sm btn-outline"
                    data-modal-open="edit-schedule-modal"
                    data-action="<?= site_url('admin/schedules/' . (int) $sch['id'] . '/update') ?>"
                    data-target-label="<?= esc($sch['course_name'] . ' (' . $sch['class_name'] . ')') ?>"
                    data-day="<?= (int) $sch['day_of_week'] ?>"
                    data-start-time="<?= esc($startHm) ?>"
                    data-end-time="<?= esc($endHm) ?>"
                    data-location-id="<?= (int) $sch['location_id'] ?>"
                  >
                    Edit
                  </button>
                  <form method="post" action="<?= site_url('admin/schedules/' . (int) $sch['id'] . '/delete') ?>" data-prevent-double-submit style="display:inline;">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-outline">Hapus</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <dialog id="create-location-modal" class="admin-modal" aria-labelledby="loc-modal-title">
    <h1 id="loc-modal-title">Tambah Lokasi Geofence Kampus</h1>
    <form method="post" action="<?= site_url('admin/locations') ?>" data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="field">
        <label for="loc-code">Kode Lokasi <span aria-hidden="true">*</span></label>
        <input type="text" id="loc-code" name="code" required placeholder="LAB-2" autocapitalize="characters">
      </div>
      <div class="two-col">
        <div class="field">
          <label for="loc-building">Nama Gedung <span aria-hidden="true">*</span></label>
          <input type="text" id="loc-building" name="building_name" required placeholder="Gedung Teknik">
        </div>
        <div class="field">
          <label for="loc-room">Nama Ruangan <span aria-hidden="true">*</span></label>
          <input type="text" id="loc-room" name="room_name" required placeholder="Lab 2">
        </div>
      </div>
      <div class="two-col">
        <div class="field">
          <label for="loc-lat">Latitude <span aria-hidden="true">*</span></label>
          <input type="text" id="loc-lat" name="latitude" required placeholder="-3.2986100">
        </div>
        <div class="field">
          <label for="loc-lng">Longitude <span aria-hidden="true">*</span></label>
          <input type="text" id="loc-lng" name="longitude" required placeholder="114.5891100">
        </div>
      </div>
      <div class="field">
        <label for="loc-radius">Radius Presensi (meter) <span aria-hidden="true">*</span></label>
        <input type="number" id="loc-radius" name="radius_meters" min="10" max="2000" value="100" required>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Lokasi</button>
      </div>
    </form>
  </dialog>

  <dialog id="create-course-modal" class="admin-modal" aria-labelledby="course-modal-title">
    <h1 id="course-modal-title">Tambah Mata Kuliah</h1>
    <form method="post" action="<?= site_url('admin/courses') ?>" data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="two-col">
        <div class="field">
          <label for="crs-code">Kode Matkul <span aria-hidden="true">*</span></label>
          <input type="text" id="crs-code" name="code" required placeholder="TI-505">
        </div>
        <div class="field">
          <label for="crs-class">Kelas <span aria-hidden="true">*</span></label>
          <input type="text" id="crs-class" name="class_name" required value="A">
        </div>
      </div>
      <div class="field">
        <label for="crs-name">Nama Mata Kuliah <span aria-hidden="true">*</span></label>
        <input type="text" id="crs-name" name="name" required placeholder="Kecerdasan Buatan">
      </div>
      <div class="two-col">
        <div class="field">
          <label for="crs-sks">SKS</label>
          <input type="number" id="crs-sks" name="sks" min="1" max="6" value="3">
        </div>
        <div class="field">
          <label for="crs-sem">Label Semester</label>
          <input type="text" id="crs-sem" name="semester_label" value="Ganjil 2026/2027">
        </div>
      </div>
      <div class="field">
        <label for="crs-lecturer">Dosen Pengampu <span aria-hidden="true">*</span></label>
        <select id="crs-lecturer" name="lecturer_id" required>
          <?php foreach ($lecturers as $lec): ?>
            <option value="<?= (int) $lec['id'] ?>"><?= esc($lec['full_name']) ?> (<?= esc($lec['identity_number']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="crs-loc">Lokasi Default</label>
        <select id="crs-loc" name="default_location_id">
          <?php foreach ($locations as $loc): ?>
            <option value="<?= (int) $loc['id'] ?>"><?= esc($loc['building_name'] . ' · ' . $loc['room_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Mata Kuliah</button>
      </div>
    </form>
  </dialog>

  <dialog id="enroll-modal" class="admin-modal" aria-labelledby="enroll-modal-title">
    <h1 id="enroll-modal-title">Daftarkan Mahasiswa ke Kelas</h1>
    <p class="modal-desc">Kelas: <strong data-modal-target></strong></p>
    <form method="post" action="" data-modal-form data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="field">
        <label for="enr-student">Pilih Mahasiswa <span aria-hidden="true">*</span></label>
        <select id="enr-student" name="student_id" required>
          <?php foreach ($students as $st): ?>
            <option value="<?= (int) $st['id'] ?>"><?= esc($st['identity_number'] . ' — ' . $st['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
        <button type="submit" class="btn btn-primary">Daftarkan</button>
      </div>
    </form>
  </dialog>

  <dialog id="schedule-modal" class="admin-modal" aria-labelledby="schedule-modal-title">
    <h1 id="schedule-modal-title">Tambah Jadwal Mingguan</h1>
    <p class="modal-desc">Kelas: <strong data-modal-target></strong></p>
    <form method="post" action="" data-modal-form data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="field">
        <label for="sch-day">Hari <span aria-hidden="true">*</span></label>
        <select id="sch-day" name="day_of_week" required>
          <option value="1">Senin</option>
          <option value="2">Selasa</option>
          <option value="3">Rabu</option>
          <option value="4">Kamis</option>
          <option value="5">Jumat</option>
          <option value="6">Sabtu</option>
          <option value="7">Minggu</option>
        </select>
      </div>
      <div class="two-col">
        <div class="field">
          <label for="sch-start">Jam Mulai <span aria-hidden="true">*</span></label>
          <input type="time" id="sch-start" name="start_time" value="08:00" required>
        </div>
        <div class="field">
          <label for="sch-end">Jam Selesai <span aria-hidden="true">*</span></label>
          <input type="time" id="sch-end" name="end_time" value="09:40" required>
        </div>
      </div>
      <div class="field">
        <label for="sch-loc">Ruangan <span aria-hidden="true">*</span></label>
        <select id="sch-loc" name="location_id" required>
          <?php foreach ($locations as $loc): ?>
            <option value="<?= (int) $loc['id'] ?>"><?= esc($loc['building_name'] . ' · ' . $loc['room_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Jadwal</button>
      </div>
    </form>
  </dialog>

  <dialog id="edit-course-location-modal" class="admin-modal" aria-labelledby="edit-course-loc-title">
    <h1 id="edit-course-loc-title">Ubah Lokasi Default Mata Kuliah</h1>
    <p class="modal-desc">Kelas: <strong data-modal-target></strong></p>
    <form method="post" action="" data-modal-form data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="field">
        <label for="edit-crs-loc">Lokasi Default <span aria-hidden="true">*</span></label>
        <select id="edit-crs-loc" name="default_location_id" required>
          <?php foreach ($locations as $loc): ?>
            <option value="<?= (int) $loc['id'] ?>"><?= esc($loc['building_name'] . ' · ' . $loc['room_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Lokasi</button>
      </div>
    </form>
  </dialog>

  <dialog id="edit-schedule-modal" class="admin-modal" aria-labelledby="edit-schedule-modal-title">
    <h1 id="edit-schedule-modal-title">Edit Jadwal Perkuliahan</h1>
    <p class="modal-desc">Kelas: <strong data-modal-target></strong></p>
    <form method="post" action="" data-modal-form data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="field">
        <label for="edit-sch-day">Hari <span aria-hidden="true">*</span></label>
        <select id="edit-sch-day" name="day_of_week" required>
          <option value="1">Senin</option>
          <option value="2">Selasa</option>
          <option value="3">Rabu</option>
          <option value="4">Kamis</option>
          <option value="5">Jumat</option>
          <option value="6">Sabtu</option>
          <option value="7">Minggu</option>
        </select>
      </div>
      <div class="two-col">
        <div class="field">
          <label for="edit-sch-start">Jam Mulai <span aria-hidden="true">*</span></label>
          <input type="time" id="edit-sch-start" name="start_time" required>
        </div>
        <div class="field">
          <label for="edit-sch-end">Jam Selesai <span aria-hidden="true">*</span></label>
          <input type="time" id="edit-sch-end" name="end_time" required>
        </div>
      </div>
      <div class="field">
        <label for="edit-sch-loc">Ruangan <span aria-hidden="true">*</span></label>
        <select id="edit-sch-loc" name="location_id" required>
          <?php foreach ($locations as $loc): ?>
            <option value="<?= (int) $loc['id'] ?>"><?= esc($loc['building_name'] . ' · ' . $loc['room_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
      </div>
    </form>
  </dialog>
<?= $this->endSection() ?>
