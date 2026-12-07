<?php
/**
 * pages/patient-dashboard.php
 * MMWGH LINGKOD â€” Patient Portal
 */

require_once __DIR__ . '/../api/config/db.php';
require_once __DIR__ . '/../api/config/assets.php';
require_once __DIR__ . '/../api/config/patient_remember.php';
require_once __DIR__ . '/../api/config/settings_helper.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
if (enforceTabCloseGraceWindow($pdo ?? null, 'patient')) {
    header('Location: /sdn/pages/patient-login.php');
    exit;
}
if (empty($_SESSION['patient_logged_in']) && isset($pdo)) {
    restoreSessionFromSignedCookie($pdo, 'patient');
}
if (empty($_SESSION['patient_logged_in']) && !empty($_COOKIE['lingkod_patient_remember']) && isset($pdo)) {
    tryAutoLoginPatientFromCookie($pdo);
}
if (empty($_SESSION['patient_logged_in']) || (empty($_SESSION['patient_id']) && empty($_SESSION['patient_email']))) {
    header('Location: /sdn/pages/patient-login.php');
    exit;
}
ensureLingkodSessionCookieForActiveSession('patient');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$patientCsrfToken = $_SESSION['csrf_token'];
$patientTimeoutMins = 60;
try {
    $patientTimeoutMins = max(5, (int)getSettingValue($pdo ?? null, 'patient_session_timeout_minutes', 60));
    if (enforcePortalSessionTimeout($pdo ?? null, 'patient')) {
        if (empty($_COOKIE['lingkod_patient_remember']) || !isset($pdo) || !tryAutoLoginPatientFromCookie($pdo)) {
            header('Location: /sdn/pages/patient-login.php?timeout=1');
            exit;
        }
        $_SESSION['patient_last_activity'] = time();
    }
} catch (Throwable $ignore) {}

$bookingEnabled = true;
if (function_exists('isBookingEnabled')) {
    $bookingEnabled = isBookingEnabled($pdo ?? null);
}

$patientName  = $_SESSION['patient_name'] ?? 'Patient';
$patientId    = $_SESSION['patient_id'] ?? '';
$patientEmail = $_SESSION['patient_email'] ?? '';
$patientFreshLogin = !empty($_SESSION['patient_fresh_login']);
if ($patientFreshLogin) {
    unset($_SESSION['patient_fresh_login']);
}
session_write_close();

$nameParts = explode(' ', trim($patientName));
$firstName = $nameParts[0] ?? $patientName;
$initials  = count($nameParts) >= 2
    ? strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[1], 0, 1))
    : strtoupper(substr($patientName, 0, 2));
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="csrf-token" content="<?= htmlspecialchars($patientCsrfToken, ENT_QUOTES, 'UTF-8') ?>" />
    <script>
      (function () {
        const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const origFetch = window.fetch.bind(window);
        window.fetch = function (input, init) {
          const opts = init ? Object.assign({}, init) : {};
          const method = String(opts.method || 'GET').toUpperCase();
          const url = typeof input === 'string' ? input : (input && input.url ? input.url : '');
          const isSameOrigin = !/^https?:\/\//i.test(url) || url.startsWith(window.location.origin);
          if (token && isSameOrigin && ['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) {
            const headers = new Headers(opts.headers || {});
            if (!headers.has('X-CSRF-Token')) headers.set('X-CSRF-Token', token);
            opts.headers = headers;
          }
          return origFetch(input, opts);
        };
      })();
    </script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Patient Portal | MMWGH LINGKOD</title>
  <link rel="icon" type="image/png" href="/sdn/public/assets/mmwgh_logo.png" />
  <link rel="apple-touch-icon" href="/sdn/public/assets/mmwgh_logo.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet">

    <style>
      body, body * {
        user-select: none;
        -webkit-user-select: none;
        caret-color: transparent;
      }
      input, textarea, select, [contenteditable="true"] {
        user-select: text;
        -webkit-user-select: text;
        caret-color: auto;
      }
      *, *::before, *::after {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
      }

      :root {
        --bg-page: #f1f5f9;
        --bg-card: #ffffff;
        --border-color: #e2e8f0;
        --border-light: #f1f5f9;
        --text-primary: #0f172a;
        --text-secondary: #475569;
        --text-muted: #94a3b8;
        --brand-green: #15803d;
        --brand-green-hover: #166534;
        --brand-green-light: #f0fdf4;
        --brand-green-border: #bbf7d0;
        --accent-green: #22c55e;
        --accent-amber: #f59e0b;
        --accent-blue: #0284c7;
        --accent-purple: #7c3aed;
      }

      html, body {
        height: 100%;
      }
      body {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        background-color: var(--bg-page);
        color: var(--text-primary);
        height: 100vh;
        overflow: hidden;
        display: flex;
        -webkit-font-smoothing: antialiased;
      }

      .app-layout {
        display: flex;
        width: 100%;
        height: 100vh;
        min-height: 0;
        overflow: hidden;
      }

      /* ── Sidebar ── */
      .sidebar {
        width: 268px;
        height: 100vh;
        position: sticky;
        top: 0;
        background: linear-gradient(180deg, #0d7a31 0%, #15803d 50%, #04561e 100%);
        border-right: 1px solid rgba(255, 255, 255, 0.14);
        box-shadow: 4px 0 24px rgba(4, 38, 12, 0.22);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        padding: 1.4rem 1.15rem;
        flex-shrink: 0;
        overflow: hidden;
        z-index: 50;
        color: #ffffff;
        transition: width 0.22s cubic-bezier(0.4, 0, 0.2, 1), padding 0.22s cubic-bezier(0.4, 0, 0.2, 1);
      }

      .sidebar-brand {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 0.1rem 0 1.15rem 0;
        border-bottom: 1px solid rgba(255, 255, 255, 0.18);
      }
      .sidebar-toggle-btn {
        margin-left: auto;
        width: 36px;
        height: 36px;
        min-width: 36px;
        border-radius: 10px;
        border: 1px solid rgba(255, 255, 255, 0.22);
        background: rgba(255, 255, 255, 0.12);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        transition: background-color 0.16s ease, border-color 0.16s ease, transform 0.2s ease;
      }
      .sidebar-toggle-btn:hover {
        background: rgba(255, 255, 255, 0.22);
        border-color: rgba(255, 255, 255, 0.38);
      }
      .sidebar-toggle-btn:focus-visible {
        outline: 2px solid #ffffff;
        outline-offset: 2px;
      }
      .sidebar-toggle-btn svg {
        transition: transform 0.22s ease;
      }
      .sidebar-brand-box {
        width: 46px;
        height: 46px;
        min-width: 46px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
      }
      .sidebar-brand-box img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        filter: brightness(0) invert(1);
      }
      .brand-text-block {
        display: flex;
        flex-direction: column;
        line-height: 1.25;
        min-width: 0;
        flex: 1;
      }
      .brand-sub {
        font-size: 0.67rem;
        color: rgba(255, 255, 255, 0.9);
        font-weight: 500;
      }
      .brand-title {
        font-family: 'Outfit', sans-serif;
        font-size: 1.18rem;
        font-weight: 800;
        letter-spacing: 0.04em;
        color: #ffffff;
        margin-top: 2px;
      }

      .sidebar-section-lbl {
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: rgba(255, 255, 255, 0.65);
        padding: 1rem 0.75rem 0.4rem;
      }

      .sidebar-nav {
        display: flex;
        flex-direction: column;
        gap: 6px;
        flex: 1;
        overflow-y: auto;
      }
      .nav-link {
        display: flex;
        align-items: center;
        justify-content: space-between;
        min-height: 44px;
        padding: 11px 14px;
        border-radius: 11px;
        color: rgba(255, 255, 255, 0.92);
        font-size: 0.92rem;
        font-weight: 600;
        text-decoration: none;
        transition: background-color 0.16s ease, color 0.16s ease;
        cursor: pointer;
      }
      .nav-link:focus-visible {
        outline: 2px solid #ffffff;
        outline-offset: 2px;
      }
      .nav-link-left {
        display: flex;
        align-items: center;
        gap: 12px;
      }
      .nav-link svg {
        color: currentColor;
        flex-shrink: 0;
      }
      .nav-link:hover {
        background: rgba(255, 255, 255, 0.15);
        color: #ffffff;
      }
      .nav-link.active {
        color: #0b5324;
        background: #ffffff;
        font-weight: 700;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
      }
      .nav-pill-count {
        font-size: 0.72rem;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
      }
      .nav-link.active .nav-pill-count {
        background: #dcfce7;
        color: #15803d;
      }
      .nav-pill-count[hidden] {
        display: none;
      }

      .sidebar-footer {
        padding-top: 1rem;
        border-top: 1px solid rgba(255, 255, 255, 0.18);
        display: flex;
        flex-direction: column;
        gap: 8px;
      }

      .sidebar-help-card {
        background: rgba(0, 0, 0, 0.18);
        border: 1px solid rgba(255, 255, 255, 0.14);
        border-radius: 12px;
        padding: 12px;
        margin-bottom: 4px;
      }
      .sidebar-help-title {
        font-size: 0.84rem;
        font-weight: 700;
        color: #ffffff;
        display: flex;
        align-items: center;
        gap: 6px;
      }
      .sidebar-help-sub {
        font-size: 0.75rem;
        color: rgba(255, 255, 255, 0.88);
        margin-top: 6px;
        line-height: 1.4;
      }
      .sidebar-help-hours {
        white-space: nowrap;
        font-size: 0.74rem;
        font-weight: 600;
        color: rgba(255, 255, 255, 0.95);
        letter-spacing: -0.01em;
      }
      .sidebar-help-note {
        margin-top: 4px;
        font-size: 0.73rem;
        color: rgba(255, 255, 255, 0.78);
        line-height: 1.4;
        text-wrap: balance;
      }

      .sidebar-help-card.is-clickable {
        cursor: pointer;
        transition: background-color 0.15s ease, border-color 0.15s ease;
      }
      .sidebar-help-card.is-clickable:hover {
        background: rgba(0, 0, 0, 0.26);
        border-color: rgba(255, 255, 255, 0.28);
      }
      .sidebar-help-cta {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        margin-top: 6px;
        font-size: 0.72rem;
        font-weight: 600;
        color: #bbf7d0;
      }
      .metric-card.is-clickable {
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease;
      }
      .metric-card.is-clickable:hover {
        border-color: #6ee7b7;
      }
      .metric-card.is-clickable:focus-visible {
        outline: 2px solid #15803d;
        outline-offset: 2px;
      }
      .btn-row-qr,
      .btn-row-summary,
      .btn-row-act {
        height: 30px;
        padding: 0 10px;
        font-size: 12px;
        font-weight: 500;
        font-family: inherit;
        color: #334155;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        cursor: pointer;
        white-space: nowrap;
        flex-shrink: 0;
        transition: background-color 0.14s ease, color 0.14s ease, border-color 0.14s ease;
      }
      .btn-row-act.is-slate:hover,
      .btn-row-summary:hover {
        background: #f8fafc;
        color: #0f172a;
        border-color: #94a3b8;
      }
      .btn-row-act.is-emerald,
      .btn-row-qr {
        color: #047857;
        background: rgba(236, 253, 245, 0.7);
        border-color: #a7f3d0;
      }
      .btn-row-act.is-emerald:hover,
      .btn-row-qr:hover {
        background: rgba(209, 250, 229, 0.85);
        color: #065f46;
        border-color: #6ee7b7;
      }
      .btn-row-act.is-rose {
        color: #e11d48;
        background: #ffffff;
        border-color: #fecdd3;
      }
      .btn-row-act.is-rose:hover {
        background: #fff1f2;
        color: #be123c;
        border-color: #fda4af;
      }
      .btn-row-act.is-icon {
        width: 36px;
        height: 36px;
        padding: 0;
        border-radius: 8px;
        justify-content: center;
        gap: 0;
        border: 1px solid #e2e8f0;
        transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
      }
      .btn-row-act.is-icon svg {
        width: 17px;
        height: 17px;
        flex-shrink: 0;
      }
      .btn-row-act.is-icon.is-summary {
        border-color: #e2e8f0;
        background: #ffffff;
        color: #475569;
      }
      .btn-row-act.is-icon.is-summary:hover {
        background: #f8fafc;
        color: #0f172a;
        border-color: #cbd5e1;
      }
      .btn-row-act.is-icon.is-rx {
        border-color: rgba(21, 128, 61, 0.3);
        background: rgba(21, 128, 61, 0.05);
        color: #15803d;
      }
      .btn-row-act.is-icon.is-rx:hover {
        background: rgba(21, 128, 61, 0.1);
        border-color: rgba(21, 128, 61, 0.5);
        color: #15803d;
      }
      .btn-row-act.is-icon.is-resched {
        border-color: #e2e8f0;
        background: #ffffff;
        color: #334155;
      }
      .btn-row-act.is-icon.is-resched:hover {
        background: #f8fafc;
        color: #2563eb;
        border-color: #bfdbfe;
      }
      .btn-row-act.is-icon.is-cancel {
        border-color: #ffe4e6;
        background: #ffffff;
        color: #f43f5e;
      }
      .btn-row-act.is-icon.is-cancel:hover {
        background: #fff1f2;
        color: #e11d48;
        border-color: #fecdd3;
      }
      .btn-row-act.is-icon.is-slip {
        border-color: rgba(21, 128, 61, 0.3);
        background: #ffffff;
        color: #15803d;
      }
      .btn-row-act.is-icon.is-slip:hover {
        background: rgba(21, 128, 61, 0.05);
        border-color: rgba(21, 128, 61, 0.5);
        color: #15803d;
      }
      .btn-row-act:focus-visible {
        outline: 2px solid #15803d;
        outline-offset: 1px;
      }
      .appt-action-empty {
        color: #94a3b8;
        font-size: 13px;
        line-height: 1;
        user-select: none;
      }
      .pux-summary-meta {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        padding: 12px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        margin-bottom: 14px;
        font-size: 12.5px;
      }
      .pux-meta-lbl {
        display: block;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        margin-bottom: 2px;
      }
      .pux-meta-val {
        font-weight: 600;
        color: #0f172a;
      }
      .pux-clinical-block {
        padding: 12px 0;
        border-top: 1px solid #e2e8f0;
      }
      .pux-clinical-block:first-of-type {
        border-top: 0;
        padding-top: 0;
      }
      .pux-clinical-label {
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        margin-bottom: 4px;
      }
      .pux-clinical-text {
        font-size: 13px;
        color: #1e293b;
        line-height: 1.5;
        white-space: pre-line;
      }
      .pux-rx-list {
        display: flex;
        flex-direction: column;
        gap: 6px;
        margin-top: 6px;
      }
      .pux-rx-item {
        padding: 8px 10px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        font-size: 12.5px;
      }
      .pux-rx-name {
        font-weight: 600;
        color: #0f172a;
      }
      .pux-rx-dose {
        color: #475569;
        margin-top: 2px;
        font-size: 12px;
      }
      .pux-compliance-note {
        background: #f8fafc;
        border: 1px solid rgba(226, 232, 240, 0.85);
        border-radius: 8px;
        padding: 12px;
        margin-top: 10px;
        font-size: 12px;
        color: #475569;
        line-height: 1.55;
      }
      .pux-compliance-note strong {
        color: #0f172a;
        font-weight: 600;
      }
      .pux-compliance-ref {
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-weight: 600;
        color: #15803d;
      }
      .pux-modal-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        padding-top: 14px;
        margin-top: 10px;
        border-top: 1px solid #e2e8f0;
      }
      .pux-btn-primary {
        height: 36px;
        padding: 0 14px;
        border-radius: 8px;
        border: 1px solid #15803d;
        background: #15803d;
        color: #ffffff;
        font-size: 12.5px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
      }
      .pux-btn-primary:hover {
        background: #166534;
        border-color: #166534;
      }
      .pux-btn-secondary {
        height: 36px;
        padding: 0 14px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        font-size: 12.5px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
      }
      .pux-btn-secondary:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
        color: #0f172a;
      }
      .pux-id-card {
        max-width: 390px !important;
        padding: 0 !important;
        overflow: hidden;
        border: 1px solid #e2e8f0;
        border-radius: 14px !important;
        background: #ffffff;
      }
      .pux-id-stripe {
        height: 5px;
        background: #15803d;
      }
      .pux-id-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 14px 18px;
        border-bottom: 1px solid #e2e8f0;
      }
      .pux-id-head-title {
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        color: #15803d;
      }
      .pux-id-body {
        padding: 18px;
        text-align: center;
      }
      .pux-id-person {
        display: flex;
        align-items: center;
        gap: 12px;
        text-align: left;
        padding: 12px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
      }
      .pux-id-avatar {
        width: 48px;
        height: 48px;
        border-radius: 50%;
        background: #ecfdf5;
        border: 1px solid #bbf7d0;
        color: #15803d;
        font-weight: 700;
        font-size: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        flex-shrink: 0;
      }
      .pux-id-name {
        font-size: 15px;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.25;
      }
      .pux-id-demog {
        font-size: 12px;
        color: #64748b;
        margin-top: 2px;
      }
      .pux-id-mono {
        margin-top: 14px;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 18px;
        font-weight: 700;
        letter-spacing: 0.04em;
        color: #15803d;
      }
      .pux-id-qr-wrap {
        margin: 14px auto 10px;
        width: 176px;
        height: 176px;
        padding: 8px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
      }
      .pux-id-hint {
        font-size: 12px;
        color: #64748b;
        margin: 0;
      }
      .pux-id-foot {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        padding: 12px 18px;
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
      }

      /* â”€â”€ Main Content Area â”€â”€ */
      .main-content {
        flex: 1;
        display: flex;
        flex-direction: column;
        min-width: 0;
        height: 100vh;
        overflow-x: hidden;
        overflow-y: auto;
        scrollbar-width: none;
        -ms-overflow-style: none;
        background-color: var(--bg-page);
      }
      .main-content::-webkit-scrollbar {
        display: none;
      }

      /* â”€â”€ Topbar â”€â”€ */
      .topbar {
        height: 70px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        padding: 0 2.4rem;
        position: sticky;
        top: 0;
        z-index: 40;
        flex-shrink: 0;
        background: rgba(255, 255, 255, 0.85);
        backdrop-filter: blur(16px);
        border-bottom: 1px solid var(--border-color);
      }
      .topbar-left {
        display: flex;
        align-items: center;
        gap: 12px;
      }
      .topbar-portal-tag {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 5px 12px;
        border-radius: 999px;
        background: var(--brand-green-light);
        border: 1px solid var(--brand-green-border);
        color: var(--brand-green);
        font-size: 0.76rem;
        font-weight: 700;
      }
      .topbar-portal-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #22c55e;
      }
      .topbar-id-chip {
        font-size: 0.8rem;
        font-weight: 600;
        color: var(--text-secondary);
        background: #f8fafc;
        border: 1px solid var(--border-color);
        padding: 6px 12px;
        border-radius: 8px;
        user-select: text;
        -webkit-user-select: text;
      }
      .topbar-right {
        display: flex;
        align-items: center;
        gap: 12px;
      }

      .btn-top-icon {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        border: 1px solid var(--border-color);
        background: #ffffff;
        color: #15803d;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.16s ease;
        position: relative;
      }
      .btn-top-icon:hover {
        background: var(--brand-green-light);
        border-color: var(--brand-green-border);
      }
      .btn-top-icon:focus-visible,
      .user-avatar-btn:focus-visible,
      .section-link:focus-visible {
        outline: 2px solid var(--brand-green);
        outline-offset: 2px;
      }

      .notif-container, .profile-container {
        position: relative;
      }
      .notif-badge {
        position: absolute;
        top: -4px;
        right: -4px;
        min-width: 18px;
        height: 18px;
        padding: 0 4px;
        border-radius: 999px;
        background: #ef4444;
        color: #ffffff;
        font-size: 10px;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 2px solid #ffffff;
      }
      .notif-badge.hidden {
        display: none;
      }
      .notif-dropdown {
        position: absolute;
        top: calc(100% + 10px);
        right: 0;
        width: 360px;
        background: #ffffff;
        border: 1px solid var(--border-color);
        border-radius: 14px;
        box-shadow: 0 14px 34px rgba(15, 23, 42, 0.12);
        display: none;
        flex-direction: column;
        z-index: 100;
        overflow: hidden;
      }
      .notif-dropdown.show {
        display: flex;
      }
      .notif-header {
        padding: 13px 16px;
        border-bottom: 1px solid var(--border-light);
        display: flex;
        align-items: center;
        justify-content: space-between;
      }
      .notif-title-wrap {
        display: flex;
        align-items: center;
        gap: 8px;
      }
      .notif-title-wrap span {
        font-size: 14px;
        font-weight: 700;
      }
      .notif-count-pill {
        font-size: 11px;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 999px;
        background: var(--brand-green-light);
        color: var(--brand-green);
      }
      .notif-mark-read {
        font-size: 11px;
        color: var(--brand-green);
        background: none;
        border: none;
        cursor: pointer;
        font-weight: 600;
      }
      .notif-list {
        max-height: 320px;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
      }
      .notif-item {
        padding: 12px 16px;
        border-bottom: 1px solid var(--border-light);
        display: flex;
        gap: 12px;
        cursor: pointer;
        transition: background 0.15s;
      }
      .notif-item:hover {
        background: #f8fafc;
      }
      .notif-item.unread {
        background: #f0fdf4;
      }
      .notif-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: var(--brand-green);
        margin-top: 5px;
        flex-shrink: 0;
      }
      .notif-dot.warn {
        background: var(--accent-amber);
      }
      .notif-dot.read {
        background: #cbd5e1;
      }
      .notif-content {
        flex: 1;
      }
      .notif-item-title {
        font-size: 13px;
        font-weight: 700;
        color: var(--text-primary);
      }
      .notif-item-text {
        font-size: 12px;
        color: var(--text-secondary);
        margin-top: 2px;
        line-height: 1.35;
      }
      .notif-item-time {
        font-size: 10px;
        color: var(--text-muted);
        margin-top: 4px;
        font-weight: 600;
      }
      .notif-footer {
        padding: 10px 16px;
        background: #f8fafc;
        border-top: 1px solid var(--border-light);
        text-align: center;
      }
      .notif-footer button {
        background: none;
        border: none;
        font-size: 12px;
        color: var(--text-secondary);
        cursor: pointer;
        font-weight: 600;
      }

      /* Profile Avatar Dropdown */
      .user-avatar-btn {
        display: flex;
        align-items: center;
        gap: 10px;
        background: #ffffff;
        border: 1px solid var(--border-color);
        border-radius: 999px;
        padding: 4px 12px 4px 4px;
        cursor: pointer;
        transition: all 0.16s ease;
      }
      .user-avatar-btn:hover {
        border-color: var(--brand-green-border);
        background: #f8fafc;
      }
      .user-avatar-circle {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        background: linear-gradient(180deg, #22c55e 0%, #15803d 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        font-family: 'Outfit', sans-serif;
        font-size: 0.82rem;
        font-weight: 800;
        color: #ffffff;
      }
      .user-avatar-name {
        font-size: 0.84rem;
        font-weight: 700;
        color: var(--text-primary);
      }
      .profile-dropdown {
        position: absolute;
        top: calc(100% + 10px);
        right: 0;
        width: 230px;
        background: #ffffff;
        border: 1px solid var(--border-color);
        border-radius: 14px;
        box-shadow: 0 14px 32px rgba(15, 23, 42, 0.12);
        display: none;
        flex-direction: column;
        z-index: 100;
        overflow: hidden;
      }
      .profile-dropdown.show {
        display: flex;
      }
      .profile-dd-head {
        padding: 12px 16px;
        border-bottom: 1px solid var(--border-light);
      }
      .profile-dd-name {
        font-size: 0.88rem;
        font-weight: 700;
        color: var(--text-primary);
      }
      .profile-dd-sub {
        font-size: 0.74rem;
        color: var(--text-secondary);
        margin-top: 2px;
      }
      .profile-dd-item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 16px;
        font-size: 0.84rem;
        font-weight: 600;
        color: var(--text-primary);
        text-decoration: none;
        background: transparent;
        border: none;
        width: 100%;
        text-align: left;
        cursor: pointer;
      }
      .profile-dd-item:hover {
        background: #f8fafc;
      }
      .profile-dd-logout {
        color: #dc2626;
        border-top: 1px solid var(--border-light);
      }
      .profile-dd-logout:hover {
        background: transparent;
        color: #b91c1c;
      }

      /* â”€â”€ Canvas â”€â”€ */
      .dashboard-canvas {
        padding: 1.8rem 2.4rem 3.2rem;
        max-width: 1240px;
        width: 100%;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
      }

      .view-section {
        display: none;
        flex-direction: column;
        gap: 1.5rem;
      }
      .view-section.active {
        display: flex;
      }

      /* â”€â”€ Hero Banner â”€â”€ */
      .hero-banner {
        background: linear-gradient(125deg, #15803d 0%, #0f6930 55%, #07471f 100%);
        border-radius: 16px;
        padding: 1.25rem 1.5rem;
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem 1.5rem;
        box-shadow: 0 8px 20px rgba(21, 128, 61, 0.14);
        position: relative;
        overflow: hidden;
      }
      .hero-banner::after {
        content: '';
        position: absolute;
        right: -40px;
        top: -40px;
        width: 220px;
        height: 220px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.06);
        pointer-events: none;
      }
      .hero-banner-left {
        display: flex;
        flex-direction: column;
        gap: 6px;
        z-index: 1;
        flex: 1 1 18rem;
        min-width: 0;
        max-width: 100%;
      }
      .hero-eyebrow {
        display: inline-flex;
        align-items: center;
        font-size: 0.76rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #ffffff;
      }
      .hero-banner h1 {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        font-size: 1.45rem;
        font-weight: 600;
        letter-spacing: -0.025em;
        line-height: 1.25;
        color: #ffffff;
        max-width: 100%;
        text-wrap: balance;
        overflow-wrap: anywhere;
      }
      .hero-banner p {
        font-size: 0.875rem;
        line-height: 1.5;
        color: rgba(255, 255, 255, 0.9);
        max-width: 100%;
        white-space: normal;
        overflow-wrap: break-word;
      }
      .hero-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        flex: 0 0 auto;
        flex-wrap: wrap;
        margin-left: auto;
        z-index: 1;
        max-width: 100%;
      }
      .btn-hero-white {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 44px;
        background: #ffffff;
        color: #0b5324;
        font-size: 0.88rem;
        font-weight: 700;
        padding: 0.65rem 1.2rem;
        border-radius: 10px;
        text-decoration: none;
        border: none;
        cursor: pointer;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
        transition: background-color 0.16s ease;
        flex-shrink: 0;
        white-space: nowrap;
      }
      .btn-hero-white:hover {
        background: #f0fdf4;
      }
      .btn-hero-white:focus-visible,
      .btn-hero-outline:focus-visible {
        outline: 2px solid #ffffff;
        outline-offset: 3px;
      }
      .btn-hero-outline {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 44px;
        background: rgba(255, 255, 255, 0.14);
        color: #ffffff;
        font-size: 0.88rem;
        font-weight: 600;
        padding: 0.65rem 1.15rem;
        border-radius: 10px;
        text-decoration: none;
        border: 1px solid rgba(255, 255, 255, 0.35);
        transition: background-color 0.16s ease;
        flex-shrink: 0;
        white-space: nowrap;
      }
      .btn-hero-outline:hover {
        background: rgba(255, 255, 255, 0.24);
      }
      .btn-hero-white svg,
      .btn-hero-outline svg {
        flex-shrink: 0;
      }
      .hero-book-slot,
      .appt-book-slot {
        position: relative;
        display: inline-flex;
        flex-direction: column;
        align-items: stretch;
        min-width: 0;
      }
      .btn-hero-white.is-booking-off,
      .btn-primary-action.is-booking-off {
        opacity: 0.55;
        cursor: not-allowed;
        box-shadow: none;
        font-family: inherit;
      }
      #view-dashboard .hero-banner p.booking-off-note,
      #view-appointments .view-header p.booking-off-note,
      .booking-off-note {
        position: absolute;
        top: calc(100% + 5px);
        left: 50%;
        transform: translateX(-50%);
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        margin: 0;
        font-size: 0.72rem;
        font-weight: 700;
        line-height: 1.25;
        white-space: nowrap;
        color: #fca5a5;
        pointer-events: none;
      }
      .booking-off-note svg {
        flex-shrink: 0;
      }
      #view-appointments .view-header p.booking-off-note,
      .view-header p.booking-off-note {
        left: auto;
        right: 0;
        transform: none;
        color: #dc2626;
        justify-content: flex-end;
      }
      @media (max-width: 520px) {
        #view-dashboard .hero-banner p.booking-off-note,
        #view-appointments .view-header p.booking-off-note,
        .booking-off-note {
          position: static;
          transform: none;
          margin-top: 6px;
          white-space: normal;
        }
      }

      /* â”€â”€ 3 KPI Stat Cards â”€â”€ */
      .metrics-row {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 1.15rem;
      }
      .metric-card {
        background: var(--bg-card);
        border: 1px solid var(--border-color);
        border-radius: 14px;
        padding: 1rem 1.1rem;
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
      }
      .metric-icon-box {
        width: 20px;
        height: 20px;
        background: transparent;
        color: #9ca3af;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
      }
      .metric-icon-box.green,
      .metric-icon-box.blue,
      .metric-icon-box.purple,
      .metric-icon-box.amber {
        background: transparent;
        color: #9ca3af;
      }
      .metric-lbl {
        font-size: 0.8125rem;
        color: #334155;
        font-weight: 600;
        letter-spacing: 0;
        line-height: 1.4;
      }
      .metric-value {
        font-family: inherit;
        font-size: 1.35rem;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        color: var(--text-primary);
        line-height: 1.25;
        margin: 4px 0 2px;
        letter-spacing: 0;
        user-select: text;
        -webkit-user-select: text;
      }
      .metric-sub {
        font-size: 0.8125rem;
        color: #475569;
        font-weight: 500;
        line-height: 1.45;
      }

      /* â”€â”€ Department Quick Booking Cards â”€â”€ */
      .dept-cards-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 1rem;
      }
      .dept-card {
        background: #ffffff;
        border: 1px solid var(--border-color);
        border-radius: 14px;
        padding: 1.15rem 1.25rem;
        display: flex;
        align-items: flex-start;
        gap: 14px;
        text-decoration: none;
        color: var(--text-primary);
        transition: all 0.18s ease;
        position: relative;
      }
      .dept-card:hover {
        border-color: var(--brand-green);
        box-shadow: 0 8px 22px rgba(21, 128, 61, 0.1);
        transform: translateY(-2px);
      }
      .dept-icon-square {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
      }
      .dept-icon-square.gen {
        background: #dcfce7;
        color: #15803d;
      }
      .dept-icon-square.neuro {
        background: #e0f2fe;
        color: #0284c7;
      }
      .dept-icon-square.psych {
        background: #f3e8ff;
        color: #7c3aed;
      }
      .dept-info {
        flex: 1;
      }
      .dept-name {
        font-size: 0.96rem;
        font-weight: 700;
        color: var(--text-primary);
      }
      .dept-desc {
        font-size: 0.78rem;
        color: var(--text-secondary);
        margin-top: 3px;
        line-height: 1.35;
      }
      .dept-cta {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        margin-top: 8px;
        font-size: 0.78rem;
        font-weight: 700;
        color: var(--brand-green);
      }

      /* â”€â”€ Content Grid â”€â”€ */
      .content-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1.35rem;
      }

      .section-card {
        background: var(--bg-card);
        border: 1px solid var(--border-color);
        border-radius: 16px;
        padding: 1.4rem 1.55rem;
        display: flex;
        flex-direction: column;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
      }
      .section-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 1rem;
        gap: 12px;
      }
      .section-title-group {
        display: flex;
        align-items: center;
        gap: 10px;
      }
      .section-title-icon {
        width: auto;
        height: auto;
        background: transparent;
        color: #6b7280;
        display: flex;
        align-items: center;
        justify-content: center;
      }
      .section-title {
        font-size: 1.0625rem;
        font-weight: 600;
        color: var(--text-primary);
        line-height: 1.3;
        letter-spacing: 0;
      }
      .section-kicker {
        font-size: 0.8125rem;
        font-weight: 500;
        color: #475569;
        margin-top: 2px;
        line-height: 1.45;
      }
      .section-link {
        color: var(--brand-green);
        font-size: 0.84rem;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        background: none;
        border: none;
        font-family: inherit;
        min-height: 44px;
        padding: 0 4px;
        border-radius: 8px;
      }
      .section-link:hover {
        text-decoration: underline;
      }

      /* â”€â”€ Appointment & Medication Cards â”€â”€ */
      .card-item-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
      }
      .item-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        padding: 14px 16px;
        border: 1px solid var(--border-color);
        border-radius: 13px;
        background: #ffffff;
        transition: all 0.16s ease;
      }
      .item-row:hover {
        border-color: #cbd5e1;
        background: #fcfdfd;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
      }

      .appt-info-left {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        flex: 1;
        min-width: 0;
      }
      .date-badge {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        width: 52px;
        height: 54px;
        border-radius: 12px;
        background: var(--brand-green-light);
        border: 1px solid var(--brand-green-border);
        text-align: center;
        flex-shrink: 0;
      }
      .date-month {
        font-size: 0.75rem;
        font-weight: 600;
        color: #166534;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        line-height: 1.2;
      }
      .date-day {
        font-family: inherit;
        font-size: 1rem;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        color: #14532d;
        line-height: 1.15;
      }
      .appt-desc {
        display: flex;
        flex-direction: column;
        gap: 3px;
        min-width: 0;
        flex: 1;
      }
      .appt-title-row {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
      }
      .appt-title {
        font-size: 0.9375rem;
        font-weight: 600;
        color: #0f172a;
        line-height: 1.35;
        letter-spacing: 0;
      }
      .appt-meta-row {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
        margin-top: 2px;
      }
      .appt-code-tag {
        font-family: inherit;
        font-size: 0.8125rem;
        font-weight: 500;
        font-variant-numeric: tabular-nums;
        color: #475569;
        background: transparent;
        border: none;
        padding: 0;
        border-radius: 0;
        line-height: 1.4;
        overflow-wrap: anywhere;
      }
      .appt-other-badge {
        display: inline;
        font-size: 0.8125rem;
        font-weight: 500;
        color: #334155;
        background: transparent;
        border: none;
        padding: 0;
        border-radius: 0;
        line-height: 1.4;
      }
      .appt-doc {
        font-size: 0.82rem;
        color: var(--text-secondary);
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
      }
      .prev-visit-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        margin-top: 3px;
        font-size: 0.73rem;
        font-weight: 600;
        color: #0369a1;
        background: #e0f2fe;
        border: 1px solid #bae6fd;
        padding: 2px 8px;
        border-radius: 999px;
        width: fit-content;
      }

      /* Status Badges */
      .status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        padding: 4px 8px;
        border-radius: 6px;
        white-space: nowrap;
      }
      .status-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
      }
      .status-confirmed {
        background: #dcfce7;
        color: #15803d;
      }
      .status-confirmed .status-dot { background: #15803d; }
      .status-waiting {
        background: #fef3c7;
        color: #b45309;
      }
      .status-waiting .status-dot { background: #d97706; }
      .status-completed {
        background: #e0f2fe;
        color: #0369a1;
      }
      .status-completed .status-dot { background: #0284c7; }
      .status-cancelled {
        background: #fee2e2;
        color: #b91c1c;
      }
      .status-cancelled .status-dot { background: #dc2626; }
      .status-rescheduled {
        background: #ede9fe;
        color: #6d28d9;
      }
      .status-rescheduled .status-dot { background: #7c3aed; }
      .appt-resched-badge {
        display: inline-flex;
        align-items: center;
        padding: 2px 8px;
        border-radius: 999px;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.3;
        background: #fef3c7;
        color: #92400e;
        border: 1px solid #fde68a;
        white-space: nowrap;
      }
      .appt-visit-badge {
        display: inline-flex;
        align-items: center;
        padding: 1px 6px;
        border-radius: 4px;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.35;
        white-space: nowrap;
      }
      .appt-visit-badge.is-initial {
        background: #f1f5f9;
        color: #334155;
        border: 1px solid #e2e8f0;
      }
      .appt-visit-badge.is-followup {
        background: #e0f2fe;
        color: #075985;
        border: 1px solid #bae6fd;
      }
      .appt-resched-note {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-size: 0.72rem;
        font-weight: 600;
        color: #92400e;
        margin-top: 2px;
      }

      .btn-outline-sm {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 12px;
        border-radius: 8px;
        border: 1px solid var(--border-color);
        background: #ffffff;
        color: var(--text-primary);
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s ease;
      }
      .btn-outline-sm:hover {
        border-color: var(--brand-green);
        color: var(--brand-green);
        background: var(--brand-green-light);
      }
      .settings-avatar-preview {
        width: 72px;
        height: 72px;
        border-radius: 50%;
        background: #15803d;
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 1.05rem;
        overflow: hidden;
        flex-shrink: 0;
        border: 2px solid #bbf7d0;
        padding: 0;
        font-family: inherit;
        appearance: none;
        cursor: default;
        line-height: 1;
      }
      .settings-avatar-preview.has-photo {
        cursor: zoom-in;
        background: #f8fafc;
      }
      .settings-avatar-preview.has-photo:hover {
        border-color: #15803d;
      }
      .settings-avatar-preview:focus-visible,
      .avatar-view-close:focus-visible {
        outline: 2px solid #15803d;
        outline-offset: 3px;
      }
      .settings-avatar-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-top: 8px;
        flex-wrap: wrap;
      }
      .settings-avatar-actions .btn-outline-sm {
        min-height: 44px;
        padding: 0 14px;
      }
      #avatarViewModal.modal-backdrop {
        background: rgba(15, 23, 42, 0.72);
        backdrop-filter: blur(8px);
      }
      @keyframes avatarViewIn {
        from { opacity: 0; transform: translateY(8px) scale(0.97); }
        to { opacity: 1; transform: translateY(0) scale(1); }
      }
      .avatar-view-dialog {
        max-width: 480px;
        border-radius: 20px;
        border: 1px solid rgba(15, 23, 42, 0.08);
        box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.38);
        animation: avatarViewIn 0.18s cubic-bezier(0.16, 1, 0.3, 1);
      }
      .avatar-view-head {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid var(--border-light);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        background: #ffffff;
      }
      .avatar-view-meta {
        min-width: 0;
      }
      .avatar-view-meta h3 {
        font-size: 1rem;
        font-weight: 700;
        color: var(--text-primary);
        line-height: 1.3;
        overflow-wrap: anywhere;
      }
      .avatar-view-sub {
        font-size: 0.78rem;
        color: var(--text-secondary);
        margin-top: 2px;
        font-variant-numeric: tabular-nums;
      }
      .avatar-view-body {
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px;
        background: radial-gradient(circle at 50% 35%, #1e293b 0%, #0f172a 100%);
        min-height: 240px;
        max-height: 66dvh;
        overflow: hidden;
      }
      .avatar-view-body img {
        width: auto;
        max-width: 100%;
        height: auto;
        max-height: min(58dvh, 440px);
        object-fit: contain;
        border-radius: 12px;
        display: block;
        background: transparent;
        box-shadow: 0 14px 36px rgba(0, 0, 0, 0.45);
        border: 1px solid rgba(255, 255, 255, 0.14);
      }
      .avatar-view-close {
        min-width: 44px;
        min-height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 10px;
        color: #475569;
        transition: background-color 0.15s ease, color 0.15s ease;
        flex-shrink: 0;
      }
      .avatar-view-close:hover {
        background: #f1f5f9;
        color: #0f172a;
      }
      .avatar-view-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        padding: 12px 18px;
        background: #ffffff;
        border-top: 1px solid var(--border-light);
      }
      .avatar-view-foot-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
      }
      .avatar-view-foot .btn-outline-sm {
        min-height: 40px;
        padding: 0 14px;
      }
      .avatar-view-foot .btn-avatar-danger {
        color: #b91c1c;
        border-color: #fecaca;
        background: #fff;
      }
      .avatar-view-foot .btn-avatar-danger:hover {
        background: #fef2f2;
        border-color: #f87171;
        color: #991b1b;
      }
      .pw-strength-wrap {
        margin-top: 8px;
        display: flex;
        flex-direction: column;
        gap: 6px;
      }
      .pw-strength-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        min-height: 22px;
      }
      .pw-strength-caption {
        font-size: 0.72rem;
        font-weight: 500;
        color: #64748b;
      }
      .pw-strength-label {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-size: 0.72rem;
        font-weight: 600;
        color: #64748b;
        line-height: 1.3;
        transition: color 0.18s ease, background-color 0.18s ease, border-color 0.18s ease;
      }
      .pw-strength-check {
        display: none;
        flex-shrink: 0;
      }
      .pw-strength-bars {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 5px;
        height: 5px;
      }
      .pw-strength-seg {
        border-radius: 999px;
        background: #e2e8f0;
        transition: background-color 0.2s ease;
      }
      .pw-strength-wrap[data-level="1"] .pw-strength-label { color: #b91c1c; }
      .pw-strength-wrap[data-level="1"] .pw-strength-seg:nth-child(-n+1) { background: #dc2626; }
      .pw-strength-wrap[data-level="2"] .pw-strength-label { color: #b45309; }
      .pw-strength-wrap[data-level="2"] .pw-strength-seg:nth-child(-n+2) { background: #d97706; }
      .pw-strength-wrap[data-level="3"] .pw-strength-label { color: #0369a1; }
      .pw-strength-wrap[data-level="3"] .pw-strength-seg:nth-child(-n+3) { background: #0284c7; }
      .pw-strength-wrap[data-level="4"] .pw-strength-label {
        color: #166534;
        background: #dcfce7;
        border: 1px solid #bbf7d0;
        border-radius: 999px;
        padding: 1px 8px;
      }
      .pw-strength-wrap[data-level="4"] .pw-strength-check { display: inline-block; }
      .pw-strength-wrap[data-level="4"] .pw-strength-seg { background: #15803d; }
      .pw-policy-list {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
        margin-top: 6px;
      }
      .pw-rule {
        font-size: 0.7rem;
        font-weight: 500;
        color: #64748b;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        border-radius: 999px;
        padding: 2px 8px;
        line-height: 1.3;
        transition: color 0.16s ease, background-color 0.16s ease, border-color 0.16s ease;
      }
      .pw-rule.is-met {
        color: #166534;
        background: #f3f7f4;
        border-color: #bbf7d0;
      }
      @media (prefers-reduced-motion: reduce) {
        .avatar-view-dialog,
        .avatar-view-close,
        .pw-rule,
        .pw-strength-label,
        .pw-strength-seg {
          animation: none;
          transition: none;
        }
      }

      /* ── Appointments Workspace (Clean, Minimal Clinical Table Layout) ── */
      .appt-schedule-col {
        display: flex;
        flex-direction: column;
        gap: 4px;
        min-width: 0;
      }

      .appt-sched-line {
        display: block;
        font-size: 0.875rem;
        color: #1e293b;
        font-weight: 500;
        line-height: 1.4;
        font-variant-numeric: tabular-nums;
      }

      .appt-sched-sub {
        display: block;
        font-size: 0.8125rem;
        color: #475569;
        font-weight: 500;
        line-height: 1.45;
      }

      .appt-sched-line svg,
      .appt-sched-sub svg {
        color: #64748b;
        flex-shrink: 0;
        margin-right: 6px;
        vertical-align: -2px;
      }

      .appt-status-col {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: 6px;
        flex-wrap: nowrap;
        white-space: nowrap;
        flex-shrink: 0;
      }

      .row-actions-btn {
        width: 44px;
        height: 44px;
        border-radius: 8px;
        border: 1px solid transparent;
        background: #f8fafc;
        color: #0f172a;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        transition: background 0.15s ease, border-color 0.15s ease;
      }
      .row-actions-btn:hover,
      .row-actions-btn[aria-expanded="true"] {
        background: #f1f5f9;
        border-color: #e2e8f0;
      }
      .row-actions-btn:focus-visible {
        outline: 2px solid var(--brand-green);
        outline-offset: 2px;
      }

      .row-action-menu {
        position: fixed;
        z-index: 10020;
        min-width: 168px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.12);
        padding: 6px;
        display: none;
        flex-direction: column;
        gap: 2px;
      }
      .row-action-menu.open {
        display: flex;
      }
      .row-action-item {
        width: 100%;
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 9px 11px;
        border: none;
        border-radius: 8px;
        background: transparent;
        color: #0f172a;
        font-family: inherit;
        font-size: 0.84rem;
        font-weight: 600;
        text-align: left;
        cursor: pointer;
        transition: background 0.12s ease;
      }
      .row-action-item:hover {
        background: #f1f5f9;
      }
      .row-action-item svg {
        color: #64748b;
        flex-shrink: 0;
      }
      .row-action-item.is-danger {
        color: #b91c1c;
      }
      .row-action-item.is-danger svg {
        color: #dc2626;
      }
      .row-action-item.is-danger:hover {
        background: #fef2f2;
      }
      .cancel-modal-actions {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 16px;
      }
      .cancel-keep-btn {
        padding: 10px 16px;
        border-radius: 10px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        font-family: inherit;
        font-size: 0.86rem;
        font-weight: 600;
        cursor: pointer;
      }
      .cancel-keep-btn:hover {
        background: #f8fafc;
      }
      .cancel-confirm-btn {
        padding: 10px 16px;
        border-radius: 10px;
        border: none;
        background: #dc2626;
        color: #ffffff;
        font-family: inherit;
        font-size: 0.86rem;
        font-weight: 600;
        cursor: pointer;
      }
      .cancel-confirm-btn:hover {
        background: #b91c1c;
      }
      .cancel-confirm-btn:disabled {
        opacity: 0.6;
        cursor: not-allowed;
      }

      .visually-hidden {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
      }
      .visit-table-scroll {
        width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
      }
      .visit-table {
        width: 100%;
        border-collapse: collapse;
        background: #ffffff;
        table-layout: auto;
      }
      .visit-table caption {
        caption-side: top;
      }
      .visit-table thead th {
        padding: 12px 16px;
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        text-align: left;
        font-size: 0.78rem;
        font-weight: 700;
        letter-spacing: 0.02em;
        text-transform: uppercase;
        color: #475569;
        vertical-align: middle;
        white-space: nowrap;
      }
      #apptVisitTable thead th:not(.col-actions) {
        padding: 0 16px;
      }
      .visit-table thead th.col-consult { min-width: 220px; }
      .visit-table thead th.col-schedule { min-width: 210px; }
      .visit-table thead th.col-status { text-align: left; padding-right: 16px; }
      .visit-table thead th.col-actions { min-width: 120px; text-align: right; white-space: nowrap; padding-left: 16px; }
      .th-sort {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 44px;
        padding: 0 2px;
        border: 0;
        background: transparent;
        color: inherit;
        font: inherit;
        cursor: pointer;
        border-radius: 6px;
      }
      .th-sort:hover {
        color: #0f172a;
      }
      .th-sort:focus-visible {
        outline: 2px solid #15803d;
        outline-offset: 2px;
      }
      .sort-mark {
        width: 14px;
        height: 14px;
        flex-shrink: 0;
        color: #64748b;
      }
      .visit-table thead th[aria-sort="ascending"] .sort-down,
      .visit-table thead th[aria-sort="descending"] .sort-up {
        opacity: 0.28;
      }
      .visit-table thead th[aria-sort="ascending"] .sort-mark,
      .visit-table thead th[aria-sort="descending"] .sort-mark {
        color: #15803d;
      }
      #dashUpcomingList tr.visit-row,
      #fullApptsList tr.visit-row {
        display: table-row;
      }
      #dashUpcomingList tr.visit-row > td,
      #fullApptsList tr.visit-row > td {
        display: table-cell;
        vertical-align: middle;
        padding: 14px 16px;
        border-bottom: 1px solid #e7edf3;
        background: #ffffff;
        transition: background-color 0.14s ease;
      }
      #dashUpcomingList tr.visit-row:last-child > td,
      #fullApptsList tr.visit-row:last-child > td {
        border-bottom: none;
      }
      #dashUpcomingList tr.visit-row:hover > td,
      #fullApptsList tr.visit-row:hover > td {
        background: #f8fafc;
      }
      #dashUpcomingList td.col-status,
      #fullApptsList td.col-status {
        text-align: left;
        white-space: nowrap;
        padding-right: 16px;
      }
      #dashUpcomingList td.col-actions,
      #fullApptsList td.col-actions {
        text-align: right;
        white-space: nowrap;
        min-width: 120px;
        padding-left: 16px;
      }
      .appt-actions-cell {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        flex-wrap: nowrap;
        gap: 6px;
        white-space: nowrap;
      }
      .visit-table.is-empty thead {
        display: none;
      }
      .visit-empty-row td {
        padding: 8px 16px 20px;
      }
      .appt-sort-field {
        display: none;
      }
      .field-label {
        font-size: 0.75rem;
        font-weight: 600;
        color: #475569;
        line-height: 1.3;
      }
      @media (prefers-reduced-motion: reduce) {
        #dashUpcomingList tr.visit-row > td,
        #fullApptsList tr.visit-row > td,
        .th-sort {
          transition: none;
        }
      }

      @media (min-width: 769px) {
      #view-appointments .view-header {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
        margin-bottom: 0.25rem;
      }
      #view-appointments .view-header h1 {
        font-family: inherit;
        font-size: 1.375rem;
        font-weight: 600;
        letter-spacing: -0.011em;
        line-height: 1.25;
        color: #0f172a;
      }
      #view-appointments .view-header p {
        font-size: 0.9375rem;
        color: #475569;
        margin-top: 4px;
        line-height: 1.5;
      }
      #view-appointments .btn-primary-action {
        height: 40px;
        padding: 0 18px;
        border-radius: 10px;
        font-size: 0.84rem;
        font-weight: 600;
        box-shadow: 0 1px 2px rgba(21, 128, 61, 0.22);
      }

      .appt-workspace-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        overflow: hidden;
      }

      #view-appointments .toolbar-row {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: 0;
      }

      .appt-panel-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        padding: 0 20px;
        border-bottom: 1px solid #e2e8f0;
        background: #ffffff;
        flex-wrap: wrap;
      }

      #view-appointments .filter-pills-row {
        display: inline-flex;
        align-items: center;
        gap: 20px;
        background: transparent;
        padding: 0;
        border-radius: 0;
      }

      #view-appointments .filter-pill {
        position: relative;
        padding: 14px 2px;
        border-radius: 0;
        border: none;
        border-bottom: 2px solid transparent;
        margin-bottom: -1px;
        background: transparent;
        font-size: 0.84rem;
        font-weight: 600;
        color: #64748b;
        cursor: pointer;
        transition: color 0.16s ease, border-color 0.16s ease;
      }

      #view-appointments .filter-pill:hover {
        color: #0f172a;
        background: transparent;
      }

      #view-appointments .filter-pill.active {
        background: transparent;
        color: #15803d;
        border-bottom-color: #15803d;
        font-weight: 700;
        box-shadow: none;
      }

      .appt-filter-strip {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 20px;
        background: #f8fafc;
        border-bottom: 1px solid #f1f5f9;
        flex-wrap: wrap;
      }

      #view-appointments .search-input-wrap {
        position: relative;
        flex: 1;
        min-width: 0;
        max-width: none;
      }

      #view-appointments .search-input-wrap svg {
        position: absolute;
        left: 11px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        pointer-events: none;
      }

      #view-appointments .search-input-wrap input {
        width: 100%;
        height: 40px;
        padding: 0 12px 0 34px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #0f172a;
        font-size: 0.875rem;
        font-family: inherit;
        outline: none;
        transition: border-color 0.16s ease, box-shadow 0.16s ease;
      }

      #view-appointments .search-input-wrap input::placeholder {
        color: #94a3b8;
      }

      #view-appointments .search-input-wrap input:focus {
        border-color: var(--brand-green);
        box-shadow: 0 0 0 3px rgba(21, 128, 61, 0.08);
      }

      #view-appointments .toolbar-controls {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
      }

      #view-appointments .date-range-filter-wrap {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: transparent;
        border: none;
        padding: 0;
        box-shadow: none;
        flex-wrap: wrap;
      }

      .appt-date-pill {
        display: inline-flex;
        align-items: center;
        height: 36px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 0 10px;
        gap: 8px;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
      }

      .appt-date-pill:focus-within {
        border-color: var(--brand-green);
        box-shadow: 0 0 0 3px rgba(21, 128, 61, 0.08);
      }

      #view-appointments .date-filter-field {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: transparent;
        border: none;
        border-radius: 0;
        padding: 0;
        height: auto;
      }

      #view-appointments .date-filter-label {
        font-size: 0.75rem;
        font-weight: 600;
        text-transform: none;
        color: #475569;
        letter-spacing: 0;
      }

      #view-appointments .date-filter-field input[type="date"] {
        border: none;
        background: transparent;
        font-size: 0.8rem;
        color: #334155;
        font-family: inherit;
        outline: none;
        padding: 0;
        cursor: text;
      }

      #view-appointments .date-range-sep {
        width: 1px;
        height: 16px;
        background: #e2e8f0;
        font-size: 0;
        color: transparent;
        user-select: none;
      }

      #view-appointments .btn-apply-date {
        height: 36px;
        padding: 0 13px;
        border-radius: 8px;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        color: #0f172a;
        font-size: 0.79rem;
        font-weight: 600;
      }

      #view-appointments .btn-apply-date:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
        color: #0f172a;
      }

      #view-appointments .btn-refresh-date {
        width: 36px;
        height: 36px;
        padding: 0;
        justify-content: center;
        border-radius: 8px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        color: #64748b;
      }

      #view-appointments .btn-refresh-date span {
        display: none;
      }
        background: #ffffff;
        border: 1px solid #e2e8f0;
        color: #64748b;
        font-size: 0.76rem;
        font-weight: 600;
      }

      #view-appointments .btn-refresh-date:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
        color: #0f172a;
      }

      .appt-count-meta {
        font-size: 0.8125rem;
        font-weight: 500;
        color: #475569;
        font-variant-numeric: tabular-nums;
        line-height: 1.4;
      }

      .appt-search-block {
        display: flex;
        align-items: center;
        gap: 8px;
        flex: 1;
        min-width: 240px;
        max-width: 380px;
      }

      #view-appointments .section-card {
        background: transparent;
        border: none;
        border-radius: 0;
        padding: 0;
        box-shadow: none;
      }

      #fullApptsList .appt-info-left,
      #dashUpcomingList .appt-info-left {
        align-items: center;
        gap: 12px;
      }

      #fullApptsList .empty-state-box,
      #dashUpcomingList .empty-state-box {
        padding: 2.5rem 1.5rem;
      }
      }

      /* ── Shared Date / View Header / Filter Pills Defaults ── */
      .toolbar-controls {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
      }
      .date-range-filter-wrap {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #ffffff;
        border: 1px solid var(--border-color);
        border-radius: 10px;
        padding: 4px 8px;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
      }
      .date-filter-field {
        display: inline-flex;
        align-items: center;
        gap: 5px;
      }
      .date-filter-label {
        font-size: 0.75rem;
        font-weight: 600;
        text-transform: none;
        color: #475569;
        letter-spacing: 0;
      }
      .date-filter-field input[type="date"] {
        border: none;
        background: transparent;
        font-size: 0.82rem;
        color: var(--text-primary);
        font-family: inherit;
        outline: none;
        padding: 3px 2px;
        cursor: text;
      }
      .date-range-sep {
        font-size: 0.8rem;
        color: var(--text-muted);
        user-select: none;
      }
      .btn-apply-date {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        background: var(--brand-green);
        border: 1px solid var(--brand-green);
        border-radius: 7px;
        padding: 4px 9px;
        font-size: 0.74rem;
        font-weight: 700;
        color: #ffffff;
        cursor: pointer;
        transition: all 0.16s ease;
      }
      .btn-apply-date:hover {
        background: #15803d;
        border-color: #15803d;
      }
      .btn-refresh-date {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        border-radius: 7px;
        padding: 4px 8px;
        font-size: 0.74rem;
        font-weight: 700;
        color: #475569;
        cursor: pointer;
        transition: all 0.16s ease;
      }
      .btn-refresh-date:hover {
        background: #e2e8f0;
        color: var(--text-primary);
      }
      .btn-refresh-date.active {
        background: #dcfce7;
        border-color: #86efac;
        color: #15803d;
      }
      .btn-refresh-date.spinning svg {
        animation: spin-refresh 0.5s ease-in-out;
      }
      @keyframes spin-refresh {
        100% { transform: rotate(360deg); }
      }

      /* â”€â”€ View Header & Filter Pills â”€â”€ */
      .view-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
      }
      .view-header h1 {
        font-family: inherit;
        font-size: 1.375rem;
        font-weight: 600;
        letter-spacing: -0.011em;
        line-height: 1.25;
        color: #0f172a;
      }
      .view-header > div:first-child {
        flex: 1 1 320px;
        min-width: 0;
      }
      .view-header p {
        font-size: 0.9375rem;
        color: #475569;
        margin-top: 4px;
        line-height: 1.5;
        max-width: 56rem;
        text-wrap: pretty;
      }
      .btn-primary-action {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: var(--brand-green);
        color: #ffffff;
        font-size: 0.86rem;
        font-weight: 700;
        padding: 0.62rem 1.25rem;
        border-radius: 10px;
        text-decoration: none;
        border: 1px solid var(--brand-green);
        cursor: pointer;
        transition: all 0.15s ease;
      }
      .teleconsult-join-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-top: 6px;
        padding: 5px 11px;
        border-radius: 8px;
        background: #15803d;
        color: #ffffff;
        font-size: 0.75rem;
        font-weight: 700;
        text-decoration: none;
        width: fit-content;
        transition: background-color 0.15s ease;
      }
      .teleconsult-join-btn:hover {
        background: #166534;
      }
      .teleconsult-join-btn:focus-visible {
        outline: 2px solid #15803d;
        outline-offset: 2px;
      }
      .teleconsult-session-note {
        display: block;
        margin-top: 4px;
        font-size: 0.74rem;
        color: #475569;
        line-height: 1.4;
      }
      .followup-meta-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        margin-top: 4px;
        padding: 3px 9px;
        border-radius: 999px;
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        color: #15803d;
        font-size: 0.73rem;
        font-weight: 700;
        width: fit-content;
      }
      .followup-slip-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 36px;
        height: 36px;
        padding: 0;
        border-radius: 9px;
        border: 1px solid #bbf7d0;
        background: #f0fdf4;
        color: #15803d;
        cursor: pointer;
        flex-shrink: 0;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
      }
      .followup-slip-btn:hover {
        background: #15803d;
        border-color: #15803d;
        color: #ffffff;
      }
      .followup-slip-btn:focus-visible {
        outline: 2px solid #15803d;
        outline-offset: 2px;
      }
      #dashFollowUpsList {
        gap: 8px;
      }
      #dashFollowUpsList.is-scrollable {
        max-height: 280px;
        overflow-y: auto;
        scrollbar-width: none;
        -ms-overflow-style: none;
        padding-right: 0;
      }
      #dashFollowUpsList.is-scrollable::-webkit-scrollbar {
        display: none;
      }
      #dashFollowUpsList .item-row {
        padding: 10px 14px;
      }
      .dash-followups-toggle {
        margin-top: 10px;
        width: 100%;
        min-height: 36px;
        border-radius: 9px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 0.14s ease, border-color 0.14s ease, color 0.14s ease;
      }
      .dash-followups-toggle:hover {
        background: #f0fdf4;
        border-color: #bbf7d0;
        color: #15803d;
      }
      .dash-followups-toggle:focus-visible {
        outline: 2px solid #15803d;
        outline-offset: 2px;
      }
      .inquiry-list {
        display: flex;
        flex-direction: column;
      }
      .inquiry-row {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        padding: 16px 20px;
        border-bottom: 1px solid var(--border-light);
        transition: background-color 0.14s ease;
      }
      .inquiry-row:last-child {
        border-bottom: none;
      }
      .inquiry-row:hover {
        background: #fafcff;
      }
      .inquiry-main {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        min-width: 0;
        flex: 1;
      }
      .inquiry-body {
        min-width: 0;
        flex: 1;
      }
      .inquiry-question {
        margin-top: 6px;
        font-size: 0.86rem;
        line-height: 1.5;
        color: #334155;
        overflow-wrap: anywhere;
      }
      .inquiry-response {
        margin-top: 10px;
        padding: 10px 12px;
        border-radius: 9px;
        background: #f0fdf4;
        border: 1px solid #dcfce7;
      }
      .inquiry-response-label {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #15803d;
      }
      .inquiry-response-text {
        margin-top: 3px;
        font-size: 0.82rem;
        line-height: 1.48;
        color: #14532d;
        overflow-wrap: anywhere;
      }
      .inquiry-response-meta {
        margin-top: 4px;
        font-size: 0.72rem;
        color: #166534;
        opacity: 0.85;
      }
      .inquiry-side {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 6px;
        flex-shrink: 0;
      }
      .inquiry-sub-meta {
        font-size: 0.74rem;
        color: var(--text-muted);
        white-space: nowrap;
      }
      .inquiry-row.is-clickable {
        cursor: pointer;
      }
      .inquiry-row.is-unread {
        background: #f8fdf9;
      }
      .inquiry-unread-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 2px 8px;
        border-radius: 999px;
        background: #dcfce7;
        border: 1px solid #86efac;
        color: #166534;
        font-size: 0.7rem;
        font-weight: 700;
        white-space: nowrap;
      }
      .inquiry-unread-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #16a34a;
      }
      .inquiry-dept-pill {
        display: inline-flex;
        align-items: center;
        padding: 2px 8px;
        border-radius: 6px;
        background: #f1f5f9;
        color: #334155;
        font-size: 0.72rem;
        font-weight: 600;
        white-space: nowrap;
      }
      .inquiry-disclaimer {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 11px 14px;
        border-radius: 10px;
        background: #fffbeb;
        border: 1px solid #fde68a;
        color: #92400e;
        font-size: 0.81rem;
        line-height: 1.45;
        margin-bottom: 14px;
      }
      .inquiry-disclaimer svg {
        flex-shrink: 0;
        margin-top: 2px;
      }
      .inquiry-limit-banner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 14px;
        border-radius: 10px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #475569;
        font-size: 0.8rem;
        margin-bottom: 12px;
      }
      .inquiry-limit-banner.is-full {
        background: #fef2f2;
        border-color: #fecaca;
        color: #991b1b;
      }
      .inq-thread-dialog {
        max-width: 680px;
        width: calc(100% - 24px);
        max-height: min(90vh, 760px);
        display: flex;
        flex-direction: column;
        overflow: hidden;
      }
      .inq-thread-meta {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        margin-top: 4px;
      }
      .inq-thread-scroll {
        flex: 1 1 auto;
        overflow-y: auto;
        padding: 18px 20px;
        background-color: #f8fafc;
        background-image:
          linear-gradient(180deg, rgba(248, 250, 252, 0.91) 0%, rgba(240, 253, 244, 0.88) 100%),
          url('/sdn/public/assets/mmwgh_logo.png');
        background-repeat: no-repeat;
        background-position: center center;
        background-size: cover, 168px auto;
        display: flex;
        flex-direction: column;
        gap: 12px;
        min-height: 240px;
        max-height: 46vh;
      }
      .inq-msg-row {
        display: flex;
        flex-direction: column;
        max-width: 86%;
      }
      .inq-msg-row.is-patient {
        align-self: flex-end;
        align-items: flex-end;
      }
      .inq-msg-row.is-staff {
        align-self: flex-start;
        align-items: flex-start;
      }
      .inq-msg-row.is-system {
        align-self: center;
        align-items: center;
        max-width: 100%;
      }
      .inq-msg-bubble {
        padding: 10px 13px;
        border-radius: 12px;
        font-size: 0.85rem;
        line-height: 1.5;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
      }
      .inq-msg-row.is-patient .inq-msg-bubble {
        background: #15803d;
        color: #ffffff;
        border-bottom-right-radius: 4px;
      }
      .inq-msg-row.is-staff .inq-msg-bubble {
        background: #ffffff;
        color: #0f172a;
        border: 1px solid #e2e8f0;
        border-bottom-left-radius: 4px;
      }
      .inq-msg-row.is-system .inq-msg-bubble {
        background: #e2e8f0;
        color: #475569;
        font-size: 0.74rem;
        padding: 4px 11px;
        border-radius: 999px;
      }
      .inq-msg-meta {
        margin-top: 4px;
        font-size: 0.7rem;
        color: #64748b;
      }
      .inq-book-cta-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        padding: 11px 20px;
        background: #f0fdf4;
        border-top: 1px solid #dcfce7;
        border-bottom: 1px solid #e2e8f0;
        font-size: 0.81rem;
        color: #14532d;
      }
      .inq-reply-box {
        padding: 14px 20px 16px;
        background: #ffffff;
        border-top: 1px solid #e2e8f0;
        display: flex;
        flex-direction: column;
        gap: 10px;
      }
      .inq-reply-box textarea,
      #createInquiryModal textarea {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 9px;
        font-family: inherit;
        font-size: 0.86rem;
        color: #0f172a;
        resize: vertical;
        min-height: 76px;
        outline: none;
      }
      .inq-reply-box textarea:focus,
      #createInquiryModal textarea:focus {
        border-color: #15803d;
        box-shadow: 0 0 0 3px rgba(21, 128, 61, 0.12);
      }
      .inq-reply-actions {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
      }
      .inq-closed-bar {
        padding: 13px 20px;
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        text-align: center;
        font-size: 0.81rem;
        color: #64748b;
      }
      @media (max-width: 720px) {
        #followUpsPageList .item-row,
        #dashFollowUpsList .item-row {
          flex-direction: column;
          align-items: stretch;
          gap: 10px;
        }
        #followUpsPageList .appt-status-col,
        #dashFollowUpsList .appt-status-col {
          justify-content: flex-end;
        }
        .inquiry-row {
          flex-direction: column;
          gap: 10px;
          padding: 14px 16px;
        }
        .inquiry-side {
          width: 100%;
          flex-direction: row;
          align-items: center;
          justify-content: space-between;
          padding-left: 58px;
        }
      }
      .btn-primary-action:hover {
        background: var(--brand-green-hover);
      }

      .toolbar-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
      }
      .filter-pills-row {
        display: flex;
        align-items: center;
        gap: 18px;
        flex-wrap: nowrap;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        border-bottom: 1px solid #e2e8f0;
        scrollbar-width: none;
      }
      .filter-pills-row::-webkit-scrollbar {
        display: none;
      }
      .filter-pill {
        position: relative;
        padding: 12px 2px;
        border-radius: 0;
        border: none;
        border-bottom: 2px solid transparent;
        margin-bottom: -1px;
        background: transparent;
        font-size: 0.84rem;
        font-weight: 600;
        color: #64748b;
        cursor: pointer;
        white-space: nowrap;
        flex-shrink: 0;
        font-variant-numeric: tabular-nums;
        transition: color 0.16s ease, border-color 0.16s ease;
      }
      .filter-pill:hover {
        background: transparent;
        color: var(--text-primary);
      }
      .filter-pill.active {
        background: transparent;
        border-bottom-color: var(--brand-green);
        color: var(--brand-green);
        font-weight: 700;
      }
      .search-input-wrap {
        position: relative;
        min-width: 250px;
      }
      .search-input-wrap svg {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--text-muted);
      }
      .search-input-wrap input {
        width: 100%;
        padding: 8px 12px 8px 34px;
        border-radius: 10px;
        border: 1px solid var(--border-color);
        background: #ffffff;
        font-size: 0.85rem;
        outline: none;
      }
      .search-input-wrap input:focus {
        border-color: var(--brand-green);
      }

      /* â”€â”€ Settings View â”€â”€ */
      .settings-card {
        background: #ffffff;
        border: 1px solid var(--border-color);
        border-radius: 14px;
        padding: 1.5rem;
        display: flex;
        flex-direction: column;
        gap: 1.2rem;
      }
      .settings-card-title {
        font-size: 0.98rem;
        font-weight: 700;
        color: var(--text-primary);
      }
      .settings-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1.15rem 1.4rem;
      }
      .settings-field {
        display: flex;
        flex-direction: column;
        gap: 6px;
      }
      .settings-field label {
        font-size: 0.8rem;
        font-weight: 600;
        color: var(--text-secondary);
      }
      .settings-input, .settings-select {
        background: #f8fafc;
        border: 1px solid #cbd5e1;
        color: #1e293b;
        padding: 10px 14px;
        border-radius: 9px;
        font-size: 0.9rem;
        font-family: inherit;
        outline: none;
        width: 100%;
      }
      .settings-input:focus, .settings-select:focus {
        background: #ffffff;
        border-color: var(--brand-green);
      }
      .settings-input[readonly] {
        caret-color: transparent;
        cursor: default;
        user-select: none;
        background: #f8fafc;
        color: #475569;
      }
      .settings-input[readonly]:focus {
        background: #f8fafc;
        border-color: #cbd5e1;
        box-shadow: none;
        outline: none;
      }
      .settings-readonly-note {
        margin: 14px 0 0;
        font-size: 0.78rem;
        color: #64748b;
        line-height: 1.45;
      }
      .settings-save-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        background: var(--brand-green);
        color: #ffffff;
        border: 1px solid var(--brand-green);
        font-size: 0.86rem;
        font-weight: 700;
        cursor: pointer;
        padding: 0.65rem 1.4rem;
        border-radius: 9px;
        transition: all 0.16s ease;
      }
      .settings-save-btn:hover {
        background: var(--brand-green-hover);
      }
      #btnSubmitPw {
        background: #2563eb;
        border-color: #2563eb;
      }
      #btnSubmitPw:hover {
        background: #1d4ed8;
        border-color: #1d4ed8;
      }
      .settings-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0.85rem 0;
        border-bottom: 1px solid var(--border-light);
      }
      .settings-row:last-child {
        border-bottom: none;
        padding-bottom: 0;
      }
      .settings-row-text {
        display: flex;
        flex-direction: column;
        gap: 2px;
      }
      .settings-row-title {
        font-size: 0.9rem;
        font-weight: 700;
        color: var(--text-primary);
      }
      .settings-row-desc {
        font-size: 0.8rem;
        color: var(--text-secondary);
      }

      .toggle-switch {
        position: relative;
        width: 44px;
        height: 24px;
        border-radius: 999px;
        background: var(--brand-green);
        cursor: pointer;
        transition: background 0.2s;
      }
      .toggle-switch.off {
        background: #cbd5e1;
      }
      .toggle-switch-circle {
        position: absolute;
        top: 3px;
        right: 3px;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: #ffffff;
        transition: transform 0.2s;
      }
      .toggle-switch.off .toggle-switch-circle {
        transform: translateX(-20px);
      }

      .otp-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        margin-left: 8px;
        padding: 2px 8px;
        border-radius: 999px;
        font-size: 0.7rem;
        font-weight: 600;
        vertical-align: middle;
        background: #f1f5f9;
        color: #475569;
        border: 1px solid #e2e8f0;
      }
      .otp-status-pill.is-enabled {
        background: #f0fdf4;
        color: #14532d;
        border-color: #bbf7d0;
      }

      .portal-toast {
        position: fixed;
        right: 24px;
        bottom: 24px;
        z-index: 2000;
        display: flex;
        align-items: flex-start;
        gap: 12px;
        width: max-content;
        min-width: 300px;
        max-width: 380px;
        padding: 13px 14px 15px;
        border-radius: 12px;
        background: #ffffff;
        color: #0f172a;
        border: 1px solid #e2e8f0;
        box-shadow: 0 12px 32px -4px rgba(15, 23, 42, 0.12), 0 4px 10px -2px rgba(15, 23, 42, 0.05);
        overflow: hidden;
        opacity: 0;
        transform: none;
        pointer-events: none;
        transition: none;
      }
      .portal-toast.is-visible {
        opacity: 1;
        transform: none;
        pointer-events: auto;
        transition: none;
      }
      .portal-toast-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 9px;
        flex-shrink: 0;
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        color: #14532d;
      }
      .portal-toast.is-muted .portal-toast-icon {
        background: #f8fafc;
        border-color: #e2e8f0;
        color: #475569;
      }
      .portal-toast.is-error .portal-toast-icon {
        background: #fef2f2;
        border-color: #fecaca;
        color: #dc2626;
      }
      .portal-toast-body {
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 2px;
        padding-top: 1px;
      }
      .portal-toast-title {
        font-size: 0.84rem;
        font-weight: 600;
        color: #0f172a;
        line-height: 1.3;
      }
      .portal-toast-desc {
        font-size: 0.76rem;
        font-weight: 400;
        color: #64748b;
        line-height: 1.4;
      }
      .portal-toast-close {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        margin: -3px -4px 0 0;
        border: none;
        border-radius: 7px;
        background: transparent;
        color: #94a3b8;
        cursor: pointer;
        flex-shrink: 0;
        transition: background-color 0.15s ease, color 0.15s ease;
      }
      .portal-toast-close:hover {
        background: #f1f5f9;
        color: #334155;
      }
      .portal-toast-close:focus-visible {
        outline: 2px solid #15803d;
        outline-offset: 1px;
      }
      .portal-toast-progress {
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        height: 3px;
        background: #15803d;
        transform-origin: left center;
        transform: scaleX(0);
      }
      .portal-toast.is-muted .portal-toast-progress {
        background: #94a3b8;
      }
      .portal-toast.is-error .portal-toast-progress {
        background: #dc2626;
      }
      .portal-toast.is-visible .portal-toast-progress {
        animation: portalToastDrain 3.8s linear forwards;
      }
      .portal-toast:hover .portal-toast-progress {
        animation-play-state: paused;
      }
      @keyframes portalToastDrain {
        from { transform: scaleX(1); }
        to { transform: scaleX(0); }
      }
      @media (max-width: 640px) {
        .portal-toast {
          left: 16px;
          right: 16px;
          bottom: 76px;
          width: auto;
          min-width: 0;
          max-width: none;
        }
      }
      @media (prefers-reduced-motion: reduce) {
        .portal-toast,
        .portal-toast.is-visible,
        .portal-toast-close {
          transition: none;
        }
        .portal-toast.is-visible .portal-toast-progress {
          animation: none;
          transform: scaleX(1);
        }
      }

      /* â”€â”€ Empty State Styling â”€â”€ */
      .empty-state-box {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        padding: 3rem 1.5rem;
        background: #ffffff;
        border-radius: 14px;
        border: 1px dashed #cbd5e1;
      }
      .empty-state-box.compact {
        padding: 1.75rem 1.25rem;
        border: 1px dashed #e2e8f0;
        background: #f8fafc;
      }
      .empty-state-icon {
        width: 56px;
        height: 56px;
        border-radius: 16px;
        background: var(--brand-green-light);
        border: 1px solid var(--brand-green-border);
        color: var(--brand-green);
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 0.85rem;
      }
      .empty-state-icon.blue {
        background: #f0f9ff;
        border-color: #bae6fd;
        color: #0284c7;
      }
      .empty-state-icon.amber {
        background: #fefce8;
        border-color: #fef08a;
        color: #d97706;
      }
      .empty-state-title {
        font-family: 'Outfit', sans-serif;
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--text-primary);
        margin-bottom: 5px;
      }
      .empty-state-desc {
        font-size: 0.85rem;
        color: var(--text-secondary);
        max-width: none;
        line-height: 1.5;
        margin-bottom: 1.15rem;
      }
      .empty-state-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        justify-content: center;
      }

      /* â”€â”€ Modals â”€â”€ */
      .modal-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.45);
        backdrop-filter: blur(4px);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 150;
        padding: 1.5rem;
      }
      .modal-backdrop.active {
        display: flex;
      }
      .modal-dialog {
        background: #ffffff;
        border: 1px solid var(--border-color);
        border-radius: 16px;
        width: 100%;
        max-width: 560px;
        box-shadow: 0 22px 48px rgba(0, 0, 0, 0.16);
        overflow: hidden;
      }
      .modal-top {
        padding: 1.2rem 1.5rem;
        border-bottom: 1px solid var(--border-light);
        display: flex;
        justify-content: space-between;
        align-items: center;
      }
      .modal-top h3 {
        font-size: 1.1rem;
        font-weight: 800;
      }
      .btn-close-modal {
        background: none;
        border: none;
        color: var(--text-secondary);
        font-size: 1.4rem;
        cursor: pointer;
      }
      .modal-body {
        padding: 1.4rem 1.5rem;
        max-height: 75vh;
        overflow-y: auto;
      }
      .detail-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
        margin-bottom: 1rem;
      }
      .detail-box {
        background: #f8fafc;
        border: 1px solid var(--border-color);
        border-radius: 10px;
        padding: 10px 12px;
      }
      .detail-box-label {
        font-size: 0.68rem;
        font-weight: 700;
        color: var(--text-secondary);
        text-transform: uppercase;
        margin-bottom: 3px;
      }
      .detail-box-val {
        font-size: 0.88rem;
        font-weight: 700;
        color: var(--text-primary);
      }

      .pw-input-wrap {
        position: relative;
      }
      .pw-eye-btn {
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        color: #64748b;
        cursor: pointer;
        display: flex;
        align-items: center;
      }

      @media (min-width: 769px) {
        #view-dashboard.active {
          display: flex;
          flex-direction: column;
          gap: 1.25rem;
        }
        #view-dashboard .hero-banner {
          order: 1;
          padding: 1.45rem 1.75rem;
          flex-wrap: wrap;
          align-items: center;
        }
        #view-dashboard .hero-banner-left {
          flex: 1 1 18rem;
          min-width: 0;
          max-width: 100%;
        }
        #view-dashboard .hero-banner h1,
        #view-dashboard .hero-banner p {
          white-space: normal;
        }
        #view-dashboard .hero-actions {
          flex: 0 0 auto;
          margin-left: auto;
        }
      }
      @media (min-width: 769px) {
        #view-dashboard .metrics-row {
          order: 2;
          display: grid;
          grid-template-columns: repeat(3, minmax(0, 1fr));
          gap: 1rem;
        }
        #view-dashboard .metric-card {
          padding: 1.15rem 1.25rem;
          border-radius: 14px;
          border: 1px solid #e2e8f0;
          box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
          transition: border-color 0.16s ease, box-shadow 0.16s ease;
        }
        #view-dashboard .metric-card:hover {
          border-color: #cbd5e1;
          box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
        }
        #view-dashboard .metric-lbl {
          font-size: 0.8125rem;
          letter-spacing: 0;
          text-transform: none;
          color: #334155;
        }
        #view-dashboard .metric-value {
          font-family: inherit;
          font-size: 1.5rem;
          font-weight: 600;
          letter-spacing: 0;
          font-variant-numeric: tabular-nums;
          margin: 6px 0 3px;
        }
        #view-dashboard .metric-sub {
          font-size: 0.8125rem;
          color: #475569;
          line-height: 1.45;
        }
        #view-dashboard .metric-icon-box {
          width: auto;
          height: auto;
          border-radius: 0;
          background: transparent;
        }
        #view-dashboard .metric-icon-box.green {
          background: transparent;
          color: #15803d;
        }
        #view-dashboard .metric-icon-box.blue {
          background: transparent;
          color: #2563eb;
        }
        #view-dashboard .metric-icon-box.amber {
          background: transparent;
          color: #475569;
        }
        #view-dashboard .content-grid {
          order: 3;
        }
        #view-dashboard .section-card {
          padding: 0;
          border-radius: 16px;
          border: 1px solid #e2e8f0;
          box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
          overflow: hidden;
        }
        #view-dashboard .section-header {
          padding: 16px 20px;
          margin-bottom: 0;
          border-bottom: 1px solid #f1f5f9;
        }
        #view-dashboard .section-title-icon {
          width: 34px;
          height: 34px;
          border-radius: 9px;
          background: #f0fdf4;
          color: #15803d;
        }
        #view-dashboard .visit-table thead th {
          padding-left: 20px;
          padding-right: 20px;
        }
        #dashUpcomingList tr.visit-row > td {
          padding: 14px 20px;
        }
      }
      @media (max-width: 1024px) {
        .metrics-row { grid-template-columns: repeat(2, 1fr); }
        .dept-cards-grid, .content-grid { grid-template-columns: 1fr; }
      }
      @media (min-width: 1025px) {
        .sidebar.is-collapsed {
          width: 80px;
          padding: 1.2rem 0.75rem;
          overflow: visible;
        }
        .sidebar.is-collapsed .sidebar-brand {
          flex-direction: column;
          justify-content: center;
          gap: 10px;
          padding: 0 0 1rem 0;
        }
        .sidebar.is-collapsed .sidebar-brand-box {
          width: 40px;
          height: 40px;
          min-width: 40px;
        }
        .sidebar.is-collapsed .sidebar-toggle-btn {
          margin-left: 0;
          width: 40px;
          height: 40px;
        }
        .sidebar.is-collapsed .sidebar-toggle-btn svg {
          transform: rotate(180deg);
        }
        .sidebar.is-collapsed .brand-text-block,
        .sidebar.is-collapsed .sidebar-section-lbl,
        .sidebar.is-collapsed .sidebar-help-card,
        .sidebar.is-collapsed .nav-link-left > span {
          display: none;
        }
        .sidebar.is-collapsed .sidebar-nav {
          margin-top: 0.85rem;
          align-items: center;
          overflow: visible;
        }
        .sidebar.is-collapsed .sidebar-footer {
          align-items: center;
        }
        .sidebar.is-collapsed .nav-link {
          width: 46px;
          height: 46px;
          padding: 0;
          justify-content: center;
          position: relative;
        }
        .sidebar.is-collapsed .nav-link-left {
          gap: 0;
        }
        .sidebar.is-collapsed .nav-pill-count:not([hidden]) {
          position: absolute;
          top: 4px;
          right: 4px;
          min-width: 18px;
          height: 18px;
          padding: 0 4px;
          font-size: 0.65rem;
          display: inline-flex;
          align-items: center;
          justify-content: center;
          background: #ffffff;
          color: #15803d;
          box-shadow: 0 1px 4px rgba(0, 0, 0, 0.22);
        }
        .sidebar.is-collapsed .nav-link::after {
          content: attr(data-tooltip);
          position: absolute;
          left: calc(100% + 12px);
          top: 50%;
          transform: translateY(-50%) translateX(-4px);
          background: #0f172a;
          color: #ffffff;
          font-size: 0.78rem;
          font-weight: 600;
          padding: 6px 10px;
          border-radius: 8px;
          white-space: nowrap;
          box-shadow: 0 8px 20px rgba(15, 23, 42, 0.22);
          opacity: 0;
          pointer-events: none;
          transition: opacity 0.14s ease, transform 0.14s ease;
          z-index: 80;
        }
        .sidebar.is-collapsed .nav-link:hover::after,
        .sidebar.is-collapsed .nav-link:focus-visible::after {
          opacity: 1;
          transform: translateY(-50%) translateX(0);
        }
      }
      @media (prefers-reduced-motion: reduce) {
        .sidebar, .sidebar-toggle-btn, .sidebar-toggle-btn svg, .nav-link, .nav-link::after, .btn-hero-white, .btn-hero-outline, .btn-top-icon, .metric-card {
          transition: none;
        }
      }
      @media (max-width: 768px) {
        .app-layout { flex-direction: column; }
        .sidebar {
          width: 100%;
          height: auto;
          position: relative;
          flex-direction: row;
          align-items: center;
          padding: 0.75rem 1rem;
        }
        .sidebar-brand-box { width: 44px; height: 44px; min-width: 44px; }
        .brand-text-block, .sidebar-section-lbl, .sidebar-footer { display: none; }
        .sidebar-nav {
          flex-direction: row;
          gap: 4px;
          min-width: 0;
          overflow-x: auto;
          overflow-y: hidden;
        }
        .nav-link {
          min-height: 44px;
          white-space: nowrap;
        }
        .topbar {
          height: auto;
          min-height: 60px;
          padding: 0.75rem 1rem;
          flex-wrap: wrap;
        }
        .dashboard-canvas { padding: 1rem; max-width: 100%; }
        .detail-grid { grid-template-columns: 1fr; }
        .metrics-row, .med-specs-grid, .settings-grid { grid-template-columns: 1fr; }
      }
    </style>
      <link rel="stylesheet" href="<?= assetUrl('/sdn/assets/css/dashboard-mobile.css') ?>" />
      <link rel="stylesheet" href="<?= assetUrl('/sdn/public/css/date-input-mobile.css') ?>" />
      <script defer src="<?= assetUrl('/sdn/public/js/date-input-mobile.js') ?>"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" defer></script>
    <script src="<?= assetUrl('/sdn/public/js/btn-loading.js') ?>"></script>
    <script src="<?= assetUrl('/sdn/public/js/dialogs.js') ?>"></script>
    <script src="<?= assetUrl('/sdn/public/js/session-guard.js') ?>" data-portal="patient" data-login="/sdn/pages/patient-login.php" data-timeout-mins="<?= (int)$patientTimeoutMins ?>" data-fresh-login="<?= $patientFreshLogin ? '1' : '0' ?>"></script>
  </head>
  <body>

    <div class="app-layout" id="standalone-dashboard">
      <div class="mobile-sidebar-backdrop" id="mobileSidebarBackdrop"></div>

      <!-- ── Left Sidebar ── -->
      <aside class="sidebar" id="patientSidebar">
        <div>
          <div class="sidebar-brand">
            <div class="sidebar-brand-box">
              <img src="/sdn/public/assets/v3_lingkod_logo_green.png" alt="LINGKOD" />
            </div>
            <div class="brand-text-block">
              <span class="brand-sub" data-i18n="brand_sub">Mariveles Mental Wellness and General Hospital</span>
            </div>
            <button type="button" class="sidebar-toggle-btn" id="sidebarToggleBtn" aria-label="Collapse sidebar" aria-controls="patientSidebar" aria-expanded="true" title="Collapse sidebar">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                <line x1="9" y1="3" x2="9" y2="21"></line>
                <polyline points="15 9 12 12 15 15"></polyline>
              </svg>
            </button>
          </div>

          <nav class="sidebar-nav" aria-label="Patient portal navigation">
            <a class="nav-link active" data-tooltip="Dashboard" aria-label="Dashboard" title="Dashboard" onclick="switchView('dashboard', this)">
              <span class="nav-link-left">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect></svg>
                <span data-i18n="nav_dashboard">Dashboard</span>
              </span>
            </a>

            <a class="nav-link" data-tooltip="Appointments" aria-label="Appointments" title="Appointments" onclick="switchView('appointments', this)">
              <span class="nav-link-left">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                <span data-i18n="nav_appointments">Appointments</span>
              </span>
              <span class="nav-pill-count" id="sideApptCount" hidden>0</span>
            </a>

            <a class="nav-link" data-tooltip="Follow-up" aria-label="Follow-up" title="Follow-up" onclick="switchView('followups', this)">
              <span class="nav-link-left">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                <span data-i18n="nav_followups">Follow-up</span>
              </span>
              <span class="nav-pill-count" id="sideFollowUpCount" hidden>0</span>
            </a>

            <a class="nav-link" data-tooltip="Inquiry" aria-label="Inquiry" title="Inquiry" onclick="switchView('inquiries', this)">
              <span class="nav-link-left">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path><line x1="9" y1="9" x2="15" y2="9"></line><line x1="9" y1="13" x2="13" y2="13"></line></svg>
                <span data-i18n="nav_inquiries">Inquiry</span>
              </span>
              <span class="nav-pill-count" id="sideInquiryCount" hidden>0</span>
            </a>
          </nav>
        </div>

        <div class="sidebar-footer">
          <div class="sidebar-help-card is-clickable" role="button" tabindex="0" onclick="openDigitalIdModal()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openDigitalIdModal();}" title="View My Digital Patient ID">
            <div class="sidebar-help-title">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.58 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
              <span>Patient Assistance Desk</span>
            </div>
            <div class="sidebar-help-sub">
              <div class="sidebar-help-hours">Mon&ndash;Sat &bull; 8:00 AM &ndash; 5:00 PM</div>
              <div class="sidebar-help-note">Please bring your Patient ID on your clinic visit.</div>
              <span class="sidebar-help-cta">View My Patient ID &rarr;</span>
            </div>
          </div>

          <a class="nav-link" id="nav-settings" data-tooltip="Settings" aria-label="Settings" title="Settings" onclick="switchView('settings', this)">
            <span class="nav-link-left">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
              <span data-i18n="nav_settings">Settings</span>
            </span>
          </a>
        </div>
      </aside>
      <script>
        (function () {
          try {
            if (window.innerWidth >= 1025 && localStorage.getItem('lingkod_patient_sidebar_collapsed') === '1') {
              var s = document.getElementById('patientSidebar');
              var b = document.getElementById('sidebarToggleBtn');
              if (s) s.classList.add('is-collapsed');
              if (b) {
                b.setAttribute('aria-expanded', 'false');
                b.setAttribute('aria-label', 'Expand sidebar');
                b.setAttribute('title', 'Expand sidebar');
              }
            }
          } catch (e) {}
        })();
      </script>

      <!-- â”€â”€ Right Main Area â”€â”€ -->
      <main class="main-content">

        <!-- Top Bar -->
        <header class="topbar">
          <div class="topbar-left">
            <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Open navigation menu" aria-expanded="false"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg></button>
            <a href="#view-dashboard" class="mobile-topbar-brand" onclick="switchView('dashboard'); return false;">
              <img src="/sdn/public/assets/v3_lingkod_logo_green.png" alt="LINGKOD" class="mobile-topbar-logo" />
            </a>
          </div>

          <div class="topbar-right">
            <!-- Notifications -->
            <div class="notif-container" id="notifContainer">
              <button class="btn-top-icon" id="notifBellBtn" title="Notifications" aria-label="Notifications" onclick="toggleNotifDropdown(event)">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                <span class="notif-badge hidden" id="notifBadge">0</span>
              </button>

              <div class="notif-dropdown" id="notifDropdown">
                <div class="notif-header">
                  <div class="notif-title-wrap">
                    <span data-i18n="notifs_head">Notifications</span>
                    <span class="notif-count-pill" id="notifCountPill">0 new</span>
                  </div>
                  <button class="notif-mark-read" onclick="markAllNotifsRead(event)" data-i18n="notifs_mark_read">Mark all as read</button>
                </div>

                <div class="notif-list" id="notifList"></div>

                <div class="notif-footer">
                  <button onclick="clearAllNotifs(event)" data-i18n="notifs_clear">Clear all notifications</button>
                </div>
              </div>
            </div>

            <!-- Profile Menu -->
            <div class="profile-container" id="profileContainer">
              <button type="button" class="user-avatar-btn" aria-label="Account menu" onclick="toggleProfileDropdown(event)">
                <div class="user-avatar-circle" id="topAvatarInitials"><?= htmlspecialchars($initials) ?></div>
                <span class="user-avatar-name" id="topAvatarName"><?= htmlspecialchars($firstName) ?></span>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.2"><polyline points="6 9 12 15 18 9"></polyline></svg>
              </button>

              <div class="profile-dropdown" id="profileDropdown">
                <div class="profile-dd-head">
                  <div class="profile-dd-name" id="ddFullName"><?= htmlspecialchars($patientName) ?></div>
                  <div class="profile-dd-sub" id="ddPatientId"><?= htmlspecialchars($patientId ?: $patientEmail) ?></div>
                </div>
                <button type="button" class="profile-dd-item" onclick="closeProfileDropdown(); openDigitalIdModal();">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"></rect><circle cx="9" cy="10" r="2"></circle><path d="M15 8h2"></path><path d="M15 12h2"></path><path d="M7 16h10"></path></svg>
                  <span>My Patient ID</span>
                </button>
                <button type="button" class="profile-dd-item" onclick="closeProfileDropdown(); switchView('settings');">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                  <span>Account Settings</span>
                </button>
                <a href="/sdn/api/patient_logout.php" class="profile-dd-item profile-dd-logout">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                  <span>Sign out</span>
                </a>
              </div>
            </div>
          </div>
        </header>

        <!-- Dynamic Views Canvas -->
        <div class="dashboard-canvas">

          <!-- â•â•â•â•â• VIEW 1: DASHBOARD â•â•â•â•â• -->
          <section id="view-dashboard" class="view-section active">

            <!-- Welcome Hero Banner -->
            <div class="hero-banner">
              <div class="hero-banner-left">
                <div class="hero-eyebrow">
                  <span>Patient Portal</span>
                </div>
                <h1 id="heroGreeting">Good morning, <?= htmlspecialchars($patientName) ?></h1>
                <p data-i18n="hero_sub">Manage your hospital appointments and book consultations across MMWGH departments.</p>
                <button type="button" class="mobile-hero-id-chip" id="mobileHeroIdChip" aria-label="Copy Patient ID">
                  <span id="mobileHeroIdText">ID: <?= htmlspecialchars($patientId ?: 'Verified') ?></span>
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                  <span id="mobileHeroIdCopyLabel" style="opacity:0.85;">Copy</span>
                </button>
              </div>
              <div class="hero-actions">
                <div class="hero-book-slot">
                  <?php if ($bookingEnabled): ?>
                  <a href="/sdn/pages/patient-book-appointment.php" class="btn-hero-white">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                    <span data-i18n="book_appointment">Book Appointment</span>
                  </a>
                  <?php else: ?>
                  <button type="button" class="btn-hero-white is-booking-off" disabled aria-disabled="true" aria-describedby="bookingOffHero">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                    <span data-i18n="book_appointment">Book Appointment</span>
                  </button>
                  <p class="booking-off-note" id="bookingOffHero" role="status">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                    <span data-i18n="booking_off">New booking is not available</span>
                  </p>
                  <?php endif; ?>
                </div>
                <a href="/sdn/pages/schedules.php?from=portal" class="btn-hero-outline" onclick="if(window.markInternalNavigation)window.markInternalNavigation(10000);">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                  <span data-i18n="view_schedule">Hospital Schedule</span>
                </a>
              </div>
            </div>

            <!-- Main Content: Upcoming Appointments -->
            <div class="content-grid">
              <div class="section-card">
                <div class="section-header">
                  <div class="section-title-group">
                    <div class="section-title-icon">
                      <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2Zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75Z" clip-rule="evenodd" />
                      </svg>
                    </div>
                    <div>
                      <span class="section-title" data-i18n="upcoming_appts">Upcoming Appointments</span>
                      <p class="section-kicker">Soonest visits first.</p>
                    </div>
                  </div>
                  <button type="button" class="section-link" onclick="switchView('appointments')">
                    <span>View all</span>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
                  </button>
                </div>
                <div class="visit-table-scroll mobile-scroll-x">
                  <table class="visit-table" id="dashVisitTable">
                    <caption class="visually-hidden">Upcoming appointments, soonest first</caption>
                    <thead>
                      <tr>
                        <th scope="col" class="col-consult">Consultation</th>
                        <th scope="col" class="col-schedule">Schedule</th>
                        <th scope="col" class="col-status">Status</th>
                        <th scope="col" class="col-actions">Actions</th>
                      </tr>
                    </thead>
                    <tbody id="dashUpcomingList"></tbody>
                  </table>
                </div>
              </div>

              <!-- Staff-Encoded Follow-Up Slips (shown automatically when available) -->
              <div class="section-card" id="dashFollowUpsCard" style="display:none;">
                <div class="section-header">
                  <div class="section-title-group">
                    <div class="section-title-icon">
                      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                    </div>
                    <div>
                      <div class="section-title">Follow-Up Slips</div>
                      <div style="font-size:0.78rem; color:var(--text-secondary);">Follow-up schedules encoded by your clinic staff</div>
                    </div>
                  </div>
                  <button type="button" class="section-link" onclick="switchView('followups')">
                    <span data-i18n="view_all">View all</span>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
                  </button>
                </div>
                <div class="card-item-list" id="dashFollowUpsList"></div>
                <button type="button" id="dashFollowUpsToggle" class="dash-followups-toggle" style="display:none;" onclick="toggleDashFollowUps()"></button>
              </div>
            </div>

            <!-- Summary cards -->
            <div class="metrics-row">
              <div class="metric-card is-clickable" role="button" tabindex="0" onclick="openUpcomingAppointments()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openUpcomingAppointments();}">
                <div>
                  <div class="metric-lbl" data-i18n="next_appt">Next Appointment</div>
                  <div class="metric-value" id="nextApptDate">None</div>
                  <div class="metric-sub" id="nextApptTime">No upcoming visit</div>
                  <div class="mobile-next-appt-status" id="mobileNextApptStatus"></div>
                </div>
                <div class="metric-icon-box green">
                  <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2Zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75Z" clip-rule="evenodd" />
                  </svg>
                </div>
              </div>

              <div class="metric-card is-clickable" role="button" tabindex="0" onclick="openUpcomingAppointments()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openUpcomingAppointments();}">
                <div>
                  <div class="metric-lbl">Scheduled Visits</div>
                  <div class="metric-value" id="upcomingVisitsVal">0</div>
                  <div class="metric-sub" id="upcomingVisitsSub">Confirmed bookings</div>
                </div>
                <div class="metric-icon-box blue">
                  <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M7 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM14.5 9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5ZM1.615 16.428a1.224 1.224 0 0 1-.569-1.175 6.002 6.002 0 0 1 11.908 0c.058.467-.172.92-.57 1.174A9.953 9.953 0 0 1 7 18a9.953 9.953 0 0 1-5.385-1.572ZM14.5 16h-.106c.07-.297.088-.611.048-.933a7.47 7.47 0 0 0-1.588-3.755 4.502 4.502 0 0 1 5.874 2.636.818.818 0 0 1-.36.98A7.465 7.465 0 0 1 14.5 16Z" />
                  </svg>
                </div>
              </div>

              <div class="metric-card is-clickable" role="button" tabindex="0" onclick="openCompletedAppointments()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openCompletedAppointments();}">
                <div>
                  <div class="metric-lbl">Completed Visits</div>
                  <div class="metric-value" id="pastVisitsVal">0</div>
                  <div class="metric-sub" id="totalVisitsSubText">Consultation history</div>
                </div>
                <div class="metric-icon-box amber">
                  <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                  </svg>
                </div>
              </div>
            </div>
          </section>

          <!-- â•â•â•â•â• VIEW 2: APPOINTMENTS â•â•â•â•â• -->
          <section id="view-appointments" class="view-section">
            <div class="view-header">
              <div>
                <h1 data-i18n="appts_title">Appointments &amp; Visit History</h1>
                <p data-i18n="appts_sub">Track your scheduled consultations, previous appointment dates, and completed clinical visits</p>
              </div>
              <div class="appt-book-slot">
                <?php if ($bookingEnabled): ?>
                <a href="/sdn/pages/patient-book-appointment.php" class="btn-primary-action">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                  <span data-i18n="book_appointment">Book New Appointment</span>
                </a>
                <?php else: ?>
                <button type="button" class="btn-primary-action is-booking-off" disabled aria-disabled="true" aria-describedby="bookingOffAppts">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                  <span data-i18n="book_appointment">Book New Appointment</span>
                </button>
                <p class="booking-off-note" id="bookingOffAppts" role="status">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                  <span data-i18n="booking_off">New booking is not available</span>
                </p>
                <?php endif; ?>
              </div>
            </div>

            <div class="appt-workspace-card">
              <div class="toolbar-row">
                <div class="appt-panel-head">
                  <div class="filter-pills-row" role="tablist" aria-label="Appointment categories">
                    <button type="button" role="tab" aria-selected="true" class="filter-pill active" id="btnApptUpcoming" onclick="filterApptTab('upcoming', this)">Upcoming (0)</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill" id="btnApptPast" onclick="filterApptTab('completed', this)">Completed (0)</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill" id="btnApptMissed" onclick="filterApptTab('missed', this)">Missed (0)</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill" id="btnApptCancelled" onclick="filterApptTab('cancelled', this)">Cancelled (0)</button>
                  </div>
                  <span class="appt-count-meta" id="apptResultMeta">0 appointments</span>
                </div>

                <div class="appt-filter-strip">
                  <div class="appt-search-block">
                    <label class="field-label" for="apptSearchInput">Search</label>
                    <div class="search-input-wrap">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                      <input type="search" id="apptSearchInput" placeholder="Department, name, or reference" autocomplete="off" data-no-retain="1" readonly onfocus="this.removeAttribute('readonly')" oninput="debouncedPaintAppointmentList()" />
                    </div>
                  </div>
                  <div class="appt-sort-field">
                    <label class="field-label" for="apptSortSelect">Sort</label>
                    <select id="apptSortSelect" onchange="onApptSortChange(this.value)">
                      <option value="schedule-asc">Soonest date</option>
                      <option value="schedule-desc">Latest date</option>
                      <option value="consultation-asc">Consultation A to Z</option>
                      <option value="consultation-desc">Consultation Z to A</option>
                      <option value="status-asc">Status A to Z</option>
                      <option value="status-desc">Status Z to A</option>
                    </select>
                  </div>
                  <div class="toolbar-controls">
                    <div class="date-range-filter-wrap">
                      <div class="appt-date-pill">
                        <div class="date-filter-field">
                          <label for="apptDateFrom" class="date-filter-label">From</label>
                          <input type="date" id="apptDateFrom" title="Start date" onchange="paintAppointmentList()" onkeydown="if(event.key==='Enter') paintAppointmentList()" />
                        </div>
                        <span class="date-range-sep" aria-hidden="true"></span>
                        <div class="date-filter-field">
                          <label for="apptDateTo" class="date-filter-label">To</label>
                          <input type="date" id="apptDateTo" title="End date" onchange="paintAppointmentList()" onkeydown="if(event.key==='Enter') paintAppointmentList()" />
                        </div>
                      </div>
                      <button type="button" class="btn-apply-date" id="btnApplyDate" onclick="paintAppointmentList()" title="Apply date filter">
                        <span>Apply</span>
                      </button>
                      <button type="button" class="btn-refresh-date" id="btnRefreshDate" onclick="resetApptDateFilter()" aria-label="Reset date filter" title="Reset date filter">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
                        <span>Reset</span>
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <div class="section-card">
                <p id="apptSortStatus" class="visually-hidden" role="status" aria-live="polite"></p>
                <div class="visit-table-scroll mobile-scroll-x">
                  <table class="visit-table" id="apptVisitTable">
                    <caption class="visually-hidden">Appointments in the selected category</caption>
                    <thead>
                      <tr>
                        <th scope="col" class="col-consult" data-sort="consultation" aria-sort="none">
                          <button type="button" class="th-sort" onclick="toggleApptSort('consultation')">
                            <span>Consultation</span>
                            <svg class="sort-mark" viewBox="0 0 14 14" aria-hidden="true"><path class="sort-up" d="M4 6.1 7 3.1 10 6.1" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"></path><path class="sort-down" d="M4 7.9 7 10.9 10 7.9" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                          </button>
                        </th>
                        <th scope="col" class="col-schedule" data-sort="schedule" aria-sort="ascending">
                          <button type="button" class="th-sort" onclick="toggleApptSort('schedule')">
                            <span>Schedule</span>
                            <svg class="sort-mark" viewBox="0 0 14 14" aria-hidden="true"><path class="sort-up" d="M4 6.1 7 3.1 10 6.1" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"></path><path class="sort-down" d="M4 7.9 7 10.9 10 7.9" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                          </button>
                        </th>
                        <th scope="col" class="col-status" data-sort="status" aria-sort="none">
                          <button type="button" class="th-sort" onclick="toggleApptSort('status')">
                            <span>Status</span>
                            <svg class="sort-mark" viewBox="0 0 14 14" aria-hidden="true"><path class="sort-up" d="M4 6.1 7 3.1 10 6.1" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"></path><path class="sort-down" d="M4 7.9 7 10.9 10 7.9" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                          </button>
                        </th>
                        <th scope="col" class="col-actions">Actions</th>
                      </tr>
                    </thead>
                    <tbody id="fullApptsList"></tbody>
                  </table>
                </div>
              </div>
            </div>
          </section>

          <section id="view-followups" class="view-section">
            <div class="view-header">
              <div>
                <h1 data-i18n="followups_title">Follow-Up Appointments</h1>
                <p data-i18n="followups_sub">Active follow-up visits and instructions from your clinic team. Completed follow-ups automatically move to Appointments &rarr; Completed.</p>
              </div>
              <button type="button" class="btn-outline-sm" onclick="openCompletedAppointments()" style="height:40px; padding:0 16px; white-space:nowrap;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                <span>View Completed</span>
              </button>
            </div>

            <div class="section-card">
              <div class="section-header">
                <div class="section-title-group">
                  <div class="section-title-icon">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                  </div>
                  <div>
                    <div class="section-title">Scheduled Follow-Ups</div>
                    <div style="font-size:0.78rem; color:var(--text-secondary);" id="followUpsMetaSub">Upcoming return visits and follow-up slips</div>
                  </div>
                </div>
              </div>
              <div class="card-item-list" id="followUpsPageList"></div>
            </div>
          </section>

          <section id="view-inquiries" class="view-section">
            <div class="view-header">
              <div>
                <h1 data-i18n="inquiries_title">My Inquiries</h1>
                <p data-i18n="inquiries_sub">Send asynchronous clinic questions, view staff replies, and book recommended visits</p>
                <p style="margin-top:4px; font-size:0.78rem; color:#64748b; line-height:1.45;">Clinic team typically responds within 24 hours (Mon&ndash;Sat, 8:00 AM &ndash; 5:00 PM). Answered inquiries automatically close after 72 hours of inactivity.</p>
              </div>
              <div class="appt-book-slot">
                <button type="button" id="btnOpenNewInquiry" class="btn-primary-action" onclick="openCreateInquiryModal()">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                  <span data-i18n="new_inquiry">New Inquiry</span>
                </button>
              </div>
            </div>

            <div class="inquiry-limit-banner" id="inquiryQuotaBanner" style="display:none;"></div>

            <div class="appt-workspace-card">
              <div class="toolbar-row">
                <div class="appt-panel-head">
                  <div class="filter-pills-row" role="tablist" aria-label="Inquiry categories">
                    <button type="button" role="tab" aria-selected="true" class="filter-pill active" id="btnInqAll" onclick="filterInquiryTab('all', this)">All (0)</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill" id="btnInqOpen" onclick="filterInquiryTab('open', this)">Open (0)</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill" id="btnInqAnswered" onclick="filterInquiryTab('answered', this)">Answered (0)</button>
                    <button type="button" role="tab" aria-selected="false" class="filter-pill" id="btnInqClosed" onclick="filterInquiryTab('closed', this)">Resolved (0)</button>
                  </div>
                  <span class="appt-count-meta" id="inquiryResultMeta">0 inquiries</span>
                </div>

                <div class="appt-filter-strip">
                  <div class="appt-search-block">
                    <label class="field-label" for="inquirySearchInput">Search</label>
                    <div class="search-input-wrap">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                      <input type="search" id="inquirySearchInput" placeholder="Reference, department, or subject" autocomplete="off" data-no-retain="1" readonly onfocus="this.removeAttribute('readonly')" oninput="debouncedRenderInquiriesView()" />
                    </div>
                  </div>
                </div>
              </div>

              <div class="section-card">
                <div class="inquiry-list" id="inquiriesPageList"></div>
              </div>
            </div>
          </section>

          <!-- â•â•â•â•â• VIEW 3: SETTINGS â•â•â•â•â• -->
          <section id="view-settings" class="view-section">
            <div class="view-header">
              <div>
                <h1 data-i18n="settings_title">Account Settings</h1>
                <p data-i18n="settings_sub">Manage your patient profile, language preferences, and account security</p>
              </div>
            </div>

            <div class="settings-card">
              <span class="settings-card-title" data-i18n="settings_profile">Patient Profile</span>
              <div style="display:flex; align-items:center; gap:16px; padding:12px 14px; background:#f9fafb; border:1px solid #e5e7eb; border-radius:10px; margin-bottom:16px;">
                <button type="button" id="patientSettingsAvatarPreview" class="settings-avatar-preview" aria-label="No profile photo yet" aria-disabled="true" onclick="openPatientAvatarViewer()">
                  <?= htmlspecialchars($initials) ?>
                </button>
                <div style="flex:1; min-width:0;">
                  <div style="font-size:0.85rem; font-weight:600; color:#111827;">Profile Photo</div>
                  <div style="font-size:0.75rem; color:#6b7280; margin-top:2px;">PNG, JPG, or WEBP. Saved photos are kept at 500KB or less.</div>
                  <div class="settings-avatar-actions">
                    <input type="file" id="patientSettingsAvatarInput" accept="image/png,image/jpeg,image/webp" hidden />
                    <button type="button" class="btn-outline-sm" id="patientSettingsAvatarViewBtn" style="display:none;" onclick="openPatientAvatarViewer()">View photo</button>
                    <button type="button" class="btn-outline-sm" onclick="document.getElementById('patientSettingsAvatarInput').click()">Upload Photo</button>
                    <button type="button" class="btn-outline-sm" id="patientSettingsAvatarRemoveBtn" style="color:#b91c1c; display:none;" onclick="removePatientAvatar()">Remove</button>
                  </div>
                </div>
              </div>
              <div class="settings-grid">
                <div class="settings-field">
                  <label for="setFullName" data-i18n="settings_fname">Full name</label>
                  <input type="text" id="setFullName" class="settings-input" value="<?= htmlspecialchars($patientName) ?>" readonly />
                </div>

                <div class="settings-field">
                  <label for="setPatientCode">Patient ID</label>
                  <input type="text" id="setPatientCode" class="settings-input" value="<?= htmlspecialchars($patientId) ?>" readonly />
                </div>

                <div class="settings-field">
                  <label for="setEmail" data-i18n="settings_email">Email address</label>
                  <input type="email" id="setEmail" class="settings-input" value="<?= htmlspecialchars($patientEmail) ?>" readonly />
                </div>

                <div class="settings-field">
                  <label for="setPhone" data-i18n="settings_phone">Contact number</label>
                  <input type="text" id="setPhone" class="settings-input" value="" readonly />
                </div>

                <div class="settings-field">
                  <label for="setLanguage" data-i18n="settings_lang">Portal Language</label>
                  <select id="setLanguage" class="settings-select" onchange="onLanguageChange(this.value)">
                    <option value="en">English</option>
                    <option value="tl">Filipino (Tagalog)</option>
                  </select>
                </div>
              </div>
              <p class="settings-readonly-note">
                Full name, Patient ID, email, and contact number are locked to your verified hospital record. Contact the clinic desk for record corrections.
              </p>
            </div>

            <div class="settings-card">
              <span class="settings-card-title">Digital Patient ID</span>
              <div style="display:flex; align-items:center; gap:24px; flex-wrap:wrap; margin-top:12px;">
                <div id="patientIdCardPreview" style="background:#ffffff; color:#0f172a; border:1px solid #e2e8f0; border-top:3px solid #15803d; border-radius:14px; padding:20px 22px; display:flex; align-items:center; justify-content:space-between; gap:20px; flex-wrap:wrap; flex:1; min-width:290px; max-width:460px; box-shadow:0 4px 16px rgba(15,23,42,0.06);">
                  <div style="flex:1; min-width:170px; display:flex; flex-direction:column; gap:14px;">
                    <div style="font-size:0.68rem; font-weight:600; letter-spacing:0.08em; text-transform:uppercase; color:#64748b;">MMWGH &middot; Patient ID</div>
                    <div style="display:flex; align-items:center; gap:12px;">
                      <div id="qrCardAvatar" style="width:46px; height:46px; border-radius:50%; background:#f0fdf4; border:1px solid #bbf7d0; color:#15803d; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:0.92rem; overflow:hidden; flex-shrink:0;">
                        <?= htmlspecialchars($initials) ?>
                      </div>
                      <div style="min-width:0;">
                        <div style="font-size:1rem; font-weight:700; color:#0f172a; line-height:1.25; word-break:break-word;" id="qrCardFullName"><?= htmlspecialchars($patientName) ?></div>
                        <div style="margin-top:3px; font-size:0.8rem; font-weight:600; color:#15803d; font-variant-numeric:tabular-nums; letter-spacing:0.02em;" id="qrCardPatientId"><?= htmlspecialchars($patientId) ?></div>
                      </div>
                    </div>
                  </div>
                  <div style="display:flex; flex-direction:column; align-items:center; gap:6px; flex-shrink:0;">
                    <div id="patientQrBox" style="padding:8px; background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; display:inline-flex; align-items:center; justify-content:center; width:116px; height:116px;"></div>
                    <span style="font-size:0.68rem; font-weight:500; color:#64748b; letter-spacing:0.02em;">Scan at desk</span>
                  </div>
                </div>
                <div style="flex:1; min-width:200px;">
                  <p style="font-size:0.84rem; color:#64748b; margin:0 0 12px; line-height:1.5;">
                    Show this QR code at the clinic desk to verify your patient record.
                  </p>
                  <button type="button" class="btn-outline-sm" onclick="downloadPatientQr()">
                    Download ID Card
                  </button>
                </div>
              </div>
            </div>

            <div class="settings-card">
              <span class="settings-card-title" data-i18n="settings_notifs">Notifications</span>
              <div>
                <div class="settings-row">
                  <div class="settings-row-text">
                    <span class="settings-row-title" data-i18n="notif_reminders_title">Appointment reminders</span>
                    <span class="settings-row-desc" data-i18n="notif_reminders_sub">Receive notifications before your scheduled clinic visit</span>
                  </div>
                  <div class="toggle-switch" id="toggleApptReminders" onclick="toggleApptReminders(this)">
                    <div class="toggle-switch-circle"></div>
                  </div>
                </div>
              </div>
            </div>

            <div class="settings-card">
              <span class="settings-card-title" data-i18n="settings_security">Security &amp; Session</span>
              <div>
                <div class="settings-row">
                  <div class="settings-row-text">
                    <span class="settings-row-title" data-i18n="sec_pw_title">Account Password</span>
                    <span class="settings-row-desc">Update your patient portal sign-in password</span>
                  </div>
                  <button type="button" class="btn-outline-sm" onclick="openPasswordModal()" data-i18n="sec_pw_btn">Change Password</button>
                </div>

                <div class="settings-row">
                  <div class="settings-row-text">
                    <span class="settings-row-title">
                      Two-Step Verification (Email OTP)
                      <span id="twoStepOtpBadge" class="otp-status-pill">Disabled</span>
                    </span>
                    <span class="settings-row-desc">Require a 6-digit email verification code whenever you sign in</span>
                  </div>
                  <div class="toggle-switch off" id="toggleTwoStepOtp" role="switch" aria-checked="false" aria-label="Two-Step Verification (Email OTP)" tabindex="0" onclick="toggleTwoStepOtp(this)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();toggleTwoStepOtp(this);}">
                    <div class="toggle-switch-circle"></div>
                  </div>
                </div>

                <div class="settings-row">
                  <div class="settings-row-text">
                    <span class="settings-row-title" style="color: #dc2626;" data-i18n="sec_signout_title">Sign out</span>
                    <span class="settings-row-desc" data-i18n="sec_signout_sub">End your active patient session</span>
                  </div>
                  <a href="/sdn/api/patient_logout.php" style="color: #dc2626; font-size: 0.85rem; font-weight: 700; text-decoration: none;" data-i18n="sec_signout_title">Sign out</a>
                </div>
              </div>
            </div>
          </section>

        </div>
      </main>

      <!-- Status Toast Notifier -->
      <div id="portalToast" class="portal-toast" role="status" aria-live="polite" aria-atomic="true">
        <span id="portalToastIcon" class="portal-toast-icon" aria-hidden="true"></span>
        <div class="portal-toast-body">
          <span id="portalToastTitle" class="portal-toast-title"></span>
          <span id="portalToastMsg" class="portal-toast-desc"></span>
        </div>
        <button type="button" class="portal-toast-close" onclick="dismissPortalToast()" aria-label="Dismiss notification">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
          </svg>
        </button>
        <div id="portalToastProgress" class="portal-toast-progress" aria-hidden="true"></div>
      </div>

      <!-- Mobile Bottom Navigation -->
      <nav class="mobile-bottom-nav" aria-label="Mobile Navigation">
        <button type="button" class="mobile-nav-item active" data-view="dashboard" aria-current="page">
          <span class="mobile-nav-icon-wrap" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect></svg>
          </span>
          <span>Dashboard</span>
        </button>
        <button type="button" class="mobile-nav-item" data-view="appointments">
          <span class="mobile-nav-icon-wrap" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
            <span class="mobile-nav-badge is-empty" id="mobileApptCount">0</span>
          </span>
          <span>Appointments</span>
        </button>
        <button type="button" class="mobile-nav-item" data-view="followups">
          <span class="mobile-nav-icon-wrap" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
            <span class="mobile-nav-badge is-empty" id="mobileFollowUpCount">0</span>
          </span>
          <span>Follow-up</span>
        </button>
        <button type="button" class="mobile-nav-item" data-view="inquiries">
          <span class="mobile-nav-icon-wrap" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path><line x1="9" y1="9" x2="15" y2="9"></line><line x1="9" y1="13" x2="13" y2="13"></line></svg>
            <span class="mobile-nav-badge is-empty" id="mobileInquiryCount">0</span>
          </span>
          <span>Inquiry</span>
        </button>
        <button type="button" class="mobile-nav-item" data-view="settings">
          <span class="mobile-nav-icon-wrap" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
          </span>
          <span>Settings</span>
        </button>
      </nav>
    </div>

    <!-- â”€â”€ Reschedule Modal â”€â”€ -->
    <div id="rescheduleModal" class="modal-backdrop">
      <div class="modal-dialog">
        <div class="modal-top">
          <h3>Reschedule Appointment</h3>
          <button class="btn-close-modal" onclick="closeRescheduleModal()">&times;</button>
        </div>
        <div class="modal-body">
          <p id="rescheduleSummary" style="font-size:0.88rem; color:#475569; margin-bottom:14px;"></p>
          <div class="settings-field" style="margin-bottom:12px;">
            <label for="rescheduleDate">New Date</label>
            <input type="date" id="rescheduleDate" class="settings-input" />
          </div>
          <div class="settings-field" style="margin-bottom:14px;">
            <label for="rescheduleTime">Clinic Session</label>
            <select id="rescheduleTime" class="settings-select">
              <option value="08:00:00">08:00 AM &ndash; 10:00 AM</option>
              <option value="10:00:00">10:00 AM &ndash; 12:00 PM</option>
              <option value="13:00:00">01:00 PM &ndash; 03:00 PM</option>
              <option value="15:00:00">03:00 PM &ndash; 05:00 PM</option>
            </select>
          </div>
          <p id="rescheduleError" style="display:none; color:#b91c1c; font-size:0.84rem; margin-bottom:10px;"></p>
          <button type="button" class="settings-save-btn" id="rescheduleSaveBtn" onclick="submitReschedule()">Save New Schedule</button>
        </div>
      </div>
    </div>

    <!-- Cancel Appointment Modal -->
    <div id="cancelModal" class="modal-backdrop">
      <div class="modal-dialog" style="max-width:440px;">
        <div class="modal-top">
          <h3>Cancel Appointment</h3>
          <button class="btn-close-modal" onclick="closeCancelModal()">&times;</button>
        </div>
        <div class="modal-body">
          <p id="cancelSummary" style="font-size:0.88rem; color:#334155; line-height:1.5; margin-bottom:10px;"></p>
          <p style="font-size:0.82rem; color:#64748b; line-height:1.5; margin-bottom:12px;">This will release your scheduled clinic slot and move the visit to your Cancelled tab. This action cannot be undone.</p>
          <p id="cancelError" style="display:none; color:#b91c1c; font-size:0.84rem; margin-bottom:10px;"></p>
          <div class="cancel-modal-actions">
            <button type="button" class="cancel-keep-btn" onclick="closeCancelModal()">Keep Appointment</button>
            <button type="button" class="cancel-confirm-btn" id="cancelConfirmBtn" onclick="submitCancelAppointment()">Yes, Cancel Appointment</button>
          </div>
        </div>
      </div>
    </div>



    <div id="avatarViewModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="avatarViewTitle" onclick="if (event.target === this) closePatientAvatarViewer()">
      <div class="modal-dialog avatar-view-dialog">
        <div class="avatar-view-head">
          <div class="avatar-view-meta">
            <h3 id="avatarViewTitle"><?= htmlspecialchars($patientName) ?></h3>
            <p id="avatarViewSub" class="avatar-view-sub">Profile photo<?= $patientId ? ' &middot; ' . htmlspecialchars($patientId) : '' ?></p>
          </div>
          <button type="button" class="btn-close-modal avatar-view-close" onclick="closePatientAvatarViewer()" aria-label="Close profile photo">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
          </button>
        </div>
        <div class="avatar-view-body">
          <img id="avatarViewImage" alt="Profile photo of <?= htmlspecialchars($patientName) ?>" />
        </div>
        <div class="avatar-view-foot">
          <div class="avatar-view-foot-actions">
            <button type="button" class="btn-outline-sm" onclick="closePatientAvatarViewer(); document.getElementById('patientSettingsAvatarInput')?.click();">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
              Change photo
            </button>
            <button type="button" class="btn-outline-sm btn-avatar-danger" onclick="removePatientAvatar()">Remove</button>
          </div>
          <button type="button" class="btn-outline-sm" onclick="closePatientAvatarViewer()">Close</button>
        </div>
      </div>
    </div>

    <!-- ── Create Online Inquiry Modal ── -->
    <div id="createInquiryModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="createInquiryTitle" onclick="if (event.target === this) closeCreateInquiryModal()">
      <div class="modal-dialog" style="max-width:540px;">
        <div class="modal-top">
          <h3 id="createInquiryTitle">New Online Inquiry</h3>
          <button type="button" class="btn-close-modal" aria-label="Close inquiry form" onclick="closeCreateInquiryModal()">&times;</button>
        </div>
        <div class="modal-body">
          <div class="inquiry-disclaimer" role="note">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            <span><strong>Not for medical emergencies.</strong> Standard response time is within 24&ndash;48 business hours.</span>
          </div>

          <div class="settings-field" style="margin-bottom:12px;">
            <label for="inqDeptSelect">Target Department</label>
            <select id="inqDeptSelect" class="settings-select">
              <option value="General Medical">General Medical</option>
              <option value="Psychiatry">Psychiatry</option>
              <option value="Neurology">Neurology</option>
              <option value="General Inquiry">General Inquiry</option>
            </select>
          </div>

          <div class="settings-field" style="margin-bottom:12px;">
            <label for="inqSubjectInput">Subject / Concern</label>
            <input type="text" id="inqSubjectInput" class="settings-input" maxlength="160" placeholder="e.g., Lab requirements before Neurology consultation" />
          </div>

          <div class="settings-field" style="margin-bottom:12px;">
            <label for="inqMessageInput">Message</label>
            <textarea id="inqMessageInput" rows="4" maxlength="2000" placeholder="Describe your question or pre-screening concern clearly..."></textarea>
          </div>

          <p id="createInquiryError" style="display:none; color:#b91c1c; font-size:0.83rem; font-weight:600; margin-bottom:10px;"></p>

          <div class="cancel-modal-actions">
            <button type="button" class="cancel-keep-btn" onclick="closeCreateInquiryModal()">Cancel</button>
            <button type="button" class="settings-save-btn" id="btnSubmitInquiry" style="margin-top:0;" onclick="submitNewInquiry()">Submit Inquiry</button>
          </div>
        </div>
      </div>
    </div>

    <!-- ── Inquiry Thread Modal ── -->
    <div id="inquiryThreadModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="inqThreadSubject" onclick="if (event.target === this) closeInquiryThreadModal()">
      <div class="modal-dialog inq-thread-dialog">
        <div class="modal-top" style="align-items:flex-start;">
          <div style="min-width:0; flex:1;">
            <h3 id="inqThreadSubject" style="font-size:1rem; color:#0f172a; overflow-wrap:anywhere;">Inquiry Thread</h3>
            <div class="inq-thread-meta" id="inqThreadMeta"></div>
          </div>
          <button type="button" class="btn-close-modal" aria-label="Close inquiry thread" onclick="closeInquiryThreadModal()">&times;</button>
        </div>

        <div class="inq-thread-scroll" id="inqThreadMessages"></div>

        <div class="inq-book-cta-bar" id="inqBookCtaBar" style="display:none;">
          <span id="inqBookCtaLabel">Need an in-person consultation?</span>
          <a id="inqBookCtaLink" href="/sdn/pages/patient-book-appointment.php" class="btn-outline-sm" style="border-color:#86efac; background:#ffffff; color:#15803d; text-decoration:none;">
            Book Appointment &rarr;
          </a>
        </div>

        <div class="inq-reply-box" id="inqReplyComposer">
          <textarea id="inqReplyInput" rows="3" maxlength="2000" placeholder="Write a follow-up message to clinic staff..."></textarea>
          <p id="inqReplyError" style="display:none; color:#b91c1c; font-size:0.82rem; font-weight:600;"></p>
          <div class="inq-reply-actions">
            <span style="font-size:0.74rem; color:#64748b;">Asynchronous ticket &middot; Replies within 24&ndash;48 business hours</span>
            <button type="button" class="settings-save-btn" id="btnSendInqReply" style="margin-top:0; padding:0.5rem 1rem;" onclick="submitPatientInquiryReply()">Send Follow-Up</button>
          </div>
        </div>

        <div class="inq-closed-bar" id="inqClosedNotice" style="display:none;">
          This inquiry has been marked as resolved by the clinic team. Start a new inquiry if you have additional questions.
        </div>
      </div>
    </div>

    <!-- Completed Visit Clinical Summary / Rx Modal -->
    <div id="patientVisitSummaryModal" class="modal-backdrop" onclick="if(event.target===this) closeVisitSummaryModal();">
      <div class="modal-dialog" style="max-width:540px;">
        <div class="modal-top">
          <h3 id="visitSummaryModalTitle">Consultation Summary &amp; Rx</h3>
          <button type="button" class="btn-close-modal" onclick="closeVisitSummaryModal()" aria-label="Close summary">&times;</button>
        </div>
        <div class="modal-body" id="visitSummaryModalBody"></div>
      </div>
    </div>

    <!-- Digital My Patient ID Modal -->
    <div id="patientDigitalIdModal" class="modal-backdrop" onclick="if(event.target===this) closeDigitalIdModal();">
      <div class="modal-dialog pux-id-card" role="dialog" aria-modal="true" aria-labelledby="digitalIdModalTitle">
        <div class="pux-id-stripe"></div>
        <div class="pux-id-head">
          <span class="pux-id-head-title" id="digitalIdModalTitle">MMWGH LINGKOD &mdash; Outpatient Digital ID</span>
          <button type="button" class="btn-close-modal" onclick="closeDigitalIdModal()" aria-label="Close digital ID">&times;</button>
        </div>
        <div class="pux-id-body">
          <div class="pux-id-person">
            <div class="pux-id-avatar" id="digitalIdAvatar"><?= htmlspecialchars($initials) ?></div>
            <div style="min-width:0;">
              <div class="pux-id-name" id="digitalIdFullName"><?= htmlspecialchars($patientName) ?></div>
              <div class="pux-id-demog" id="digitalIdDemog">Verified Outpatient</div>
            </div>
          </div>
          <div class="pux-id-mono" id="digitalIdMonoCode"><?= htmlspecialchars($patientId ?: 'PT-VERIFIED') ?></div>
          <div class="pux-id-qr-wrap" id="digitalIdQrBox" aria-label="Patient ID QR Code"></div>
          <p class="pux-id-hint">Present this QR code at the MMWGH triage or clinic desk for fast check-in.</p>
        </div>
        <div class="pux-id-foot">
          <button type="button" class="pux-btn-secondary" onclick="downloadPatientQr()">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
            <span>Download ID</span>
          </button>
          <button type="button" class="pux-btn-primary" onclick="closeDigitalIdModal()">Done</button>
        </div>
      </div>
    </div>

    <!-- â”€â”€ Change Password Modal â”€â”€ -->
    <div id="passwordModal" class="modal-backdrop">
      <div class="modal-dialog" style="max-width:440px;">
        <div class="modal-top">
          <h3>Change Account Password</h3>
          <button class="btn-close-modal" onclick="closePasswordModal()">&times;</button>
        </div>
        <div class="modal-body">
          <div class="settings-field" style="margin-bottom:12px;">
            <label for="pwCurrent">Current Password</label>
            <div class="pw-input-wrap">
              <input type="password" id="pwCurrent" class="settings-input" placeholder="Enter current password" />
              <button type="button" class="pw-eye-btn" onclick="togglePwField('pwCurrent')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
              </button>
            </div>
          </div>
          <div class="settings-field" style="margin-bottom:12px;">
            <label for="pwNew">New Password</label>
            <div class="pw-input-wrap">
              <input type="password" id="pwNew" class="settings-input" placeholder="Min. 8 chars (A-z, 0-9, symbol)" oninput="updatePatientPassPolicy(this.value)" />
              <button type="button" class="pw-eye-btn" onclick="togglePwField('pwNew')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
              </button>
            </div>
            <div class="pw-strength-wrap" id="patientPwStrength" data-level="0">
              <div class="pw-strength-head">
                <span class="pw-strength-caption">Password strength</span>
                <span class="pw-strength-label" id="patientPwStrengthLabel" aria-live="polite">
                  <svg class="pw-strength-check" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                  <span id="patientPwStrengthText"></span>
                </span>
              </div>
              <div class="pw-strength-bars" aria-hidden="true">
                <span class="pw-strength-seg"></span>
                <span class="pw-strength-seg"></span>
                <span class="pw-strength-seg"></span>
                <span class="pw-strength-seg"></span>
              </div>
            </div>
            <div class="pw-policy-list" id="patientPwPolicyList">
              <span class="pw-rule" data-rule="len">8+ chars</span>
              <span class="pw-rule" data-rule="upper">Uppercase</span>
              <span class="pw-rule" data-rule="lower">Lowercase</span>
              <span class="pw-rule" data-rule="num">Number</span>
              <span class="pw-rule" data-rule="sym">Symbol</span>
            </div>
          </div>
          <div class="settings-field" style="margin-bottom:14px;">
            <label for="pwConfirm">Confirm New Password</label>
            <div class="pw-input-wrap">
              <input type="password" id="pwConfirm" class="settings-input" placeholder="Re-enter new password" />
              <button type="button" class="pw-eye-btn" onclick="togglePwField('pwConfirm')">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
              </button>
            </div>
          </div>
          <p id="pwMsg" style="display:none; font-size:0.84rem; margin-bottom:10px; font-weight:600;"></p>
          <div style="display:flex; justify-content:center; margin-top:4px;">
            <button type="button" class="settings-save-btn" id="btnSubmitPw" onclick="submitPasswordChange()">Update Password</button>
          </div>
        </div>
      </div>
    </div>

    <script>
      let portalData = {
        profile: {},
        stats: { upcoming_count: 0, past_count: 0, cancelled_count: 0, rescheduled_count: 0, active_meds: 0, total_visits: 0 },
        upcoming: [],
        past: [],
        cancelled: [],
        rescheduled: [],
        follow_ups: [],
        inquiries: [],
        medications: [],
        notifications: []
      };

      let currentLang = localStorage.getItem('sdn_patient_lang') || 'en';
      let currentApptTab = 'upcoming';
      let currentInquiryTab = 'all';
      let apptSort = { key: 'schedule', dir: 'asc' };
      const apptSortDefaults = {
        upcoming: { key: 'schedule', dir: 'asc' },
        completed: { key: 'schedule', dir: 'desc' },
        past: { key: 'schedule', dir: 'desc' },
        missed: { key: 'schedule', dir: 'desc' },
        cancelled: { key: 'schedule', dir: 'desc' }
      };
      let rescheduleTarget = null;
      let cancelTarget = null;

      const i18nDict = {
        en: {
          nav_dashboard: "Dashboard",
          nav_appointments: "Appointments",
          nav_followups: "Follow-up",
          nav_inquiries: "Inquiry",
          nav_settings: "Settings",
          brand_sub: "Mariveles Mental Wellness and General Hospital",
          greeting_prefix: "Good morning",
          hero_sub: "Manage your hospital appointments and book consultations across MMWGH departments.",
          next_appt: "Next Appointment",
          book_by_dept: "Book by Clinical Department",
          gen_med: "General Medical",
          neuro: "Neurology",
          psych: "Psychiatry",
          upcoming_appts: "Upcoming Appointments",
          view_all: "View all",
          book_appointment: "Book Appointment",
          booking_off: "New booking is not available",
          view_schedule: "Hospital Schedule",
          appts_title: "Appointments & Visit History",
          appts_sub: "Track your scheduled consultations, previous appointment dates, and completed clinical visits",
          tab_upcoming: "Upcoming",
          tab_past: "Completed",
          tab_missed: "Missed",
          tab_cancelled: "Cancelled",
          tab_rescheduled: "Rescheduled",
          inquiries_title: "My Inquiries",
          inquiries_sub: "Send asynchronous clinic questions, view staff replies, and book recommended visits",
          new_inquiry: "New Inquiry",
          inq_tab_all: "All",
          inq_tab_open: "Open",
          inq_tab_answered: "Answered",
          inq_tab_closed: "Resolved",
          settings_title: "Account Settings",
          settings_sub: "Manage your patient profile, language preferences, and account security",
          settings_profile: "Patient Profile",
          settings_fname: "Full name",
          settings_email: "Email address",
          settings_phone: "Contact number",
          settings_lang: "Portal Language",
          settings_save: "Save preferences",
          settings_notifs: "Notifications",
          notif_reminders_title: "Appointment reminders",
          notif_reminders_sub: "Receive notifications before your scheduled clinic visit",
          settings_security: "Security & Session",
          sec_pw_title: "Account Password",
          sec_pw_btn: "Change Password",
          sec_signout_title: "Sign out",
          sec_signout_sub: "End your active patient session",
          notifs_head: "Notifications",
          notifs_mark_read: "Mark all as read",
          notifs_clear: "Clear all notifications"
        },
        tl: {
          nav_dashboard: "Dashboard",
          nav_appointments: "Mga Appointment",
          nav_followups: "Follow-up",
          nav_inquiries: "Mga Tanong",
          nav_settings: "Mga Setting",
          brand_sub: "Mariveles Mental Wellness and General Hospital",
          greeting_prefix: "Magandang araw",
          hero_sub: "Pamahalaan ang iyong mga appointment at magpa-iskedyul sa mga departamento ng MMWGH.",
          next_appt: "Susunod na Appointment",
          book_by_dept: "Magpa-iskedyul ayon sa Departamento",
          gen_med: "Pangkalahatang Medisina",
          neuro: "Neurolohiya",
          psych: "Saykayatrya",
          upcoming_appts: "Paparating na Appointment",
          view_all: "Tingnan lahat",
          book_appointment: "Magpa-appointment",
          booking_off: "Hindi available ang bagong booking",
          view_schedule: "Iskedyul ng Ospital",
          appts_title: "Mga Appointment at Kasaysayan ng Pagbisita",
          appts_sub: "Subaybayan ang iyong mga nakatakdang konsultasyon at nakaraang mga pagbisita",
          tab_upcoming: "Paparating",
          tab_past: "Tapos Na",
          tab_missed: "Hindi Nakarating",
          tab_cancelled: "Kinansela",
          tab_rescheduled: "Na-reschedule",
          inquiries_title: "Aking mga Inquiry",
          inquiries_sub: "Magpadala ng tanong, tingnan ang tugon ng klinika, at magpa-iskedyul",
          new_inquiry: "Bagong Inquiry",
          inq_tab_all: "Lahat",
          inq_tab_open: "Bukas",
          inq_tab_answered: "Nasagot Na",
          inq_tab_closed: "Nalutas",
          settings_title: "Mga Setting ng Account",
          settings_sub: "Pamahalaan ang iyong profile, wika, at seguridad ng account",
          settings_profile: "Profile ng Pasyente",
          settings_fname: "Buong pangalan",
          settings_email: "Email address",
          settings_phone: "Numero ng telepono",
          settings_lang: "Wika ng Portal",
          settings_save: "I-save ang pagbabago",
          settings_notifs: "Mga Abiso",
          notif_reminders_title: "Paalala sa appointment",
          notif_reminders_sub: "Makatanggap ng paalala bago ang nakatakdang pagbisita",
          settings_security: "Seguridad at Sesyon",
          sec_pw_title: "Password ng Account",
          sec_pw_btn: "Palitan ang Password",
          sec_signout_title: "Mag-sign out",
          sec_signout_sub: "Tapusin ang aktibong sesyon ng pasyente",
          notifs_head: "Mga Abiso",
          notifs_mark_read: "Markahan lahat na nabasa",
          notifs_clear: "Burahin lahat ng abiso"
        }
      };

      function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
      }

      function getGreetingPrefix() {
        const hr = new Date().getHours();
        if (currentLang === 'tl') {
          if (hr < 12) return 'Magandang umaga';
          if (hr < 18) return 'Magandang hapon';
          return 'Magandang gabi';
        }
        if (hr < 12) return 'Good morning';
        if (hr < 18) return 'Good afternoon';
        return 'Good evening';
      }

      function applyLanguage(lang) {
        currentLang = lang || 'en';
        localStorage.setItem('sdn_patient_lang', currentLang);
        const t = i18nDict[currentLang] || i18nDict.en;

        const sel = document.getElementById('setLanguage');
        if (sel) sel.value = currentLang;

        document.querySelectorAll('[data-i18n]').forEach(el => {
          const key = el.getAttribute('data-i18n');
          if (t[key]) el.textContent = t[key];
        });

        const name = (portalData.profile && portalData.profile.full_name)
          ? portalData.profile.full_name.trim()
          : '<?= htmlspecialchars($patientName, ENT_QUOTES, 'UTF-8') ?>';
        const heroEl = document.getElementById('heroGreeting');
        if (heroEl) heroEl.textContent = `${getGreetingPrefix()}, ${name}`;

        if (portalData.stats) {
          const lists = splitVisitLists();
          const up = getRegularUpcomingAppointments().length;
          const btnUp = document.getElementById('btnApptUpcoming');
          const btnPast = document.getElementById('btnApptPast');
          const btnMissed = document.getElementById('btnApptMissed');
          const btnCanc = document.getElementById('btnApptCancelled');
          if (btnUp) btnUp.textContent = `${t.tab_upcoming} (${up})`;
          if (btnPast) btnPast.textContent = `${t.tab_past} (${lists.completed.length})`;
          if (btnMissed) btnMissed.textContent = `${t.tab_missed} (${lists.missed.length})`;
          if (btnCanc) btnCanc.textContent = `${t.tab_cancelled} (${lists.cancelled.length})`;

          const inqAll = patientInquiries || [];
          const inqOpen = inqAll.filter(i => i.status_key === 'open').length;
          const inqAns = inqAll.filter(i => i.status_key === 'answered').length;
          const inqClosed = inqAll.filter(i => i.status_key === 'closed' || i.status_key === 'resolved').length;
          const btnInqAll = document.getElementById('btnInqAll');
          const btnInqOpen = document.getElementById('btnInqOpen');
          const btnInqAns = document.getElementById('btnInqAnswered');
          const btnInqClosed = document.getElementById('btnInqClosed');
          if (btnInqAll) btnInqAll.textContent = `${t.inq_tab_all || 'All'} (${inqAll.length})`;
          if (btnInqOpen) btnInqOpen.textContent = `${t.inq_tab_open || 'Open'} (${inqOpen})`;
          if (btnInqAns) btnInqAns.textContent = `${t.inq_tab_answered || 'Answered'} (${inqAns})`;
          if (btnInqClosed) btnInqClosed.textContent = `${t.inq_tab_closed || 'Resolved'} (${inqClosed})`;
        }
      }

      function onLanguageChange(lang) {
        applyLanguage(lang);
      }

      async function initPortal() {
        try {
          applyLanguage(currentLang);
          let res = await fetch('/sdn/api/patient_dashboard_data.php?_=' + Date.now(), { credentials: 'same-origin' });
          if (res.status === 401) {
            await new Promise(r => setTimeout(r, 300));
            res = await fetch('/sdn/api/patient_dashboard_data.php?_=' + Date.now(), { credentials: 'same-origin' });
          }
          if (res.status === 401) {
            window.location.href = '/sdn/pages/patient-login.php';
            return;
          }
          const data = await res.json();
          if (data.success) {
            portalData = data;
            renderDynamicData();
            applyLanguage(currentLang);
            syncApptRemindersToggle();
            syncPatientLiveBaseline(data, null);
          }
          await loadPatientInquiries();
          syncPatientLiveBaseline(null, patientInquiries);
          startPatientLiveSync();
        } catch (e) {
          console.error("Portal loading error:", e);
        }
      }

      function switchView(viewName, element) {
        if (viewName === 'medications') viewName = 'dashboard';
        let targetView = document.getElementById('view-' + viewName);
        if (!targetView) {
          viewName = 'dashboard';
          targetView = document.getElementById('view-dashboard');
        }
        document.querySelectorAll('.view-section').forEach(sec => sec.classList.remove('active'));
        if (targetView) targetView.classList.add('active');

        document.querySelectorAll('.sidebar .nav-link').forEach(link => link.classList.remove('active'));
        if (element) {
          element.classList.add('active');
        } else {
          document.querySelectorAll('.sidebar .nav-link').forEach(link => {
            if (link.getAttribute('onclick') && link.getAttribute('onclick').includes(viewName)) {
              link.classList.add('active');
            }
          });
        }
        const scroller = document.querySelector('.main-content');
        if (scroller) scroller.scrollTo({ top: 0, behavior: 'smooth' });
      }

      function renderDynamicData() {
        // Profile inputs (skip overwriting while user is actively editing Settings)
        const editingSettings = Boolean(window.LingkodLiveSync && window.LingkodLiveSync.isEditingForm('#view-settings'));
        const prof = portalData.profile || {};
        if (prof.full_name) {
          if (!editingSettings) {
            const setInput = document.getElementById('setFullName');
            if (setInput) setInput.value = prof.full_name;
            const phoneInput = document.getElementById('setPhone');
            if (phoneInput) phoneInput.value = prof.contact_number || 'Not provided';
            const emailInput = document.getElementById('setEmail');
            if (emailInput && prof.email) emailInput.value = prof.email;
            const codeInput = document.getElementById('setPatientCode');
            if (codeInput) codeInput.value = prof.patient_id || '';
          }
          const topName = document.getElementById('topAvatarName');
          if (topName) topName.textContent = prof.full_name.trim().split(/\s+/)[0] || prof.full_name;
          const ddName = document.getElementById('ddFullName');
          if (ddName) ddName.textContent = prof.full_name;
          const ddId = document.getElementById('ddPatientId');
          if (ddId) ddId.textContent = prof.patient_id || prof.email || '';
          syncPatientAvatarUI(prof.profile_image || null);
          renderPatientQrCode(prof.patient_id || '', prof.full_name || '');
        }
        syncTwoStepOtpToggle(Boolean(prof.is_otp_enabled));

        // Sidebar counts
        const sideAppt = document.getElementById('sideApptCount');
        if (sideAppt) {
          const upcomingCount = getRegularUpcomingAppointments().length;
          sideAppt.textContent = upcomingCount;
          sideAppt.hidden = upcomingCount === 0;
        }
        const followUpSplit = partitionFollowUps();
        const sideFu = document.getElementById('sideFollowUpCount');
        if (sideFu) {
          sideFu.textContent = followUpSplit.active.length;
          sideFu.hidden = followUpSplit.active.length === 0;
        }
        const mobFu = document.getElementById('mobileFollowUpCount');
        if (mobFu) {
          mobFu.textContent = followUpSplit.active.length > 99 ? '99+' : String(followUpSplit.active.length);
          mobFu.classList.toggle('is-empty', followUpSplit.active.length <= 0);
        }
        syncInquiryBadgesAndQuota();

        // KPI metrics
        const upcoming = getDashboardUpcomingList();
        const scheduledVisits = upcoming.filter(item => !isPendingApproval(item));
        const pendingCount = upcoming.length - scheduledVisits.length;
        const past = portalData.past || [];

        const next = scheduledVisits[0];
        const nextDate = document.getElementById('nextApptDate');
        const nextTime = document.getElementById('nextApptTime');
        if (nextDate) nextDate.textContent = next ? next.date : 'None';
        if (nextTime) {
          const nextFor = (next && next.is_other_patient && next.patient_name) ? ` \u00B7 For ${next.patient_name}` : '';
          nextTime.textContent = next
            ? `${next.time_label} \u00B7 ${next.department}${nextFor}`
            : (pendingCount > 0 ? `${pendingCount} awaiting approval` : 'Book a consultation below');
        }

        const upVal = document.getElementById('upcomingVisitsVal');
        if (upVal) upVal.textContent = scheduledVisits.length;
        const upSub = document.getElementById('upcomingVisitsSub');
        if (upSub) upSub.textContent = pendingCount > 0 ? `${pendingCount} pending approval` : 'Confirmed bookings';

        const lists = splitVisitLists();
        const pastVal = document.getElementById('pastVisitsVal');
        if (pastVal) pastVal.textContent = lists.completed.length;
        const totalSub = document.getElementById('totalVisitsSubText');
        if (totalSub) totalSub.textContent = `${portalData.stats?.total_visits || (upcoming.length + past.length)} total bookings on file`;

        renderAppointmentViews();
        renderNotifications();
      }

      function getStatusBadgeClass(statusText) {
        const s = (statusText || '').toLowerCase();
        if (s.includes('confirm') || s.includes('consult') || s.includes('check')) return 'status-confirmed';
        if (s.includes('complete')) return 'status-completed';
        if (s.includes('cancel') || s.includes('reject') || s.includes('no-show')) return 'status-cancelled';
        return 'status-waiting';
      }

      function openUpcomingAppointments() {
        switchView('appointments');
        filterApptTab('upcoming', document.getElementById('btnApptUpcoming'));
      }

      function openCompletedAppointments() {
        switchView('appointments');
        filterApptTab('completed', document.getElementById('btnApptPast'));
      }

      function isPendingApproval(item) {
        const raw = String(item?.status_raw || '').toLowerCase().trim();
        const display = String(item?.status || '').toLowerCase().trim();
        return display === 'for approval' || ['pending', 'for_approval', 'for approval', 'for_processing'].includes(raw);
      }

      function isFollowUpAppointment(item) {
        const raw = String(item?.visit_type || '').toLowerCase();
        return Boolean(item?.is_follow_up)
          || raw.includes('follow')
          || Boolean(item?.next_visit_date || item?.follow_up_notes);
      }

      function getRegularUpcomingAppointments() {
        return (portalData.upcoming || []).filter(item => !isFollowUpAppointment(item));
      }

      function followUpPersonDeptKey(item) {
        const pName = String(item?.patient_name || '').trim().toLowerCase();
        const other = item?.is_other_patient ? '1' : '0';
        const dept = String(item?.department || '').trim().toLowerCase();
        return `${pName}|${other}|${dept}`;
      }

      function partitionFollowUps() {
        const now = new Date();
        const todayYmd = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
        const lists = splitVisitLists();
        const completedVisits = lists.completed || [];
        const upcomingVisits = portalData.upcoming || [];

        const rawSlips = Array.isArray(portalData.follow_ups)
          ? portalData.follow_ups
          : completedVisits.filter(r => String(r.status_raw || r.status || '').toLowerCase() === 'completed' && (r.next_visit_date || r.follow_up_notes));

        const active = [];
        const completed = [];
        const seenActiveIds = new Set();
        const activeByPersonDeptDate = new Map();

        // 1. Upcoming booked follow-up appointments (deduplicated by patient + department + date)
        upcomingVisits.forEach(item => {
          if (!isFollowUpAppointment(item)) return;
          const idNum = Number(item.id);
          const dateYmd = String(item.date_raw || item.date_iso || '').slice(0, 10);
          const compositeKey = dateYmd ? `${followUpPersonDeptKey(item)}|${dateYmd}` : '';

          if (compositeKey && activeByPersonDeptDate.has(compositeKey)) {
            const existing = activeByPersonDeptDate.get(compositeKey);
            if (!existing.follow_up_notes && item.follow_up_notes) existing.follow_up_notes = item.follow_up_notes;
            seenActiveIds.add(idNum);
            return;
          }

          const unified = Object.assign({ _fuKind: 'appointment' }, item);
          if (!unified.next_visit_date && dateYmd) {
            unified.next_visit_date = dateYmd;
            unified.next_visit_date_formatted = unified.date || dateYmd;
            unified.next_visit_month = unified.month || '';
            unified.next_visit_day = unified.day || '';
          }
          seenActiveIds.add(idNum);
          if (unified.parent_appointment_id) seenActiveIds.add(Number(unified.parent_appointment_id));
          if (unified.follow_up_id) seenActiveIds.add(Number(unified.follow_up_id));
          if (compositeKey) activeByPersonDeptDate.set(compositeKey, unified);
          active.push(unified);
        });

        // 2. Staff-encoded follow-up slips (merge into matching confirmed follow-up visit if present)
        rawSlips.forEach(item => {
          const idNum = Number(item.id);
          const deptNorm = String(item.department || '').trim().toLowerCase();
          const nextDate = String(item.next_visit_date || '').slice(0, 10);
          const originDate = String(item.date_raw || item.date_iso || '').slice(0, 10);
          const slipKey = followUpPersonDeptKey(item);

          const matchedActive = active.find(a => {
            if (a._fuKind !== 'appointment') return false;
            const aId = Number(a.id);
            if (aId === idNum) return true;
            if (a.parent_appointment_id && Number(a.parent_appointment_id) === idNum) return true;
            if (a.follow_up_id && Number(a.follow_up_id) === idNum) return true;
            if (item.follow_up_id && Number(item.follow_up_id) === aId) return true;
            if (nextDate && followUpPersonDeptKey(a) === slipKey) {
              const aDate = String(a.date_raw || a.date_iso || '').slice(0, 10);
              const aFrom = String(a.rescheduled_from_date_raw || '').slice(0, 10);
              return aDate === nextDate || (aFrom && aFrom === nextDate);
            }
            return false;
          });

          if (matchedActive) {
            seenActiveIds.add(idNum);
            if (!matchedActive.parent_appointment_id) matchedActive.parent_appointment_id = idNum;
            if (!matchedActive.follow_up_notes && item.follow_up_notes) matchedActive.follow_up_notes = item.follow_up_notes;
            if (item.encoded_by && item.encoded_by !== 'Online Portal') matchedActive.encoded_by = item.encoded_by;
            if (item.encoded_date) matchedActive.encoded_date = item.encoded_date;
            if (item.encoded_date_raw) matchedActive.encoded_date_raw = item.encoded_date_raw;
            if (item.attended_date) matchedActive.attended_date = item.attended_date;
            matchedActive.merged_follow_up_slip = true;
            return;
          }

          const fulfilledByLaterVisit = completedVisits.some(other => {
            if (Number(other.id) === idNum) return false;
            if (deptNorm && String(other.department || '').trim().toLowerCase() !== deptNorm) return false;
            const otherDate = String(other.date_raw || other.date_iso || '').slice(0, 10);
            if (!otherDate) return false;
            return nextDate ? otherDate >= nextDate : (originDate && otherDate > originDate);
          });

          const isDatePast = Boolean(nextDate && nextDate < todayYmd);
          if (fulfilledByLaterVisit || isDatePast) {
            completed.push(item);
          } else if (!seenActiveIds.has(idNum)) {
            seenActiveIds.add(idNum);
            active.push(Object.assign({ _fuKind: 'slip' }, item));
          }
        });

        // 3. Booked follow-up visits already marked Completed (exclude origin visits of active follow-ups)
        completedVisits.forEach(item => {
          const idNum = Number(item.id);
          if (seenActiveIds.has(idNum)) return;
          const alreadyListed = completed.some(c => Number(c.id) === idNum);
          if (alreadyListed) return;
          const nextDate = String(item.next_visit_date || '').slice(0, 10);
          if (nextDate && activeByPersonDeptDate.has(`${followUpPersonDeptKey(item)}|${nextDate}`)) return;
          if (isFollowUpAppointment(item)) {
            completed.push(item);
          }
        });

        return { active, completed };
      }

      function renderFollowUpCardRow(item) {
        const isBookedAppt = item._fuKind === 'appointment';
        const badgeMonth = isBookedAppt ? (item.month || '') : (item.next_visit_month || item.month || '');
        const badgeDay = isBookedAppt ? (item.day || '') : (item.next_visit_day || item.day || '');
        const fuDateLabel = isBookedAppt
          ? `${item.date || ''}${item.time_label ? ' · ' + item.time_label : ''}`
          : (item.next_visit_date_formatted || 'As advised by physician');
        const fuModeLabel = isBookedAppt
          ? (item.mode ? ` · ${item.mode}` : '')
          : (item.follow_up_mode ? ` · ${item.follow_up_mode}` : '');
        const physicianLine = (isBookedAppt && item.doctor)
          ? `<span class="appt-sched-sub">Physician: ${escapeHtml(item.doctor)}</span>`
          : '';
        const showEncodedMeta = (!isBookedAppt && item.encoded_date)
          || (isBookedAppt && item.encoded_date && (item.merged_follow_up_slip || item.encoded_date_raw));
        const encodedLine = showEncodedMeta
          ? `<span class="appt-sched-sub">Encoded ${escapeHtml(item.encoded_date)}${item.encoded_by ? ' &middot; ' + escapeHtml(item.encoded_by) : ''}</span>`
          : '';
        const notesInfo = item.follow_up_notes ? `<span class="teleconsult-session-note">Instructions: ${escapeHtml(item.follow_up_notes)}</span>` : '';
        const slipIcon = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line><path d="m9 16 2 2 4-4"></path></svg>';
        const rightControlsHtml = isBookedAppt
          ? `<div class="status-pill ${getStatusBadgeClass(item.status)}"><span class="status-dot" aria-hidden="true"></span><span>${escapeHtml(item.status || 'Confirmed')}</span></div><div class="appt-actions-cell inline-flex items-center justify-end gap-1.5 whitespace-nowrap">${renderRowInlineActions(item)}</div>`
          : `<button type="button" class="btn-row-act is-icon is-slip" title="View Slip" aria-label="View Slip" onclick="event.stopPropagation(); openPatientSlipById(${Number(item.id)}, 'followUp')">${slipIcon}</button>`;

        return `<div class="item-row" style="cursor:default;">
          <div class="appt-info-left">
            <div class="date-badge">
              <span class="date-month">${escapeHtml(badgeMonth)}</span>
              <span class="date-day">${escapeHtml(badgeDay)}</span>
            </div>
            <div class="appt-desc">
              <div class="appt-title-row">
                <span class="appt-title">${escapeHtml(item.department)} Follow-Up</span>
                <span class="appt-visit-badge is-followup">${isBookedAppt ? 'Follow-Up Visit' : 'Follow-Up Slip'}</span>
                ${renderRescheduledBadge(item, isBookedAppt)}
              </div>
              <div class="appt-meta-row">
                <span class="appt-code-tag">${escapeHtml(item.patient_code)}</span>
                ${renderOtherPatientBadge(item)}
              </div>
              ${notesInfo}
            </div>
          </div>
          <div class="appt-schedule-col">
            <span class="appt-sched-line">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
              <span>Follow-Up: ${escapeHtml(fuDateLabel)}${escapeHtml(fuModeLabel)}</span>
            </span>
            ${physicianLine}
            ${encodedLine}
          </div>
          <div class="appt-status-col">
            ${rightControlsHtml}
          </div>
        </div>`;
      }

      let dashFollowUpsExpanded = false;
      function toggleDashFollowUps() {
        dashFollowUpsExpanded = !dashFollowUpsExpanded;
        renderDashFollowUps();
      }

      function renderDashFollowUps() {
        const card = document.getElementById('dashFollowUpsCard');
        const list = document.getElementById('dashFollowUpsList');
        const toggleBtn = document.getElementById('dashFollowUpsToggle');
        if (!card || !list) return;
        const items = partitionFollowUps().active;
        if (!items.length) {
          card.style.display = 'none';
          list.innerHTML = '';
          if (toggleBtn) toggleBtn.style.display = 'none';
          return;
        }
        card.style.display = '';
        const visibleItems = dashFollowUpsExpanded ? items : items.slice(0, 2);
        list.classList.toggle('is-scrollable', dashFollowUpsExpanded && items.length > 2);
        if (toggleBtn) {
          if (items.length > 2) {
            toggleBtn.style.display = '';
            toggleBtn.textContent = dashFollowUpsExpanded
              ? 'Show fewer'
              : `Show all ${items.length} follow-up slips`;
          } else {
            toggleBtn.style.display = 'none';
          }
        }
        list.innerHTML = visibleItems.map(renderFollowUpCardRow).join('');
      }

      function renderFollowUpsView() {
        const list = document.getElementById('followUpsPageList');
        const metaSub = document.getElementById('followUpsMetaSub');
        if (!list) return;

        const { active, completed } = partitionFollowUps();
        if (metaSub) {
          metaSub.textContent = active.length
            ? `${active.length} active follow-up ${active.length === 1 ? 'schedule' : 'schedules'}`
            : 'No pending follow-up schedules right now';
        }

        if (!active.length) {
          list.innerHTML = `<div class="empty-state-box">
            <div class="empty-state-icon">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
            </div>
            <div class="empty-state-title">No Active Follow-Up Appointments</div>
            <p class="empty-state-desc" style="margin-bottom:${completed.length ? '0.9rem' : '0'};">Scheduled follow-up visits and clinic return slips will appear here. Once completed, they move to Appointments &rarr; Completed.</p>
            ${completed.length ? '<button type="button" class="btn-outline-sm" onclick="openCompletedAppointments()">View Completed Visits</button>' : ''}
          </div>`;
        } else {
          list.innerHTML = active.map(renderFollowUpCardRow).join('');
        }
      }

      function scheduleSortKey(item) {
        return `${item?.date_raw || item?.date_iso || ''} ${item?.time_iso || '00:00:00'}`;
      }

      function compareAppointments(a, b, sort) {
        const key = sort?.key || 'schedule';
        const factor = sort?.dir === 'desc' ? -1 : 1;
        let cmp = 0;
        if (key === 'status') {
          cmp = String(a.status || '').localeCompare(String(b.status || ''), undefined, { sensitivity: 'base' });
        } else if (key === 'consultation') {
          cmp = String(a.title || '').localeCompare(String(b.title || ''), undefined, { sensitivity: 'base' });
        } else {
          cmp = scheduleSortKey(a).localeCompare(scheduleSortKey(b));
        }
        if (cmp !== 0) return cmp * factor;
        const scheduleTie = scheduleSortKey(a).localeCompare(scheduleSortKey(b));
        if (scheduleTie !== 0) return scheduleTie;
        return String(a.patient_code || '').localeCompare(String(b.patient_code || ''));
      }

      function sortDirectionLabel(sort) {
        if (sort.key === 'schedule') return sort.dir === 'asc' ? 'soonest first' : 'latest first';
        return sort.dir === 'asc' ? 'A to Z' : 'Z to A';
      }

      function syncApptSortUi() {
        document.querySelectorAll('#apptVisitTable thead th[data-sort]').forEach(th => {
          const key = th.getAttribute('data-sort');
          const active = key === apptSort.key;
          th.setAttribute('aria-sort', active ? (apptSort.dir === 'asc' ? 'ascending' : 'descending') : 'none');
        });
        const sel = document.getElementById('apptSortSelect');
        if (sel) sel.value = `${apptSort.key}-${apptSort.dir}`;
        const live = document.getElementById('apptSortStatus');
        const names = { schedule: 'schedule', consultation: 'consultation', status: 'status' };
        if (live) live.textContent = `Sorted by ${names[apptSort.key] || 'schedule'}, ${sortDirectionLabel(apptSort)}.`;
      }

      function toggleApptSort(key) {
        if (apptSort.key === key) {
          apptSort.dir = apptSort.dir === 'asc' ? 'desc' : 'asc';
        } else {
          apptSort = { key, dir: 'asc' };
        }
        syncApptSortUi();
        paintAppointmentList();
      }

      function onApptSortChange(value) {
        const parts = String(value || '').split('-');
        const key = parts[0];
        const dir = parts[1] === 'desc' ? 'desc' : 'asc';
        if (!['schedule', 'consultation', 'status'].includes(key)) return;
        apptSort = { key, dir };
        syncApptSortUi();
        paintAppointmentList();
      }

      function calendarDaysUntil(ymd) {
        if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return null;
        const now = new Date();
        const todayUtc = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate());
        const parts = ymd.split('-').map(Number);
        const targetUtc = Date.UTC(parts[0], parts[1] - 1, parts[2]);
        return Math.round((targetUtc - todayUtc) / 86400000);
      }

      function getDashboardUpcomingList() {
        const base = (portalData.upcoming || []).slice();
        const seenIds = new Set(base.map(i => Number(i.id)));
        const activeFollowUps = partitionFollowUps().active || [];

        activeFollowUps.forEach(item => {
          if (item._fuKind !== 'slip') return;
          const nextYmd = String(item.next_visit_date || '').slice(0, 10);
          const daysUntil = calendarDaysUntil(nextYmd);
          if (daysUntil === null || daysUntil < 0 || daysUntil > 2) return;
          if (seenIds.has(Number(item.id))) return;
          seenIds.add(Number(item.id));
          const whenLabel = daysUntil === 0 ? 'Today' : (daysUntil === 1 ? 'Tomorrow' : 'In 2 days');
          base.push(Object.assign({}, item, {
            _isImminentFollowUp: true,
            title: `${item.department || 'Clinic'} Follow-Up`,
            month: item.next_visit_month || item.month || '',
            day: item.next_visit_day || item.day || '',
            date: item.next_visit_date_formatted || nextYmd,
            date_raw: nextYmd,
            date_iso: nextYmd,
            time_iso: '08:00:00',
            time_label: whenLabel,
            mode: item.follow_up_mode || item.mode || 'Face-to-Face',
            consult_mode: item.follow_up_mode || item.consult_mode || 'Face-to-Face',
            is_follow_up: true,
            visit_type: 'Follow-up',
            status: 'Confirmed'
          }));
        });

        return base.sort((a, b) => compareAppointments(a, b, { key: 'schedule', dir: 'asc' }));
      }

      let patientInquiries = [];
      let patientInqMaxOpen = 2;
      let activePatientThreadId = null;

      function syncInquiryBadgesAndQuota() {
        const list = patientInquiries || [];
        const openCount = list.filter(i => i.status_key === 'open').length;
        const unreadCount = list.filter(i => i.patient_unread).length;
        const badgeCount = unreadCount > 0 ? unreadCount : openCount;

        const sideInq = document.getElementById('sideInquiryCount');
        if (sideInq) {
          sideInq.textContent = badgeCount;
          sideInq.hidden = badgeCount === 0;
        }
        const mobInq = document.getElementById('mobileInquiryCount');
        if (mobInq) {
          mobInq.textContent = badgeCount > 99 ? '99+' : String(badgeCount);
          mobInq.classList.toggle('is-empty', badgeCount <= 0);
        }

        const btnNew = document.getElementById('btnOpenNewInquiry');
        const quotaBanner = document.getElementById('inquiryQuotaBanner');
        const atLimit = openCount >= patientInqMaxOpen;
        if (btnNew) {
          btnNew.disabled = atLimit;
          btnNew.title = atLimit ? 'Maximum of 2 active open inquiries reached' : 'Create a new online inquiry';
        }
        if (quotaBanner) {
          if (openCount > 0) {
            quotaBanner.style.display = 'flex';
            quotaBanner.classList.toggle('is-full', atLimit);
            quotaBanner.innerHTML = atLimit
              ? `<span><strong>Active inquiry limit reached (${openCount}/${patientInqMaxOpen} Open).</strong> Wait for clinic staff to answer or resolve an existing inquiry before opening a new one.</span>`
              : `<span>Active open inquiries: <strong>${openCount} of ${patientInqMaxOpen}</strong> &middot; Clinic team typically responds within 24 hours (Mon&ndash;Sat, 8:00 AM &ndash; 5:00 PM).</span>`;
          } else {
            quotaBanner.style.display = 'none';
          }
        }
      }

      async function loadPatientInquiries() {
        try {
          const res = await fetch('/sdn/api/inquiries.php?scope=patient&_=' + Date.now(), { credentials: 'same-origin' });
          if (!res.ok) return;
          const data = await res.json();
          if (data && data.success) {
            patientInquiries = Array.isArray(data.inquiries) ? data.inquiries : [];
            patientInqMaxOpen = Number(data.max_active_open || 2);
            syncInquiryBadgesAndQuota();
            applyLanguage(currentLang);
            renderInquiriesView();
          }
        } catch (e) {
          console.warn('Could not load patient inquiries:', e);
        }
      }

      function openCreateInquiryModal() {
        const openCount = (patientInquiries || []).filter(i => i.status_key === 'open').length;
        if (openCount >= patientInqMaxOpen) {
          showPortalToast('Active Limit Reached', 'You can have up to 2 open inquiries at a time.', 'error');
          return;
        }
        const errEl = document.getElementById('createInquiryError');
        if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }
        const subj = document.getElementById('inqSubjectInput');
        const msg = document.getElementById('inqMessageInput');
        if (subj) subj.value = '';
        if (msg) msg.value = '';
        document.getElementById('createInquiryModal')?.classList.add('active');
        setTimeout(() => subj?.focus(), 40);
      }

      function closeCreateInquiryModal() {
        document.getElementById('createInquiryModal')?.classList.remove('active');
      }

      async function submitNewInquiry() {
        const dept = document.getElementById('inqDeptSelect')?.value || 'General Inquiry';
        const subject = (document.getElementById('inqSubjectInput')?.value || '').trim();
        const message = (document.getElementById('inqMessageInput')?.value || '').trim();
        const errEl = document.getElementById('createInquiryError');
        const btn = document.getElementById('btnSubmitInquiry');

        if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }
        if (!subject) {
          if (errEl) { errEl.textContent = 'Please enter a subject or concern.'; errEl.style.display = 'block'; }
          return;
        }
        if (!message) {
          if (errEl) { errEl.textContent = 'Please enter your message.'; errEl.style.display = 'block'; }
          return;
        }

        setButtonLoading(btn, true, 'Submitting...');
        try {
          const res = await fetch('/sdn/api/inquiries.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'create', department: dept, subject, message })
          });
          const data = await res.json();
          if (!res.ok || !data.success) {
            if (errEl) { errEl.textContent = data.message || 'Could not submit inquiry.'; errEl.style.display = 'block'; }
            return;
          }
          closeCreateInquiryModal();
          showPortalToast('Inquiry Submitted', data.message || 'Your inquiry has been submitted.', 'success');
          await loadPatientInquiries();
        } catch (e) {
          if (errEl) { errEl.textContent = 'Network error. Please try again.'; errEl.style.display = 'block'; }
        } finally {
          setButtonLoading(btn, false);
        }
      }

      function closeInquiryThreadModal() {
        document.getElementById('inquiryThreadModal')?.classList.remove('active');
        activePatientThreadId = null;
      }

      function paintPatientInquiryThread(inq, messages) {
        const subjEl = document.getElementById('inqThreadSubject');
        const metaEl = document.getElementById('inqThreadMeta');
        const msgBox = document.getElementById('inqThreadMessages');
        const ctaBar = document.getElementById('inqBookCtaBar');
        const ctaLbl = document.getElementById('inqBookCtaLabel');
        const ctaLink = document.getElementById('inqBookCtaLink');
        const replyBox = document.getElementById('inqReplyComposer');
        const closedBox = document.getElementById('inqClosedNotice');

        if (subjEl) subjEl.textContent = inq.subject || 'Inquiry Thread';
        if (metaEl) {
          const isResolved = inq.status_key === 'closed' || inq.status_key === 'resolved';
          const statusLabel = isResolved ? 'Resolved' : (inq.status || 'Open');
          metaEl.innerHTML = `
            <span class="appt-code-tag">${escapeHtml(inq.reference_no)}</span>
            <span class="inquiry-dept-pill">${escapeHtml(inq.department)}</span>
            <span class="status-pill ${getInquiryStatusClass(inq)}"><span class="status-dot" aria-hidden="true"></span><span>${escapeHtml(statusLabel)}</span></span>
          `;
        }
        if (msgBox) {
          msgBox.innerHTML = (messages || []).map(m => {
            const roleCls = m.sender_role === 'patient' ? 'is-patient' : (m.sender_role === 'staff' ? 'is-staff' : 'is-system');
            const metaLine = m.sender_role === 'system'
              ? ''
              : `<div class="inq-msg-meta">${escapeHtml(m.sender_role === 'patient' ? 'You' : m.sender_name)} &middot; ${escapeHtml(m.date_label)}</div>`;
            return `<div class="inq-msg-row ${roleCls}">
              <div class="inq-msg-bubble">${escapeHtml(m.message)}</div>
              ${metaLine}
            </div>`;
          }).join('');
          msgBox.scrollTop = msgBox.scrollHeight;
        }

        const recDept = inq.recommended_department || (['General Medical', 'Psychiatry', 'Neurology'].includes(inq.department) ? inq.department : '');
        if (ctaBar && ctaLink && <?= $bookingEnabled ? 'true' : 'false' ?>) {
          ctaBar.style.display = 'flex';
          const targetDept = recDept || 'General Medical';
          if (ctaLbl) {
            ctaLbl.innerHTML = recDept
              ? `Recommended department: <strong>${escapeHtml(recDept)}</strong>`
              : 'Ready to schedule an outpatient visit?';
          }
          const inqParam = inq.reference_no || inq.id || '';
          ctaLink.href = `/sdn/pages/patient-book-appointment.php?dept=${encodeURIComponent(targetDept)}${inqParam ? `&inquiry_id=${encodeURIComponent(inqParam)}` : ''}`;
        } else if (ctaBar) {
          ctaBar.style.display = 'none';
        }

        const isClosed = inq.status_key === 'closed' || inq.status_key === 'resolved';
        if (replyBox) replyBox.style.display = isClosed ? 'none' : 'flex';
        if (closedBox) closedBox.style.display = isClosed ? 'block' : 'none';
      }

      const patientInquiryThreadCache = new Map();
      const patientDebounce = (fn, delay = 250) => {
        let t = null;
        return (...args) => {
          clearTimeout(t);
          t = setTimeout(() => fn(...args), delay);
        };
      };
      const debouncedPaintAppointmentList = patientDebounce(() => paintAppointmentList(), 250);
      const debouncedRenderInquiriesView = patientDebounce(() => renderInquiriesView(), 250);

      async function openInquiryThreadModal(id) {
        activePatientThreadId = Number(id);
        const modal = document.getElementById('inquiryThreadModal');
        const msgBox = document.getElementById('inqThreadMessages');
        const errEl = document.getElementById('inqReplyError');
        const input = document.getElementById('inqReplyInput');
        if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }
        if (input) input.value = '';
        modal?.classList.add('active');

        const cached = patientInquiryThreadCache.get(activePatientThreadId);
        const isFresh = Boolean(cached && (Date.now() - cached.ts) < 30000);
        if (cached) {
          paintPatientInquiryThread(cached.inquiry, cached.messages || []);
          if (isFresh && !cached.inquiry?.patient_unread) return;
        } else if (msgBox) {
          msgBox.innerHTML = '<div style="text-align:center; padding:24px; color:#64748b; font-size:0.84rem;">Loading conversation...</div>';
        }

        try {
          const res = await fetch(`/sdn/api/inquiries.php?scope=patient&id=${activePatientThreadId}&_=${Date.now()}`, { credentials: 'same-origin' });
          const data = await res.json();
          if (!res.ok || !data.success || !data.inquiry) {
            if (!cached && msgBox) msgBox.innerHTML = '<div style="text-align:center; padding:24px; color:#b91c1c; font-size:0.84rem;">Could not load this inquiry thread.</div>';
            return;
          }
          patientInquiryThreadCache.set(Number(data.inquiry.id), {
            ts: Date.now(),
            inquiry: data.inquiry,
            messages: data.messages || []
          });
          paintPatientInquiryThread(data.inquiry, data.messages || []);
          // Update local unread state immediately
          const idx = patientInquiries.findIndex(x => Number(x.id) === Number(data.inquiry.id));
          if (idx >= 0) {
            patientInquiries[idx] = data.inquiry;
            syncInquiryBadgesAndQuota();
            renderInquiriesView();
          }
        } catch (e) {
          if (!cached && msgBox) msgBox.innerHTML = '<div style="text-align:center; padding:24px; color:#b91c1c; font-size:0.84rem;">Network error loading thread.</div>';
        }
      }

      async function submitPatientInquiryReply() {
        if (!activePatientThreadId) return;
        const input = document.getElementById('inqReplyInput');
        const errEl = document.getElementById('inqReplyError');
        const btn = document.getElementById('btnSendInqReply');
        const message = (input?.value || '').trim();
        if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }
        if (!message) {
          if (errEl) { errEl.textContent = 'Please type your follow-up message.'; errEl.style.display = 'block'; }
          return;
        }
        setButtonLoading(btn, true, 'Sending...');
        try {
          const res = await fetch('/sdn/api/inquiries.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'patient_reply', inquiry_id: activePatientThreadId, message })
          });
          const data = await res.json();
          if (!res.ok || !data.success) {
            if (errEl) { errEl.textContent = data.message || 'Could not send message.'; errEl.style.display = 'block'; }
            return;
          }
          if (input) input.value = '';
          patientInquiryThreadCache.set(Number(data.inquiry.id), {
            ts: Date.now(),
            inquiry: data.inquiry,
            messages: data.messages || []
          });
          paintPatientInquiryThread(data.inquiry, data.messages || []);
          await loadPatientInquiries();
          showPortalToast('Follow-Up Sent', 'Your reply has been added to this inquiry.', 'success');
        } catch (e) {
          if (errEl) { errEl.textContent = 'Network error. Please try again.'; errEl.style.display = 'block'; }
        } finally {
          setButtonLoading(btn, false);
        }
      }

      function filterInquiryTab(tab, btn) {
        currentInquiryTab = tab || 'all';
        document.querySelectorAll('#view-inquiries .filter-pill').forEach(p => {
          p.classList.remove('active');
          p.setAttribute('aria-selected', 'false');
        });
        if (btn) {
          btn.classList.add('active');
          btn.setAttribute('aria-selected', 'true');
        }
        renderInquiriesView();
      }

      function clearInquirySearch() {
        const inp = document.getElementById('inquirySearchInput');
        if (inp) inp.value = '';
        renderInquiriesView();
      }

      function getInquiryStatusClass(item) {
        if (item?.status_key === 'answered') return 'status-completed';
        if (item?.status_key === 'closed' || item?.status_key === 'resolved') return 'status-cancelled';
        return 'status-waiting';
      }

      function renderInquiriesView() {
        const list = document.getElementById('inquiriesPageList');
        const metaEl = document.getElementById('inquiryResultMeta');
        if (!list) return;

        const q = (document.getElementById('inquirySearchInput')?.value || '').toLowerCase().trim();
        let rows = (patientInquiries || []).slice();
        if (currentInquiryTab === 'open') {
          rows = rows.filter(i => i.status_key === 'open');
        } else if (currentInquiryTab === 'answered') {
          rows = rows.filter(i => i.status_key === 'answered');
        } else if (currentInquiryTab === 'closed') {
          rows = rows.filter(i => i.status_key === 'closed' || i.status_key === 'resolved');
        }
        if (q) {
          rows = rows.filter(i =>
            String(i.department || '').toLowerCase().includes(q) ||
            String(i.reference_no || '').toLowerCase().includes(q) ||
            String(i.subject || '').toLowerCase().includes(q) ||
            String(i.last_message_preview || '').toLowerCase().includes(q)
          );
        }

        if (metaEl) {
          metaEl.textContent = `${rows.length} ${rows.length === 1 ? 'inquiry' : 'inquiries'}`;
        }

        if (!rows.length) {
          if (q) {
            list.innerHTML = `<div class="empty-state-box">
              <div class="empty-state-icon blue">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
              </div>
              <div class="empty-state-title">No Matching Inquiries</div>
              <p class="empty-state-desc">No inquiry records matched "${escapeHtml(q)}".</p>
              <button type="button" class="btn-outline-sm" onclick="clearInquirySearch()">Clear Search</button>
            </div>`;
            return;
          }

          const emptyTitle = currentInquiryTab === 'open'
            ? 'No Open Inquiries'
            : (currentInquiryTab === 'answered'
              ? 'No Answered Inquiries'
              : (currentInquiryTab === 'closed' ? 'No Resolved Inquiries' : 'No Inquiries Yet'));
          const emptyDesc = currentInquiryTab === 'all'
            ? 'Have a pre-screening question for a department? Submit an inquiry and receive a reply within 24–48 business hours.'
            : 'No inquiries in this category yet.';
          const ctaHtml = currentInquiryTab === 'all'
            ? '<button type="button" class="btn-outline-sm" onclick="openCreateInquiryModal()">New Inquiry</button>'
            : '';

          list.innerHTML = `<div class="empty-state-box">
            <div class="empty-state-icon">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path><line x1="9" y1="9" x2="15" y2="9"></line><line x1="9" y1="13" x2="13" y2="13"></line></svg>
            </div>
            <div class="empty-state-title">${emptyTitle}</div>
            <p class="empty-state-desc" style="margin-bottom:${ctaHtml ? '0.9rem' : '0'};">${emptyDesc}</p>
            ${ctaHtml}
          </div>`;
          return;
        }

        list.innerHTML = rows.map(item => {
          const stClass = getInquiryStatusClass(item);
          const unreadPill = item.patient_unread
            ? '<span class="inquiry-unread-pill"><span class="inquiry-unread-dot" aria-hidden="true"></span>New Reply</span>'
            : '';
          return `<article class="inquiry-row is-clickable${item.patient_unread ? ' is-unread' : ''}" role="button" tabindex="0" onclick="openInquiryThreadModal(${Number(item.id)})" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openInquiryThreadModal(${Number(item.id)});}">
            <div class="inquiry-main">
              <div class="date-badge">
                <span class="date-month">${escapeHtml(item.month || '')}</span>
                <span class="date-day">${escapeHtml(item.day || '')}</span>
              </div>
              <div class="inquiry-body">
                <div class="appt-title-row">
                  <span class="appt-title">${escapeHtml(item.subject || 'Clinic Inquiry')}</span>
                  ${unreadPill}
                </div>
                <div class="appt-meta-row">
                  <span class="appt-code-tag">${escapeHtml(item.reference_no || '')}</span>
                  <span class="inquiry-dept-pill">${escapeHtml(item.department || 'General Inquiry')}</span>
                </div>
                ${item.last_message_preview ? `<p class="inquiry-question">${escapeHtml(item.last_message_preview)}</p>` : ''}
              </div>
            </div>
            <div class="inquiry-side">
              <div class="status-pill ${stClass}">
                <span class="status-dot" aria-hidden="true"></span>
                <span>${escapeHtml((item.status_key === 'closed' || item.status_key === 'resolved') ? 'Resolved' : (item.status || 'Open'))}</span>
              </div>
              <span class="inquiry-sub-meta">${escapeHtml(item.last_activity_date || item.submitted_date || '')} &middot; Open thread &rarr;</span>
            </div>
          </article>`;
        }).join('');
      }

      function renderAppointmentViews() {
        const upcoming = getDashboardUpcomingList();
        const dash = document.getElementById('dashUpcomingList');
        const dashTable = document.getElementById('dashVisitTable');
        if (dashTable) dashTable.classList.toggle('is-empty', upcoming.length === 0);
        if (dash) {
          dash.innerHTML = upcoming.length
            ? upcoming.slice(0, 4).map(apptDashRow).join('')
            : `<tr class="visit-empty-row"><td colspan="4">
              <div class="empty-state-box compact">
                <div class="empty-state-icon" style="width:44px; height:44px; margin-bottom:0.75rem;">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                </div>
                <div class="empty-state-title">No Upcoming Visits</div>
                <p class="empty-state-desc" style="margin-bottom:0;">You don't have any appointments scheduled yet.</p>
              </div>
            </td></tr>`;
        }
        renderDashFollowUps();
        renderFollowUpsView();
        renderInquiriesView();
        paintAppointmentList();
      }

      function renderRowInlineActions(item) {
        if (!item) return '<span class="appt-action-empty" aria-label="No actions available">&mdash;</span>';
        const id = Number(item.id);
        const st = String(item.status || '').toLowerCase().trim();
        const stRaw = String(item.status_raw || '').toLowerCase().trim();
        const isResched = Boolean(item.is_rescheduled || item.moved_by_staff);
        const btns = [];

        const summaryIcon = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>';
        const rxIcon = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m10.5 20.5 10-10a4.95 4.95 0 1 0-7-7l-10 10a4.95 4.95 0 1 0 7 7Z"></path><path d="m8.5 8.5 7 7"></path></svg>';
        const reschedIcon = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><polyline points="12 7 12 12 15.5 14"></polyline></svg>';
        const cancelIcon = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>';
        const slipIcon = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line><path d="m9 16 2 2 4-4"></path></svg>';

        if (item._isImminentFollowUp) {
          btns.push(`<button type="button" class="btn-row-act is-icon is-slip" title="View Slip" aria-label="View Follow-Up Slip" onclick="event.stopPropagation(); openPatientSlipById(${id}, 'followUp')">${slipIcon}</button>`);
          return btns.join('');
        }

        const isCompleted = st === 'completed' || stRaw === 'completed';
        const isCancelledOrMissed = ['cancelled', 'rejected', 'declined', 'missed', 'no-show', 'no_show'].includes(st)
          || ['cancelled', 'cancelled_by_patient', 'rejected', 'declined', 'no-show', 'no_show', 'missed'].includes(stRaw);
        const isPending = isPendingApproval(item);
        const isConfirmedLike = !isCompleted && !isCancelledOrMissed && !isPending && (
          ['confirmed', 'approved', 'checked in', 'in consultation', 'rescheduled'].includes(st)
          || ['approved', 'confirmed', 'scheduled', 'arrived', 'ongoing', 'in_consultation', 'rescheduled'].includes(stRaw)
        );

        if (isCompleted) {
          btns.push(`<button type="button" class="btn-row-act is-icon is-summary" title="View Summary" aria-label="View Summary" onclick="event.stopPropagation(); openVisitSummaryModal(${id})">${summaryIcon}</button>`);
          btns.push(`<button type="button" class="btn-row-act is-icon is-rx" title="Print Prescription (Rx)" aria-label="Print Prescription (Rx)" onclick="event.stopPropagation(); openPatientPostConsultDoc(${id}, 'rx')">${rxIcon}</button>`);
        } else if (isPending) {
          if (item.can_reschedule) {
            btns.push(`<button type="button" class="btn-row-act is-icon is-resched" title="Reschedule Appointment" aria-label="Reschedule Appointment" onclick="event.stopPropagation(); openRescheduleModal(${id})">${reschedIcon}</button>`);
          }
          if (item.can_cancel) {
            btns.push(`<button type="button" class="btn-row-act is-icon is-cancel" title="Cancel Appointment" aria-label="Cancel Appointment" onclick="event.stopPropagation(); openCancelModal(${id})">${cancelIcon}</button>`);
          }
        } else if (isConfirmedLike) {
          if (isFollowUpAppointment(item) && window.PatientSlip && window.PatientSlip.canGenerateSlip(item, 'followUp')) {
            btns.push(`<button type="button" class="btn-row-act is-icon is-slip" title="View Slip" aria-label="View Follow-Up Slip" onclick="event.stopPropagation(); openPatientSlipById(${id}, 'followUp')">${slipIcon}</button>`);
          } else if (isResched && window.PatientSlip && window.PatientSlip.canGenerateSlip(item, 'rescheduled')) {
            btns.push(`<button type="button" class="btn-row-act is-icon is-slip" title="View Slip" aria-label="View Rescheduled Slip" onclick="event.stopPropagation(); openPatientSlipById(${id}, 'rescheduled')">${slipIcon}</button>`);
          } else if (window.PatientSlip && window.PatientSlip.canGenerateSlip(item, 'appointment')) {
            btns.push(`<button type="button" class="btn-row-act is-icon is-slip" title="View Slip" aria-label="View Appointment Slip" onclick="event.stopPropagation(); openPatientSlipById(${id}, 'appointment')">${slipIcon}</button>`);
          }
          if (item.can_reschedule) {
            btns.push(`<button type="button" class="btn-row-act is-icon is-resched" title="Reschedule Appointment" aria-label="Reschedule Appointment" onclick="event.stopPropagation(); openRescheduleModal(${id})">${reschedIcon}</button>`);
          }
          if (item.can_cancel) {
            btns.push(`<button type="button" class="btn-row-act is-icon is-cancel" title="Cancel Appointment" aria-label="Cancel Appointment" onclick="event.stopPropagation(); openCancelModal(${id})">${cancelIcon}</button>`);
          }
        } else if (isCancelledOrMissed) {
          if (isResched && window.PatientSlip && window.PatientSlip.canGenerateSlip(item, 'rescheduled')) {
            btns.push(`<button type="button" class="btn-row-act is-icon is-slip" title="View Slip" aria-label="View Rescheduled Slip" onclick="event.stopPropagation(); openPatientSlipById(${id}, 'rescheduled')">${slipIcon}</button>`);
          }
        }

        return btns.length ? btns.join('') : '<span class="appt-action-empty" aria-label="No actions available">&mdash;</span>';
      }

      function renderOtherPatientBadge(item) {
        if (!item || !item.is_other_patient) return '';
        const rel = item.relationship_to_patient ? ` (${item.relationship_to_patient})` : '';
        const label = item.patient_name
          ? `For ${item.patient_name}${rel}`
          : 'For another patient';
        return `<span class="appt-other-badge">${escapeHtml(label)}</span>`;
      }

      function renderVisitTypeBadge(item, isCompletedContext = false) {
        if (isCompletedContext || String(item?.status_raw || item?.status || '').toLowerCase() === 'completed') {
          return '';
        }
        if (!isFollowUpAppointment(item)) return '';
        return `<span class="appt-visit-badge is-followup">Follow-up</span>`;
      }

      function renderRescheduledBadge(item, isUpcomingContext) {
        if (!isUpcomingContext) return '';
        if (!item?.is_rescheduled) return '';
        return `<span class="appt-resched-badge">Rescheduled</span>`;
      }

      function renderMovedNote(item, isUpcomingContext) {
        if (!isUpcomingContext) return '';
        if (item?.moved_by_staff) {
          return `<span class="appt-resched-note">Moved to ${escapeHtml(item.date)}</span>`;
        }
        if (item?.is_rescheduled && item?.rescheduled_from_date) {
          return `<span class="appt-resched-note">Moved from ${escapeHtml(item.rescheduled_from_date)}</span>`;
        }
        return '';
      }

      function renderModeAndTeleconsultBlock(item) {
        const isTele = String(item?.mode || '').trim().toLowerCase() === 'teleconsultation';
        const iconSvg = '';
        let extra = '';
        if (isTele) {
          const st = String(item.status || '').toLowerCase();
          const isApprovedLike = ['confirmed', 'checked in', 'in consultation', 'rescheduled'].includes(st);
          const rawLink = String(item.teleconsult_link || '').trim();
          const safeLink = /^https?:\/\/\S+$/i.test(rawLink) ? rawLink : '';
          const platform = String(item.teleconsult_platform || '').trim();
          const notes = String(item.teleconsult_notes || '').trim();
          if (isApprovedLike) {
            if (safeLink) {
              extra += `<a href="${escapeHtml(safeLink)}" target="_blank" rel="noopener noreferrer" class="teleconsult-join-btn">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>
                <span>Join ${escapeHtml(platform || 'Teleconsultation')}</span>
              </a>`;
              if (notes) extra += `<span class="teleconsult-session-note">${escapeHtml(notes)}</span>`;
            } else {
              const channelText = platform ? `${platform}: ` : '';
              extra += `<span class="teleconsult-session-note">${escapeHtml(channelText)}Clinic will reach you during your scheduled block.${notes ? ' ' + escapeHtml(notes) : ''}</span>`;
            }
          } else if (st === 'for approval') {
            extra += '<span class="teleconsult-session-note">Session link or call instructions will appear here once approved.</span>';
          }
        }
        return `<span class="appt-sched-sub">${iconSvg}<span>${escapeHtml(item.mode)}</span></span>${extra}`;
      }

      function apptDashRow(item) {
        const stClass = getStatusBadgeClass(item.status);
        const movedNote = renderMovedNote(item, true);
        const fuNote = (item._isImminentFollowUp && item.follow_up_notes)
          ? `<span class="teleconsult-session-note">${escapeHtml(item.follow_up_notes)}</span>`
          : '';
        const actionsHtml = renderRowInlineActions(item);
        return `<tr class="item-row visit-row">
          <td class="col-consult">
          <div class="appt-info-left">
            <div class="date-badge">
              <span class="date-month">${escapeHtml(item.month)}</span>
              <span class="date-day">${escapeHtml(item.day)}</span>
            </div>
            <div class="appt-desc">
              <div class="appt-title-row">
                <span class="appt-title">${escapeHtml(item.title)}</span>
                ${renderVisitTypeBadge(item)}
                ${renderRescheduledBadge(item, true)}
              </div>
              <div class="appt-meta-row">
                <span class="appt-code-tag">${escapeHtml(item.patient_code)}</span>
                ${renderOtherPatientBadge(item)}
              </div>
            </div>
          </div>
          </td>
          <td class="col-schedule">
          <div class="appt-schedule-col">
            <span class="appt-sched-line">${escapeHtml(item.date)} &middot; ${escapeHtml(item.time_label)}</span>
            ${renderModeAndTeleconsultBlock(item)}
            ${fuNote}
            ${movedNote}
          </div>
          </td>
          <td class="col-status">
          <div class="status-pill ${stClass}">
            <span class="status-dot" aria-hidden="true"></span>
            <span>${escapeHtml(item.status)}</span>
          </div>
          </td>
          <td class="col-actions">
          <div class="appt-actions-cell">${actionsHtml}</div>
          </td>
        </tr>`;
      }

      function resetApptDateFilter() {
        const searchInp = document.getElementById('apptSearchInput');
        const sortSel = document.getElementById('apptSortSelect');
        const fromInp = document.getElementById('apptDateFrom');
        const toInp = document.getElementById('apptDateTo');
        const btn = document.getElementById('btnRefreshDate');
        if (searchInp) searchInp.value = '';
        if (sortSel) sortSel.value = 'schedule-asc';
        if (typeof currentApptSort !== 'undefined') currentApptSort = 'schedule-asc';
        if (fromInp) fromInp.value = '';
        if (toInp) toInp.value = '';
        if (btn) {
          btn.classList.add('spinning');
          btn.classList.remove('active');
          setTimeout(() => btn.classList.remove('spinning'), 500);
        }
        paintAppointmentList();
      }

      function clearApptFilters() {
        const s = document.getElementById('apptSearchInput');
        if (s) s.value = '';
        resetApptDateFilter();
      }

      function isMissedVisit(item) {
        const status = String(item?.status || '').toLowerCase();
        const raw = String(item?.status_raw || '').toLowerCase();
        return status === 'missed' || raw === 'missed' || raw === 'no-show' || raw === 'no_show';
      }

      function splitVisitLists() {
        const past = portalData.past || [];
        const cancelledAll = portalData.cancelled || [];
        return {
          completed: past.filter(item => !isMissedVisit(item)),
          missed: past.filter(isMissedVisit).concat(cancelledAll.filter(isMissedVisit)),
          cancelled: cancelledAll.filter(item => !isMissedVisit(item))
        };
      }

      function paintAppointmentList() {
        const list = document.getElementById('fullApptsList');
        if (!list) return;
        const q = (document.getElementById('apptSearchInput')?.value || '').toLowerCase().trim();
        const dateFrom = document.getElementById('apptDateFrom')?.value || '';
        const dateTo = document.getElementById('apptDateTo')?.value || '';
        const refreshBtn = document.getElementById('btnRefreshDate');

        if (refreshBtn) {
          if (dateFrom || dateTo) {
            refreshBtn.classList.add('active');
          } else {
            refreshBtn.classList.remove('active');
          }
        }

        const lists = splitVisitLists();
        const groups = {
          upcoming: getRegularUpcomingAppointments(),
          completed: lists.completed,
          past: lists.completed,
          missed: lists.missed,
          cancelled: lists.cancelled
        };
        if (!groups[currentApptTab]) currentApptTab = 'upcoming';
        let rows = groups[currentApptTab] || [];

        if (dateFrom) {
          rows = rows.filter(r => (r.date_raw || r.date_iso || '') >= dateFrom);
        }
        if (dateTo) {
          rows = rows.filter(r => (r.date_raw || r.date_iso || '') <= dateTo);
        }

        if (q) {
          rows = rows.filter(r =>
            (r.title || '').toLowerCase().includes(q) ||
            (r.patient_code || '').toLowerCase().includes(q) ||
            (r.date || '').toLowerCase().includes(q) ||
            (r.patient_name || '').toLowerCase().includes(q) ||
            (r.relationship_to_patient || '').toLowerCase().includes(q) ||
            (r.is_other_patient && 'other patient'.includes(q))
          );
        }

        rows = rows.slice().sort((a, b) => compareAppointments(a, b, apptSort));

        const metaEl = document.getElementById('apptResultMeta');
        if (metaEl) {
          metaEl.textContent = `${rows.length} ${rows.length === 1 ? 'appointment' : 'appointments'}`;
        }
        const apptTable = document.getElementById('apptVisitTable');
        if (apptTable) apptTable.classList.toggle('is-empty', rows.length === 0);

        if (!rows.length) {
          if (q || dateFrom || dateTo) {
            const dateDesc = (dateFrom && dateTo)
              ? `dates ${escapeHtml(dateFrom)} to ${escapeHtml(dateTo)}`
              : (dateFrom ? `from ${escapeHtml(dateFrom)}` : (dateTo ? `up to ${escapeHtml(dateTo)}` : null));
            const filterTerms = [
              q ? `keyword "${escapeHtml(q)}"` : null,
              dateDesc
            ].filter(Boolean).join(' and ');
            list.innerHTML = `<tr class="visit-empty-row"><td colspan="4">
              <div class="empty-state-box">
                <div class="empty-state-icon blue">
                  <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                </div>
                <div class="empty-state-title">No Matching Appointments</div>
                <p class="empty-state-desc">No appointment records found for ${filterTerms} under the ${escapeHtml(({upcoming:'Upcoming',completed:'Completed',past:'Completed',missed:'Missed',cancelled:'Cancelled'})[currentApptTab] || currentApptTab)} category.</p>
                <button type="button" class="btn-outline-sm" onclick="clearApptFilters()">Clear Filters</button>
              </div>
            </td></tr>`;
            return;
          }

          if (currentApptTab === 'completed' || currentApptTab === 'past') {
            list.innerHTML = `<tr class="visit-empty-row"><td colspan="4">
              <div class="empty-state-box">
                <div class="empty-state-icon blue">
                  <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                </div>
                <div class="empty-state-title">No Completed Visits</div>
                <p class="empty-state-desc" style="margin-bottom:0;">Completed consultations are kept here.</p>
              </div>
            </td></tr>`;
            return;
          }

          if (currentApptTab === 'missed') {
            list.innerHTML = `<tr class="visit-empty-row"><td colspan="4">
              <div class="empty-state-box">
                <div class="empty-state-icon amber">
                  <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                </div>
                <div class="empty-state-title">No Missed Appointments</div>
                <p class="empty-state-desc" style="margin-bottom:0;">Appointments you did not attend are kept here.</p>
              </div>
            </td></tr>`;
            return;
          }

          if (currentApptTab === 'cancelled') {
            list.innerHTML = `<tr class="visit-empty-row"><td colspan="4">
              <div class="empty-state-box">
                <div class="empty-state-icon amber">
                  <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                </div>
                <div class="empty-state-title">No Cancelled Appointments</div>
                <p class="empty-state-desc">You do not have any cancelled consultations.</p>
              </div>
            </td></tr>`;
            return;
          }

          list.innerHTML = `<tr class="visit-empty-row"><td colspan="4">
            <div class="empty-state-box">
              <div class="empty-state-icon">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
              </div>
              <div class="empty-state-title">No Upcoming Appointments</div>
              <p class="empty-state-desc">You do not have any upcoming clinic visits scheduled.</p>
              <div class="empty-state-actions">
                <a href="/sdn/pages/schedules.php?from=portal" class="btn-outline-sm" onclick="if(window.markInternalNavigation)window.markInternalNavigation(10000);">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                  <span data-i18n="view_schedule">Hospital Schedule</span>
                </a>
              </div>
            </div>
          </td></tr>`;
          return;
        }
        list.innerHTML = rows.map(appointmentRow).join('');
      }

      function appointmentRow(item) {
        const isUpcomingTab = currentApptTab === 'upcoming';
        const isCompletedTab = currentApptTab === 'completed' || currentApptTab === 'past';
        const isCompletedStatus = String(item.status_raw || item.status || '').toLowerCase() === 'completed';
        const isResched = Boolean(item.is_rescheduled || item.moved_by_staff);
        const stClass = getStatusBadgeClass(item.status);
        const stLabel = item.status;
        const reschedNote = renderMovedNote(item, isUpcomingTab);
        const hasFollowUpInfo = Boolean(item.next_visit_date || item.next_visit_date_formatted || item.follow_up_notes);
        const followUpMeta = (!isUpcomingTab && !isCompletedTab && !isCompletedStatus && hasFollowUpInfo)
          ? `<span class="followup-meta-pill">Follow-Up: ${escapeHtml(item.next_visit_date_formatted || 'As advised')}${item.follow_up_mode ? ' · ' + escapeHtml(item.follow_up_mode) : ''}</span>${item.follow_up_notes ? `<span class="teleconsult-session-note">${escapeHtml(item.follow_up_notes)}</span>` : ''}`
          : '';
        const actionsHtml = renderRowInlineActions(item);

        return `<tr class="item-row visit-row">
          <td class="col-consult">
          <div class="appt-info-left">
            <div class="date-badge">
              <span class="date-month">${escapeHtml(item.month)}</span>
              <span class="date-day">${escapeHtml(item.day)}</span>
            </div>
            <div class="appt-desc">
              <div class="appt-title-row">
                <span class="appt-title">${escapeHtml(item.title)}</span>
                ${renderVisitTypeBadge(item, isCompletedTab || isCompletedStatus)}
                ${renderRescheduledBadge(item, isUpcomingTab)}
              </div>
              <div class="appt-meta-row">
                <span class="appt-code-tag">${escapeHtml(item.patient_code)}</span>
                ${renderOtherPatientBadge(item)}
              </div>
            </div>
          </div>
          </td>
          <td class="col-schedule">
          <div class="appt-schedule-col">
            <span class="appt-sched-line">${escapeHtml(item.date)} &middot; ${escapeHtml(item.time_label)}</span>
            ${renderModeAndTeleconsultBlock(item)}
            ${followUpMeta}
            ${reschedNote}
          </div>
          </td>
          <td class="col-status">
          <div class="status-pill ${stClass}">
            <span class="status-dot" aria-hidden="true"></span>
            <span>${escapeHtml(stLabel)}</span>
          </div>
          </td>
          <td class="col-actions">
          <div class="appt-actions-cell">${actionsHtml}</div>
          </td>
        </tr>`;
      }

      function persistNotificationAction(action, ids) {
        if (!ids || !ids.length) return;
        fetch('/sdn/api/patient_dashboard_data.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action, ids })
        }).catch(() => {});
      }

      function renderNotifications() {
        const listEl = document.getElementById('notifList');
        if (!listEl) return;
        const items = portalData.notifications || [];
        if (!items.length) {
          listEl.innerHTML = '<div style="padding: 24px 16px; text-align: center; color: var(--text-muted); font-size: 0.85rem;">No new notifications</div>';
          updateNotifCount(0);
          return;
        }
        listEl.innerHTML = items.map(n => {
          const isRead = Boolean(n.is_read);
          return `
          <div class="notif-item ${isRead ? '' : 'unread'}" onclick="handleNotifClick('${escapeHtml(n.view || 'appointments')}', this, '${escapeHtml(n.id || '')}')">
            <div class="notif-dot ${n.warn ? 'warn' : ''} ${isRead ? 'read' : ''}"></div>
            <div class="notif-content">
              <div class="notif-item-title">${escapeHtml(n.title)}</div>
              <div class="notif-item-text">${escapeHtml(n.text)}</div>
              <div class="notif-item-time">${escapeHtml(n.time)}</div>
            </div>
          </div>
        `;
        }).join('');
        updateNotifCount(items.filter(n => !n.is_read).length);
      }

      function toggleNotifDropdown(event) {
        if (event) event.stopPropagation();
        closeProfileDropdown();
        document.getElementById('notifDropdown').classList.toggle('show');
      }

      function toggleProfileDropdown(event) {
        if (event) event.stopPropagation();
        document.getElementById('notifDropdown').classList.remove('show');
        document.getElementById('profileDropdown').classList.toggle('show');
      }

      function closeProfileDropdown() {
        const pd = document.getElementById('profileDropdown');
        if (pd) pd.classList.remove('show');
      }

      function handleNotifClick(viewName, itemEl, notifId) {
        if (itemEl && itemEl.classList.contains('unread')) {
          itemEl.classList.remove('unread');
          const dot = itemEl.querySelector('.notif-dot');
          if (dot) dot.classList.add('read');
          updateNotifCount();
        }
        if (notifId && Array.isArray(portalData.notifications)) {
          const target = portalData.notifications.find(n => n.id === notifId);
          if (target) target.is_read = true;
          persistNotificationAction('mark_notifications_read', [notifId]);
        }
        document.getElementById('notifDropdown').classList.remove('show');
        if (notifId && String(notifId).startsWith('notif-done-') && viewName === 'appointments') {
          openCompletedAppointments();
        } else {
          switchView(viewName);
        }
      }

      function markAllNotifsRead(event) {
        if (event) event.stopPropagation();
        document.querySelectorAll('#notifList .notif-item').forEach(item => {
          item.classList.remove('unread');
          const dot = item.querySelector('.notif-dot');
          if (dot) dot.classList.add('read');
        });
        updateNotifCount(0);
        const ids = (portalData.notifications || []).map(n => {
          n.is_read = true;
          return n.id;
        }).filter(Boolean);
        persistNotificationAction('mark_notifications_read', ids);
      }

      function clearAllNotifs(event) {
        if (event) event.stopPropagation();
        const ids = (portalData.notifications || []).map(n => n.id).filter(Boolean);
        portalData.notifications = [];
        const list = document.getElementById('notifList');
        list.innerHTML = '<div style="padding: 24px 16px; text-align: center; color: var(--text-muted); font-size: 0.85rem;">No new notifications</div>';
        updateNotifCount(0);
        persistNotificationAction('clear_notifications', ids);
      }

      function updateNotifCount(forcedCount) {
        const unreadCount = forcedCount !== undefined ? forcedCount : document.querySelectorAll('#notifList .notif-item.unread').length;
        const badge = document.getElementById('notifBadge');
        const pill = document.getElementById('notifCountPill');
        if (badge) {
          badge.textContent = unreadCount;
          badge.classList.toggle('hidden', unreadCount <= 0);
        }
        if (pill) pill.textContent = unreadCount > 0 ? `${unreadCount} new` : 'All read';
      }

      async function initNotificationServiceWorker() {
        if ('serviceWorker' in navigator) {
          try {
            await navigator.serviceWorker.register('/sdn/sw.js', { scope: '/sdn/' });
          } catch (err) {
            console.warn('SW registration info:', err);
          }
        }
      }

      async function sendNativeNotification(title, options = {}) {
        const notifOpts = {
          icon: '/sdn/public/assets/v3_lingkod_logo_green.png',
          badge: '/sdn/public/assets/v3_lingkod_logo_green.png',
          vibrate: [200, 100, 200],
          ...options
        };

        // ServiceWorker approach (works on Chrome Android mobile and desktop)
        if ('serviceWorker' in navigator) {
          try {
            const reg = await navigator.serviceWorker.ready;
            if (reg && typeof reg.showNotification === 'function') {
              await reg.showNotification(title, notifOpts);
              return true;
            }
          } catch (e) {
            console.warn('SW notification fallback:', e);
          }
        }

        // Desktop Chrome constructor fallback
        if ('Notification' in window && Notification.permission === 'granted') {
          try {
            new Notification(title, notifOpts);
            return true;
          } catch (e) {
            console.warn('Notification constructor error:', e);
          }
        }
        return false;
      }

      async function toggleApptReminders(switchEl) {
        if (!switchEl) switchEl = document.getElementById('toggleApptReminders');
        if (!switchEl) return;

        const isCurrentlyOff = switchEl.classList.contains('off');

        if (isCurrentlyOff) {
          if (!('Notification' in window)) {
            showPortalToast('Notifications Unavailable', 'Web notifications are not supported on this browser or connection.', 'warning');
            return;
          }

          let perm = Notification.permission;
          if (perm === 'default') {
            try {
              perm = await Notification.requestPermission();
            } catch (e) {
              console.warn('Notification permission request:', e);
            }
          }

          if (perm === 'granted') {
            switchEl.classList.remove('off');
            localStorage.setItem('sdn_appt_reminders_enabled', '1');

            await sendNativeNotification('LINGKOD Appointment Reminders Active', {
              body: 'Appointment reminders are active. You will receive notifications before your scheduled visits.',
              tag: 'lingkod-reminders-status'
            });

            checkAndTriggerApptReminders();
          } else {
            switchEl.classList.add('off');
            localStorage.setItem('sdn_appt_reminders_enabled', '0');
            showPortalToast('Permission Required', 'Notifications are not permitted. Please allow notifications in your browser site settings to receive appointment reminders.', 'warning');
          }
        } else {
          switchEl.classList.add('off');
          localStorage.setItem('sdn_appt_reminders_enabled', '0');
        }
      }

      function checkAndTriggerApptReminders() {
        if (localStorage.getItem('sdn_appt_reminders_enabled') === '0') return;
        if (!('Notification' in window) || Notification.permission !== 'granted') return;

        const upcoming = portalData.upcoming || [];
        if (!upcoming.length) return;

        const todayIso = new Date().toISOString().slice(0, 10);
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        const tomorrowIso = tomorrow.toISOString().slice(0, 10);

        upcoming.forEach(appt => {
          const apptDate = appt.date_raw || appt.date_iso || '';
          if (apptDate === todayIso || apptDate === tomorrowIso) {
            const storageKey = `sdn_remind_sent_${appt.id}_${todayIso}`;
            if (localStorage.getItem(storageKey)) return;

            const isToday = (apptDate === todayIso);
            const promptDay = isToday ? 'today' : 'tomorrow';

            sendNativeNotification('LINGKOD Outpatient Visit Reminder', {
              body: `You have an appointment scheduled for ${promptDay} (${appt.date}) at ${appt.time_label}. Reference: ${appt.patient_code}. Proceed to Outpatient Triage.`,
              tag: `appt-reminder-${appt.id}`
            });

            localStorage.setItem(storageKey, '1');
          }
        });
      }

      function syncApptRemindersToggle() {
        const sw = document.getElementById('toggleApptReminders');
        if (!sw) return;

        const pref = localStorage.getItem('sdn_appt_reminders_enabled');
        const hasPerm = ('Notification' in window) && (Notification.permission === 'granted');

        if (pref === '0') {
          sw.classList.add('off');
        } else if (pref === '1' && hasPerm) {
          sw.classList.remove('off');
          checkAndTriggerApptReminders();
        } else {
          sw.classList.add('off');
        }
      }

      let portalToastTimer = null;
      let portalToastHovered = false;

      function dismissPortalToast() {
        const toast = document.getElementById('portalToast');
        if (portalToastTimer) {
          clearTimeout(portalToastTimer);
          portalToastTimer = null;
        }
        if (toast) toast.classList.remove('is-visible');
      }

      function showPortalToast(title, description = '', variant = 'success') {
        const toast = document.getElementById('portalToast');
        const titleEl = document.getElementById('portalToastTitle');
        const msgEl = document.getElementById('portalToastMsg');
        const iconEl = document.getElementById('portalToastIcon');
        const progressEl = document.getElementById('portalToastProgress');
        if (!toast || !titleEl || !msgEl) return;

        if (!toast.dataset.hoverBound) {
          toast.dataset.hoverBound = '1';
          toast.addEventListener('mouseenter', () => {
            portalToastHovered = true;
            if (portalToastTimer) {
              clearTimeout(portalToastTimer);
              portalToastTimer = null;
            }
          });
          toast.addEventListener('mouseleave', () => {
            portalToastHovered = false;
            if (toast.classList.contains('is-visible')) {
              portalToastTimer = setTimeout(dismissPortalToast, 1800);
            }
          });
        }

        if (portalToastTimer) {
          clearTimeout(portalToastTimer);
          portalToastTimer = null;
        }

        toast.classList.remove('is-muted', 'is-error', 'is-visible');
        if (variant === 'muted') toast.classList.add('is-muted');
        if (variant === 'error') toast.classList.add('is-error');

        if (iconEl) {
          if (variant === 'error') {
            iconEl.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
          } else if (variant === 'muted') {
            iconEl.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="9" y1="12" x2="15" y2="12"/></svg>';
          } else {
            iconEl.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>';
          }
        }

        titleEl.textContent = title;
        msgEl.textContent = description;
        msgEl.style.display = description ? 'block' : 'none';

        if (progressEl) {
          progressEl.style.animation = 'none';
          void progressEl.offsetWidth;
          progressEl.style.animation = '';
        }

        void toast.offsetWidth;
        toast.classList.add('is-visible');

        if (!portalToastHovered) {
          portalToastTimer = setTimeout(dismissPortalToast, 3800);
        }
      }

      function syncTwoStepOtpToggle(enabled) {
        const sw = document.getElementById('toggleTwoStepOtp');
        const badge = document.getElementById('twoStepOtpBadge');
        if (sw) {
          sw.classList.toggle('off', !enabled);
          sw.setAttribute('aria-checked', enabled ? 'true' : 'false');
        }
        if (badge) {
          badge.textContent = enabled ? 'Enabled' : 'Disabled';
          badge.classList.toggle('is-enabled', Boolean(enabled));
        }
      }

      async function toggleTwoStepOtp(switchEl) {
        if (!switchEl) switchEl = document.getElementById('toggleTwoStepOtp');
        if (!switchEl || switchEl.dataset.saving === '1') return;

        const nextEnabled = switchEl.classList.contains('off');
        switchEl.dataset.saving = '1';
        syncTwoStepOtpToggle(nextEnabled);
        if (nextEnabled) {
          showPortalToast(
            'Two-Step Verification Enabled',
            'A 6-digit email code will be required whenever you sign in.',
            'success'
          );
        } else {
          showPortalToast(
            'Two-Step Verification Disabled',
            'You can sign in with your password without an email code.',
            'muted'
          );
        }

        try {
          const res = await fetch('/sdn/api/patient_dashboard_data.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'toggle_otp', enabled: nextEnabled })
          });
          const data = await res.json();
          if (!res.ok || !data.success) {
            syncTwoStepOtpToggle(!nextEnabled);
            showPortalToast('Could not update setting', data.message || 'Please try again.', 'error');
          } else {
            const isNowEnabled = Boolean(data.is_otp_enabled);
            if (portalData && portalData.profile) {
              portalData.profile.is_otp_enabled = isNowEnabled;
            }
            syncTwoStepOtpToggle(isNowEnabled);
          }
        } catch (err) {
          syncTwoStepOtpToggle(!nextEnabled);
          showPortalToast('Connection Error', 'Unable to update two-step verification. Please try again.', 'error');
        } finally {
          delete switchEl.dataset.saving;
        }
      }

      function toggleSwitch(switchEl) {
        toggleApptReminders(switchEl);
      }

      let currentPatientAvatarUrl = null;
      let patientAvatarBusy = false;

      function syncPatientAvatarUI(imgUrl) {
        currentPatientAvatarUrl = imgUrl || null;
        if (portalData && portalData.profile) {
          portalData.profile.profile_image = currentPatientAvatarUrl;
        }
        const preview = document.getElementById('patientSettingsAvatarPreview');
        const topCircle = document.getElementById('topAvatarInitials');
        const qrAvatar = document.getElementById('qrCardAvatar');
        const removeBtn = document.getElementById('patientSettingsAvatarRemoveBtn');
        const fallbackInitials = <?= json_encode($initials) ?>;

        const viewBtn = document.getElementById('patientSettingsAvatarViewBtn');

        if (currentPatientAvatarUrl) {
          const imgHtml = `<img src="${escapeHtml(currentPatientAvatarUrl)}" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;" />`;
          if (preview) {
            preview.innerHTML = imgHtml;
            preview.classList.add('has-photo');
            preview.setAttribute('aria-disabled', 'false');
            preview.setAttribute('aria-label', 'View profile photo');
          }
          if (qrAvatar) qrAvatar.innerHTML = imgHtml;
          if (topCircle) {
            topCircle.style.padding = '0';
            topCircle.style.overflow = 'hidden';
            topCircle.innerHTML = imgHtml;
          }
          if (removeBtn) removeBtn.style.display = 'inline-flex';
          if (viewBtn) viewBtn.style.display = 'inline-flex';
        } else {
          if (preview) {
            preview.textContent = fallbackInitials;
            preview.classList.remove('has-photo');
            preview.setAttribute('aria-disabled', 'true');
            preview.setAttribute('aria-label', 'No profile photo yet');
          }
          if (qrAvatar) qrAvatar.textContent = fallbackInitials;
          if (topCircle) {
            topCircle.style.padding = '';
            topCircle.style.overflow = '';
            topCircle.textContent = fallbackInitials;
          }
          if (removeBtn) removeBtn.style.display = 'none';
          if (viewBtn) viewBtn.style.display = 'none';
          closePatientAvatarViewer();
        }
      }

      function setPatientAvatarBusy(busy) {
        patientAvatarBusy = busy;
        const removeBtn = document.getElementById('patientSettingsAvatarRemoveBtn');
        const uploadInput = document.getElementById('patientSettingsAvatarInput');
        if (removeBtn) removeBtn.disabled = busy;
        if (uploadInput) uploadInput.disabled = busy;
      }

      let avatarViewReturnFocus = null;
      function openPatientAvatarViewer() {
        if (!currentPatientAvatarUrl) return;
        const modal = document.getElementById('avatarViewModal');
        const img = document.getElementById('avatarViewImage');
        if (!modal || !img) return;
        const prof = portalData.profile || {};
        const titleEl = document.getElementById('avatarViewTitle');
        const subEl = document.getElementById('avatarViewSub');
        if (titleEl && prof.full_name) titleEl.textContent = prof.full_name;
        if (subEl) {
          const pid = prof.patient_id || <?= json_encode($patientId) ?>;
          subEl.textContent = pid ? `Profile photo \u00B7 ${pid}` : 'Profile photo';
        }
        img.src = currentPatientAvatarUrl;
        img.alt = `Profile photo of ${prof.full_name || <?= json_encode($patientName) ?>}`;
        avatarViewReturnFocus = document.activeElement;
        modal.classList.add('active');
        modal.querySelector('.avatar-view-close')?.focus();
      }

      function closePatientAvatarViewer() {
        const modal = document.getElementById('avatarViewModal');
        if (!modal || !modal.classList.contains('active')) return;
        modal.classList.remove('active');
        const img = document.getElementById('avatarViewImage');
        if (img) img.removeAttribute('src');
        if (avatarViewReturnFocus && typeof avatarViewReturnFocus.focus === 'function') {
          avatarViewReturnFocus.focus();
        }
        avatarViewReturnFocus = null;
      }

      const PATIENT_AVATAR_MAX_BYTES = 500 * 1024;

      function readFileAsDataUrl(blob) {
        return new Promise((resolve, reject) => {
          const reader = new FileReader();
          reader.onload = () => resolve(reader.result);
          reader.onerror = () => reject(reader.error || new Error('read failed'));
          reader.readAsDataURL(blob);
        });
      }

      function canvasToJpegBlob(canvas, quality) {
        return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
      }

      async function compressPatientAvatar(file) {
        if (file.size <= PATIENT_AVATAR_MAX_BYTES) return file;
        const bitmap = await createImageBitmap(file);
        const maxEdge = 800;
        const scale = Math.min(1, maxEdge / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(bitmap.width * scale));
        canvas.height = Math.max(1, Math.round(bitmap.height * scale));
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        if (typeof bitmap.close === 'function') bitmap.close();

        let quality = 0.82;
        let blob = await canvasToJpegBlob(canvas, quality);
        while (blob && blob.size > PATIENT_AVATAR_MAX_BYTES && quality > 0.45) {
          quality = Math.round((quality - 0.08) * 100) / 100;
          blob = await canvasToJpegBlob(canvas, quality);
        }
        if (!blob || blob.size > PATIENT_AVATAR_MAX_BYTES) {
          throw new Error('too-large');
        }
        return blob;
      }

      document.getElementById('patientSettingsAvatarInput')?.addEventListener('change', async (e) => {
        const file = e.target.files && e.target.files[0];
        if (!file || patientAvatarBusy) return;
        if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
          showPortalToast('Invalid File Type', 'Please select a PNG, JPG, or WEBP image.', 'error');
          e.target.value = '';
          return;
        }
        let sourceBlob = file;
        if (typeof window.openAvatarCropModal === 'function') {
          try {
            sourceBlob = await window.openAvatarCropModal(file, {
              outputSize: 512,
              maxBytes: PATIENT_AVATAR_MAX_BYTES,
              title: 'Crop Profile Photo'
            });
          } catch (_) {
            showPortalToast('Upload Failed', 'Could not open this photo for cropping.', 'error');
            e.target.value = '';
            return;
          }
          if (!sourceBlob) {
            e.target.value = '';
            return;
          }
        }
        const prevUrl = currentPatientAvatarUrl;
        setPatientAvatarBusy(true);
        try {
          const prepared = await compressPatientAvatar(sourceBlob);
          const dataUrl = await readFileAsDataUrl(prepared);
          syncPatientAvatarUI(dataUrl);
          const resp = await fetch('/sdn/api/patient_dashboard_data.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'update_avatar', image_data: dataUrl })
          });
          const res = await resp.json().catch(() => ({}));
          if (resp.ok && res.success) {
            syncPatientAvatarUI(res.profile_image || dataUrl);
            showPortalToast('Profile Photo Updated', 'Your new profile photo has been saved.', 'success');
          } else {
            syncPatientAvatarUI(prevUrl);
            showPortalToast('Upload Failed', res.message || 'Failed to upload profile photo.', 'error');
          }
        } catch (err) {
          syncPatientAvatarUI(prevUrl);
          if (err && err.message === 'too-large') {
            showPortalToast('Image Too Large', 'This photo is still over 500KB after compression. Choose a smaller image.', 'error');
          } else {
            showPortalToast('Upload Failed', 'Could not prepare this photo. Try a PNG, JPG, or WEBP under 500KB.', 'error');
          }
        } finally {
          e.target.value = '';
          setPatientAvatarBusy(false);
        }
      });

      async function removePatientAvatar() {
        if (patientAvatarBusy) return;
        const prevUrl = currentPatientAvatarUrl;
        setPatientAvatarBusy(true);
        syncPatientAvatarUI(null);
        try {
          const resp = await fetch('/sdn/api/patient_dashboard_data.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'update_avatar', remove_image: true })
          });
          const res = await resp.json().catch(() => ({}));
          if (resp.ok && res.success) {
            const inp = document.getElementById('patientSettingsAvatarInput');
            if (inp) inp.value = '';
            syncPatientAvatarUI(null);
            showPortalToast('Profile Photo Removed', 'Your avatar has been reset to your initials.', 'muted');
          } else {
            syncPatientAvatarUI(prevUrl);
            showPortalToast('Remove Failed', res.message || 'Could not remove profile photo.', 'error');
          }
        } catch (err) {
          syncPatientAvatarUI(prevUrl);
          showPortalToast('Connection Error', 'Network error while removing profile photo.', 'error');
        } finally {
          setPatientAvatarBusy(false);
        }
      }

      let patientQrRenderedId = '';
      function renderPatientQrCode(pid, fullName) {
        const box = document.getElementById('patientQrBox');
        const idEl = document.getElementById('qrCardPatientId');
        const nameEl = document.getElementById('qrCardFullName');
        const cleanId = String(pid || '').trim();
        if (idEl && cleanId) idEl.textContent = cleanId;
        if (nameEl && fullName) nameEl.textContent = fullName;
        if (!box || !cleanId || cleanId === patientQrRenderedId) return;
        if (typeof QRCode !== 'function') {
          setTimeout(() => renderPatientQrCode(cleanId, fullName), 200);
          return;
        }
        box.innerHTML = '';
        new QRCode(box, {
          text: cleanId,
          width: 100,
          height: 100,
          colorDark: '#0f172a',
          colorLight: '#ffffff',
          correctLevel: QRCode.CorrectLevel.M
        });
        patientQrRenderedId = cleanId;
      }

      async function downloadPatientQr() {
        const box = document.getElementById('patientQrBox');
        if (!box) return;
        const qrCanvas = box.querySelector('canvas');
        const qrImg = box.querySelector('img');
        const qrSrc = qrCanvas ? qrCanvas.toDataURL('image/png') : (qrImg ? qrImg.src : '');
        if (!qrSrc) return;

        const fullName = (document.getElementById('qrCardFullName')?.textContent || <?= json_encode($patientName) ?>).trim();
        const pid = (document.getElementById('qrCardPatientId')?.textContent || patientQrRenderedId || 'patient-id').trim();
        const fallbackInitials = <?= json_encode($initials) ?>;

        const loadImage = (src) => new Promise((resolve) => {
          if (!src) return resolve(null);
          const im = new Image();
          im.crossOrigin = 'anonymous';
          im.onload = () => resolve(im);
          im.onerror = () => resolve(null);
          im.src = src;
        });

        const [qrImage, avatarImage] = await Promise.all([
          loadImage(qrSrc),
          loadImage(currentPatientAvatarUrl)
        ]);

        const W = 720, H = 360;
        const out = document.createElement('canvas');
        out.width = W;
        out.height = H;
        const ctx = out.getContext('2d');

        const drawRoundRect = (x, y, w, h, r) => {
          ctx.beginPath();
          ctx.roundRect(x, y, w, h, r);
        };

        // Crisp white minimal card
        drawRoundRect(0, 0, W, H, 20);
        ctx.fillStyle = '#ffffff';
        ctx.fill();
        ctx.strokeStyle = '#e2e8f0';
        ctx.lineWidth = 2;
        ctx.stroke();

        // Slim green top accent bar
        ctx.save();
        drawRoundRect(0, 0, W, H, 20);
        ctx.clip();
        ctx.fillStyle = '#15803d';
        ctx.fillRect(0, 0, W, 8);
        ctx.restore();

        // Minimal header
        ctx.fillStyle = '#64748b';
        ctx.font = '600 13px system-ui, -apple-system, sans-serif';
        ctx.fillText('MMWGH  ·  PATIENT ID', 40, 56);

        ctx.strokeStyle = '#f1f5f9';
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.moveTo(40, 76);
        ctx.lineTo(W - 40, 76);
        ctx.stroke();

        // Circular avatar on left
        const avX = 88, avY = 186, avR = 48;
        ctx.save();
        ctx.beginPath();
        ctx.arc(avX, avY, avR, 0, Math.PI * 2);
        ctx.closePath();
        ctx.clip();
        if (avatarImage) {
          const scale = Math.max((avR * 2) / avatarImage.width, (avR * 2) / avatarImage.height);
          const dw = avatarImage.width * scale;
          const dh = avatarImage.height * scale;
          ctx.drawImage(avatarImage, avX - dw / 2, avY - dh / 2, dw, dh);
        } else {
          ctx.fillStyle = '#f0fdf4';
          ctx.fillRect(avX - avR, avY - avR, avR * 2, avR * 2);
          ctx.fillStyle = '#15803d';
          ctx.font = '700 28px system-ui, -apple-system, sans-serif';
          ctx.textAlign = 'center';
          ctx.textBaseline = 'middle';
          ctx.fillText(fallbackInitials, avX, avY);
        }
        ctx.restore();

        ctx.beginPath();
        ctx.arc(avX, avY, avR, 0, Math.PI * 2);
        ctx.strokeStyle = '#bbf7d0';
        ctx.lineWidth = 2;
        ctx.stroke();

        // Patient Name & ID
        ctx.textAlign = 'left';
        ctx.textBaseline = 'alphabetic';
        ctx.fillStyle = '#0f172a';
        ctx.font = '700 24px system-ui, -apple-system, sans-serif';
        ctx.fillText(fullName, 156, 180, 270);

        ctx.fillStyle = '#15803d';
        ctx.font = '600 17px system-ui, -apple-system, sans-serif';
        ctx.fillText(pid, 156, 210);

        // Minimal footer note
        ctx.fillStyle = '#94a3b8';
        ctx.font = '500 12px system-ui, -apple-system, sans-serif';
        ctx.fillText('Present at the MMWGH clinic desk for verification.', 40, 320);

        // Framed QR panel on right
        const qrPanelSize = 192;
        const qrPanelX = W - qrPanelSize - 40;
        const qrPanelY = 98;
        drawRoundRect(qrPanelX, qrPanelY, qrPanelSize, qrPanelSize, 14);
        ctx.fillStyle = '#ffffff';
        ctx.fill();
        ctx.strokeStyle = '#e2e8f0';
        ctx.lineWidth = 1.5;
        ctx.stroke();
        if (qrImage) {
          ctx.drawImage(qrImage, qrPanelX + 14, qrPanelY + 14, qrPanelSize - 28, qrPanelSize - 28);
        }

        ctx.fillStyle = '#64748b';
        ctx.font = '500 12px system-ui, -apple-system, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('Scan at desk', qrPanelX + qrPanelSize / 2, qrPanelY + qrPanelSize + 22);

        const a = document.createElement('a');
        a.href = out.toDataURL('image/png');
        a.download = `${pid}-digital-id.png`;
        a.click();
      }

      function saveSettings() {
        const btn = document.getElementById('btnSaveSettings');
        if (!btn) return;
        const t = i18nDict[currentLang] || i18nDict.en;
        btn.innerHTML = `<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg> <span>${currentLang === 'tl' ? 'Nai-save na!' : 'Preferences Saved!'}</span>`;
        setTimeout(() => {
          btn.innerHTML = `<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg> <span data-i18n="settings_save">${t.settings_save}</span>`;
        }, 1800);
      }

      function emptyRow(text) {
        return `<div class="item-row" style="justify-content:center; padding:24px;"><span style="color:var(--text-secondary); font-size:0.88rem; text-align:center;">${escapeHtml(text)}</span></div>`;
      }

      function findAppointment(id) {
        return [...(portalData.upcoming || []), ...(portalData.past || []), ...(portalData.cancelled || [])]
          .find(item => Number(item.id) === Number(id));
      }

      function openRescheduleModal(id) {
        const item = findAppointment(id);
        if (!item || !item.can_reschedule) return;
        rescheduleTarget = item;
        const forNote = (item.is_other_patient && item.patient_name) ? ` for ${item.patient_name}` : '';
        document.getElementById('rescheduleSummary').textContent = `${item.title}${forNote} (${item.patient_code}). Choose your new preferred date and session below.`;
        const dateInput = document.getElementById('rescheduleDate');
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        const iso = `${tomorrow.getFullYear()}-${String(tomorrow.getMonth() + 1).padStart(2, '0')}-${String(tomorrow.getDate()).padStart(2, '0')}`;
        dateInput.min = iso;
        dateInput.value = item.date_iso && item.date_iso >= iso ? item.date_iso : iso;
        const timeSel = document.getElementById('rescheduleTime');
        const allowed = ['08:00:00', '10:00:00', '13:00:00', '15:00:00'];
        if (allowed.includes(item.time_iso)) {
          timeSel.value = item.time_iso;
        } else {
          const isAfternoon = /afternoon|pm/i.test(String(item.time_label || '')) && !/12:00\s*pm/i.test(String(item.time_label || ''));
          timeSel.value = isAfternoon ? '13:00:00' : '08:00:00';
        }
        const err = document.getElementById('rescheduleError');
        err.style.display = 'none';
        err.textContent = '';
        document.getElementById('rescheduleModal').classList.add('active');
      }

      function closeRescheduleModal() {
        document.getElementById('rescheduleModal').classList.remove('active');
        rescheduleTarget = null;
      }

      async function submitReschedule() {
        if (!rescheduleTarget) return;
        const err = document.getElementById('rescheduleError');
        const btn = document.getElementById('rescheduleSaveBtn');
        err.style.display = 'none';
        setButtonLoading(btn, true, 'Rescheduling...');
        try {
          const res = await fetch('/sdn/api/patient_reschedule_appointment.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              id: rescheduleTarget.id,
              appointment_date: document.getElementById('rescheduleDate').value,
              scheduled_time: document.getElementById('rescheduleTime').value
            })
          });
          const data = await res.json();
          if (!data.success) {
            err.textContent = data.message || 'Could not reschedule this visit.';
            err.style.display = 'block';
            return;
          }
          const rescheduledId = rescheduleTarget.id;
          closeRescheduleModal();
          showPortalToast('Appointment Rescheduled', data.message || 'Your new preferred schedule has been saved.', 'success');
          await initPortal();
          const updatedItem = findAppointment(rescheduledId);
          if (updatedItem && window.PatientSlip && window.PatientSlip.canGenerateSlip(updatedItem)) {
            openPatientSlipById(rescheduledId, 'rescheduled');
          }
        } catch (e) {
          err.textContent = 'Could not reach the server.';
          err.style.display = 'block';
        } finally {
          setButtonLoading(btn, false);
        }
      }

      function openCancelModal(id) {
        const item = findAppointment(id);
        if (!item || !item.can_cancel) return;
        cancelTarget = item;
        const forNote = (item.is_other_patient && item.patient_name) ? ` for ${item.patient_name}` : '';
        document.getElementById('cancelSummary').textContent = `Cancel ${item.title}${forNote} (${item.patient_code}) scheduled on ${item.date} at ${item.time_label}?`;
        const err = document.getElementById('cancelError');
        err.style.display = 'none';
        err.textContent = '';
        document.getElementById('cancelModal').classList.add('active');
      }

      function closeCancelModal() {
        document.getElementById('cancelModal')?.classList.remove('active');
        cancelTarget = null;
      }

      async function submitCancelAppointment() {
        if (!cancelTarget) return;
        const err = document.getElementById('cancelError');
        const btn = document.getElementById('cancelConfirmBtn');
        err.style.display = 'none';
        setButtonLoading(btn, true, 'Cancelling...');
        try {
          const res = await fetch('/sdn/api/patient_cancel_appointment.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: cancelTarget.id })
          });
          const data = await res.json();
          if (!data.success) {
            err.textContent = data.message || 'Could not cancel this appointment.';
            err.style.display = 'block';
            return;
          }
          closeCancelModal();
          showPortalToast('Appointment Cancelled', data.message || 'Your appointment has been cancelled.', 'success');
          await initPortal();
        } catch (e) {
          err.textContent = 'Could not reach the server.';
          err.style.display = 'block';
        } finally {
          setButtonLoading(btn, false);
        }
      }

      function evaluatePatientPasswordStrength(pw) {
        const checks = {
          len: pw.length >= 8,
          upper: /[A-Z]/.test(pw),
          lower: /[a-z]/.test(pw),
          num: /[0-9]/.test(pw),
          sym: /[^A-Za-z0-9]/.test(pw)
        };
        const met = Object.values(checks).filter(Boolean).length;
        let level = 0;
        if (pw.length > 0) {
          if (met === 5) level = 4;
          else if (!checks.len) level = pw.length >= 6 && met >= 3 ? 2 : 1;
          else if (met === 4) level = 3;
          else if (met === 3) level = 2;
          else level = 1;
        }
        const labels = ['', 'Weak', 'Fair', 'Good', 'Strong password'];
        return { checks, level, label: labels[level], isStrong: level === 4 };
      }

      function updatePatientPassPolicy(val) {
        const pw = String(val || '');
        const { checks, level, label } = evaluatePatientPasswordStrength(pw);
        const list = document.getElementById('patientPwPolicyList');
        if (list) {
          list.querySelectorAll('.pw-rule').forEach(el => {
            el.classList.toggle('is-met', Boolean(checks[el.dataset.rule]));
          });
        }
        const wrap = document.getElementById('patientPwStrength');
        const textEl = document.getElementById('patientPwStrengthText');
        if (wrap) wrap.dataset.level = String(level);
        if (textEl) textEl.textContent = label;
      }

      function openPasswordModal() {
        document.getElementById('pwCurrent').value = '';
        document.getElementById('pwNew').value = '';
        document.getElementById('pwConfirm').value = '';
        updatePatientPassPolicy('');
        const msg = document.getElementById('pwMsg');
        msg.style.display = 'none';
        document.getElementById('passwordModal').classList.add('active');
      }

      function closePasswordModal() {
        document.getElementById('passwordModal').classList.remove('active');
      }

      function togglePwField(id) {
        const el = document.getElementById(id);
        if (el) el.type = el.type === 'password' ? 'text' : 'password';
      }

      async function submitPasswordChange() {
        const current_password = document.getElementById('pwCurrent').value;
        const new_password = document.getElementById('pwNew').value;
        const confirm_password = document.getElementById('pwConfirm').value;
        const msg = document.getElementById('pwMsg');
        const btn = document.getElementById('btnSubmitPw');

        msg.style.display = 'none';
        const isStrongPw = new_password.length >= 8 && /[A-Z]/.test(new_password) && /[a-z]/.test(new_password) && /[0-9]/.test(new_password) && /[^A-Za-z0-9]/.test(new_password);
        if (!isStrongPw) {
          msg.style.display = 'block';
          msg.style.color = '#b91c1c';
          msg.textContent = 'Password must be at least 8 characters and include uppercase, lowercase, number, and special character.';
          return;
        }
        setButtonLoading(btn, true, 'Updating...');
        try {
          const res = await fetch('/sdn/api/patient_dashboard_data.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              action: 'change_password',
              current_password,
              new_password,
              confirm_password
            })
          }).then(r => r.json());

          msg.style.display = 'block';
          msg.style.color = res.success ? '#15803d' : '#b91c1c';
          msg.textContent = res.message || (res.success ? 'Password updated.' : 'Error updating password.');
          if (res.success) {
            setTimeout(() => closePasswordModal(), 1200);
          }
        } catch (e) {
          msg.style.display = 'block';
          msg.style.color = '#b91c1c';
          msg.textContent = 'Network error while updating password.';
        } finally {
          setButtonLoading(btn, false);
        }
      }

      function openPatientPostConsultDoc(visitId, docType) {
        const visit = findVisitById(visitId);
        if (!visit) return;
        const st = String(visit.status_raw || visit.status || '').toLowerCase().trim();
        if (st !== 'completed') return;
        activeSummaryVisit = visit;
        printPatientVisitDocument(docType);
      }

      function openPatientSlipById(id, forcedType) {
        if (!window.PatientSlip) return;
        const activeFollowUps = partitionFollowUps().active || [];
        const pool = []
          .concat(forcedType === 'followUp' ? activeFollowUps : [])
          .concat(portalData.upcoming || [])
          .concat(portalData.follow_ups || [])
          .concat(portalData.rescheduled || [])
          .concat(portalData.past || [])
          .concat(portalData.cancelled || []);
        const item = pool.find(a => Number(a.id) === Number(id));
        if (!item) return;
        const effectiveForced = forcedType || (isFollowUpAppointment(item) ? 'followUp' : undefined);
        if (!window.PatientSlip.canGenerateSlip(item, effectiveForced)) return;
        const slipType = effectiveForced || window.PatientSlip.resolveSlipType(item);
        const isSelf = !item.is_other_patient;
        window.PatientSlip.openModal({
          slipType,
          status: item.status || '',
          status_raw: item.status_raw || '',
          patientId: item.patient_id || item.patient_code || portalData.profile?.patient_id || '',
          patientName: item.patient_name || portalData.profile?.full_name || '',
          patientGender: isSelf ? (portalData.profile?.gender || '') : '',
          patientAddress: isSelf ? (portalData.profile?.address || '') : '',
          patientType: item.patient_type || 'New',
          appointmentDate: item.date_raw || item.date || '',
          appointmentTime: item.time_label || item.time || '',
          specialty: item.department || '',
          attendingDoctor: item.doctor || '',
          consultType: item.consult_type || item.mode || '',
          consultationMode: (slipType === 'followUp' && item.follow_up_mode) ? item.follow_up_mode : (item.mode || item.consult_mode || 'Face-to-Face'),
          teleconsultPlatform: item.teleconsult_platform || '',
          teleconsultLink: item.teleconsult_link || '',
          teleconsultNotes: item.teleconsult_notes || '',
          remarks: item.remarks || item.chief_complaints || '',
          encodedBy: item.encoded_by || 'Online Portal',
          encodedDate: item.encoded_date || item.attended_date || '',
          attendedDate: item.attended_date || item.date || '',
          nextVisitDate: item.next_visit_date || (slipType === 'followUp' ? (item.date_raw || item.date || '') : ''),
          followUpNotes: item.follow_up_notes || ''
        });
      }

      function filterApptTab(tab, btn) {
        if (tab === 'past') tab = 'completed';
        currentApptTab = tab;
        apptSort = Object.assign({}, apptSortDefaults[tab] || apptSortDefaults.upcoming);
        syncApptSortUi();
        document.querySelectorAll('#view-appointments .filter-pill').forEach(p => {
          p.classList.remove('active');
          p.setAttribute('aria-selected', 'false');
        });
        if (btn) {
          btn.classList.add('active');
          btn.setAttribute('aria-selected', 'true');
        }
        paintAppointmentList();
      }

      function closeModal() {
        document.getElementById('detailsModal')?.classList.remove('active');
      }

      // ── Completed Visit Summary / Rx & Printable Clinical Documents ──
      let activeSummaryVisit = null;

      function findVisitById(id) {
        const pool = []
          .concat(portalData.past || [])
          .concat(portalData.upcoming || [])
          .concat(portalData.rescheduled || [])
          .concat(portalData.cancelled || []);
        return pool.find(a => Number(a.id) === Number(id)) || null;
      }

      function getStructuredVisitMeds(visit) {
        if (!visit) return [];
        const allMeds = Array.isArray(portalData.medications) ? portalData.medications : [];
        const matched = allMeds.filter(m =>
          (m.appointment_id && Number(m.appointment_id) === Number(visit.id))
          || (visit.patient_code && m.patient_id && String(m.patient_id) === String(visit.patient_code))
          || (visit.date && m.prescribed_date && String(m.prescribed_date) === String(visit.date) && String(m.department || '').toLowerCase() === String(visit.department || '').toLowerCase())
        );
        return matched;
      }

      function openVisitSummaryModal(visitId) {
        const visit = findVisitById(visitId);
        if (!visit) return;
        activeSummaryVisit = visit;

        const body = document.getElementById('visitSummaryModalBody');
        const titleEl = document.getElementById('visitSummaryModalTitle');
        if (titleEl) titleEl.textContent = `${visit.department || 'Outpatient'} Consultation Summary`;

        const diag = (visit.diagnosis || '').trim() || 'Recorded in clinic chart.';
        const treat = (visit.treatment || '').trim() || 'Follow attending physician instructions.';
        const rxText = (visit.prescription || '').trim();
        const meds = getStructuredVisitMeds(visit);
        const docName = (visit.doctor && visit.doctor !== 'Pending assignment') ? visit.doctor : 'Attending Physician';

        let rxHtml = '';
        if (meds.length) {
          rxHtml = `<div class="pux-rx-list">${meds.map(m => {
            const medTitle = String(m.name || m.medicine_name || 'Medication').trim();
            const df = String(m.dosage_form || '').trim();
            const fullMedTitle = df && !medTitle.toLowerCase().includes(df.toLowerCase()) ? `${medTitle} — ${df}` : medTitle;
            const sigText = String(m.sig || m.instructions || m.dosage || m.schedule || 'As directed').trim();
            return `
            <div class="pux-rx-item">
              <div class="pux-rx-name">${escapeHtml(fullMedTitle)}</div>
              <div class="pux-rx-dose">${escapeHtml(sigText)}${m.quantity ? ` &middot; Qty: ${escapeHtml(m.quantity)}` : ''}</div>
            </div>
          `;
          }).join('')}</div>`;
          if (rxText) {
            rxHtml += `<div class="pux-clinical-text" style="margin-top:8px; color:#475569;">${escapeHtml(rxText)}</div>`;
          }
        } else if (rxText) {
          rxHtml = `<div class="pux-clinical-text">${escapeHtml(rxText)}</div>`;
        } else {
          rxHtml = '<div class="pux-clinical-text" style="color:#64748b;">No prescription medications recorded for this visit.</div>';
        }

        const refId = (visit.patient_code || visit.reference_no || '').trim() || 'N/A';

        if (body) {
          body.innerHTML = `
            <div class="pux-summary-meta">
              <div><span class="pux-meta-lbl">Department</span><span class="pux-meta-val">${escapeHtml(visit.department || 'Outpatient')}</span></div>
              <div><span class="pux-meta-lbl">Visit Date</span><span class="pux-meta-val">${escapeHtml(visit.attended_date || visit.date || 'Completed')}</span></div>
              <div><span class="pux-meta-lbl">Attending Physician</span><span class="pux-meta-val">${escapeHtml(docName)}</span></div>
              <div><span class="pux-meta-lbl">Reference ID</span><span class="pux-meta-val" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;color:#15803d;">${escapeHtml(refId)}</span></div>
            </div>
            <div class="pux-clinical-block">
              <div class="pux-clinical-label">Diagnosis</div>
              <div class="pux-clinical-text">${escapeHtml(diag)}</div>
            </div>
            <div class="pux-clinical-block">
              <div class="pux-clinical-label">Treatment Plan</div>
              <div class="pux-clinical-text">${escapeHtml(treat)}</div>
            </div>
            <div class="pux-clinical-block">
              <div class="pux-clinical-label">Prescribed Medications (Rx)</div>
              ${rxHtml}
            </div>
            <div class="pux-compliance-note" role="note">
              <strong>Official Records Notice:</strong> Official signed and dry-sealed copies of your <strong>Consultation Form</strong> and <strong>Medical Certificate</strong> must be requested in person at the MMWGH Outpatient Medical Records / Assistance Desk by presenting Reference ID (<span class="pux-compliance-ref">${escapeHtml(refId)}</span>). Electronic prescriptions (Rx) are valid for 30 days; regulated/S2 medications require a physical signed prescription at the hospital pharmacy.
            </div>
            <div class="pux-modal-actions">
              <button type="button" class="pux-btn-secondary" onclick="closeVisitSummaryModal()">
                <span>Close</span>
              </button>
              <button type="button" class="pux-btn-primary" onclick="printPatientVisitDocument('rx')">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                <span>Print Prescription (Rx)</span>
              </button>
            </div>
          `;
        }
        document.getElementById('patientVisitSummaryModal')?.classList.add('active');
      }

      function closeVisitSummaryModal() {
        document.getElementById('patientVisitSummaryModal')?.classList.remove('active');
      }

      function printPatientVisitDocument(docType) {
        const visit = activeSummaryVisit;
        if (!visit) return;
        const prof = portalData.profile || {};
        const origin = window.location.origin || '';
        const dohLogo = `${origin}/sdn/public/assets/logos/doh%20logo.png`;
        const mmwghLogo = `${origin}/sdn/public/assets/mmwgh_logo.png`;
        const patientName = visit.patient_name || prof.full_name || <?= json_encode($patientName) ?>;
        const refId = (visit.patient_code || visit.reference_no || prof.patient_id || <?= json_encode($patientId) ?> || 'N/A').trim();
        const ageSex = [prof.age ? `${prof.age} y/o` : '—', prof.gender || '—'].join(' / ');
        const address = prof.address || 'Mariveles, Bataan';
        const visitDate = visit.attended_date || visit.date || new Date().toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
        const docName = (visit.doctor && visit.doctor !== 'Pending assignment') ? visit.doctor : 'Attending Physician';
        const deptName = visit.department || 'Outpatient Department';
        const diag = (visit.diagnosis || '').trim() || 'Evaluated at Outpatient Department';
        const treat = (visit.treatment || '').trim() || 'Follow outpatient care instructions.';
        const rxText = (visit.prescription || '').trim();
        const meds = getStructuredVisitMeds(visit);
        const stamp = new Date().toLocaleString('en-US', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit', hour12: true });

        const medItemsHtml = meds.length
          ? `<div class="rx-list">${meds.map((m, idx) => {
              const medTitle = String(m.name || m.medicine_name || 'Medication').trim();
              const df = String(m.dosage_form || '').trim();
              const fullMedTitle = df && !medTitle.toLowerCase().includes(df.toLowerCase()) ? `${medTitle} — ${df}` : medTitle;
              const sigText = String(m.sig || m.instructions || m.dosage || m.schedule || 'Take as directed by attending physician').trim();
              return `
              <div class="rx-item">
                <div class="rx-item-head">${idx + 1}. ${escapeHtml(fullMedTitle)}</div>
                ${m.quantity ? `<div class="rx-item-disp">Dispense: #${escapeHtml(m.quantity)}</div>` : ''}
                <div class="rx-item-sig">Sig: ${escapeHtml(sigText)}</div>
              </div>`;
            }).join('')}${rxText ? `<div class="rx-item"><div class="rx-item-head" style="font-size:10px;color:#475569;text-transform:uppercase;">Additional Instructions</div><div class="rx-free-text" style="margin-top:3px;font-weight:500;">${escapeHtml(rxText)}</div></div>` : ''}</div>`
          : (rxText ? `<div class="rx-list"><div class="rx-free-text">${escapeHtml(rxText)}</div></div>` : '<div class="rx-list"><div class="rx-free-text" style="color:#64748b;font-weight:400;">No prescription items recorded for this consultation.</div></div>');

        const demographicsTable = `
          <table class="hosp-table">
            <tbody>
              <tr>
                <td style="width:44%;"><span class="f-lbl">Patient Name</span><span class="f-val is-strong">${escapeHtml(patientName)}</span></td>
                <td style="width:28%;"><span class="f-lbl">Patient / Reference ID</span><span class="f-val is-id">${escapeHtml(refId)}</span></td>
                <td style="width:28%;"><span class="f-lbl">Age / Sex</span><span class="f-val">${escapeHtml(ageSex)}</span></td>
              </tr>
              <tr>
                <td><span class="f-lbl">Department / Clinic</span><span class="f-val">${escapeHtml(deptName)}</span></td>
                <td><span class="f-lbl">Address</span><span class="f-val">${escapeHtml(address)}</span></td>
                <td><span class="f-lbl">Consultation Date</span><span class="f-val">${escapeHtml(visitDate)}</span></td>
              </tr>
            </tbody>
          </table>`;

        let bodyContent = '';
        let docTitle = '';
        let bannerTitle = '';
        let formCode = '';
        let sigExtra = 'PRC License No.: ______________ &nbsp;&middot;&nbsp; PTR No.: ______________';

        if (docType === 'summary') {
          docTitle = 'Visit Summary (Patient Reference Copy)';
          bannerTitle = 'OUTPATIENT VISIT SUMMARY — PATIENT REFERENCE COPY';
          formCode = 'MMWGH-OPU-VS-REF';
          bodyContent = `
            ${demographicsTable}
            <div class="clinical-section">
              <div class="sec-bar">1. Diagnosis &amp; Clinical Impression</div>
              <div class="clinical-panel" style="font-weight:700;">${escapeHtml(diag)}</div>
            </div>
            <div class="clinical-section is-grow">
              <div class="sec-bar">2. Treatment Plan &amp; Management</div>
              <div class="clinical-panel">${escapeHtml(treat)}</div>
            </div>
            <div class="clinical-section is-grow">
              <div class="sec-bar">3. Prescribed Medications (Rx)</div>
              <div class="clinical-panel">${medItemsHtml}</div>
            </div>
            <div class="doc-disclaimer">
              <strong>PATIENT REFERENCE NOTICE:</strong> This electronic visit summary is for personal patient reference only and is not a dry-sealed Medical Certificate. Present Reference ID <span class="mono">${escapeHtml(refId)}</span> at the MMWGH Medical Records Section to request an official signed and dry-sealed Consultation Form or Medical Certificate.
            </div>
          `;
        } else {
          docTitle = 'Prescription (Rx)';
          bannerTitle = 'OUTPATIENT PRESCRIPTION (Rx) — PATIENT REFERENCE COPY';
          formCode = 'MMWGH-OPU-RX-04';
          sigExtra = 'PRC License No.: ______________ &nbsp;&middot;&nbsp; PTR No.: ______________ &nbsp;&middot;&nbsp; S2 No.: ____________';
          bodyContent = `
            ${demographicsTable}
            <div class="rx-panel">
              <div class="rx-symbol">&#8478;</div>
              ${medItemsHtml}
            </div>
            <div class="doc-disclaimer">
              <strong>PHARMACY &amp; VALIDITY NOTICE:</strong> Valid for thirty (30) days from consultation date. Regulated / S2 medications require a physical signed prescription and valid PRC/S2 physician credentials at the dispensing hospital pharmacy.
            </div>
          `;
        }

        const html = `<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>${escapeHtml(docTitle)} - ${escapeHtml(patientName)}</title>
          <style>
            @page { size: A4 portrait; margin: 10mm 12mm; }
            * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            html, body { margin: 0; padding: 0; font-family: 'Segoe UI', Arial, sans-serif; font-size: 11px; line-height: 1.4; color: #111827; background: #ffffff; }
            .print-page { width: 100%; height: 273mm; max-height: 273mm; display: flex; flex-direction: column; justify-content: space-between; position: relative; overflow: hidden; page-break-after: avoid; page-break-inside: avoid; break-inside: avoid; box-sizing: border-box; font-family: 'Segoe UI', Arial, sans-serif; color: #111827; background: #ffffff; }
            .watermark-logo { position: absolute; top: 52%; left: 50%; transform: translate(-50%, -50%); width: 320px; height: 320px; object-fit: contain; opacity: 0.055; pointer-events: none; z-index: 0; }
            .doc-top, .doc-body, .doc-bottom { position: relative; z-index: 1; }
            .letterhead { display: grid; grid-template-columns: 48px 1fr 48px; align-items: center; gap: 10px; }
            .lh-logo { width: 44px; height: 44px; display: flex; align-items: center; justify-content: center; margin: 0 auto; }
            .lh-logo img { width: 44px; height: 44px; object-fit: contain; display: block; }
            .lh-center { text-align: center; line-height: 1.22; }
            .lh-republic { font-size: 9.5px; color: #374151; font-weight: 500; }
            .lh-doh { font-size: 10px; color: #1f2937; font-weight: 600; }
            .lh-region { font-size: 9.5px; color: #374151; font-weight: 600; }
            .lh-center h2 { margin: 2px 0 1px; font-size: 13.5px; font-weight: 800; color: #14532d; text-transform: uppercase; letter-spacing: 0.02em; line-height: 1.2; }
            .lh-addr { font-size: 9.5px; color: #4b5563; }
            .lh-double-rule { border-top: 2px solid #14532d; border-bottom: 1px solid #14532d; height: 3px; margin: 7px 0 8px; }
            .doc-title-banner { text-align: center; background: #f8fafc; border: 1px solid #94a3b8; padding: 6px 10px; font-size: 12px; font-weight: 800; letter-spacing: 0.07em; text-transform: uppercase; color: #14532d; margin-bottom: 10px; }
            .hosp-table { border-collapse: collapse; width: 100%; border: 1px solid #94a3b8; background: rgba(255, 255, 255, 0.86); margin-bottom: 10px; }
            .hosp-table th, .hosp-table td { border: 1px solid #94a3b8; padding: 5px 8px; vertical-align: top; text-align: left; }
            .f-lbl { display: block; font-size: 8.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #475569; margin-bottom: 2px; }
            .f-val { display: block; font-size: 11px; font-weight: 600; color: #111827; word-break: break-word; }
            .f-val.is-strong { font-size: 11.5px; font-weight: 700; }
            .f-val.is-id, .mono { font-family: Consolas, 'Courier New', monospace; font-weight: 700; color: #14532d; }
            .doc-body { flex: 1 1 auto; display: flex; flex-direction: column; gap: 10px; min-height: 0; }
            .sec-bar { background: #f1f5f9; border: 1px solid #94a3b8; border-bottom: 0; padding: 4px 8px; font-size: 9.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; color: #14532d; }
            .clinical-section { display: flex; flex-direction: column; }
            .clinical-section.is-grow { flex: 1 1 auto; }
            .clinical-panel { border: 1px solid #94a3b8; background: rgba(255, 255, 255, 0.86); padding: 8px 10px; font-size: 11px; color: #111827; line-height: 1.45; white-space: pre-wrap; }
            .clinical-section.is-grow .clinical-panel { flex: 1 1 auto; }
            .rx-panel { flex: 1 1 auto; border: 1px solid #94a3b8; background: rgba(255, 255, 255, 0.86); padding: 12px 14px; display: flex; flex-direction: column; gap: 8px; }
            .rx-symbol { font-family: Georgia, 'Times New Roman', serif; font-size: 26px; font-weight: bold; color: #14532d; line-height: 1; }
            .rx-list { display: flex; flex-direction: column; gap: 10px; flex: 1 1 auto; }
            .rx-item { padding-bottom: 8px; border-bottom: 1px dashed #cbd5e1; }
            .rx-item:last-child { border-bottom: 0; padding-bottom: 0; }
            .rx-item-head { font-size: 12px; font-weight: 700; color: #111827; }
            .rx-item-disp { font-size: 11px; font-weight: 600; color: #14532d; margin-top: 2px; }
            .rx-item-sig { font-size: 11px; color: #1f2937; margin-top: 2px; padding-left: 12px; }
            .rx-free-text { white-space: pre-wrap; font-size: 11.5px; line-height: 1.55; font-weight: 600; color: #111827; }
            .doc-disclaimer { font-size: 9.5px; color: #374151; border: 1px solid #cbd5e1; background: #f8fafc; padding: 6px 9px; line-height: 1.4; }
            .sig-wrap { display: flex; justify-content: flex-end; padding-top: 14px; margin-bottom: 10px; page-break-inside: avoid; break-inside: avoid; }
            .sig-box { text-align: center; min-width: 245px; }
            .sig-space { height: 24px; }
            .sig-line { border-top: 1.5px solid #111827; padding-top: 5px; font-weight: 700; font-size: 12px; color: #111827; }
            .sig-sub { font-size: 10px; color: #374151; margin-top: 2px; }
            .doc-footer { padding-top: 6px; border-top: 1px solid #94a3b8; display: flex; justify-content: space-between; align-items: center; gap: 12px; font-size: 9px; color: #4b5563; }
          </style></head><body>
          <div class="print-page print-sheet">
            <img src="${escapeHtml(mmwghLogo)}" class="watermark-logo" alt="" aria-hidden="true" />
            <div class="doc-top">
              <header class="letterhead">
                <div class="lh-logo"><img src="${escapeHtml(dohLogo)}" alt="DOH Seal" /></div>
                <div class="lh-center">
                  <div class="lh-republic">Republic of the Philippines</div>
                  <div class="lh-doh">Department of Health</div>
                  <div class="lh-region">Central Luzon Center for Health Development</div>
                  <h2>MARIVELES MENTAL WELLNESS AND GENERAL HOSPITAL</h2>
                  <div class="lh-addr">P. Monroe St., Poblacion, Mariveles, Bataan &middot; Tel. (047) 935-4645</div>
                </div>
                <div class="lh-logo"><img src="${escapeHtml(mmwghLogo)}" alt="MMWGH Seal" /></div>
              </header>
              <div class="lh-double-rule"></div>
              <div class="doc-title-banner">${escapeHtml(bannerTitle)}</div>
            </div>
            <main class="doc-body">
              ${bodyContent}
            </main>
            <div class="doc-bottom">
              <div class="sig-wrap">
                <div class="sig-box">
                  <div class="sig-space"></div>
                  <div class="sig-line">${escapeHtml(docName)}</div>
                  <div class="sig-sub">Attending Physician &middot; ${escapeHtml(deptName)}</div>
                  <div class="sig-sub">${sigExtra}</div>
                </div>
              </div>
              <footer class="doc-footer">
                <span>${escapeHtml(formCode)} &middot; Generated via MMWGH LINGKOD Patient Portal &mdash; For Pharmacy / Patient Reference Only</span>
                <span>Printed: ${escapeHtml(stamp)} &middot; Tel. (047) 935-4645</span>
              </footer>
            </div>
          </div>
        </body></html>`;

        const w = window.open('', '_blank', 'width=860,height=920');
        if (!w) {
          showPortalToast('Pop-up Blocked', 'Please allow pop-ups in your browser to print this document.', 'warning');
          return;
        }
        w.document.open();
        w.document.write(html);
        w.document.close();
        w.focus();
        setTimeout(() => { try { w.print(); } catch (e) {} }, 250);
      }

      // ── Digital "My Patient ID" Modal ──
      let lastDigitalIdQrValue = '';

      function openDigitalIdModal() {
        const prof = portalData.profile || {};
        const fullName = (prof.full_name || <?= json_encode($patientName) ?>).trim();
        const pid = (prof.patient_id || <?= json_encode($patientId) ?> || 'PT-VERIFIED').trim();
        const sexAge = [prof.gender || '', prof.age ? `${prof.age} yrs old` : ''].filter(Boolean).join(' · ') || 'Verified Outpatient';

        const nameEl = document.getElementById('digitalIdFullName');
        const demogEl = document.getElementById('digitalIdDemog');
        const monoEl = document.getElementById('digitalIdMonoCode');
        const avEl = document.getElementById('digitalIdAvatar');
        if (nameEl) nameEl.textContent = fullName;
        if (demogEl) demogEl.textContent = sexAge;
        if (monoEl) monoEl.textContent = pid;

        if (avEl) {
          if (prof.profile_image) {
            avEl.innerHTML = `<img src="${escapeHtml(prof.profile_image)}" alt="${escapeHtml(fullName)}" style="width:100%;height:100%;object-fit:cover;display:block;">`;
          } else {
            const parts = fullName.split(/\s+/).filter(Boolean);
            const init = parts.slice(0, 2).map(s => s[0].toUpperCase()).join('') || 'PT';
            avEl.textContent = init;
          }
        }

        const qrBox = document.getElementById('digitalIdQrBox');
        if (qrBox && pid) {
          const drawQr = () => {
            if (typeof QRCode !== 'function') {
              setTimeout(drawQr, 180);
              return;
            }
            if (lastDigitalIdQrValue !== pid || !qrBox.childNodes.length) {
              qrBox.innerHTML = '';
              new QRCode(qrBox, {
                text: pid,
                width: 158,
                height: 158,
                colorDark: '#0f172a',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
              });
              lastDigitalIdQrValue = pid;
            }
          };
          drawQr();
        }

        document.getElementById('patientDigitalIdModal')?.classList.add('active');
      }

      function closeDigitalIdModal() {
        document.getElementById('patientDigitalIdModal')?.classList.remove('active');
      }

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          closeVisitSummaryModal();
          closeDigitalIdModal();
        }
      });

      function initSidebarToggle() {
        const sidebar = document.getElementById('patientSidebar');
        const toggleBtn = document.getElementById('sidebarToggleBtn');
        if (!sidebar || !toggleBtn) return;

        const setCollapsed = (collapsed) => {
          sidebar.classList.toggle('is-collapsed', collapsed);
          toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
          const label = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
          toggleBtn.setAttribute('aria-label', label);
          toggleBtn.setAttribute('title', label);
          try {
            localStorage.setItem('lingkod_patient_sidebar_collapsed', collapsed ? '1' : '0');
          } catch (e) {}
        };

        toggleBtn.addEventListener('click', () => {
          setCollapsed(!sidebar.classList.contains('is-collapsed'));
        });
      }

      let patientLivePoller = null;
      let lastPatientDashSig = '';
      let lastPatientInqSig = '';
      let lastPatientApptStatuses = new Map();
      let lastPatientInqUnread = new Set();

      function buildPatientDashSignature(data) {
        if (!data || !window.LingkodLiveSync) return '';
        const slimAppt = (a) => [a.id, a.status, a.date_raw, a.time_label, a.doctor, a.mode, a.teleconsult_link, a.next_visit_date, a.follow_up_notes, a.encoded_date_raw, a.parent_appointment_id, a.follow_up_id];
        return window.LingkodLiveSync.signature({
          stats: data.stats || {},
          upcoming: (data.upcoming || []).map(slimAppt),
          past: (data.past || []).map(slimAppt),
          cancelled: (data.cancelled || []).map(slimAppt),
          follow_ups: (data.follow_ups || []).map(slimAppt),
          notifications: (data.notifications || []).map(n => [n.id, Boolean(n.is_read), n.title])
        });
      }

      function buildPatientInqSignature(list) {
        if (!window.LingkodLiveSync) return '';
        return window.LingkodLiveSync.signature((list || []).map(i => [
          i.id, i.status_key, i.status, Boolean(i.patient_unread), i.message_count, i.updated_at || i.submitted_iso
        ]));
      }

      function syncPatientLiveBaseline(dashData, inqList) {
        if (dashData) {
          lastPatientDashSig = buildPatientDashSignature(dashData);
          const nextMap = new Map();
          [].concat(dashData.upcoming || [], dashData.past || [], dashData.cancelled || []).forEach(a => {
            if (a && a.id != null) nextMap.set(Number(a.id), { status: String(a.status || ''), title: a.title || a.department || 'Appointment', date: a.date || '' });
          });
          lastPatientApptStatuses = nextMap;
        }
        if (Array.isArray(inqList)) {
          lastPatientInqSig = buildPatientInqSignature(inqList);
          lastPatientInqUnread = new Set(inqList.filter(i => i && i.patient_unread).map(i => Number(i.id)));
        }
      }

      function startPatientLiveSync() {
        if (patientLivePoller || !window.LingkodLiveSync) return;
        patientLivePoller = window.LingkodLiveSync.createPoller({
          intervalMs: 5000,
          onTick: async (ctrl) => {
            const ts = Date.now();
            const [dashResp, inqResp] = await Promise.all([
              fetch('/sdn/api/patient_dashboard_data.php?_=' + ts, { credentials: 'same-origin', cache: 'no-store' }),
              fetch('/sdn/api/inquiries.php?scope=patient&_=' + ts, { credentials: 'same-origin', cache: 'no-store' })
            ]);
            if (dashResp.status === 401 || inqResp.status === 401) {
              ctrl.stop();
              return;
            }
            const [dashData, inqData] = await Promise.all([
              dashResp.ok ? dashResp.json().catch(() => null) : null,
              inqResp.ok ? inqResp.json().catch(() => null) : null
            ]);

            if (dashData && dashData.success) {
              const nextSig = buildPatientDashSignature(dashData);
              if (nextSig && nextSig !== lastPatientDashSig) {
                const allNext = [].concat(dashData.upcoming || [], dashData.past || [], dashData.cancelled || []);
                let toastNotice = null;
                for (const a of allNext) {
                  const prev = lastPatientApptStatuses.get(Number(a.id));
                  const nextSt = String(a.status || '');
                  if (prev && prev.status !== nextSt) {
                    if (nextSt === 'Confirmed') {
                      toastNotice = ['Appointment Confirmed', `${a.title || a.department || 'Appointment'} on ${a.date || ''} is now Confirmed.`, 'success'];
                      break;
                    } else if (nextSt === 'Completed') {
                      toastNotice = ['Visit Completed', `${a.title || a.department || 'Consultation'} has been marked Completed.`, 'success'];
                      break;
                    } else if (nextSt === 'Cancelled') {
                      toastNotice = ['Appointment Update', `${a.title || a.department || 'Appointment'} on ${a.date || ''} was Cancelled.`, 'warning'];
                      break;
                    }
                  }
                }
                portalData = dashData;
                syncPatientLiveBaseline(dashData, null);
                renderDynamicData();
                applyLanguage(currentLang);
                if (toastNotice) showPortalToast(toastNotice[0], toastNotice[1], toastNotice[2]);
              }
            }

            if (inqData && inqData.success && Array.isArray(inqData.inquiries)) {
              const nextInqSig = buildPatientInqSignature(inqData.inquiries);
              if (nextInqSig && nextInqSig !== lastPatientInqSig) {
                const newlyReplied = inqData.inquiries.find(i => i && i.patient_unread && !lastPatientInqUnread.has(Number(i.id)));
                patientInquiries = inqData.inquiries;
                patientInqMaxOpen = Number(inqData.max_active_open || 2);
                syncPatientLiveBaseline(null, patientInquiries);
                syncInquiryBadgesAndQuota();
                applyLanguage(currentLang);
                renderInquiriesView();
                if (newlyReplied) {
                  showPortalToast('New Clinic Reply', `Staff replied to ${newlyReplied.reference_no || newlyReplied.subject || 'your inquiry'}.`, 'success');
                }
              }
            }
          }
        });
        patientLivePoller.start();
      }

      document.addEventListener('DOMContentLoaded', () => {
        initSidebarToggle();
        initNotificationServiceWorker();
        renderPatientQrCode(<?= json_encode($patientId) ?>, <?= json_encode($patientName) ?>);
        const urlParams = new URLSearchParams(window.location.search);
        const rawInitialTab = (urlParams.get('tab') || urlParams.get('view') || '').trim().toLowerCase();
        const tabAliases = {
          dashboard: 'dashboard',
          appointment: 'appointments',
          appointments: 'appointments',
          followup: 'followups',
          followups: 'followups',
          inquiry: 'inquiries',
          inquiries: 'inquiries',
          settings: 'settings',
        };
        const initialView = tabAliases[rawInitialTab];
        if (initialView) {
          switchView(initialView);
        }
        initPortal();
      });

      document.addEventListener('click', (e) => {
        const notifCont = document.getElementById('notifContainer');
        const notifDd = document.getElementById('notifDropdown');
        if (notifDd && notifDd.classList.contains('show') && notifCont && !notifCont.contains(e.target)) {
          notifDd.classList.remove('show');
        }
        const profCont = document.getElementById('profileContainer');
        const profDd = document.getElementById('profileDropdown');
        if (profDd && profDd.classList.contains('show') && profCont && !profCont.contains(e.target)) {
          profDd.classList.remove('show');
        }
      });

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          closeModal();
          closeRescheduleModal();
          closeCancelModal();
          closePasswordModal();
          closeCreateInquiryModal();
          closeInquiryThreadModal();
          closePatientAvatarViewer();
          closeProfileDropdown();
          document.getElementById('notifDropdown')?.classList.remove('show');
        }
      });
    </script>
      <script src="<?= assetUrl('/sdn/public/js/live-sync.js') ?>"></script>
      <script src="<?= assetUrl('/sdn/public/js/avatar-cropper.js') ?>"></script>
      <script src="<?= assetUrl('/sdn/public/js/patient-slip.js') ?>"></script>
      <script src="<?= assetUrl('/sdn/assets/js/dashboard-mobile.js') ?>"></script>
      <script src="<?= assetUrl('/sdn/public/js/search-no-retain.js') ?>"></script>
  </body>
</html>

