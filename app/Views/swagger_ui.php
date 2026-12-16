<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>YUKHADIR! API Docs — Swagger / OpenAPI 3.0.3</title>
  <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5/swagger-ui.css">
  <style>
    :root {
      --yh-navy: #0f172a;
      --yh-teal: #0d9488;
      --yh-border: #e2e8f0;
      --yh-bg: #f8fafc;
    }
    html, body {
      margin: 0;
      padding: 0;
      background: var(--yh-bg);
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    .yh-topbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 12px 24px;
      background: var(--yh-navy);
      color: #ffffff;
      border-bottom: 3px solid var(--yh-teal);
    }
    .yh-brand {
      display: flex;
      align-items: center;
      gap: 10px;
      font-weight: 700;
      font-size: 16px;
      letter-spacing: 0.2px;
    }
    .yh-badge {
      display: inline-block;
      padding: 2px 8px;
      border-radius: 999px;
      background: var(--yh-teal);
      color: #ffffff;
      font-size: 12px;
      font-weight: 600;
    }
    .yh-links {
      display: flex;
      align-items: center;
      gap: 12px;
      font-size: 13px;
    }
    .yh-links a {
      color: #cbd5e1;
      text-decoration: none;
      padding: 6px 10px;
      border: 1px solid #334155;
      border-radius: 6px;
      transition: background 0.15s ease, color 0.15s ease;
    }
    .yh-links a:hover {
      background: #1e293b;
      color: #ffffff;
    }
    #swagger-ui {
      max-width: 1280px;
      margin: 0 auto 48px;
      padding: 8px 16px;
    }
    .swagger-ui .topbar {
      display: none;
    }
  </style>
</head>
<body>
  <header class="yh-topbar">
    <div class="yh-brand">
      <span>YUKHADIR! API Docs (Swagger / OpenAPI 3.0.3)</span>
      <span class="yh-badge">74 Endpoints · 100% Synced</span>
    </div>
    <nav class="yh-links" aria-label="Navigasi Dokumentasi">
      <a href="<?= esc($specUrl, 'attr') ?>" download="openapi.yaml">Unduh openapi.yaml</a>
      <a href="/admin">Panel Admin</a>
    </nav>
  </header>

  <main id="swagger-ui"></main>

  <script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
  <script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-standalone-preset.js"></script>
  <script>
    window.addEventListener('DOMContentLoaded', function () {
      window.ui = SwaggerUIBundle({
        url: <?= json_encode($specUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>,
        dom_id: '#swagger-ui',
        deepLinking: true,
        persistAuthorization: true,
        displayRequestDuration: true,
        filter: true,
        docExpansion: 'list',
        defaultModelsExpandDepth: 1,
        presets: [
          SwaggerUIBundle.presets.apis,
          SwaggerUIStandalonePreset
        ],
        layout: 'BaseLayout'
      });
    });
  </script>
</body>
</html>
