<?= $this->extend('admin/layout') ?>

<?= $this->section('content') ?>
  <div class="page-header">
    <div>
      <h1>Dashboard Bagian Akademik</h1>
      <p class="page-sub">Masuk sebagai <?= esc($adminName) ?> · Waktu server WITA (Asia/Makassar)</p>
    </div>
    <div class="btn-group">
      <a class="btn btn-amber" href="<?= site_url('admin/face-requests') ?>">Tinjau Reset Wajah</a>
      <a class="btn btn-outline" href="<?= site_url('admin/users') ?>">Kelola Pengguna &amp; HP</a>
    </div>
  </div>

  <section class="kpi-grid" aria-label="Ringkasan Sistem">
    <div class="card kpi-card <?= ($stats['pending_face_requests'] ?? 0) > 0 ? 'highlight' : '' ?>">
      <div class="kpi-label">Menunggu Reset Wajah</div>
      <div class="kpi-value"><?= (int) ($stats['pending_face_requests'] ?? 0) ?></div>
    </div>
    <div class="card kpi-card">
      <div class="kpi-label">Total Mahasiswa</div>
      <div class="kpi-value"><?= (int) ($stats['students_count'] ?? 0) ?></div>
    </div>
    <div class="card kpi-card">
      <div class="kpi-label">Total Dosen</div>
      <div class="kpi-value"><?= (int) ($stats['lecturers_count'] ?? 0) ?></div>
    </div>
    <div class="card kpi-card">
      <div class="kpi-label">Perangkat HP Terikat</div>
      <div class="kpi-value"><?= (int) ($stats['active_devices_count'] ?? 0) ?></div>
    </div>
    <div class="card kpi-card">
      <div class="kpi-label">Mata Kuliah Aktif</div>
      <div class="kpi-value"><?= (int) ($stats['courses_count'] ?? 0) ?></div>
    </div>
    <div class="card kpi-card">
      <div class="kpi-label">Titik Lokasi Geofence</div>
      <div class="kpi-value"><?= (int) ($stats['locations_count'] ?? 0) ?></div>
    </div>
  </section>

  <div class="two-col">
    <section class="card" aria-labelledby="pending-preview-heading">
      <div class="card-title-row">
        <h2 id="pending-preview-heading">Permintaan Reset Wajah Terbaru</h2>
        <a class="btn btn-sm btn-outline" href="<?= site_url('admin/face-requests') ?>">Lihat Semua</a>
      </div>

      <?php if ($pendingPreview === []): ?>
        <p class="empty-state">Tidak ada permintaan daftar ulang wajah yang menunggu persetujuan.</p>
      <?php else: ?>
        <div tabindex="0" role="region" aria-labelledby="pending-preview-heading" class="table-wrapper">
          <table>
            <thead>
              <tr>
                <th>Mahasiswa</th>
                <th>Alasan</th>
                <th>Diajukan</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pendingPreview as $item): ?>
                <tr>
                  <th>
                    <?= esc($item['full_name']) ?><br>
                    <span class="hint mono"><?= esc($item['identity_number']) ?></span>
                  </th>
                  <td data-label="Alasan"><?= esc($item['reregister_reason'] ?? '-') ?></td>
                  <td data-label="Diajukan" class="mono"><?= esc($item['reregister_requested_at'] ?? '-') ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <section class="card" aria-labelledby="audit-preview-heading">
      <div class="card-title-row">
        <h2 id="audit-preview-heading">Log Audit Biometrik Terakhir</h2>
        <a class="btn btn-sm btn-outline" href="<?= site_url('admin/face-requests?status=all') ?>">Riwayat Lengkap</a>
      </div>

      <?php if ($recentLogs === []): ?>
        <p class="empty-state">Belum ada aktivitas pengajuan atau reset wajah tercatat.</p>
      <?php else: ?>
        <div tabindex="0" role="region" aria-labelledby="audit-preview-heading" class="table-wrapper">
          <table>
            <thead>
              <tr>
                <th>Mahasiswa</th>
                <th>Aksi</th>
                <th>Oleh &amp; Waktu</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($recentLogs as $log): ?>
                <?php
                  $pillClass = match ($log['action']) {
                      'approved'  => 'pill-green',
                      'requested' => 'pill-amber',
                      'rejected', 'deleted' => 'pill-red',
                      default     => 'pill-neutral',
                  };
                ?>
                <tr>
                  <th>
                    <?= esc($log['student_name']) ?><br>
                    <span class="hint mono"><?= esc($log['student_nim']) ?></span>
                  </th>
                  <td data-label="Aksi">
                    <span class="pill <?= $pillClass ?>"><?= esc(strtoupper($log['action'])) ?></span>
                    <?php if (! empty($log['note'])): ?>
                      <div class="hint"><?= esc($log['note']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td data-label="Oleh &amp; Waktu">
                    <?= esc($log['actor_name']) ?><br>
                    <span class="hint mono"><?= esc($log['created_at']) ?></span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </div>
<?= $this->endSection() ?>
