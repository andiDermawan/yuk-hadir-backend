<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= esc($pageTitle ?? 'Panel Akademik — YUKHADIR!') ?></title>
  <link rel="stylesheet" href="<?= base_url('assets/admin.css') ?>">
  <script src="<?= base_url('assets/admin.js') ?>" defer></script>
</head>
<body>
  <header class="site-header">
    <div class="header-inner">
      <a class="brand" href="<?= site_url('admin') ?>">
        <span class="brand-badge" aria-hidden="true">YH</span>
        <span>YUKHADIR! Akademik</span>
      </a>

      <nav class="site-nav" aria-label="Navigasi Utama Admin">
        <button
          class="menu-button"
          type="button"
          popovertarget="admin-menu"
          popovertargetaction="toggle"
          aria-controls="admin-menu"
        >
          <span>Menu</span>
        </button>

        <ul id="admin-menu" class="site-menu" popover="auto">
          <li>
            <a href="<?= site_url('admin') ?>" <?= ($activeNav ?? '') === 'dashboard' ? 'aria-current="page"' : '' ?>>
              Dashboard
            </a>
          </li>
          <li>
            <a href="<?= site_url('admin/face-requests') ?>" <?= ($activeNav ?? '') === 'face_requests' ? 'aria-current="page"' : '' ?>>
              <span>Reset Wajah</span>
              <?php if (($pendingFaceCount ?? 0) > 0): ?>
                <span class="nav-count"><?= (int) $pendingFaceCount ?></span>
              <?php endif; ?>
            </a>
          </li>
          <li>
            <a href="<?= site_url('admin/users') ?>" <?= ($activeNav ?? '') === 'users' ? 'aria-current="page"' : '' ?>>
              Pengguna &amp; HP
            </a>
          </li>
          <li>
            <a href="<?= site_url('admin/academics') ?>" <?= ($activeNav ?? '') === 'academics' ? 'aria-current="page"' : '' ?>>
              Akademik &amp; Lokasi
            </a>
          </li>
          <li>
            <form action="<?= site_url('admin/logout') ?>" method="post">
              <?= csrf_field() ?>
              <button type="submit" class="nav-logout-btn">Keluar (<?= esc($adminIdentity ?? 'Admin') ?>)</button>
            </form>
          </li>
        </ul>
      </nav>
    </div>
  </header>

  <main class="page-main">
    <?php if (session()->getFlashdata('success')): ?>
      <div class="alert alert-success" role="status">
        <?= esc(session()->getFlashdata('success')) ?>
      </div>
    <?php endif; ?>

    <?php if (session()->getFlashdata('error')): ?>
      <div class="alert alert-error" role="alert">
        <?= esc(session()->getFlashdata('error')) ?>
      </div>
    <?php endif; ?>

    <?= $this->renderSection('content') ?>
  </main>
</body>
</html>
