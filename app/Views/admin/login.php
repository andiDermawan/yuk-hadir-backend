<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= esc($pageTitle ?? 'Masuk Panel Akademik — YUKHADIR!') ?></title>
  <link rel="stylesheet" href="<?= base_url('assets/admin.css') ?>">
  <script src="<?= base_url('assets/admin.js') ?>" defer></script>
</head>
<body>
  <main class="login-shell">
    <div class="login-brand">
      <span class="brand-badge" aria-hidden="true">YH</span>
      <h1>YUKHADIR! Akademik</h1>
      <p>Panel Bagian Akademik · Reset Wajah, Perangkat, &amp; Master Data</p>
    </div>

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

    <section class="card" aria-labelledby="login-heading">
      <h2 id="login-heading" class="visually-hidden">Form Masuk Admin</h2>
      <form action="<?= site_url('admin/login') ?>" method="post" data-prevent-double-submit>
        <?= csrf_field() ?>

        <div class="field">
          <label for="identity_number">ID Admin <span aria-hidden="true">*</span></label>
          <input
            type="text"
            id="identity_number"
            name="identity_number"
            value="<?= esc(old('identity_number') ?? '') ?>"
            autocomplete="username"
            autocorrect="off"
            autocapitalize="none"
            spellcheck="false"
            enterkeyhint="next"
            required
          >
          <?php if (ENVIRONMENT !== 'production'): ?>
            <span class="hint">Contoh akun demo: <span class="mono">ADMIN01</span></span>
          <?php endif; ?>
        </div>

        <div class="field">
          <label for="admin-password">Kata sandi <span aria-hidden="true">*</span></label>
          <div class="password-wrap">
            <input
              type="password"
              id="admin-password"
              name="password"
              autocomplete="current-password"
              enterkeyhint="done"
              required
            >
            <button
              type="button"
              class="btn btn-outline"
              data-toggle-password="admin-password"
              aria-pressed="false"
            >
              Tampilkan
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary" style="width: 100%;">Masuk ke Panel Akademik</button>
      </form>
    </section>
  </main>
</body>
</html>
