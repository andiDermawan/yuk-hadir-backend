<?= $this->extend('admin/layout') ?>

<?= $this->section('content') ?>
  <div class="page-header">
    <div>
      <h1>Manajemen Reset &amp; Biometrik Wajah</h1>
      <p class="page-sub">Tinjau pengajuan daftar ulang wajah, setujui/tolak permintaan, atau hapus data biometrik mahasiswa.</p>
    </div>
  </div>

  <section class="card" aria-labelledby="filter-face-heading">
    <h2 id="filter-face-heading" class="visually-hidden">Filter Permintaan Wajah</h2>
    <search>
      <form action="<?= site_url('admin/face-requests') ?>" method="get" class="filter-bar">
        <div class="field">
          <label for="face-status">Status Profil Wajah</label>
          <select id="face-status" name="status">
            <option value="pending_reregistration" <?= $statusFilter === 'pending_reregistration' ? 'selected' : '' ?>>Menunggu Persetujuan</option>
            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Semua Status</option>
            <option value="registered" <?= $statusFilter === 'registered' ? 'selected' : '' ?>>Terdaftar &amp; Terkunci</option>
            <option value="unregistered" <?= $statusFilter === 'unregistered' ? 'selected' : '' ?>>Belum Terdaftar / Reset</option>
            <option value="deleted" <?= $statusFilter === 'deleted' ? 'selected' : '' ?>>Dihapus</option>
          </select>
        </div>

        <div class="field">
          <label for="face-search">Cari NIM atau Nama</label>
          <input
            type="search"
            id="face-search"
            name="q"
            value="<?= esc($search) ?>"
            placeholder="Contoh: 220101001"
            autocorrect="off"
            autocapitalize="none"
            spellcheck="false"
          >
        </div>

        <button type="submit" class="btn btn-primary">Terapkan Filter</button>
        <a href="<?= site_url('admin/face-requests') ?>" class="btn btn-outline">Reset Filter</a>
      </form>
    </search>

    <?php if ($requests === []): ?>
      <p class="empty-state">Tidak ada data biometrik wajah yang sesuai filter.</p>
    <?php else: ?>
      <div tabindex="0" role="region" aria-labelledby="face-table-caption" class="table-wrapper">
        <table>
          <caption id="face-table-caption">Daftar Profil &amp; Pengajuan Daftar Ulang Wajah Mahasiswa (<?= count($requests) ?> data)</caption>
          <thead>
            <tr>
              <th>Mahasiswa</th>
              <th>Status Wajah</th>
              <th>Alasan Pengajuan</th>
              <th>Perangkat &amp; Model</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($requests as $row): ?>
              <?php
                $st = $row['status'];
                $pillClass = match ($st) {
                    'pending_reregistration' => 'pill-amber',
                    'registered'             => 'pill-green',
                    'deleted'                => 'pill-red',
                    default                  => 'pill-neutral',
                };
                $statusLabel = match ($st) {
                    'pending_reregistration' => 'Menunggu Review',
                    'registered'             => 'Terdaftar',
                    'unregistered'           => 'Belum Terdaftar',
                    'deleted'                => 'Dihapus',
                    default                  => $st,
                };
                $displayLabel = $row['full_name'] . ' (' . $row['identity_number'] . ')';
              ?>
              <tr>
                <th>
                  <?= esc($row['full_name']) ?><br>
                  <span class="hint mono"><?= esc($row['identity_number']) ?> · <?= esc($row['class_name'] ?? '-') ?></span>
                </th>
                <td data-label="Status">
                  <span class="pill <?= $pillClass ?>"><?= esc($statusLabel) ?></span>
                  <?php if ($row['is_locked']): ?>
                    <div class="hint">Terkunci</div>
                  <?php endif; ?>
                </td>
                <td data-label="Alasan">
                  <?php if (! empty($row['reregister_reason'])): ?>
                    <?= esc($row['reregister_reason']) ?>
                    <div class="hint mono">Diajukan: <?= esc($row['reregister_requested_at'] ?? '-') ?></div>
                  <?php else: ?>
                    <span class="hint">-</span>
                  <?php endif; ?>
                </td>
                <td data-label="Perangkat &amp; Model">
                  <div class="mono"><?= esc($row['bound_device_id'] ?? 'Belum terikat') ?></div>
                  <div class="hint"><?= esc($row['model_version'] ?? '-') ?></div>
                </td>
                <td data-label="Aksi">
                  <div class="btn-group">
                    <?php if ($st === 'pending_reregistration' || $st === 'registered'): ?>
                      <button
                        type="button"
                        class="btn btn-sm btn-primary"
                        data-modal-open="approve-face-modal"
                        data-action="<?= site_url('admin/face-requests/' . (int) $row['user_id'] . '/approve') ?>"
                        data-target-label="<?= esc($displayLabel) ?>"
                        data-reason="<?= esc($row['reregister_reason'] ?? '') ?>"
                      >
                        Setujui Reset
                      </button>
                    <?php endif; ?>

                    <?php if ($st === 'pending_reregistration'): ?>
                      <button
                        type="button"
                        class="btn btn-sm btn-outline"
                        data-modal-open="reject-face-modal"
                        data-action="<?= site_url('admin/face-requests/' . (int) $row['user_id'] . '/reject') ?>"
                        data-target-label="<?= esc($displayLabel) ?>"
                        data-reason="<?= esc($row['reregister_reason'] ?? '') ?>"
                      >
                        Tolak
                      </button>
                    <?php endif; ?>

                    <?php if ($st !== 'deleted'): ?>
                      <button
                        type="button"
                        class="btn btn-sm btn-danger"
                        data-modal-open="delete-face-modal"
                        data-action="<?= site_url('admin/face-requests/' . (int) $row['user_id'] . '/delete') ?>"
                        data-target-label="<?= esc($displayLabel) ?>"
                      >
                        Hapus Wajah
                      </button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <section class="card" aria-labelledby="audit-logs-heading">
    <div class="card-title-row">
      <h2 id="audit-logs-heading">Riwayat Audit Reset Wajah</h2>
    </div>

    <?php if ($auditLogs === []): ?>
      <p class="empty-state">Belum ada riwayat log audit biometrik.</p>
    <?php else: ?>
      <div tabindex="0" role="region" aria-labelledby="audit-logs-heading" class="table-wrapper">
        <table>
          <thead>
            <tr>
              <th>Waktu Server</th>
              <th>Mahasiswa</th>
              <th>Aksi</th>
              <th>Perubahan Status</th>
              <th>Alasan / Catatan</th>
              <th>Aktor</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($auditLogs as $log): ?>
              <?php
                $badge = match ($log['action']) {
                    'approved'  => 'pill-green',
                    'requested' => 'pill-amber',
                    'rejected', 'deleted' => 'pill-red',
                    default     => 'pill-neutral',
                };
              ?>
              <tr>
                <th class="mono"><?= esc($log['created_at']) ?></th>
                <td data-label="Mahasiswa">
                  <?= esc($log['student_name']) ?>
                  <span class="hint mono">(<?= esc($log['student_nim']) ?>)</span>
                </td>
                <td data-label="Aksi"><span class="pill <?= $badge ?>"><?= esc(strtoupper($log['action'])) ?></span></td>
                <td data-label="Status" class="mono"><?= esc(($log['previous_status'] ?? '-') . ' → ' . $log['new_status']) ?></td>
                <td data-label="Alasan / Catatan">
                  <?php if (! empty($log['reason'])): ?>
                    <div>Alasan: <?= esc($log['reason']) ?></div>
                  <?php endif; ?>
                  <?php if (! empty($log['note'])): ?>
                    <div class="hint">Catatan: <?= esc($log['note']) ?></div>
                  <?php endif; ?>
                  <?php if (empty($log['reason']) && empty($log['note'])): ?>
                    <span class="hint">-</span>
                  <?php endif; ?>
                </td>
                <td data-label="Aktor"><?= esc($log['actor_name']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <dialog id="approve-face-modal" class="admin-modal" aria-labelledby="approve-face-title">
    <h1 id="approve-face-title">Setujui Reset Wajah?</h1>
    <p class="modal-desc">
      Profil wajah <strong data-modal-target></strong> akan dibuka kuncinya dan embedding lama dihapus agar mahasiswa dapat memindai ulang 3 pose di aplikasi.
    </p>
    <p class="hint" data-modal-reason></p>
    <form method="post" action="" data-modal-form data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="field">
        <label for="approve-note">Catatan Audit (opsional)</label>
        <input type="text" id="approve-note" name="note" placeholder="Contoh: Verifikasi KTM selesai di loket akademik">
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close autofocus>Batal</button>
        <button type="submit" class="btn btn-primary">Ya, Setujui Reset</button>
      </div>
    </form>
  </dialog>

  <dialog id="reject-face-modal" class="admin-modal" aria-labelledby="reject-face-title">
    <h1 id="reject-face-title">Tolak Permintaan Reset Wajah</h1>
    <p class="modal-desc">
      Permintaan dari <strong data-modal-target></strong> akan ditolak dan profil wajah tetap terkunci menggunakan data sebelumnya.
    </p>
    <p class="hint" data-modal-reason></p>
    <form method="post" action="" data-modal-form data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="field">
        <label for="reject-note">Alasan Penolakan <span aria-hidden="true">*</span></label>
        <textarea id="reject-note" name="note" minlength="3" required placeholder="Contoh: Silakan datang ke bagian akademik membawa KTM asli"></textarea>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close>Batal</button>
        <button type="submit" class="btn btn-danger">Tolak Permintaan</button>
      </div>
    </form>
  </dialog>

  <dialog id="delete-face-modal" class="admin-modal" aria-labelledby="delete-face-title">
    <h1 id="delete-face-title">Hapus Data Biometrik Wajah?</h1>
    <p class="modal-desc">
      Tindakan ini menghapus permanen vektor biometrik milik <strong data-modal-target></strong> sesuai permintaan penghapusan data privasi.
    </p>
    <form method="post" action="" data-modal-form data-prevent-double-submit>
      <?= csrf_field() ?>
      <div class="field">
        <label for="delete-note">Catatan Penghapusan (opsional)</label>
        <input type="text" id="delete-note" name="note" placeholder="Contoh: Permintaan hapus data privasi mahasiswa">
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" data-modal-close autofocus>Batal</button>
        <button type="submit" class="btn btn-danger">Hapus Permanen</button>
      </div>
    </form>
  </dialog>
<?= $this->endSection() ?>
