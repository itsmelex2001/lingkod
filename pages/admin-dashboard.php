<?php
require_once __DIR__ . '/../api/config/db.php';
require_once __DIR__ . '/../api/config/assets.php';
require_once __DIR__ . '/../api/config/settings_helper.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
if (enforceTabCloseGraceWindow($pdo ?? null, 'admin')) {
    header('Location: /sdn/pages/portal@admin$staff_2026.php');
    exit;
}
if (empty($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    restoreSessionFromSignedCookie($pdo ?? null, 'admin');
}
if (empty($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header('Location: /sdn/pages/portal@admin$staff_2026.php');
    exit;
}
ensureLingkodSessionCookieForActiveSession('admin');
$adminFreshLogin = !empty($_SESSION['portal_fresh_login']);
if ($adminFreshLogin) {
    unset($_SESSION['portal_fresh_login']);
}
$adminTimeoutMins = 30;
try {
    $adminTimeoutMins = max(5, (int)getSettingValue($pdo ?? null, 'session_timeout_minutes', 30));
    if (enforcePortalSessionTimeout($pdo ?? null, 'admin')) {
        header('Location: /sdn/pages/portal@admin$staff_2026.php?timeout=1');
        exit;
    }
} catch (Throwable $ignore) {}
$adminUsername    = $_SESSION['user'] ?? 'admin';
$adminDisplayName = (!empty($_SESSION['full_name']) && $_SESSION['full_name'] !== 'null')
    ? $_SESSION['full_name']
    : 'Administrator';
$adminParts = preg_split('/\s+/', trim($adminDisplayName)) ?: [];
$adminInitials = '';
foreach (array_slice($adminParts, 0, 2) as $part) {
    if ($part !== '') $adminInitials .= strtoupper(substr($part, 0, 1));
}
if ($adminInitials === '') $adminInitials = 'AD';
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <script>
      (function () {
        const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const origFetch = window.fetch.bind(window);
        window.fetch = function (input, init) {
          const opts = init ? Object.assign({}, init) : {};
          const method = String(opts.method || 'GET').toUpperCase();
          const url = typeof input === 'string' ? input : (input && input.url ? input.url : '');
          const isSameOrigin = !/^https?:\/\//i.test(url) || url.startsWith(window.location.origin);
          if (isSameOrigin && !opts.credentials) {
            opts.credentials = 'same-origin';
          }
          if (token && isSameOrigin && ['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) {
            const headers = new Headers(opts.headers || {});
            if (!headers.has('X-CSRF-Token')) headers.set('X-CSRF-Token', token);
            opts.headers = headers;
          }
          return origFetch(input, opts);
        };
      })();
    </script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Portal | LINGKOD</title>
  <link rel="icon" type="image/png" href="/sdn/public/assets/mmwgh_logo.png" />
  <link rel="apple-touch-icon" href="/sdn/public/assets/mmwgh_logo.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= assetUrl('/sdn/public/css/global.css') ?>" />
    <link rel="stylesheet" href="<?= assetUrl('/sdn/public/css/admin-portal.css') ?>" />
    <link rel="stylesheet" href="<?= assetUrl('/sdn/public/css/portal-chrome.css') ?>" />
    <link rel="stylesheet" href="<?= assetUrl('/sdn/public/css/enterprise-portal.css') ?>" />
    <link rel="stylesheet" href="<?= assetUrl('/sdn/dist/assets/main.css') ?>" />
    <script defer src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <style>
        body, body * {
            caret-color: transparent;
            user-select: none;
            -webkit-user-select: none;
        }
        input:not([type="checkbox"]):not([type="radio"]),
        textarea {
            caret-color: auto;
            user-select: text;
            -webkit-user-select: text;
        }
        input[type="date"] {
            caret-color: auto;
            cursor: text;
        }
    </style>
    <link rel="stylesheet" href="<?= assetUrl('/sdn/public/css/date-input-mobile.css') ?>">
    <script defer src="<?= assetUrl('/sdn/public/js/date-input-mobile.js') ?>"></script>
    <script src="<?= assetUrl('/sdn/public/js/btn-loading.js') ?>"></script>
    <script src="<?= assetUrl('/sdn/public/js/dialogs.js') ?>"></script>
    <script src="<?= assetUrl('/sdn/public/js/session-guard.js') ?>" data-portal="admin" data-login="/sdn/pages/portal@admin$staff_2026.php" data-timeout-mins="<?= (int)$adminTimeoutMins ?>" data-fresh-login="<?= $adminFreshLogin ? '1' : '0' ?>"></script>
</head>
<body class="portal-layout admin-portal-v2">
    <div class="admin-sidebar-backdrop" id="adminSidebarBackdrop" aria-hidden="true"></div>
    <aside class="sidebar admin-sidebar" id="adminSidebar" aria-label="Admin navigation">
        <div class="sidebar-header admin-sidebar-header">
            <div class="admin-header-top">
                <div class="admin-brand-logos">
                    <img src="/sdn/public/assets/mmwgh_logo.png" alt="MMWGH Seal" class="admin-seal-logo">
                    <span class="admin-brand-divider" aria-hidden="true"></span>
                    <img src="/sdn/public/assets/v2_lingkod_logo_cropped.png" alt="LINGKOD" class="admin-lingkod-logo">
                </div>
                <button type="button" class="sidebar-toggle-btn" id="adminCollapseBtn" aria-label="Collapse sidebar" aria-controls="adminSidebar" aria-expanded="true" title="Collapse sidebar">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                        <line x1="9" y1="3" x2="9" y2="21"></line>
                        <polyline points="15 9 12 12 15 15"></polyline>
                    </svg>
                </button>
                <button type="button" class="admin-sidebar-close-btn" id="adminSidebarCloseBtn" aria-label="Close navigation menu" title="Close menu">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>
            <div class="admin-brand-hosp">Mariveles Mental Wellness<br>&amp; General Hospital</div>
        </div>
        <nav class="sidebar-nav admin-sidebar-nav">
            <div class="nav-group">
                <div class="nav-group-label">MAIN</div>
                <a href="#" class="nav-link active" data-view="dashboard" data-tooltip="Overview" aria-label="Overview">
                    <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect width="7" height="9" x="3" y="3" rx="1.5"></rect><rect width="7" height="5" x="14" y="3" rx="1.5"></rect><rect width="7" height="9" x="14" y="12" rx="1.5"></rect><rect width="7" height="5" x="3" y="16" rx="1.5"></rect></svg>
                    <span>Overview</span>
                </a>
            </div>
            <div class="nav-group">
                <div class="nav-group-label">HOSPITAL OPERATIONS</div>
                <a href="#" class="nav-link" data-view="appointments" data-tooltip="All Appointments" aria-label="All Appointments">
                    <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line><path d="m9 16 2 2 4-4"></path></svg>
                    <span>All Appointments</span>
                </a>
            </div>
            <div class="nav-group">
                <div class="nav-group-label">DIRECTORY</div>
                <a href="#" class="nav-link" data-view="rbac" data-tooltip="User Management" aria-label="User Management">
                    <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                    <span>User Management</span>
                </a>
                <a href="#" class="nav-link" data-view="doctors" data-tooltip="Doctors" aria-label="Doctors">
                    <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4.8 2.3A.3.3 0 1 0 5 2H4a2 2 0 0 0-2 2v5a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6V4a2 2 0 0 0-2-2h-1a.2.2 0 1 0 .3.3"></path><path d="M8 15v1a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6v-4"></path><circle cx="20" cy="10" r="2"></circle></svg>
                    <span>Doctors</span>
                </a>
                <a href="#" class="nav-link" data-view="pmi" data-tooltip="Patient Master Index" aria-label="Patient Master Index">
                    <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect width="20" height="16" x="2" y="4" rx="2"></rect><circle cx="8.5" cy="10.5" r="2"></circle><path d="M5.5 16a3.5 3.5 0 0 1 6 0"></path><path d="M14 9.5h4"></path><path d="M14 13.5h3"></path></svg>
                    <span>Patient Master Index</span>
                </a>
                <a href="#" class="nav-link" data-view="formulary" data-tooltip="Formulary" aria-label="Hospital Formulary">
                    <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="m10.5 20.5 10-10a4.95 4.95 0 1 0-7-7l-10 10a4.95 4.95 0 1 0 7 7Z"></path><path d="m8.5 8.5 7 7"></path></svg>
                    <span>Formulary</span>
                </a>
            </div>
            <div class="nav-group">
                <div class="nav-group-label">REPORTS AND LOGS</div>
                <a href="#" class="nav-link" data-view="reports" data-tooltip="Reports" aria-label="Reports">
                    <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><line x1="10" y1="9" x2="8" y2="9"></line></svg>
                    <span>Reports</span>
                </a>
                <a href="#" class="nav-link" data-view="audit" data-tooltip="Audit Log" aria-label="Audit Log">
                    <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M16 22h2a2 2 0 0 0 2-2V7l-5-5H6a2 2 0 0 0-2 2v3"></path><path d="M14 2v4a2 2 0 0 0 2 2h4"></path><circle cx="8" cy="16" r="5"></circle><path d="M8 14v2l1.5 1"></path></svg>
                    <span>Audit Log</span>
                </a>
            </div>
            <div class="nav-group">
                <div class="nav-group-label">SYSTEM</div>
                <a href="#" class="nav-link" data-view="settings" data-tooltip="System Settings" aria-label="System Settings">
                    <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                    <span>System Settings</span>
                </a>
            </div>
        </nav>
    </aside>
    <script>
      (function () {
        const sidebar = document.getElementById('adminSidebar');
        const collapseBtn = document.getElementById('adminCollapseBtn');
        if (!sidebar || !collapseBtn) return;
        const applyCollapsed = (collapsed) => {
          sidebar.classList.toggle('is-collapsed', collapsed);
          collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
          const lbl = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
          collapseBtn.setAttribute('aria-label', lbl);
          collapseBtn.setAttribute('title', lbl);
        };
        try {
          if (localStorage.getItem('lingkod_admin_sidebar_collapsed') === '1') {
            applyCollapsed(true);
          }
        } catch (e) {}
        collapseBtn.addEventListener('click', () => {
          const next = !sidebar.classList.contains('is-collapsed');
          applyCollapsed(next);
          try { localStorage.setItem('lingkod_admin_sidebar_collapsed', next ? '1' : '0'); } catch (e) {}
        });
      })();
    </script>
    <main class="main-content">
        <header class="admin-topbar">
            <div class="admin-mobile-header-left">
                <button type="button" class="admin-sidebar-toggle" id="adminSidebarToggle" aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="adminSidebar">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
                <div class="admin-mobile-brand">
                    <span class="admin-mobile-brand-name">LINGKOD</span>
                    <span class="admin-mobile-brand-sub">Admin Portal</span>
                </div>
            </div>
            <div class="admin-topbar-right">
                <div class="admin-notif-wrap" id="adminNotifWrap">
                    <button type="button" class="admin-notif-btn" id="adminNotifBtn" onclick="toggleAdminNotifications(event)" title="Notifications" aria-label="Notifications">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                        </svg>
                        <span class="admin-notif-badge" id="adminNotifBadge" style="display:none;">0</span>
                    </button>
                    <div class="admin-notif-dropdown" id="adminNotifDropdown">
                        <div class="admin-notif-header">
                            <span class="admin-notif-title">Notifications</span>
                            <button type="button" class="admin-notif-mark-read" onclick="markAllAdminNotificationsRead(event)">Mark all read</button>
                        </div>
                        <div class="admin-notif-list" id="adminNotifList">
                            <div class="admin-notif-empty">Loading notifications...</div>
                        </div>
                        <div class="admin-notif-footer">
                            <button type="button" class="admin-notif-footer-link" onclick="navigateToAdminView('audit')">View full Audit Log &rarr;</button>
                        </div>
                    </div>
                </div>
                <div class="admin-profile-wrap" id="adminProfileWrap">
                    <button type="button" class="user-avatar-btn admin-avatar-btn" id="adminProfileBtn" onclick="toggleAdminProfileMenu(event)" title="<?= htmlspecialchars($adminDisplayName) ?>" aria-label="Account menu for <?= htmlspecialchars($adminDisplayName) ?>" aria-haspopup="true" aria-expanded="false" aria-controls="adminProfileDropdown">
                        <span class="user-avatar-circle" aria-hidden="true">
                            <span class="user-avatar-initials"><?= htmlspecialchars($adminInitials) ?></span>
                            <span class="user-avatar-status"></span>
                        </span>
                        <span class="admin-avatar-meta">
                            <span class="user-avatar-name"><?= htmlspecialchars($adminDisplayName) ?></span>
                            <span class="admin-avatar-sub">@<?= htmlspecialchars($adminUsername) ?></span>
                        </span>
                        <svg class="admin-avatar-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>
                    <div class="admin-profile-dropdown" id="adminProfileDropdown">
                        <div class="admin-profile-dd-head">
                            <div class="admin-profile-dd-avatar"><?= htmlspecialchars($adminInitials) ?></div>
                            <div class="admin-profile-dd-meta">
                                <div class="admin-profile-dd-name"><?= htmlspecialchars($adminDisplayName) ?></div>
                                <div class="admin-profile-dd-role">System Administrator &bull; MMWGH</div>
                            </div>
                        </div>
                        <div class="admin-profile-dd-foot">
                            <button type="button" class="admin-profile-action-btn" onclick="openAdminChangePasswordModal()">
                                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                                </svg>
                                <span>Change Password</span>
                            </button>
                            <a href="/sdn/pages/logout.php?portal=admin" class="admin-profile-logout-btn">
                                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                    <polyline points="16 17 21 12 16 7"></polyline>
                                    <line x1="21" y1="12" x2="9" y2="12"></line>
                                </svg>
                                <span>Sign out</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <div class="admin-canvas">
        <!-- Overview / Hospital Command Center -->
        <section id="view-dashboard" class="view-section active">
            <div class="admin-ov-header">
                <div class="admin-ov-overline">Overview &bull; <?= date('l, F j, Y') ?></div>
                <h1>Hospital Overview</h1>
                <p>Real-time outpatient volume and pending approvals.</p>
            </div>

            <div class="adm-ov-scroll-body">
            <!-- Row 1: 4 Executive KPI Cards -->
            <div class="admin-ov-kpi-grid" id="dashboard-stats">
                <button type="button" class="admin-ov-kpi-card adm-ov-kpi-clickable" onclick="navigateToAdminView('pmi')">
                    <div class="admin-ov-kpi-top">
                        <div class="admin-ov-kpi-label">TODAY&#8217;S APPOINTMENTS</div>
                        <svg class="admin-ov-kpi-icon-sm" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2Zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75Z" clip-rule="evenodd" />
                        </svg>
                    </div>
                    <div class="admin-ov-kpi-value" id="admKpiAppointments">0</div>
                    <div class="adm-ov-kpi-sub" id="admKpiTodaySub">0 waiting &bull; 0 ongoing &bull; 0 done</div>
                </button>

                <button type="button" class="admin-ov-kpi-card adm-ov-kpi-clickable" id="admKpiPendingCard" onclick="jumpToPendingPMI()">
                    <div class="admin-ov-kpi-top">
                        <div class="admin-ov-kpi-label">PENDING APPROVALS</div>
                        <svg class="admin-ov-kpi-icon-sm" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-13a.75.75 0 0 0-1.5 0v5c0 .414.336.75.75.75h4a.75.75 0 0 0 0-1.5h-3.25V5Z" clip-rule="evenodd" />
                        </svg>
                    </div>
                    <div class="admin-ov-kpi-value" id="admKpiPending">0</div>
                    <div class="adm-ov-kpi-sub" id="admKpiPendingSub">0 appointments &bull; 0 inquiries</div>
                </button>

                <button type="button" class="admin-ov-kpi-card adm-ov-kpi-clickable" onclick="navigateToAdminView('doctors')">
                    <div class="admin-ov-kpi-top">
                        <div class="admin-ov-kpi-label">DOCTORS ON DUTY</div>
                        <svg class="admin-ov-kpi-icon-sm" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path d="M7 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM14.5 9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5ZM1.615 16.428a1.224 1.224 0 0 1-.569-1.175 6.002 6.002 0 0 1 11.908 0c.058.467-.172.92-.57 1.174A9.953 9.953 0 0 1 7 18a9.953 9.953 0 0 1-5.385-1.572ZM14.5 16h-.106c.07-.297.088-.611.048-.933a7.47 7.47 0 0 0-1.588-3.755 4.502 4.502 0 0 1 5.874 2.636.818.818 0 0 1-.36.98A7.465 7.465 0 0 1 14.5 16Z" />
                        </svg>
                    </div>
                    <div class="admin-ov-kpi-value" id="admKpiDoctors">0</div>
                    <div class="adm-ov-kpi-sub" id="admKpiDoctorsSub">of 0 doctors available (IN)</div>
                </button>

                <button type="button" class="admin-ov-kpi-card adm-ov-kpi-clickable" onclick="navigateToAdminView('settings')">
                    <div class="admin-ov-kpi-top">
                        <div class="admin-ov-kpi-label">OPD CAPACITY TODAY</div>
                        <svg class="admin-ov-kpi-icon-sm" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                        </svg>
                    </div>
                    <div class="admin-ov-kpi-value" id="admKpiCapacity">0%</div>
                    <div class="adm-ov-kpi-sub" id="admKpiCapacitySub">0 / 0 slots &bull; 0 active staff</div>
                </button>
            </div>

            <!-- Row 2: Highlighted Volume Trend Statistics -->
            <div id="adminOverviewExecPanel" class="adm-exec-row-2">
                <div class="adm-exec-card">
                    <div class="adm-exec-card-head">
                        <div>
                            <h2>Appointment Volume Trend</h2>
                            <p id="admChartRangeSub">Scheduled appointments across General Medical, Neurology, and Psychiatry.</p>
                        </div>
                        <div class="adm-ov-pills" role="tablist" aria-label="Chart range">
                            <button type="button" role="tab" aria-selected="false" class="adm-ov-pill" data-range="week" onclick="setOverviewChartRange('week')">Week</button>
                            <button type="button" role="tab" aria-selected="false" class="adm-ov-pill" data-range="month" onclick="setOverviewChartRange('month')">Month</button>
                            <button type="button" role="tab" aria-selected="true" class="adm-ov-pill active" data-range="year" onclick="setOverviewChartRange('year')">Year</button>
                        </div>
                        <select id="chart-filter" hidden aria-hidden="true">
                            <option value="week">Week</option>
                            <option value="month">Month</option>
                            <option value="year" selected>Year</option>
                        </select>
                    </div>
                    <div class="adm-chart-summary" id="admChartSummaryBar" aria-live="polite">
                        <div class="adm-chart-stat">
                            <span class="adm-chart-stat-label">Total Bookings</span>
                            <strong class="adm-chart-stat-val" id="admChartStatTotal">0</strong>
                        </div>
                        <div class="adm-chart-stat">
                            <span class="adm-chart-stat-label"><span class="adm-stat-dot is-gen" aria-hidden="true"></span>General Medical</span>
                            <strong class="adm-chart-stat-val" id="admChartStatGen">0</strong>
                        </div>
                        <div class="adm-chart-stat">
                            <span class="adm-chart-stat-label"><span class="adm-stat-dot is-neuro" aria-hidden="true"></span>Neurology</span>
                            <strong class="adm-chart-stat-val" id="admChartStatNeuro">0</strong>
                        </div>
                        <div class="adm-chart-stat">
                            <span class="adm-chart-stat-label"><span class="adm-stat-dot is-psych" aria-hidden="true"></span>Psychiatry</span>
                            <strong class="adm-chart-stat-val" id="admChartStatPsych">0</strong>
                        </div>
                        <div class="adm-chart-stat adm-chart-stat-peak">
                            <span class="adm-chart-stat-label">Peak</span>
                            <strong class="adm-chart-stat-val" id="admChartStatPeak">—</strong>
                        </div>
                    </div>
                    <div class="adm-chart-wrap">
                        <canvas id="patientsChart"></canvas>
                    </div>
                </div>
            </div>
            </div>
        </section>

        <!-- Master Appointments & Queue Monitor -->
        <section id="view-appointments" class="view-section">
            <div class="agov-shell">
                <div class="agov-header">
                    <div>
                        <h1>All Appointments</h1>
                        <p>Cross-department monitor for online bookings, walk-ins, and follow-up visits.</p>
                    </div>
                    <button type="button" class="agov-btn-outline" onclick="loadAllAppointments(true)">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 2v6h6M21.5 22v-6h-6"/><path d="M22 11.5A10 10 0 0 0 3.2 7.2M2 12.5a10 10 0 0 0 18.8 4.3"/></svg>
                        <span>Refresh</span>
                    </button>
                </div>

                <!-- Compact 4-Card KPI Strip -->
                <div class="agov-kpi-grid">
                    <div class="agov-kpi-card">
                        <span class="agov-kpi-label">Total Today</span>
                        <span class="agov-kpi-val" id="apptKpiToday">0</span>
                    </div>
                    <div class="agov-kpi-card">
                        <span class="agov-kpi-label">Pending Approval</span>
                        <span class="agov-kpi-val is-amber" id="apptKpiPending">0</span>
                    </div>
                    <div class="agov-kpi-card">
                        <span class="agov-kpi-label">In Clinic / Active Queue</span>
                        <span class="agov-kpi-val is-teal" id="apptKpiActive">0</span>
                    </div>
                    <div class="agov-kpi-card">
                        <span class="agov-kpi-label">Completed Today</span>
                        <span class="agov-kpi-val is-emerald" id="apptKpiCompleted">0</span>
                    </div>
                </div>

                <!-- Unified Filter Toolbar -->
                <div class="agov-table-card">
                    <div class="agov-toolbar">
                        <div class="agov-search-wrap">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            <input type="search" id="apptSearchInput" class="agov-input agov-search-input" placeholder="Search patient, APT ref ID, or doctor..." oninput="debouncedFilterAllAppointments()" autocomplete="off" data-no-retain="1" data-lpignore="true" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')">
                        </div>
                        <select id="apptDeptFilter" class="agov-select" onchange="filterAllAppointments()" aria-label="Filter by department">
                            <option value="all">All Departments</option>
                            <option value="general">General Medical</option>
                            <option value="neurology">Neurology</option>
                            <option value="psychiatry">Psychiatry</option>
                        </select>
                        <select id="apptStatusFilter" class="agov-select" onchange="filterAllAppointments()" aria-label="Filter by status">
                            <option value="all">All Statuses</option>
                            <option value="for_approval">For Approval</option>
                            <option value="confirmed">Confirmed</option>
                            <option value="in_consultation">In Consultation</option>
                            <option value="completed">Completed</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                        <input type="date" id="apptDateFilter" class="agov-date" onchange="filterAllAppointments()" aria-label="Filter by schedule date">
                        <button type="button" class="agov-btn-outline" onclick="resetAppointmentFilters()">Reset</button>
                    </div>

                    <div class="agov-table-scroll mobile-scroll-x">
                        <table class="agov-table">
                            <thead>
                                <tr>
                                    <th>Appointment ID &amp; Patient</th>
                                    <th>Department &amp; Complaint</th>
                                    <th>Assigned Physician</th>
                                    <th>Schedule Date / Time</th>
                                    <th>Type / Mode</th>
                                    <th>Status</th>
                                    <th class="agov-col-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="appointments-tbody">
                                <tr><td colspan="7" class="agov-empty">Loading appointments...</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="agov-table-footer">
                        <span id="apptTableCount">Showing 0 appointments</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- User Management (Svelte Staff & Patient Accounts) -->
        <section id="view-rbac" class="view-section">
            <div id="admin-users-app" data-api-base="/sdn/api/admin-users-router.php"></div>
        </section>

        <!-- Doctors Management -->
        <section id="view-doctors" class="view-section">
            <div class="header-flex">
                <div>
                    <h1>Doctor Management</h1>
                    <p>Manage hospital physicians, credentials, daily slot capacity, and duty availability.</p>
                </div>
                <button class="btn btn-primary" onclick="openAddDoctorModal()">+ Add Doctor</button>
            </div>

            <div class="doc-stats-grid">
                <div class="doc-kpi-card">
                    <div class="doc-kpi-top">
                        <span class="doc-kpi-label">Total Doctors</span>
                        <span class="doc-kpi-icon-badge" aria-hidden="true">
                            <svg width="15" height="15" viewBox="0 0 20 20" fill="currentColor">
                                <path d="M7 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM14.5 9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5ZM1.615 16.428a1.224 1.224 0 0 1-.569-1.175 6.002 6.002 0 0 1 11.908 0c.058.467-.172.92-.57 1.174A9.953 9.953 0 0 1 7 18a9.953 9.953 0 0 1-5.385-1.572ZM14.5 16h-.106c.07-.297.088-.611.048-.933a7.47 7.47 0 0 0-1.588-3.755 4.502 4.502 0 0 1 5.874 2.636.818.818 0 0 1-.36.98A7.465 7.465 0 0 1 14.5 16Z" />
                            </svg>
                        </span>
                    </div>
                    <div class="doc-kpi-value" id="docStatTotal">0</div>
                    <div class="doc-kpi-sub">Active hospital directory</div>
                </div>
                <div class="doc-kpi-card">
                    <div class="doc-kpi-top">
                        <span class="doc-kpi-label">Active Today</span>
                        <span class="doc-kpi-icon-badge is-emerald" aria-hidden="true">
                            <svg width="15" height="15" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                            </svg>
                        </span>
                    </div>
                    <div class="doc-kpi-value" id="docStatIn">0</div>
                    <div class="doc-kpi-sub">Available for consultation</div>
                </div>
                <div class="doc-kpi-card">
                    <div class="doc-kpi-top">
                        <span class="doc-kpi-label">Off Duty</span>
                        <span class="doc-kpi-icon-badge is-amber" aria-hidden="true">
                            <svg width="15" height="15" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-13a.75.75 0 0 0-1.5 0v5c0 .414.336.75.75.75h4a.75.75 0 0 0 0-1.5h-3.25V5Z" clip-rule="evenodd" />
                            </svg>
                        </span>
                    </div>
                    <div class="doc-kpi-value" id="docStatOut">0</div>
                    <div class="doc-kpi-sub">On leave or off-schedule</div>
                </div>
                <div class="doc-kpi-card">
                    <div class="doc-kpi-top">
                        <span class="doc-kpi-label">Daily Slot Utilization</span>
                        <span class="doc-kpi-icon-badge" aria-hidden="true">
                            <svg width="15" height="15" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2Zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75Z" clip-rule="evenodd" />
                            </svg>
                        </span>
                    </div>
                    <div class="doc-kpi-value" id="docStatCapacity">0 / 0</div>
                    <div class="doc-kpi-sub">Booked vs. total capacity today</div>
                </div>
            </div>

            <div class="modern-table-shell doc-directory-shell">
                <div class="modern-table-toolbar doc-toolbar">
                    <div class="dept-category-tabs mobile-scroll-x" role="tablist" aria-label="Filter doctors by department">
                        <button type="button" class="dept-tab active" data-dept="all" onclick="setDocDeptCategory('all')">
                            All <span class="dept-tab-count" id="docCountAll">0</span>
                        </button>
                        <button type="button" class="dept-tab" data-dept="general" onclick="setDocDeptCategory('general')">
                            General Medical <span class="dept-tab-count" id="docCountGeneral">0</span>
                        </button>
                        <button type="button" class="dept-tab" data-dept="neurology" onclick="setDocDeptCategory('neurology')">
                            Neurology <span class="dept-tab-count" id="docCountNeurology">0</span>
                        </button>
                        <button type="button" class="dept-tab" data-dept="psychiatry" onclick="setDocDeptCategory('psychiatry')">
                            Psychiatry <span class="dept-tab-count" id="docCountPsychiatry">0</span>
                        </button>
                    </div>
                    <select id="docDeptFilter" onchange="filterDoctorsTable()" hidden aria-hidden="true">
                        <option value="all">All Departments</option>
                        <option value="psychiatry">Psychiatry</option>
                        <option value="neurology">Neurology</option>
                        <option value="general">General Medical</option>
                    </select>
                    <div class="modern-table-controls doc-controls">
                        <div class="modern-search-box doc-search-box">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            <input type="search" id="docSearchInput" placeholder="Search doctor or specialization..." oninput="debouncedFilterDoctorsTable()" autocomplete="off" data-no-retain="1" data-lpignore="true" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')">
                        </div>
                        <select id="docStatusFilter" class="modern-select doc-status-select" onchange="filterDoctorsTable()" aria-label="Filter by status">
                            <option value="all">All Statuses</option>
                            <option value="in">On Duty</option>
                            <option value="out">Off Duty</option>
                        </select>
                        <button type="button" class="modern-reset-btn doc-reset-btn" onclick="resetDoctorFilters()">Reset</button>
                    </div>
                </div>
                <div class="modern-table-scroll mobile-scroll-x">
                    <table class="modern-table doc-directory-table">
                        <thead class="modern-thead">
                            <tr>
                                <th class="col-doc-name">Doctor</th>
                                <th class="col-doc-spec">Specialization</th>
                                <th class="col-doc-dept">Department</th>
                                <th class="col-doc-sched">Schedule</th>
                                <th class="col-doc-load">Today's Load</th>
                                <th class="col-doc-status">Status</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="doctors-tbody">
                            <tr><td colspan="7" class="modern-table-empty">Loading doctors...</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="modern-table-footer">
                    <span id="doctorsTableCount">Loading doctors...</span>
                </div>
            </div>
        </section>

        <!-- PMI -->
        <section id="view-pmi" class="view-section">
            <div class="header-flex">
                <div>
                    <h1>Patient Master Index</h1>
                    <p>Global registry of all patients.</p>
                </div>
            </div>
            <!-- Real-Time Stats Aligned with PMI Workflow -->
            <div class="pmi-stats-grid">
                <div class="admin-ov-kpi-card">
                    <div class="admin-ov-kpi-top">
                        <div class="admin-ov-kpi-label">REGISTERED PATIENTS</div>
                        <svg class="admin-ov-kpi-icon-sm" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path d="M7 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM14.5 9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5ZM1.615 16.428a1.224 1.224 0 0 1-.569-1.175 6.002 6.002 0 0 1 11.908 0c.058.467-.172.92-.57 1.174A9.953 9.953 0 0 1 7 18a9.953 9.953 0 0 1-5.385-1.572ZM14.5 16h-.106c.07-.297.088-.611.048-.933a7.47 7.47 0 0 0-1.588-3.755 4.502 4.502 0 0 1 5.874 2.636.818.818 0 0 1-.36.98A7.465 7.465 0 0 1 14.5 16Z" />
                        </svg>
                    </div>
                    <div class="admin-ov-kpi-value" id="pmi-stat-patients">0</div>
                </div>

                <div class="admin-ov-kpi-card">
                    <div class="admin-ov-kpi-top">
                        <div class="admin-ov-kpi-label">RETURNING PATIENTS</div>
                        <svg class="admin-ov-kpi-icon-sm" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M15.312 11.424a5.5 5.5 0 0 1-9.201 2.466l-.312-.311h2.433a.75.75 0 0 0 0-1.5H3.989a.75.75 0 0 0-.75.75v4.242a.75.75 0 0 0 1.5 0v-2.43l.31.31a7 7 0 0 0 11.712-3.138.75.75 0 0 0-1.449-.39Zm1.23-3.723a.75.75 0 0 0 .219-.53V2.929a.75.75 0 0 0-1.5 0V5.36l-.31-.31A7 7 0 0 0 3.239 8.188a.75.75 0 1 0 1.448.389A5.5 5.5 0 0 1 13.89 6.11l.311.31h-2.432a.75.75 0 0 0 0 1.5h4.243a.75.75 0 0 0 .53-.219Z" clip-rule="evenodd" />
                        </svg>
                    </div>
                    <div class="admin-ov-kpi-value" id="pmi-stat-returning">0</div>
                </div>

                <div class="admin-ov-kpi-card">
                    <div class="admin-ov-kpi-top">
                        <div class="admin-ov-kpi-label">TOTAL APPOINTMENTS</div>
                        <svg class="admin-ov-kpi-icon-sm" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2Zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75Z" clip-rule="evenodd" />
                        </svg>
                    </div>
                    <div class="admin-ov-kpi-value" id="pmi-stat-appointments">0</div>
                </div>
            </div>

            <!-- PMI Filter & Search Toolbar -->
            <div class="pmi-action-toolbar">
                <div class="pmi-search-wrap">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    <input type="search" id="pmiSearchInput" class="form-control pmi-search-input" placeholder="Search name, Patient ID, or phone..." oninput="debouncedFilterPMITable()" autocomplete="off" data-no-retain="1" data-lpignore="true" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')">
                </div>
                <div class="pmi-filters-wrap">
                    <div class="filter-item">
                        <label for="pmiDeptFilter" class="toolbar-label">Department:</label>
                        <select id="pmiDeptFilter" class="form-control pmi-select" onchange="filterPMITable()">
                            <option value="all">All Departments</option>
                            <option value="general">General Medical</option>
                            <option value="neurology">Neurology</option>
                            <option value="psychiatry">Psychiatry</option>
                        </select>
                    </div>
                    <div class="filter-item">
                        <label for="pmiStatusFilter" class="toolbar-label">Status:</label>
                        <select id="pmiStatusFilter" class="form-control pmi-select" onchange="filterPMITable()">
                            <option value="all">All Statuses</option>
                            <option value="registered">Registered (No Visits)</option>
                            <option value="for_approval">For Approval</option>
                            <option value="inquiry">Inquiries</option>
                            <option value="approved">Confirmed</option>
                            <option value="in_clinic">In Clinic</option>
                            <option value="completed">Completed</option>
                            <option value="transferred">Transferred</option>
                            <option value="cancelled">Cancelled / No-Show</option>
                        </select>
                    </div>
                    <div class="filter-item">
                        <label for="pmi-filter" class="toolbar-label">Period:</label>
                        <select id="pmi-filter" class="form-control pmi-select" onchange="loadPMI()">
                            <option value="all">All Time</option>
                            <option value="week">This Week</option>
                            <option value="month">This Month</option>
                            <option value="year">This Year</option>
                        </select>
                    </div>
                    <button class="btn btn-outline btn-reset-filters" onclick="resetPMIFilter()" title="Refresh Filters" aria-label="Refresh Filters">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 2v6h6M21.5 22v-6h-6"/><path d="M22 11.5A10 10 0 0 0 3.2 7.2M2 12.5a10 10 0 0 0 18.8 4.3"/></svg>
                        <span>Refresh</span>
                    </button>
                </div>
            </div>

            <div class="custom-table-card mobile-scroll-x">
                <div class="custom-table-header">
                    <table class="data-table">
                        <colgroup>
                            <col style="width: 18%;">
                            <col style="width: 28%;">
                            <col style="width: 24%;">
                            <col style="width: 16%;">
                            <col style="width: 14%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Patient ID</th>
                                <th>Patient</th>
                                <th>Visits &amp; Last Visit</th>
                                <th>Latest Status</th>
                                <th style="text-align: center;">Action</th>
                            </tr>
                        </thead>
                    </table>
                </div>
                <div class="custom-table-body" id="pmi-scroll-body">
                    <table class="data-table">
                        <colgroup>
                            <col style="width: 18%;">
                            <col style="width: 28%;">
                            <col style="width: 24%;">
                            <col style="width: 16%;">
                            <col style="width: 14%;">
                        </colgroup>
                        <tbody id="pmi-tbody">
                            <tr><td colspan="5" style="text-align: center; padding: 30px;">Loading...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <!-- Hospital Formulary / Medicine Masterlist -->
        <section id="view-formulary" class="view-section">
            <div class="agov-shell">
                <div class="agov-header">
                    <div>
                        <h1>Hospital Formulary</h1>
                        <p>Manage approved outpatient medications, standard dosages, and availability.</p>
                    </div>
                    <button type="button" class="agov-btn-primary" onclick="openFormularyModal()">+ Add Medicine</button>
                </div>

                <div class="agov-table-card">
                    <div class="agov-toolbar">
                        <div class="agov-search-wrap">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            <input type="search" id="formSearchInput" class="agov-input agov-search-input" placeholder="Search generic or brand name..." oninput="debouncedFilterFormularyTable()" autocomplete="off" data-no-retain="1" data-lpignore="true" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')">
                        </div>
                        <select id="formDeptFilter" class="agov-select" onchange="filterFormularyTable()" aria-label="Filter by department">
                            <option value="all">All Departments</option>
                            <option value="General Medical">General Medical</option>
                            <option value="Neurology">Neurology</option>
                            <option value="Psychiatry">Psychiatry</option>
                        </select>
                        <select id="formAvailFilter" class="agov-select" onchange="filterFormularyTable()" aria-label="Filter by availability">
                            <option value="all">All Availability</option>
                            <option value="available">Available</option>
                            <option value="out_of_stock">Out of Stock</option>
                        </select>
                        <button type="button" class="agov-btn-outline" onclick="resetFormularyFilters()">Reset</button>
                    </div>

                    <div class="agov-table-scroll mobile-scroll-x">
                        <table class="agov-table">
                            <thead>
                                <tr>
                                    <th>Generic &amp; Brand Name</th>
                                    <th>Dosage &amp; Form</th>
                                    <th>Department</th>
                                    <th>Default Sig / Instructions</th>
                                    <th>Availability</th>
                                    <th class="agov-col-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="formulary-tbody">
                                <tr><td colspan="6" class="agov-empty">Loading hospital formulary...</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="agov-table-footer">
                        <span id="formularyTableCount">Showing 0 medicines</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Reports & Analytics (Streamlined Report Generation Dashboard) -->
        <section id="view-reports" class="view-section">
            <div class="repgen-shell">
                <div class="header-flex repgen-head">
                    <div>
                        <h1>Report Generation</h1>
                        <p>Filter hospital records by category and date range.</p>
                    </div>
                </div>

                <!-- Inline Horizontal Category Tabs -->
                <nav class="repgen-tabs mobile-scroll-x" id="repGenTabs" role="tablist" aria-label="Report categories">
                    <button type="button" role="tab" aria-selected="true" class="repgen-tab active" data-category="appointments" onclick="selectReportCategory('appointments')">Appointments</button>
                    <button type="button" role="tab" aria-selected="false" class="repgen-tab" data-category="patients" onclick="selectReportCategory('patients')">Patients</button>
                    <button type="button" role="tab" aria-selected="false" class="repgen-tab" data-category="doctors" onclick="selectReportCategory('doctors')">Doctors</button>
                    <button type="button" role="tab" aria-selected="false" class="repgen-tab" data-category="medication" onclick="selectReportCategory('medication')">Medication</button>
                    <button type="button" role="tab" aria-selected="false" class="repgen-tab" data-category="diagnosis" onclick="selectReportCategory('diagnosis')">Diagnosis</button>
                </nav>

                <!-- Single-Row Flex Filter Bar -->
                <form id="repGenForm" class="repgen-filter-bar" autocomplete="off" onsubmit="generateCategoryReport(event)">
                    <div class="repgen-field">
                        <label for="repGenFrom">From</label>
                        <input type="date" id="repGenFrom" min="1900-01-01" max="2100-12-31" autocomplete="off" onchange="onReportDateChange()">
                    </div>
                    <div class="repgen-field">
                        <label for="repGenTo">To</label>
                        <input type="date" id="repGenTo" min="1900-01-01" max="2100-12-31" autocomplete="off" onchange="onReportDateChange()">
                    </div>
                    <div class="repgen-field repgen-field-select">
                        <label for="repGenDept">Department (Optional)</label>
                        <select id="repGenDept" onchange="generateCategoryReport()">
                            <option value="">All Departments</option>
                            <option value="General Medical">General Medical</option>
                            <option value="Neurology">Neurology</option>
                            <option value="Psychiatry">Psychiatry</option>
                        </select>
                    </div>
                    <div class="repgen-filter-actions">
                        <button type="button" id="btnRefreshReport" class="repgen-btn-refresh" onclick="refreshCategoryReport()" title="Reset filters and refresh report" aria-label="Reset filters and refresh report">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="23 4 23 10 17 10"></polyline>
                                <polyline points="1 20 1 14 7 14"></polyline>
                                <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                            </svg>
                            <span>Refresh</span>
                        </button>
                        <button type="submit" id="btnGenerateReport" class="repgen-btn-primary">Generate Report</button>
                    </div>
                </form>

                <div id="repGenError" class="repgen-error" role="alert" hidden></div>

                <!-- Dynamic Zebra-Striped Report Table Card -->
                <div class="repgen-table-card">
                    <div class="repgen-table-head">
                        <div>
                            <h2 id="repGenTableTitle">Appointments Report</h2>
                            <p id="repGenTableMeta">Filter by date range or department, or click Generate Report.</p>
                        </div>
                        <div class="repgen-actions">
                            <button type="button" id="btnRepGenPrint" class="repgen-btn-outline" onclick="printCategoryReport()" disabled>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                    <rect x="6" y="14" width="12" height="8"></rect>
                                </svg>
                                <span>Print</span>
                            </button>
                            <button type="button" id="btnRepGenExport" class="repgen-btn-outline" onclick="exportCategoryExcel()" disabled>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                    <polyline points="7 10 12 15 17 10"></polyline>
                                    <line x1="12" y1="15" x2="12" y2="3"></line>
                                </svg>
                                <span>Export to Excel</span>
                            </button>
                        </div>
                    </div>

                    <div class="repgen-table-scroll mobile-scroll-x">
                        <table class="repgen-table" id="repGenTable">
                            <thead id="repGenThead">
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col">Patient</th>
                                    <th scope="col">Department</th>
                                    <th scope="col">Diagnosis</th>
                                    <th scope="col">Attending Physician</th>
                                </tr>
                            </thead>
                            <tbody id="repGenTbody">
                                <tr>
                                    <td colspan="5" class="repgen-empty">Loading diagnosis records…</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

        <!-- Audit Log -->
        <section id="view-audit" class="view-section">
            <div class="header-flex" style="align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
                <div>
                    <h1>Audit Trail &amp; SMS Logs</h1>
                    <p>System actions, security events, and MMWGH SMS reminder transmissions.</p>
                </div>
                <div class="admin-log-subtabs" role="tablist" aria-label="Audit and SMS logs">
                    <button type="button" class="admin-log-subtab active" id="btnAdminTabAudit" onclick="switchAdminLogTab('audit', this)">System Audit Log</button>
                    <button type="button" class="admin-log-subtab" id="btnAdminTabSms" onclick="switchAdminLogTab('sms', this)">SMS Reminder Logs</button>
                </div>
            </div>

            <div id="adminAuditLogPanel">
            <!-- Unified Single-Row Audit Filter Toolbar -->
            <div class="audit-toolbar">
                <div class="audit-search-wrap">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    <input type="search" id="auditSearchInput" class="audit-search-input" placeholder="Search action, user, or details..." aria-label="Search audit logs" oninput="debouncedFilterAuditTable()" autocomplete="off" data-no-retain="1" data-lpignore="true" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')">
                </div>
                <div class="audit-controls-wrap">
                    <select id="auditCategoryFilter" class="audit-select" aria-label="Filter by category" onchange="filterAndSortAuditTable(true)">
                        <option value="all">All Categories</option>
                        <option value="patient">Patient &amp; Appts</option>
                        <option value="staff">User Management</option>
                        <option value="doctor">Doctors</option>
                        <option value="auth">Auth &amp; Security</option>
                        <option value="system">System &amp; General</option>
                    </select>
                    <select id="auditSortOrder" class="audit-select" aria-label="Sort audit logs" onchange="filterAndSortAuditTable(true)">
                        <option value="newest">Sort: Newest First</option>
                        <option value="oldest">Sort: Oldest First</option>
                        <option value="category">Sort: Category (A–Z)</option>
                        <option value="action">Sort: Action (A–Z)</option>
                        <option value="user">Sort: User (A–Z)</option>
                    </select>
                    <button type="button" class="audit-refresh-btn" onclick="resetAuditFilters()" title="Refresh Audit Log" aria-label="Refresh Audit Log">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 2v6h6M21.5 22v-6h-6"/><path d="M22 11.5A10 10 0 0 0 3.2 7.2M2 12.5a10 10 0 0 0 18.8 4.3"/></svg>
                        <span>Refresh</span>
                    </button>
                </div>
            </div>

            <div class="custom-table-card audit-table-card">
                <div class="audit-table-scroll mobile-scroll-x" id="audit-scroll-body">
                    <table class="data-table audit-data-table">
                        <thead>
                            <tr>
                                <th class="col-audit-time">Timestamp</th>
                                <th class="col-audit-cat">Category</th>
                                <th class="col-audit-action">Action</th>
                                <th class="col-audit-user">Actor / User</th>
                                <th class="col-audit-details">Details</th>
                            </tr>
                        </thead>
                        <tbody id="audit-tbody">
                            <tr><td colspan="5" class="audit-empty-cell">Loading audit logs...</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="audit-table-footer" id="auditTableFooter">
                    <div class="audit-footer-count" id="auditFooterCount">Showing 0 events</div>
                    <div class="audit-pagination" id="auditPagination" style="display:none;">
                        <button type="button" class="audit-page-btn" id="auditPrevBtn" onclick="changeAuditPage(-1)">Prev</button>
                        <span class="audit-page-info" id="auditPageInfo">Page 1 of 1</span>
                        <button type="button" class="audit-page-btn" id="auditNextBtn" onclick="changeAuditPage(1)">Next</button>
                    </div>
                </div>
            </div>
            </div>

            <!-- Admin SMS Transmission Logs Panel -->
            <div id="adminSmsLogPanel" style="display:none;">
                <div class="audit-toolbar">
                    <div class="audit-search-wrap">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                        <input type="search" id="adminSmsSearchInput" class="audit-search-input" placeholder="Search recipient, mobile (+639...), ref ID, or staff..." aria-label="Search SMS logs" oninput="renderAdminSmsLogsTable()" autocomplete="off" data-no-retain="1" readonly onfocus="this.removeAttribute('readonly')">
                    </div>
                    <div class="audit-controls-wrap">
                        <span id="adminSmsGatewayPill" class="sms-gateway-pill" tabindex="0" title="Hardware-ready simulation outbox. Physical USB GSM modem or SMS API can be plugged into sendViaGateway().">
                            <span class="sms-gateway-dot" aria-hidden="true"></span>
                            <span id="adminSmsGatewayLabel">Gateway Status: Ready (Simulation / Outbox Mode)</span>
                        </span>
                        <select id="adminSmsDeptFilter" class="audit-select" aria-label="Filter SMS logs by department" onchange="loadAdminSmsLogs()">
                            <option value="all">All Departments</option>
                            <option value="General Medical">General Medical</option>
                            <option value="Neurology">Neurology</option>
                            <option value="Psychiatry">Psychiatry</option>
                        </select>
                        <button type="button" class="audit-refresh-btn" onclick="loadAdminSmsLogs()" title="Refresh SMS Logs" aria-label="Refresh SMS Logs">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 2v6h6M21.5 22v-6h-6"/><path d="M22 11.5A10 10 0 0 0 3.2 7.2M2 12.5a10 10 0 0 0 18.8 4.3"/></svg>
                            <span>Refresh</span>
                        </button>
                    </div>
                </div>

                <div class="custom-table-card audit-table-card">
                    <div class="audit-table-scroll mobile-scroll-x">
                        <table class="data-table audit-data-table sms-table">
                            <thead>
                                <tr>
                                    <th>Timestamp</th>
                                    <th>Recipient &amp; Mobile No.</th>
                                    <th>Schedule &amp; Dept</th>
                                    <th>Message</th>
                                    <th>Status &amp; Gateway</th>
                                    <th>Sent By</th>
                                </tr>
                            </thead>
                            <tbody id="admin-sms-tbody">
                                <tr><td colspan="6" class="audit-empty-cell">Loading SMS transmission logs...</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="audit-table-footer">
                        <div class="audit-footer-count" id="adminSmsFooterCount">Showing 0 transmissions</div>
                    </div>
                </div>
            </div>
        </section>

        <!-- System Settings (Svelte Admin Settings) -->
        <section id="view-settings" class="view-section">
            <div id="admin-settings-app" data-api-base="/sdn/api/admin-settings-router.php"></div>
        </section>
        </div>
    </main>
    
    <!-- Modals -->
    <div id="staffModal" class="modal">
        <div class="modal-content staff-modal-card">
            <div class="staff-modal-head">
                <div>
                    <h2>Add Staff Member</h2>
                    <p>Create medical staff credentials and assign a clinical department.</p>
                </div>
                <button type="button" class="staff-modal-close" onclick="closeStaffModal()" aria-label="Close modal">&times;</button>
            </div>
            <div class="staff-modal-body">
                <div class="staff-identity-bar">
                    <div class="staff-identity-left">
                        <div class="modal-avatar-preview staff-avatar-sm" id="staffAvatarPreview">
                            <span class="modal-avatar-placeholder">ST</span>
                        </div>
                        <div class="staff-avatar-meta">
                            <div class="staff-avatar-label">Profile Photo <span>(Optional)</span></div>
                            <div class="modal-avatar-btns">
                                <input type="file" id="staffAvatarInput" accept="image/png,image/jpeg,image/webp" hidden onchange="handleAvatarFileChange(this, 'staffAdd')">
                                <button type="button" class="btn btn-outline btn-avatar-sm" onclick="document.getElementById('staffAvatarInput').click()">Upload Photo</button>
                                <button type="button" class="btn btn-outline btn-avatar-sm is-remove" id="staffAvatarRemoveBtn" style="display:none;" onclick="clearAvatarSelection('staffAdd')">Remove</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="staff-form-grid">
                    <div class="form-group staff-col-span-2">
                        <label for="staffName">Full Name <span class="required">*</span></label>
                        <input type="text" id="staffName" class="form-control" placeholder="e.g. Maria Santos, RN" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="staffUsername">Username (System ID) <span class="required">*</span></label>
                        <input type="text" id="staffUsername" class="form-control" placeholder="e.g. msantos_staff" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="staffDept">Department <span class="required">*</span></label>
                        <select id="staffDept" class="form-control">
                            <option value="General Medical">General Medical</option>
                            <option value="Neurology">Neurology</option>
                            <option value="Psychiatry">Psychiatry</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="staffPass">Password <span class="required">*</span></label>
                        <div class="staff-pass-wrap">
                            <input type="password" id="staffPass" class="form-control" placeholder="Min. 6 characters">
                            <button type="button" class="staff-eye-btn" onclick="togglePasswordVisibility('staffPass')" aria-label="Toggle password visibility">
                                <svg id="eyeIcon-staffPass" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="staffPassConfirm">Confirm Password <span class="required">*</span></label>
                        <div class="staff-pass-wrap">
                            <input type="password" id="staffPassConfirm" class="form-control" placeholder="Re-enter password">
                            <button type="button" class="staff-eye-btn" onclick="togglePasswordVisibility('staffPassConfirm')" aria-label="Toggle confirm password visibility">
                                <svg id="eyeIcon-staffPassConfirm" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="staff-modal-foot">
                <div></div>
                <div class="staff-foot-right">
                    <button type="button" class="btn btn-outline" onclick="closeStaffModal()">Cancel</button>
                    <button type="button" class="staff-btn-save" onclick="submitStaff()">Create Staff</button>
                </div>
            </div>
        </div>
    </div>

    <div id="editStaffModal" class="modal">
        <div class="modal-content staff-modal-card">
            <div class="staff-modal-head">
                <div>
                    <h2>Edit Staff Member</h2>
                    <p>Update staff details, department, status, or reset password.</p>
                </div>
                <button type="button" class="staff-modal-close" onclick="closeEditStaffModal()" aria-label="Close modal">&times;</button>
            </div>
            <input type="hidden" id="editStaffId">
            <div class="staff-modal-body">
                <div class="staff-identity-bar">
                    <div class="staff-identity-left">
                        <div class="modal-avatar-preview staff-avatar-sm" id="editStaffAvatarPreview">
                            <span class="modal-avatar-placeholder">ST</span>
                        </div>
                        <div class="staff-avatar-meta">
                            <div class="staff-avatar-label">Profile Photo</div>
                            <div class="modal-avatar-btns">
                                <input type="file" id="editStaffAvatarInput" accept="image/png,image/jpeg,image/webp" hidden onchange="handleAvatarFileChange(this, 'staffEdit')">
                                <button type="button" class="btn btn-outline btn-avatar-sm" onclick="document.getElementById('editStaffAvatarInput').click()">Change</button>
                                <button type="button" class="btn btn-outline btn-avatar-sm is-remove" id="editStaffAvatarRemoveBtn" style="display:none;" onclick="clearAvatarSelection('staffEdit')">Remove</button>
                            </div>
                        </div>
                    </div>
                    <div class="staff-status-box">
                        <span class="staff-status-pill" id="editStaffStatusPill">
                            <span class="staff-status-dot" id="editStaffStatusDot"></span>
                            <span id="editStaffStatusText">Active</span>
                        </span>
                        <button type="button" id="editStaffStatusBtn" class="staff-status-toggle-btn">Disable</button>
                    </div>
                </div>

                <div class="staff-form-grid">
                    <div class="form-group staff-col-span-2">
                        <label for="editStaffName">Full Name <span class="required">*</span></label>
                        <input type="text" id="editStaffName" class="form-control" placeholder="Staff full name">
                    </div>
                    <div class="form-group">
                        <label for="editStaffUsername">Username (System ID)</label>
                        <input type="text" id="editStaffUsername" class="form-control staff-readonly-input" disabled>
                    </div>
                    <div class="form-group">
                        <label for="editStaffDept">Department <span class="required">*</span></label>
                        <select id="editStaffDept" class="form-control">
                            <option value="General Medical">General Medical</option>
                            <option value="Neurology">Neurology</option>
                            <option value="Psychiatry">Psychiatry</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="editStaffPass">New Password <span class="staff-opt-hint">(optional)</span></label>
                        <div class="staff-pass-wrap">
                            <input type="password" id="editStaffPass" class="form-control" placeholder="Leave blank to keep">
                            <button type="button" class="staff-eye-btn" onclick="togglePasswordVisibility('editStaffPass')" aria-label="Toggle new password visibility">
                                <svg id="eyeIcon-editStaffPass" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="editStaffPassConfirm">Confirm Password <span class="staff-opt-hint">(optional)</span></label>
                        <div class="staff-pass-wrap">
                            <input type="password" id="editStaffPassConfirm" class="form-control" placeholder="Confirm new password">
                            <button type="button" class="staff-eye-btn" onclick="togglePasswordVisibility('editStaffPassConfirm')" aria-label="Toggle confirm password visibility">
                                <svg id="eyeIcon-editStaffPassConfirm" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="staff-modal-foot">
                <button type="button" class="staff-btn-danger-ghost" onclick="deleteStaff(document.getElementById('editStaffId').value)">Delete Staff</button>
                <div class="staff-foot-right">
                    <button type="button" class="btn btn-outline" onclick="closeEditStaffModal()">Cancel</button>
                    <button type="button" class="staff-btn-save" onclick="submitEditStaff()">Save Changes</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Admin Change Password Modal -->
    <div id="adminChangePasswordModal" class="modal" role="presentation">
        <div class="modal-content staff-modal-card" role="dialog" aria-modal="true" aria-labelledby="adminChangePassTitle" style="max-width: 460px;">
            <div class="staff-modal-head">
                <div>
                    <h2 id="adminChangePassTitle">Change Password</h2>
                    <p>Update your administrator account password.</p>
                </div>
                <button type="button" class="staff-modal-close" onclick="closeAdminChangePasswordModal()" aria-label="Close change password modal">&times;</button>
            </div>
            <form id="adminChangePasswordForm" onsubmit="event.preventDefault(); submitAdminChangePassword();">
                <div class="staff-modal-body" style="display:flex; flex-direction:column; gap:0.9rem;">
                    <div class="form-group" style="margin:0;">
                        <label for="adminCurrentPass">Current Password <span class="required">*</span></label>
                        <div class="staff-pass-wrap">
                            <input type="password" id="adminCurrentPass" class="form-control" autocomplete="current-password" placeholder="Enter current password" required>
                            <button type="button" class="staff-eye-btn" onclick="togglePasswordVisibility('adminCurrentPass')" aria-label="Toggle current password visibility">
                                <svg id="eyeIcon-adminCurrentPass" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label for="adminNewPass">New Password <span class="required">*</span></label>
                        <div class="staff-pass-wrap">
                            <input type="password" id="adminNewPass" class="form-control" autocomplete="new-password" placeholder="Min. 8 chars (A-z, 0-9, symbol)" minlength="8" oninput="updateAdminPassPolicy(this.value)" required>
                            <button type="button" class="staff-eye-btn" onclick="togglePasswordVisibility('adminNewPass')" aria-label="Toggle new password visibility">
                                <svg id="eyeIcon-adminNewPass" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                        <div class="pw-strength-wrap" id="adminPwStrength" data-level="0">
                            <div class="pw-strength-head">
                                <span class="pw-strength-caption">Password strength</span>
                                <span class="pw-strength-label" id="adminPwStrengthLabel" aria-live="polite">
                                    <svg class="pw-strength-check" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                                    <span id="adminPwStrengthText"></span>
                                </span>
                            </div>
                            <div class="pw-strength-bars" aria-hidden="true">
                                <span class="pw-strength-seg"></span>
                                <span class="pw-strength-seg"></span>
                                <span class="pw-strength-seg"></span>
                                <span class="pw-strength-seg"></span>
                            </div>
                        </div>
                        <div class="pw-policy-list" id="adminPwPolicyList">
                            <span class="pw-rule" data-rule="len">8+ chars</span>
                            <span class="pw-rule" data-rule="upper">Uppercase</span>
                            <span class="pw-rule" data-rule="lower">Lowercase</span>
                            <span class="pw-rule" data-rule="num">Number</span>
                            <span class="pw-rule" data-rule="sym">Symbol</span>
                        </div>
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label for="adminConfirmPass">Confirm New Password <span class="required">*</span></label>
                        <div class="staff-pass-wrap">
                            <input type="password" id="adminConfirmPass" class="form-control" autocomplete="new-password" placeholder="Re-enter new password" minlength="8" required>
                            <button type="button" class="staff-eye-btn" onclick="togglePasswordVisibility('adminConfirmPass')" aria-label="Toggle confirm password visibility">
                                <svg id="eyeIcon-adminConfirmPass" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="staff-modal-foot" style="justify-content:flex-end;">
                    <div class="staff-foot-right">
                        <button type="button" class="btn btn-outline" onclick="closeAdminChangePasswordModal()">Cancel</button>
                        <button type="submit" id="btnSubmitAdminPass" class="staff-btn-save">Update Password</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Custom Confirm Modal -->
    <div id="confirmModal" class="modal" style="z-index: 1050;">
        <div class="modal-content" style="max-width: 400px; text-align: center; padding: 2rem;">
            <div style="margin-bottom: 1.5rem;">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin: 0 auto;">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                    <line x1="12" y1="9" x2="12" y2="13"></line>
                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                </svg>
            </div>
            <h2 id="confirmTitle" style="color: #111827; font-weight: 700; margin-bottom: 0.5rem; font-size:1.4rem;">Confirm Action</h2>
            <p id="confirmMessage" style="color: #4b5563; margin-bottom: 2rem; font-size:0.95rem; line-height:1.5;"></p>
            <div style="display:flex; justify-content:center; gap:15px;">
                <button class="btn btn-outline" onclick="closeConfirmModal()" style="min-width:100px;">Cancel</button>
                <button class="btn btn-primary" id="confirmBtn" style="min-width:100px;">Confirm</button>
            </div>
        </div>
    </div>

    <div id="doctorModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="doctorModalTitle">
        <div class="modal-content staff-modal-card">
            <div class="staff-modal-head">
                <div>
                    <h2 id="doctorModalTitle">Add Doctor</h2>
                    <p>Configure physician credentials, specialization, and daily slot capacity.</p>
                </div>
                <button type="button" class="staff-modal-close" onclick="closeDoctorModal()" aria-label="Close modal">&times;</button>
            </div>
            <input type="hidden" id="editDoctorId">
            <div class="staff-modal-body">
                <div class="staff-identity-bar">
                    <div class="staff-identity-left">
                        <div class="modal-avatar-preview staff-avatar-sm" id="doctorAvatarPreview">
                            <span class="modal-avatar-placeholder">DR</span>
                        </div>
                        <div>
                            <div class="staff-avatar-label">Profile Photo <span>(optional)</span></div>
                            <div class="modal-avatar-btns">
                                <input type="file" id="doctorAvatarInput" accept="image/png,image/jpeg,image/webp" hidden onchange="handleAvatarFileChange(this, 'doctor')">
                                <button type="button" class="btn btn-outline btn-avatar-sm" onclick="document.getElementById('doctorAvatarInput').click()">Upload</button>
                                <button type="button" class="btn btn-outline btn-avatar-sm is-remove" id="doctorAvatarRemoveBtn" style="display:none;" onclick="clearAvatarSelection('doctor')">Remove</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="staff-form-grid">
                    <div class="form-group staff-col-span-2">
                        <label for="docName">Doctor Name <span class="required">*</span></label>
                        <input type="text" id="docName" class="form-control" placeholder="e.g. Dr. Maria Santos" autocomplete="off" oninput="this.classList.remove('input-error')">
                    </div>
                    <div class="form-group">
                        <label for="docTitle">Title / Credentials</label>
                        <input type="text" id="docTitle" class="form-control" placeholder="e.g. MD, FPPA, FPNA" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="docLicense">PRC License Number</label>
                        <input type="text" id="docLicense" class="form-control" placeholder="e.g. 0123456" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label for="docDept">Department <span class="required">*</span></label>
                        <select id="docDept" class="form-control" onchange="this.classList.remove('input-error')">
                            <option value="general">General Medical</option>
                            <option value="neurology">Neurology</option>
                            <option value="psychiatry">Psychiatry</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="docStatus">Duty Status <span class="required">*</span></label>
                        <select id="docStatus" class="form-control" onchange="this.classList.remove('input-error')">
                            <option value="in">On Duty (IN)</option>
                            <option value="out">Off Duty (OUT)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="docSpec">Specialization <span class="required">*</span></label>
                        <input type="text" id="docSpec" class="form-control" placeholder="e.g. Adult Psychiatry" autocomplete="off" oninput="this.classList.remove('input-error')">
                    </div>
                    <div class="form-group">
                        <label for="docSlots">Daily Slot Limit (Max 100) <span class="required">*</span></label>
                        <input type="number" id="docSlots" class="form-control" value="20" min="1" max="100" oninput="this.classList.remove('input-error')">
                    </div>
                    <div class="form-group staff-col-span-2">
                        <div class="sched-batch-box">
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                                <span style="font-size:12px;font-weight:600;color:#334155;">Clinic Schedule Dates</span>
                                <div class="sched-mode-seg" role="tablist" aria-label="Schedule mode">
                                    <button type="button" class="sched-mode-btn is-active" id="docModeRangeBtn" onclick="setAdminDocSchedMode('range')">Date Range (Days / Weeks)</button>
                                    <button type="button" class="sched-mode-btn" id="docModeSingleBtn" onclick="setAdminDocSchedMode('single')">Single Date</button>
                                </div>
                            </div>
                            <input type="hidden" id="docSchedMode" value="range">

                            <div id="docRangeFieldsWrap">
                                <div class="sched-range-grid">
                                    <div class="sched-field-col">
                                        <label for="docDateFrom">Start Date</label>
                                        <input type="date" id="docDateFrom" class="sched-compact-input" onchange="updateAdminDocSchedPreview()">
                                    </div>
                                    <div class="sched-field-col">
                                        <label for="docDateTo">End Date</label>
                                        <input type="date" id="docDateTo" class="sched-compact-input" onchange="updateAdminDocSchedPreview()">
                                    </div>
                                </div>
                                <div class="sched-quick-chips" style="margin-top:8px;">
                                    <span style="font-size:11.5px;color:#64748b;">Quick duration:</span>
                                    <button type="button" class="sched-quick-chip" onclick="applyAdminDocDuration(7)">+1 Week</button>
                                    <button type="button" class="sched-quick-chip" onclick="applyAdminDocDuration(14)">+2 Weeks</button>
                                    <button type="button" class="sched-quick-chip" onclick="applyAdminDocDuration(30)">+1 Month</button>
                                </div>
                                <div style="margin-top:8px;">
                                    <div style="font-size:12px;font-weight:500;color:#334155;margin-bottom:6px;">Active Days of Week</div>
                                    <div class="sched-dow-grid" id="docDowGrid">
                                        <label class="sched-dow-pill"><input type="checkbox" value="mon" checked onchange="updateAdminDocSchedPreview()"><span>Mon</span></label>
                                        <label class="sched-dow-pill"><input type="checkbox" value="tue" checked onchange="updateAdminDocSchedPreview()"><span>Tue</span></label>
                                        <label class="sched-dow-pill"><input type="checkbox" value="wed" checked onchange="updateAdminDocSchedPreview()"><span>Wed</span></label>
                                        <label class="sched-dow-pill"><input type="checkbox" value="thu" checked onchange="updateAdminDocSchedPreview()"><span>Thu</span></label>
                                        <label class="sched-dow-pill"><input type="checkbox" value="fri" checked onchange="updateAdminDocSchedPreview()"><span>Fri</span></label>
                                        <label class="sched-dow-pill"><input type="checkbox" value="sat" onchange="updateAdminDocSchedPreview()"><span>Sat</span></label>
                                        <label class="sched-dow-pill"><input type="checkbox" value="sun" onchange="updateAdminDocSchedPreview()"><span>Sun</span></label>
                                    </div>
                                </div>
                            </div>

                            <div id="docSingleFieldWrap" style="display:none;">
                                <div class="sched-field-col">
                                    <label for="docScheduleDate">Schedule Date <span class="staff-opt-hint">(leave blank for recurring Mon&ndash;Sat)</span></label>
                                    <input type="date" id="docScheduleDate" class="sched-compact-input" onchange="updateAdminDocSchedPreview()">
                                </div>
                            </div>

                            <div class="sched-field-col">
                                <label for="docShiftPreset">Shift Preset</label>
                                <select id="docShiftPreset" class="sched-compact-select" onchange="applyAdminShiftPreset('doc')">
                                    <option value="whole_day">Whole Day (8:00 AM - 5:00 PM)</option>
                                    <option value="morning">Morning (8:00 AM - 12:00 PM)</option>
                                    <option value="afternoon">Afternoon (1:00 PM - 5:00 PM)</option>
                                </select>
                            </div>

                            <div id="docSchedPreview" class="sched-preview-strip is-muted">
                                Leave dates blank to keep default recurring hours, or pick a Start and End date to batch-schedule clinic days.
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="docScheduleStart">Clinic Start Time <span class="required">*</span></label>
                        <input type="time" id="docScheduleStart" class="form-control" value="08:00" oninput="this.classList.remove('input-error')">
                    </div>
                    <div class="form-group">
                        <label for="docScheduleEnd">Clinic End Time <span class="required">*</span></label>
                        <input type="time" id="docScheduleEnd" class="form-control" value="17:00" oninput="this.classList.remove('input-error')">
                    </div>
                </div>
            </div>
            <div class="staff-modal-foot">
                <button class="staff-btn-danger-ghost" type="button" id="btnDeleteDoctorModal" style="display:none;" onclick="handleModalDeleteDoctor()">Delete Doctor</button>
                <div class="staff-foot-right">
                    <button class="btn btn-outline" type="button" onclick="closeDoctorModal()">Cancel</button>
                    <button class="staff-btn-save" type="button" onclick="submitDoctorForm()">Save Doctor</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Admin Doctor Schedule Manager Modal (Batch Create + Active Dates List) -->
    <div id="adminDocSchedModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="adminDocSchedTitle">
        <div class="modal-content agov-modal-card" style="max-width:620px;">
            <div class="agov-modal-head">
                <div>
                    <h2 id="adminDocSchedTitle">Manage Physician Schedule</h2>
                    <p id="adminDocSchedSub">Batch-schedule clinic dates or manage upcoming active shifts.</p>
                </div>
                <button type="button" class="agov-modal-close" onclick="closeAdminDocSchedModal()" aria-label="Close modal">&times;</button>
            </div>
            <input type="hidden" id="mgrSchedDocId">
            <input type="hidden" id="mgrSchedDocName">
            <div class="agov-modal-body" style="max-height:74vh;overflow-y:auto;">
                <div class="sched-batch-box">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                        <span style="font-size:12.5px;font-weight:600;color:#0f172a;">Add Schedule Batch</span>
                        <div class="sched-mode-seg" role="tablist" aria-label="Batch schedule mode">
                            <button type="button" class="sched-mode-btn is-active" id="mgrModeRangeBtn" onclick="setMgrSchedMode('range')">Date Range (Days / Weeks)</button>
                            <button type="button" class="sched-mode-btn" id="mgrModeSingleBtn" onclick="setMgrSchedMode('single')">Single Date</button>
                        </div>
                    </div>
                    <input type="hidden" id="mgrSchedMode" value="range">

                    <div id="mgrRangeFieldsWrap">
                        <div class="sched-range-grid">
                            <div class="sched-field-col">
                                <label for="mgrDateFrom">Start Date</label>
                                <input type="date" id="mgrDateFrom" class="sched-compact-input" onchange="updateMgrSchedPreview()">
                            </div>
                            <div class="sched-field-col">
                                <label for="mgrDateTo">End Date</label>
                                <input type="date" id="mgrDateTo" class="sched-compact-input" onchange="updateMgrSchedPreview()">
                            </div>
                        </div>
                        <div class="sched-quick-chips" style="margin-top:8px;">
                            <span style="font-size:11.5px;color:#64748b;">Quick duration:</span>
                            <button type="button" class="sched-quick-chip" onclick="applyMgrDuration(7)">+1 Week</button>
                            <button type="button" class="sched-quick-chip" onclick="applyMgrDuration(14)">+2 Weeks</button>
                            <button type="button" class="sched-quick-chip" onclick="applyMgrDuration(30)">+1 Month</button>
                        </div>
                        <div style="margin-top:8px;">
                            <div style="font-size:12px;font-weight:500;color:#334155;margin-bottom:6px;">Active Days of Week</div>
                            <div class="sched-dow-grid" id="mgrDowGrid">
                                <label class="sched-dow-pill"><input type="checkbox" value="mon" checked onchange="updateMgrSchedPreview()"><span>Mon</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="tue" checked onchange="updateMgrSchedPreview()"><span>Tue</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="wed" checked onchange="updateMgrSchedPreview()"><span>Wed</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="thu" checked onchange="updateMgrSchedPreview()"><span>Thu</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="fri" checked onchange="updateMgrSchedPreview()"><span>Fri</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="sat" onchange="updateMgrSchedPreview()"><span>Sat</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="sun" onchange="updateMgrSchedPreview()"><span>Sun</span></label>
                            </div>
                        </div>
                    </div>

                    <div id="mgrSingleFieldWrap" style="display:none;">
                        <div class="sched-field-col">
                            <label for="mgrSingleDate">Schedule Date</label>
                            <input type="date" id="mgrSingleDate" class="sched-compact-input" onchange="updateMgrSchedPreview()">
                        </div>
                    </div>

                    <div class="sched-range-grid">
                        <div class="sched-field-col">
                            <label for="mgrShiftPreset">Shift / Time Slot</label>
                            <select id="mgrShiftPreset" class="sched-compact-select" onchange="updateMgrSchedPreview()">
                                <option value="whole_day">Whole Day (8:00 AM - 5:00 PM)</option>
                                <option value="morning">Morning (8:00 AM - 12:00 PM)</option>
                                <option value="afternoon">Afternoon (1:00 PM - 5:00 PM)</option>
                            </select>
                        </div>
                        <div class="sched-field-col">
                            <label for="mgrSlotLimit">Daily Slot Limit</label>
                            <input type="number" id="mgrSlotLimit" class="sched-compact-input" value="20" min="1" max="100">
                        </div>
                    </div>

                    <div id="mgrSchedPreview" class="sched-preview-strip is-muted">Select dates to preview scheduled clinic days.</div>
                </div>

                <div class="sched-dates-panel">
                    <div class="sched-dates-head">
                        <span class="sched-dates-head-title" id="mgrDatesCountLabel">Active Upcoming Schedules</span>
                        <button type="button" class="sched-del-btn" id="btnClearMgrRange" onclick="clearMgrUpcomingSchedules()">Clear Upcoming</button>
                    </div>
                    <div class="sched-dates-scroll">
                        <table class="sched-dates-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Day</th>
                                    <th>Shift</th>
                                    <th>Slots Left</th>
                                    <th style="text-align:right;">Action</th>
                                </tr>
                            </thead>
                            <tbody id="mgrSchedDatesTbody">
                                <tr><td colspan="5" style="text-align:center;color:#64748b;padding:18px;">Loading scheduled dates...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="agov-modal-foot" style="display:flex;align-items:center;justify-content:flex-end;gap:10px;">
                <button type="button" class="agov-btn-outline" onclick="closeAdminDocSchedModal()">Close</button>
                <button type="button" class="agov-btn-primary" id="btnSubmitMgrBatch" onclick="submitMgrBatchSchedule()">Save Schedule Batch</button>
            </div>
        </div>
    </div>

    <!-- Admin Appointment Override Modal -->
    <div id="apptOverrideModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="apptOverrideModalTitle">
        <div class="modal-content agov-modal-card">
            <div class="agov-modal-head">
                <div>
                    <h2 id="apptOverrideModalTitle">Manage Appointment Override</h2>
                    <p id="apptOverrideSubtitle">Reassign department, physician, or override status.</p>
                </div>
                <button type="button" class="agov-modal-close" onclick="closeApptOverrideModal()" aria-label="Close modal">&times;</button>
            </div>
            <input type="hidden" id="ovApptRecordId">
            <input type="hidden" id="ovApptPatientId">
            <div class="agov-modal-body">
                <div class="agov-summary-strip" id="ovApptSummary"></div>
                <div class="agov-form-stack">
                    <div class="agov-field">
                        <label for="ovApptDept">Reassign Department (Inter-department Transfer)</label>
                        <select id="ovApptDept" class="agov-select agov-full" onchange="syncOverrideDoctorOptions()">
                            <option value="General Medical">General Medical</option>
                            <option value="Neurology">Neurology</option>
                            <option value="Psychiatry">Psychiatry</option>
                        </select>
                    </div>
                    <div class="agov-field">
                        <label for="ovApptDoctor">Reassign Physician</label>
                        <select id="ovApptDoctor" class="agov-select agov-full">
                            <option value="__keep__">Keep Current Physician</option>
                        </select>
                    </div>
                    <div class="agov-field">
                        <label for="ovApptStatus">Override Status</label>
                        <select id="ovApptStatus" class="agov-select agov-full">
                            <option value="__keep__">Keep Current Status</option>
                            <option value="approved">Approve &amp; Confirm</option>
                            <option value="for_approval">Return to For Approval</option>
                            <option value="ongoing">Mark In Consultation</option>
                            <option value="completed">Mark Completed</option>
                            <option value="cancelled">Cancel Appointment</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="agov-modal-foot">
                <button type="button" class="agov-btn-outline" onclick="closeApptOverrideModal()">Cancel</button>
                <button type="button" class="agov-btn-primary" id="btnSubmitApptOverride" onclick="submitApptOverride()">Apply Override</button>
            </div>
        </div>
    </div>

    <!-- Add / Edit Formulary Medicine Modal -->
    <div id="formularyModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="formularyModalTitle">
        <div class="modal-content agov-modal-card">
            <div class="agov-modal-head">
                <div>
                    <h2 id="formularyModalTitle">Add Medicine</h2>
                    <p>Saved items sync directly to the Staff Consultation prescription selector.</p>
                </div>
                <button type="button" class="agov-modal-close" onclick="closeFormularyModal()" aria-label="Close modal">&times;</button>
            </div>
            <input type="hidden" id="formMedId">
            <div class="agov-modal-body">
                <div class="agov-form-stack">
                    <div class="agov-form-row-2">
                        <div class="agov-field">
                            <label for="formGenericName">Generic Name <span class="required">*</span></label>
                            <input type="text" id="formGenericName" class="agov-input agov-full" placeholder="e.g. Losartan" maxlength="180" autocomplete="off">
                        </div>
                        <div class="agov-field">
                            <label for="formBrandName">Brand Name (Optional)</label>
                            <input type="text" id="formBrandName" class="agov-input agov-full" placeholder="e.g. Lifezar" maxlength="150" autocomplete="off">
                        </div>
                    </div>
                    <div class="agov-form-row-2">
                        <div class="agov-field">
                            <label for="formDosageForm">Dosage &amp; Form <span class="required">*</span></label>
                            <input type="text" id="formDosageForm" class="agov-input agov-full" placeholder="e.g. 50 mg Tablet" maxlength="120" autocomplete="off">
                        </div>
                        <div class="agov-field">
                            <label for="formDepartment">Department <span class="required">*</span></label>
                            <select id="formDepartment" class="agov-select agov-full">
                                <option value="General Medical">General Medical</option>
                                <option value="Neurology">Neurology</option>
                                <option value="Psychiatry">Psychiatry</option>
                            </select>
                        </div>
                    </div>
                    <div class="agov-field">
                        <label for="formDefaultSig">Default Sig / Instructions</label>
                        <input type="text" id="formDefaultSig" class="agov-input agov-full" placeholder="e.g. 1 tab OD in the morning" maxlength="255" autocomplete="off">
                    </div>
                    <div class="agov-form-row-2">
                        <div class="agov-field">
                            <label for="formDefaultQty">Default Quantity (Optional)</label>
                            <input type="text" id="formDefaultQty" class="agov-input agov-full" placeholder="e.g. 30 tabs" maxlength="60" autocomplete="off">
                        </div>
                        <div class="agov-field">
                            <label for="formAvailability">Availability Status</label>
                            <select id="formAvailability" class="agov-select agov-full">
                                <option value="available">Available</option>
                                <option value="out_of_stock">Out of Stock</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            <div class="agov-modal-foot">
                <button type="button" class="agov-btn-outline" onclick="closeFormularyModal()">Cancel</button>
                <button type="button" class="agov-btn-primary" id="btnSubmitFormulary" onclick="submitFormularyForm()">Save Medicine</button>
            </div>
        </div>
    </div>

    <!-- Patient Details Modal -->
    <div id="patientDetailsModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="patientDetailsModalTitle">
        <div class="modal-content pv-modal-shell">
            <div class="modal-header pv-modal-header">
                <div class="pv-header-copy">
                    <h2 id="patientDetailsModalTitle">Patient Details</h2>
                </div>
                <button type="button" class="close pv-close-btn" aria-label="Close modal" onclick="closePatientDetailsModal()">&times;</button>
            </div>
            <div id="patientDetailsBody" class="pv-modal-body">
                <p class="pv-loading-state">Loading patient details...</p>
            </div>
            <div id="patientDetailsActions" class="patient-modal-actions-bar pv-modal-footer">
                <!-- Populated dynamically based on patient status -->
            </div>
        </div>
    </div>

    <script defer src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script defer src="<?= assetUrl('/sdn/public/js/patient-slip.js') ?>"></script>
    <script defer src="<?= assetUrl('/sdn/public/js/live-sync.js') ?>"></script>
    <script defer src="<?= assetUrl('/sdn/public/js/admin-portal.js') ?>"></script>
    <script defer src="<?= assetUrl('/sdn/public/js/search-no-retain.js') ?>"></script>
    <script type="module" src="<?= assetUrl('/sdn/dist/assets/main.js') ?>"></script>
    <script>
      (function () {
        const toggleBtn = document.getElementById('adminSidebarToggle');
        const closeBtn = document.getElementById('adminSidebarCloseBtn');
        const sidebar = document.getElementById('adminSidebar');
        const backdrop = document.getElementById('adminSidebarBackdrop');

        function setSidebarOpen(open) {
          if (!sidebar || !toggleBtn || !backdrop) return;
          sidebar.classList.toggle('is-open', open);
          backdrop.classList.toggle('is-open', open);
          toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
          if (open) {
            const firstLink = sidebar.querySelector('.nav-link');
            if (firstLink) firstLink.focus();
          } else {
            toggleBtn.focus();
          }
        }

        if (toggleBtn && sidebar && backdrop) {
          toggleBtn.addEventListener('click', () => setSidebarOpen(!sidebar.classList.contains('is-open')));
          if (closeBtn) closeBtn.addEventListener('click', () => setSidebarOpen(false));
          backdrop.addEventListener('click', () => setSidebarOpen(false));
          sidebar.querySelectorAll('.nav-link').forEach((link) => {
            link.addEventListener('click', () => {
              if (window.innerWidth <= 960) setSidebarOpen(false);
            });
          });
          document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && sidebar.classList.contains('is-open')) setSidebarOpen(false);
          });
          window.addEventListener('resize', () => {
            if (window.innerWidth > 960 && sidebar.classList.contains('is-open')) {
              sidebar.classList.remove('is-open');
              backdrop.classList.remove('is-open');
              toggleBtn.setAttribute('aria-expanded', 'false');
            }
          });
        }

        document.querySelectorAll('[role="tablist"]').forEach((tablist) => {
          tablist.addEventListener('keydown', (e) => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return;
            const tabs = Array.from(tablist.querySelectorAll('button, [role="tab"]')).filter((el) => !el.disabled);
            if (!tabs.length) return;
            const idx = tabs.indexOf(document.activeElement);
            if (idx === -1) return;
            e.preventDefault();
            let next = idx;
            if (e.key === 'ArrowRight') next = (idx + 1) % tabs.length;
            else if (e.key === 'ArrowLeft') next = (idx - 1 + tabs.length) % tabs.length;
            else if (e.key === 'Home') next = 0;
            else if (e.key === 'End') next = tabs.length - 1;
            tabs[next].focus();
            tabs[next].click();
          });
        });
      })();
    </script>
</body>
</html>
