<?= $this->extend('admin/layout') ?>

<?= $this->section('content') ?>
  <div class="page-header">
    <div>
      <h1>Manajemen Pengguna &amp; Perangkat HP</h1>
      <p class="page-sub">Kelola akun mahasiswa/dosen/admin, reset ikatan HP (DEVICE_MISMATCH), dan reset kata sandi.</p>
    </div>
    <button type="button" class="btn btn-primary" data-modal-open="create-user-modal">+ Tambah Pengguna</button>
  </div>

  <section class="card" aria-labelledby="users-filter-heading">
    <h2 id="users-filter-heading" class="visually-hidden">Cari Pengguna</h2>
    <search>
      <form action="<?= site_url('admin/users') ?>" method="get" class="filter-bar">
        <div class="field">
          <label for="user-role">Peran</label>
          <select id="user-role" name="role">
            <option value="" <?= $roleFilter === '' ? 'selected' : '' ?>>Semua Peran</option>
            <option value="student" <?= $roleFilter === 'student' ? 'selected' : '' ?>>Mahasiswa</option>
            <option value="lecturer" <?= $roleFilter === 'lecturer' ? 'selected' : '' ?>>Dosen</option>
            <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
          </select>
        </div>
        <div class="field">
          <label for="user-search">Cari NIM / NIDN / Nama / ID Perangkat</label>
          <input
            type="search"
            id="user-search"
            name="q"
            value="<?= esc($search) ?>"
            placeholder="Ketik NIM, NIDN, nama, atau ID perangkat"
            autocorrect="off"
            autocapitalize="none"
            spellcheck="false"
          >
        </div>
        <button type="submit" class="btn btn-primary">Cari</button>
        <a href="<?= site_url('admin/users') ?>" class="btn btn-outline">Reset</a>
      </form>
    </search>

    <?php if ($users === []): ?>
      <p class="empty-state">Tidak ada pengguna ditemukan.</p>
    <?php else: ?>
      <div tabindex="0" role="region" aria-labelledby="users-table-caption" class="table-wrapper">
        <table>
          <caption id="users-table-caption">Daftar Akun Pengguna YUKHADIR! (<?= count($users) ?> akun)</caption>
          <thead>
            <tr>
              <th>Identitas &amp; Nama</th>
              <th>Peran</th>
              <th>Prodi / Kelas</th>
              <th>Perangkat Terikat</th>
              <th>Status Wajah</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($users as $u): ?>
              <?php
                $roleLabel = match ($u['role']) {
                    'student'  => 'Mahasiswa',
                    'lecturer' => 'Dosen',
                    default    => 'Admin',
                };
                $faceSt = $u['face_status'] ?? ($u['role'] === 'student' ? 'unregistered' : null);
                $userLabel = $u['full_name'] . ' (' . $u['identity_number'] . ')';
              ?>
              <tr>
                <th>
                  <?= esc($u['full_name']) ?><br>
                  <span class="hint mono"><?= esc($u['identity_number']) ?></span>
                </th>
                <td data-label="Peran"><span class="pill pill-neutral"><?= esc($roleLabel) ?></span></td>
                <td data-label="Prodi / Kelas">
                  <?= esc($u['prodi'] ?? '-') ?>
                  <?php if (! empty($u['class_name'])): ?>
                    <div class="hint">Kelas <?= esc($u['class_name']) ?></div>
                  <?php endif; ?>
                </td>
                <td data-label="Perangkat">
                  <?php if (! empty($u['bound_device_id'])): ?>
                    <span class="pill pill-green">Terikat</span>
                    <div class="hint mono"><?= esc($u['bound_device_id']) ?></div>
                  <?php else: ?>
                    <span class="hint">Belum terikat</span>
                  <?php endif; ?>
                </td>
                <td data-label="Wajah">
                  <?php if ($faceSt === null): ?>
                    <span class="hint">-</span>
                  <?php elseif ($faceSt === 'pending_reregistration'): ?>
                    <span class="pill pill-amber">Menunggu Reset</span>
                  <?php elseif ($faceSt === 'registered'): ?>
                    <span class="pill pill-green">Terdaftar</span>
                  <?php elseif ($faceSt === 'deleted'): ?>
                    <span class="pill pill-red">Dihapus</span>
                  <?php else: ?>
                    <span class="pill pill-neutral">Belum Daftar</span>
                  <?php endif; ?>
                </td>
                <td data-label="Aksi">
                  <div class="btn-group">
                    <?php if (! empty($u['bound_device_id'])): ?>
                      <button
                        type="button"
                        class="btn btn-sm btn-amber"
                        data-modal-open="reset-device-modal"
                        data-action="<?= site_url('admin/users/' . (int) $u['id'] . '/reset-device') ?>"
                        data-target-label="<?= esc($userLabel) ?>"
                      >
                        Reset HP
                      </button>
                    <?php endif; ?>
                    <button
                      type="button"
                      class="btn btn-sm btn-outline"
                      data-modal-open="reset-password-modal"
                      data-action="<?= site_url('admin/users/' . (int) $u['id'] . '/reset-password') ?>"
                      data-target-label="<?= esc($userLabel) ?>"
                    >
                      Reset Sandi
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <dialog id="create-user-modal" class="admin-modal" aria-labelledby="create-user-title">
    <h1 id="create-user-title">Tambah Pengguna Baru</h1>
    <form method="post" action="<?= site_url('admin/users') ?>" data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="field">
        <label for="cu-identity">NIM / NIDN / ID Admin <span aria-hidden="true">*</span></label>
        <input type="text" id="cu-identity" name="identity_number" required autocorrect="off" autocapitalize="none">
      </div>
      <div class="field">
        <label for="cu-name">Nama Lengkap <span aria-hidden="true">*</span></label>
        <input type="text" id="cu-name" name="full_name" required autocomplete="name">
      </div>
      <div class="field">
        <label for="cu-email">Email</label>
        <input type="email" id="cu-email" name="email" placeholder="nama@yukhadir.ac.id">
      </div>
      <div class="field">
        <label for="cu-role">Peran <span aria-hidden="true">*</span></label>
        <select id="cu-role" name="role" required>
          <option value="student">Mahasiswa</option>
          <option value="lecturer">Dosen</option>
          <option value="admin">Admin Akademik</option>
        </select>
      </div>
      <div class="field">
        <label for="cu-password">Kata Sandi Awal (min. 8 karakter) <span aria-hidden="true">*</span></label>
        <input type="password" id="cu-password" name="password" minlength="8" required autocomplete="new-password">
      </div>
      <div class="two-col">
        <div class="field">
          <label for="cu-prodi">Program Studi</label>
          <input type="text" id="cu-prodi" name="prodi" value="Teknik Informatika">
        </div>
        <div class="field">
          <label for="cu-class">Kelas</label>
          <input type="text" id="cu-class" name="class_name" placeholder="Contoh: TI-4A">
        </div>
      </div>
      <div class="two-col">
        <div class="field">
          <label for="cu-sem">Semester</label>
          <input type="number" id="cu-sem" name="active_semester" min="1" max="14" value="4">
        </div>
        <div class="field">
          <label for="cu-advisor">Dosen Wali</label>
          <input type="text" id="cu-advisor" name="academic_advisor_name">
        </div>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Pengguna</button>
      </div>
    </form>
  </dialog>

  <dialog id="reset-device-modal" class="admin-modal" aria-labelledby="reset-device-title">
    <h1 id="reset-device-title">Reset Device Binding?</h1>
    <p class="modal-desc">
      Ikatan HP aktif milik <strong data-modal-target></strong> akan dilepas dan semua token login aktifnya dicabut agar bisa login dari HP baru.
    </p>
    <form method="post" action="" data-modal-form data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close autofocus>Batal</button>
        <button type="submit" class="btn btn-amber">Ya, Reset Perangkat</button>
      </div>
    </form>
  </dialog>

  <dialog id="reset-password-modal" class="admin-modal" aria-labelledby="reset-password-title">
    <h1 id="reset-password-title">Reset Kata Sandi</h1>
    <p class="modal-desc">Masukkan kata sandi baru untuk <strong data-modal-target></strong>. Sesi login lama akan otomatis dicabut.</p>
    <form method="post" action="" data-modal-form data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="field">
        <label for="rp-password">Kata Sandi Baru (min. 8 karakter) <span aria-hidden="true">*</span></label>
        <input type="password" id="rp-password" name="new_password" minlength="8" required autocomplete="new-password">
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Kata Sandi</button>
      </div>
    </form>
  </dialog>
<?= $this->endSection() ?>
