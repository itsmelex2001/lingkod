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

if (enforceTabCloseGraceWindow($pdo ?? null, 'staff')) {
    header('Location: /sdn/pages/portal@admin$staff_2026.php');
    exit;
}
if (empty($_SESSION['user']) || $_SESSION['role'] !== 'staff') {
    restoreSessionFromSignedCookie($pdo ?? null, 'staff');
}
if (empty($_SESSION['user']) || $_SESSION['role'] !== 'staff') {
    header('Location: /sdn/pages/portal@admin$staff_2026.php');
    exit;
}
ensureLingkodSessionCookieForActiveSession('staff');
$staffFreshLogin = !empty($_SESSION['portal_fresh_login']);
if ($staffFreshLogin) {
    unset($_SESSION['portal_fresh_login']);
}
$staffTimeoutMins = 30;
try {
    $staffTimeoutMins = max(5, (int)getSettingValue($pdo ?? null, 'session_timeout_minutes', 30));
    if (enforcePortalSessionTimeout($pdo ?? null, 'staff')) {
        header('Location: /sdn/pages/portal@admin$staff_2026.php?timeout=1');
        exit;
    }
} catch (Throwable $ignore) {}

$userFullName     = 'Medical Staff';
$deptLabel        = !empty($_SESSION['department']) ? (preg_replace('/\bOPU\s+/i', '', (string)$_SESSION['department']) ?: $_SESSION['department']) : 'Medical Staff';
$userId           = $_SESSION['user_id'] ?? null;
$username         = $_SESSION['user'] ?? '';
$staffProfileImg  = $_SESSION['profile_image'] ?? null;

try {
    $stmtUser = $pdo->prepare("SELECT id, username, full_name, department, role, status, profile_image FROM users WHERE username = ? LIMIT 1");
    $stmtUser->execute([$username]);
    $uRow = $stmtUser->fetch(PDO::FETCH_ASSOC);

    if ($uRow) {
        $userId = $uRow['id'];
        $_SESSION['user_id'] = $userId;
        if (!empty($uRow['full_name'])) {
            $userFullName = $uRow['full_name'];
            $_SESSION['full_name'] = $uRow['full_name'];
        } else {
            $userFullName = ucwords(str_replace(['.', '_'], ' ', $username));
        }

        if (!empty($uRow['department'])) {
            $deptLabel = preg_replace('/\bOPU\s+/i', '', (string)$uRow['department']) ?: $uRow['department'];
            $_SESSION['department'] = $deptLabel;
        }
        $staffProfileImg = $uRow['profile_image'] ?? null;
        $_SESSION['profile_image'] = $staffProfileImg;
    }
} catch (Exception $e) {
    if (!empty($_SESSION['full_name']) && $_SESSION['full_name'] !== 'null') {
        $userFullName = $_SESSION['full_name'];
    }
}

$_SESSION['last_activity'] = time();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$nameParts = preg_split('/\s+/', trim($userFullName)) ?: [];
$staffInitials = '';
foreach (array_slice($nameParts, 0, 2) as $part) {
    if ($part !== '') {
        $staffInitials .= strtoupper(substr($part, 0, 1));
    }
}
if ($staffInitials === '') {
    $staffInitials = 'MS';
}
$firstName = explode(' ', trim($userFullName))[0] ?: 'Staff';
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
    <title>Staff Portal | LINGKOD</title>
    <link rel="icon" type="image/png" href="/sdn/public/assets/mmwgh_logo.png" />
    <link rel="apple-touch-icon" href="/sdn/public/assets/mmwgh_logo.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://unpkg.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= assetUrl('/sdn/public/css/staff-dashboard-clean.css') ?>">
    <link rel="stylesheet" href="<?= assetUrl('/sdn/public/css/enterprise-portal.css') ?>">
    <link rel="stylesheet" href="<?= assetUrl('/sdn/public/css/date-input-mobile.css') ?>">
    <script defer src="<?= assetUrl('/sdn/public/js/date-input-mobile.js') ?>"></script>
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js" defer></script>
    <script src="<?= assetUrl('/sdn/public/js/btn-loading.js') ?>"></script>
    <script src="<?= assetUrl('/sdn/public/js/dialogs.js') ?>"></script>
    <script src="<?= assetUrl('/sdn/public/js/session-guard.js') ?>" data-portal="staff" data-login="/sdn/pages/portal@admin$staff_2026.php" data-timeout-mins="<?= (int)$staffTimeoutMins ?>" data-fresh-login="<?= $staffFreshLogin ? '1' : '0' ?>"></script>
</head>
<body>
    <div class="staff-app-container">
        <!-- Mobile Sidebar Backdrop -->
        <div class="staff-sidebar-backdrop" id="staffSidebarBackdrop" aria-hidden="true"></div>

        <!-- ── Left Sidebar ── -->
        <aside class="staff-sidebar" id="staffSidebar">
            <div class="staff-sidebar-top">
                <div class="sidebar-brand">
                    <div class="sidebar-brand-box">
                        <img src="/sdn/public/assets/v2_lingkod_logo_cropped.png" alt="LINGKOD">
                    </div>
                    <div class="brand-text-block">
                        <span class="brand-role-main">MEDICAL STAFF</span>
                        <span class="brand-dept-sub"><?= htmlspecialchars(strtoupper($deptLabel)) ?></span>
                    </div>
                    <button type="button" class="sidebar-toggle-btn" id="staffSidebarToggleBtn" aria-label="Collapse sidebar" aria-controls="staffSidebar" aria-expanded="true" title="Collapse sidebar">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                            <line x1="9" y1="3" x2="9" y2="21"></line>
                            <polyline points="15 9 12 12 15 15"></polyline>
                        </svg>
                    </button>
                    <button type="button" class="staff-sidebar-close-btn" id="staffSidebarCloseBtn" aria-label="Close navigation menu" title="Close menu">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>

                <nav class="sidebar-menu" aria-label="Staff navigation">
                    <div class="staff-nav-group">
                        <div class="staff-nav-label">DASHBOARD</div>
                        <button type="button" class="sidebar-nav-item active" data-view="overview" data-tooltip="Overview" aria-label="Overview">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="7" height="9" x="3" y="3" rx="1.5"></rect><rect width="7" height="5" x="14" y="3" rx="1.5"></rect><rect width="7" height="9" x="14" y="12" rx="1.5"></rect><rect width="7" height="5" x="3" y="16" rx="1.5"></rect></svg>
                            <span>Overview</span>
                        </button>
                    </div>

                    <div class="staff-nav-group">
                        <div class="staff-nav-label">PATIENT CARE</div>
                        <button type="button" class="sidebar-nav-item" data-view="consultation" data-tooltip="Appointment Queue" aria-label="Appointment Queue">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"></rect><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><path d="m9 14 2 2 4-4"></path></svg>
                            <span>Appointment Queue</span>
                            <span class="nav-badge" id="navQueueBadge" style="display:none;">0</span>
                        </button>
                        <button type="button" class="sidebar-nav-item" data-view="walkins" data-tooltip="Walk-in Patients" aria-label="Walk-in Patients">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><line x1="19" y1="8" x2="19" y2="14"></line><line x1="22" y1="11" x2="16" y2="11"></line></svg>
                            <span>Walk-in Patients</span>
                            <span class="nav-badge" id="navWalkinsBadge" style="display:none;">0</span>
                        </button>
                        <button type="button" class="sidebar-nav-item" data-view="inquiries" data-tooltip="Inquiries" aria-label="Inquiries">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                            <span>Inquiries</span>
                            <span class="nav-badge" id="navInquiriesBadge" style="display:none;">0</span>
                        </button>
                        <button type="button" class="sidebar-nav-item" data-view="clinical-consult" data-tooltip="Consultation" aria-label="Consultation">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.8 2.3A.3.3 0 1 0 5 2H4a2 2 0 0 0-2 2v5a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6V4a2 2 0 0 0-2-2h-1a.2.2 0 1 0 .3.3"></path><path d="M8 15v1a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6v-4"></path><circle cx="20" cy="10" r="2"></circle></svg>
                            <span>Consultation</span>
                            <span class="nav-badge" id="navConsultBadge" style="display:none;">0</span>
                        </button>
                        <button type="button" class="sidebar-nav-item" data-view="records" data-tooltip="Patient Records" aria-label="Patient Records">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"></path><path d="M14 2v4a2 2 0 0 0 2 2h4"></path><circle cx="10" cy="12" r="2"></circle><path d="M13.5 17a3.5 3.5 0 0 0-7 0"></path></svg>
                            <span>Patient Records</span>
                        </button>
                    </div>

                    <div class="staff-nav-group">
                        <div class="staff-nav-label">SCHEDULING</div>
                        <button type="button" class="sidebar-nav-item" data-view="schedules" data-tooltip="Calendar" aria-label="Calendar">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 2v4"></path><path d="M16 2v4"></path><rect width="18" height="18" x="3" y="4" rx="2"></rect><path d="M3 10h18"></path><path d="M8 14h.01"></path><path d="M12 14h.01"></path><path d="M16 14h.01"></path><path d="M8 18h.01"></path><path d="M12 18h.01"></path><path d="M16 18h.01"></path></svg>
                            <span>Calendar</span>
                        </button>
                        <button type="button" class="sidebar-nav-item" data-view="followups" data-tooltip="Follow-up" aria-label="Follow-up">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h6"></path><path d="M16 2v4"></path><path d="M8 2v4"></path><path d="M3 10h18"></path><path d="M21 14v4h-4"></path><path d="M16 14a5 5 0 0 1 5 4"></path><path d="M13 20v-4h4"></path><path d="M18 20a5 5 0 0 1-5-4"></path></svg>
                            <span>Follow-up</span>
                            <span class="nav-badge" id="navFollowupsBadge" style="display:none;">0</span>
                        </button>
                        <button type="button" class="sidebar-nav-item" data-view="sms-reminders" data-tooltip="SMS Reminders" aria-label="SMS Reminders">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                            <span>SMS Reminders</span>
                            <span class="nav-badge" id="navSmsBadge" style="display:none;">0</span>
                        </button>
                    </div>
                </nav>
            </div>

            <div class="sidebar-footer">
                <button type="button" class="sidebar-nav-item" data-view="settings" data-tooltip="Settings" aria-label="Settings">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    <span>Settings</span>
                </button>
            </div>
        </aside>
        <script>
          (function () {
            const sidebar = document.getElementById('staffSidebar');
            const toggleBtn = document.getElementById('staffSidebarToggleBtn');
            if (!sidebar || !toggleBtn) return;
            const applyState = (collapsed) => {
              sidebar.classList.toggle('is-collapsed', collapsed);
              toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
              const lbl = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
              toggleBtn.setAttribute('aria-label', lbl);
              toggleBtn.setAttribute('title', lbl);
            };
            try {
              if (localStorage.getItem('lingkod_staff_sidebar_collapsed') === '1') {
                applyState(true);
              }
            } catch (e) {}
            toggleBtn.addEventListener('click', () => {
              const next = !sidebar.classList.contains('is-collapsed');
              applyState(next);
              try { localStorage.setItem('lingkod_staff_sidebar_collapsed', next ? '1' : '0'); } catch (e) {}
            });

            // Mobile off-canvas navigation drawer
            const backdrop = document.getElementById('staffSidebarBackdrop');
            const closeBtn = document.getElementById('staffSidebarCloseBtn');
            const setMobileDrawer = (open) => {
              const menuBtn = document.getElementById('staffMobileMenuBtn');
              sidebar.classList.toggle('is-mobile-open', open);
              if (backdrop) backdrop.classList.toggle('is-open', open);
              if (menuBtn) menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            };
            document.addEventListener('click', (e) => {
              if (e.target.closest('#staffMobileMenuBtn')) {
                setMobileDrawer(!sidebar.classList.contains('is-mobile-open'));
                return;
              }
              if (e.target.closest('#staffSidebarCloseBtn') || e.target === backdrop) {
                setMobileDrawer(false);
                return;
              }
              if (e.target.closest('#staffSidebar .sidebar-nav-item') && window.innerWidth <= 1024) {
                setMobileDrawer(false);
              }
            });
            document.addEventListener('keydown', (e) => {
              if (e.key === 'Escape' && sidebar.classList.contains('is-mobile-open')) {
                setMobileDrawer(false);
                const menuBtn = document.getElementById('staffMobileMenuBtn');
                if (menuBtn) menuBtn.focus();
              }
            });
            window.addEventListener('resize', () => {
              if (window.innerWidth > 1024 && sidebar.classList.contains('is-mobile-open')) {
                setMobileDrawer(false);
              }
            });
          })();
        </script>

        <!-- ── Main Content Workspace ── -->
        <main class="staff-main-wrap">
            <header class="staff-header">
                <div class="staff-mobile-header-left">
                    <button type="button" class="staff-mobile-menu-btn" id="staffMobileMenuBtn" aria-label="Open navigation menu" aria-controls="staffSidebar" aria-expanded="false">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="3" y1="6" x2="21" y2="6"></line>
                            <line x1="3" y1="12" x2="21" y2="12"></line>
                            <line x1="3" y1="18" x2="21" y2="18"></line>
                        </svg>
                    </button>
                    <div class="staff-mobile-brand">
                        <span class="staff-mobile-brand-name">LINGKOD</span>
                        <span class="staff-mobile-brand-dept"><?= htmlspecialchars(ucwords(strtolower($deptLabel))) ?></span>
                    </div>
                </div>
                <nav id="staffHeaderRecordBreadcrumb" class="staff-header-record-crumb" aria-label="Breadcrumb" hidden>
                    <button type="button" class="rec-ehr-v3-crumb-back" onclick="closeInlinePatientRecord()">Patient Records</button>
                    <span class="rec-ehr-v3-crumb-sep" aria-hidden="true">&rsaquo;</span>
                    <span class="rec-ehr-v3-crumb-current" id="inlineRecBreadcrumbName">Patient Detail</span>
                </nav>
                <div class="header-right-meta">
                    <div class="staff-notif-wrap" id="staffNotifContainer">
                        <button type="button" class="staff-notif-btn" id="staffNotifBtn" aria-label="Notifications" aria-haspopup="true" aria-expanded="false">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                            <span class="staff-notif-dot" id="staffNotifDot" style="display:none;"></span>
                        </button>
                        <div class="staff-notif-dropdown" id="staffNotifDropdown">
                            <div class="staff-notif-head">
                                <span class="staff-notif-head-title">Notifications</span>
                                <button type="button" class="staff-notif-mark-read" id="staffNotifMarkAllBtn" onclick="markAllStaffNotificationsRead(event)">Mark all read</button>
                            </div>
                            <div class="staff-notif-list" id="staffNotifList">
                                <div class="staff-notif-empty">No new notifications.</div>
                            </div>
                            <div class="staff-notif-foot">
                                <button type="button" class="staff-notif-foot-link" onclick="switchView('consultation'); document.getElementById('staffNotifDropdown')?.classList.remove('show');">View Appointment Queue &rarr;</button>
                            </div>
                        </div>
                    </div>

                    <div class="profile-container" id="staffProfileContainer">
                        <button type="button" class="user-avatar-btn staff-avatar-btn" id="staffProfileBtn" title="<?= htmlspecialchars($userFullName) ?>" aria-label="Account menu for <?= htmlspecialchars($userFullName) ?>" aria-haspopup="true" aria-expanded="false" aria-controls="staffProfileDropdown">
                            <span class="staff-avatar-wrap" aria-hidden="true">
                                <span class="user-avatar-circle" id="staffHeaderAvatarCircle">
                                    <?php if (!empty($staffProfileImg)): ?>
                                    <img src="<?= htmlspecialchars($staffProfileImg) ?>" alt="<?= htmlspecialchars($userFullName) ?>" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;">
                                    <?php else: ?>
                                    <?= htmlspecialchars($staffInitials) ?>
                                    <?php endif; ?>
                                </span>
                                <span class="user-avatar-status"></span>
                            </span>
                            <span class="staff-avatar-meta">
                                <span class="user-avatar-name" id="headerStaffName"><?= htmlspecialchars($userFullName) ?></span>
                                <span class="staff-avatar-sub"><?= htmlspecialchars(ucwords(strtolower($deptLabel))) ?></span>
                            </span>
                            <svg class="staff-avatar-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="6 9 12 15 18 9"></polyline>
                            </svg>
                        </button>
                        <div class="profile-dropdown" id="staffProfileDropdown">
                            <div class="profile-dd-head">
                                <div class="profile-dd-name"><?= htmlspecialchars($userFullName) ?></div>
                                <div class="profile-dd-sub"><?= htmlspecialchars(ucwords(strtolower($deptLabel))) ?> &bull; Medical Staff</div>
                            </div>
                            <button type="button" class="profile-dd-item" id="staffProfileSettings">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                                <span>Account Settings</span>
                            </button>
                            <button type="button" class="profile-dd-item" onclick="openStaffChangePasswordModal()">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                <span>Change Password</span>
                            </button>
                            <a href="/sdn/pages/logout.php?portal=staff" class="profile-dd-item profile-dd-logout">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                                <span>Sign out</span>
                            </a>
                        </div>
                    </div>
                </div>
            </header>

            <div class="dashboard-canvas">
                <!-- ═════════ VIEW 1: OVERVIEW ═════════ -->
                <section id="view-overview" class="view-panel active">
                    <div class="view-header">
                        <div>
                            <h1 id="staffGreetingTitle">Good Morning, <?= htmlspecialchars($firstName) ?>!</h1>
                            <p>Here&#8217;s your patient services overview for today.</p>
                        </div>
                        <div class="view-header-actions">
                            <button type="button" class="btn-clean primary btn-new-walkin" onclick="openWalkinModal()"><span class="plus-mark">+</span> WALK-IN</button>
                        </div>
                    </div>

                    <!-- 3 Overview KPI Cards -->
                    <div class="overview-kpi-grid">
                        <div class="ov-kpi-card">
                            <div class="ov-kpi-content">
                                <div class="ov-kpi-label">TODAY&#8217;S APPOINTMENTS</div>
                                <div class="ov-kpi-value" id="kpiTotal">0</div>
                            </div>
                        </div>

                        <div class="ov-kpi-card">
                            <div class="ov-kpi-content">
                                <div class="ov-kpi-label">COMPLETED APPOINTMENTS</div>
                                <div class="ov-kpi-value" id="kpiCompleted">0</div>
                            </div>
                        </div>

                        <div class="ov-kpi-card">
                            <div class="ov-kpi-content">
                                <div class="ov-kpi-label">CURRENTLY IN QUEUE</div>
                                <div class="ov-kpi-value" id="kpiQueue">0</div>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Patient QR & Name Lookup Bar (Direct Dashboard Access) -->
                    <div class="ov-quick-lookup-card" style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px; padding:14px 20px; margin-bottom:20px; display:flex; flex-direction:row; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap; box-shadow:0 1px 2px rgba(15,23,42,0.04);">
                        <div class="ov-quick-lookup-lead" style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                            <button type="button" class="btn-clean primary ov-qr-scan-btn" onclick="openDashboardQrScanner()" style="white-space:nowrap;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 7V5a2 2 0 0 1 2-2h2"></path><path d="M17 3h2a2 2 0 0 1 2 2v2"></path><path d="M21 17v2a2 2 0 0 1-2 2h-2"></path><path d="M7 21H5a2 2 0 0 1-2-2v-2"></path><rect x="7" y="7" width="10" height="10" rx="1"></rect></svg>
                                <span>Scan Patient QR</span>
                            </button>
                            <div class="ov-quick-lookup-copy">
                                <div style="font-size:0.84rem; font-weight:600; color:#0f172a; line-height:1.25;">Quick Patient Lookup</div>
                                <div style="font-size:0.76rem; color:#64748b; line-height:1.3;">Scan a Digital ID QR code or search by patient name or ID.</div>
                            </div>
                        </div>
                        <div class="ov-quick-lookup-search" style="position:relative; display:flex; align-items:center; gap:8px; flex:0 1 360px; min-width:240px;">
                            <input type="search" id="overviewQuickLookup" class="form-control-clean" placeholder="Enter patient name or ID..." autocomplete="off" data-no-retain="1" data-lpignore="true" readonly onfocus="this.removeAttribute('readonly')" onkeydown="if(event.key==='Enter'){event.preventDefault();runOverviewPatientLookup();}" style="flex:1; min-width:0; height:38px;">
                            <button type="button" class="btn-clean outline" onclick="runOverviewPatientLookup()" style="height:38px; white-space:nowrap;">Find Patient</button>
                            <div id="overviewLookupResults" role="listbox" aria-label="Matching patient records" style="display:none; position:absolute; top:calc(100% + 6px); left:0; right:0; background:#ffffff; border:1px solid #cbd5e1; border-radius:10px; box-shadow:0 12px 28px rgba(15,23,42,0.14); z-index:40; max-height:280px; overflow-y:auto;"></div>
                        </div>
                    </div>

                    <!-- Recent Appointment Requests -->
                    <div class="overview-requests-card">
                        <div class="ov-card-header">
                            <div>
                                <h2>Recent Appointment Requests</h2>
                                <p>Online requests awaiting staff confirmation.</p>
                            </div>
                        </div>
                        <div class="modern-table-scroll ov-table-scroll mobile-scroll-x">
                            <table class="modern-table">
                                <thead class="modern-thead">
                                    <tr>
                                        <th>PATIENT NAME</th>
                                        <th>TIME REQUESTED</th>
                                        <th>STATUS</th>
                                        <th class="col-actions">ACTIONS</th>
                                    </tr>
                                </thead>
                                <tbody id="overviewRequestsTableBody">
                                    <tr><td colspan="4" class="modern-table-empty">Loading recent requests...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- ═════════ VIEW 2: APPOINTMENT QUEUE ═════════ -->
                <section id="view-consultation" class="view-panel">
                    <div class="view-header">
                        <div>
                            <h1>Appointment Queue</h1>
                            <p>Review patient bookings, confirm schedules, and manage clinic arrivals.</p>
                        </div>
                        <div class="view-header-actions">
                            <button type="button" class="btn-clean outline" onclick="switchView('schedules')">Doctor Schedules</button>
                            <button type="button" class="btn-clean primary" onclick="openWalkinModal()">+ Walk-in</button>
                        </div>
                    </div>

                    <!-- Staff Patient Count Calendar (Click a day to filter queue) -->
                    <div class="content-card" id="staffQueueCalendarCard" style="padding:14px 18px; margin-bottom:14px;">
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:10px; flex-wrap:wrap;">
                            <div>
                                <h2 id="staffCalMonthTitle" style="font-size:0.95rem; font-weight:700; color:#0f172a; margin:0;">Patient Schedule Calendar</h2>
                                <p style="font-size:0.76rem; color:#64748b; margin:2px 0 0;">Click any day to view scheduled patients for that date.</p>
                            </div>
                            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                <button type="button" class="btn-clean outline sm" onclick="shiftStaffCalMonth(-1)">&larr; Prev</button>
                                <button type="button" class="btn-clean outline sm" onclick="setConsultDateFilterToday()">Today</button>
                                <button type="button" class="btn-clean outline sm" onclick="shiftStaffCalMonth(1)">Next &rarr;</button>
                                <input type="date" id="consultDateFilter" class="form-control-clean" style="width:155px; height:34px; font-size:0.8rem;" aria-label="Filter queue by date" onchange="setConsultDateFilter(this.value)">
                                <button type="button" class="btn-clean outline sm" id="btnClearConsultDate" style="display:none;" onclick="setConsultDateFilter('')">All Dates</button>
                            </div>
                        </div>
                        <div id="staffCalGrid" style="display:grid; grid-template-columns:repeat(7, minmax(0, 1fr)); gap:6px;"></div>
                    </div>

                    <!-- Consultation List Card -->
                    <div class="content-card">
                        <div class="card-toolbar">
                            <div class="toolbar-left">
                                <div class="filter-pills-group mobile-scroll-x" role="group" aria-label="Filter queue by status">
                                    <button type="button" class="filter-pill-btn consult-pill-filter active" data-status="all">
                                        All <span id="pillCountAll" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                    <button type="button" class="filter-pill-btn consult-pill-filter" data-status="for_approval">
                                        For Approval <span id="pillCountPending" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                    <button type="button" class="filter-pill-btn consult-pill-filter" data-status="approved">
                                        Confirmed <span id="pillCountApproved" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                    <button type="button" class="filter-pill-btn consult-pill-filter" data-status="in_clinic">
                                        In Clinic <span id="pillCountInClinic" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                    <button type="button" class="filter-pill-btn consult-pill-filter" data-status="completed">
                                        Completed <span id="pillCountCompleted" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                    <button type="button" class="filter-pill-btn consult-pill-filter" data-status="transferred">
                                        Transferred <span id="pillCountTransferred" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                    <button type="button" class="filter-pill-btn consult-pill-filter" data-status="cancelled">
                                        Cancelled <span id="pillCountCancelled" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                </div>
                            </div>
                            <div class="toolbar-right">
                                <div class="search-input-box">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                    <input type="search" id="consultSearchInput" placeholder="Search patient name or ID..." aria-label="Search patient name or ID" autocomplete="off" data-no-retain="1" data-lpignore="true" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')">
                                </div>
                                <select id="consultSortSelect" class="select-filter" aria-label="Sort appointment queue">
                                    <option value="schedule_asc" selected>Sort: Soonest Schedule</option>
                                    <option value="schedule_desc">Sort: Latest Schedule</option>
                                    <option value="status_priority">Sort: Queue Priority</option>
                                    <option value="name_asc">Sort: Patient (A–Z)</option>
                                    <option value="name_desc">Sort: Patient (Z–A)</option>
                                    <option value="doctor_asc">Sort: Physician (A–Z)</option>
                                    <option value="created_desc">Sort: Recently Added</option>
                                </select>
                                <button type="button" class="btn-clean outline btn-icon-only" id="btnRefreshConsult" title="Refresh queue" aria-label="Refresh queue">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
                                </button>
                            </div>
                        </div>

                        <div class="table-wrap mobile-scroll-x">
                            <table class="clean-table consult-table">
                                <thead>
                                    <tr>
                                        <th scope="col" data-consult-sort="name" aria-sort="none"><button type="button" class="consult-th-sort" data-sort-col="name">Patient <span class="consult-sort-caret" aria-hidden="true"></span></button></th>
                                        <th scope="col" data-consult-sort="schedule" aria-sort="ascending"><button type="button" class="consult-th-sort" data-sort-col="schedule">Visit Schedule <span class="consult-sort-caret" aria-hidden="true"></span></button></th>
                                        <th scope="col">Department &amp; Complaint</th>
                                        <th scope="col" data-consult-sort="doctor" aria-sort="none"><button type="button" class="consult-th-sort" data-sort-col="doctor">Attending Physician <span class="consult-sort-caret" aria-hidden="true"></span></button></th>
                                        <th scope="col" data-consult-sort="status" aria-sort="none"><button type="button" class="consult-th-sort" data-sort-col="status">Status <span class="consult-sort-caret" aria-hidden="true"></span></button></th>
                                        <th scope="col">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="consultationsTableBody">
                                    <tr><td colspan="6" class="table-empty-row">Loading consultations...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- ═════════ VIEW 2A-1: WALK-IN PATIENTS ═════════ -->
                <section id="view-walkins" class="view-panel">
                    <div class="view-header">
                        <div>
                            <h1>Walk-in Patients</h1>
                            <p>Manage same-day OPD walk-in admissions, priority lanes, and digital queue slips.</p>
                        </div>
                        <div class="view-header-actions">
                            <button type="button" class="btn-clean outline" onclick="loadData()">Refresh</button>
                            <button type="button" class="btn-clean primary" onclick="openWalkinModal()">+ Register Walk-in</button>
                        </div>
                    </div>

                    <div class="content-card">
                        <div class="card-toolbar">
                            <div class="toolbar-left">
                                <div class="filter-pills-group mobile-scroll-x" role="group" aria-label="Filter walk-in patients by status">
                                    <button type="button" class="filter-pill-btn walkin-pill-filter active" data-walkin-status="all">
                                        Active <span id="walkinCountAll" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                    <button type="button" class="filter-pill-btn walkin-pill-filter" data-walkin-status="confirmed">
                                        Confirmed <span id="walkinCountConfirmed" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                    <button type="button" class="filter-pill-btn walkin-pill-filter" data-walkin-status="in_clinic">
                                        In Clinic <span id="walkinCountInClinic" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                    <button type="button" class="filter-pill-btn walkin-pill-filter" data-walkin-status="completed">
                                        Completed <span id="walkinCountCompleted" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                    <button type="button" class="filter-pill-btn walkin-pill-filter" data-walkin-status="cancelled">
                                        Cancelled <span id="walkinCountCancelled" aria-live="polite" aria-atomic="true">0</span>
                                    </button>
                                </div>
                            </div>
                            <div class="toolbar-right">
                                <div class="search-input-box">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                    <input type="search" id="walkinsSearchInput" placeholder="Search walk-in patient or ref ID..." aria-label="Search walk-in patient or ref ID" autocomplete="off" data-no-retain="1" data-lpignore="true" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')">
                                </div>
                                <button type="button" class="btn-clean outline btn-icon-only" id="btnRefreshWalkins" title="Reset filters and refresh walk-ins" aria-label="Reset filters and refresh walk-ins" onclick="refreshWalkinsView()">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
                                </button>
                            </div>
                        </div>

                        <div class="table-wrap mobile-scroll-x">
                            <table class="clean-table consult-table walkins-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Patient</th>
                                        <th scope="col">Visit Schedule</th>
                                        <th scope="col">Department &amp; Complaint</th>
                                        <th scope="col">Attending Physician</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="walkinsTableBody">
                                    <tr><td colspan="6" class="table-empty-row">Loading walk-in patients...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- ═════════ VIEW 2A-2: PATIENT INQUIRIES (Minimal Two-Pane Split Inbox) ═════════ -->
                <section id="view-inquiries" class="view-panel">
                    <div class="view-header">
                        <div>
                            <h1>Inquiries</h1>
                            <p>Review online inquiry tickets and pre-screening questions without using clinic slot quotas.</p>
                        </div>
                        <div class="view-header-actions">
                            <button type="button" class="btn-clean outline" id="btnRefreshInquiries" onclick="loadData()">Refresh</button>
                        </div>
                    </div>

                    <div class="inq-split-shell" id="inqSplitShell">
                        <!-- Left Pane: Search, Minimal Underline Status Tabs & Thread List -->
                        <aside class="inq-split-list-pane" aria-label="Inquiry threads">
                            <div class="inq-split-search-bar">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                <input type="search" id="inquiriesSearchInput" placeholder="Search patient, subject, or INQ ID..." aria-label="Search patient, subject, or INQ ID" autocomplete="off" data-no-retain="1" data-lpignore="true" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')">
                            </div>

                            <div class="inq-split-tabs mobile-scroll-x" role="tablist" aria-label="Filter inquiries by status">
                                <button type="button" class="inq-tab-btn inquiry-pill-filter active" data-inquiry-status="all">
                                    All <span id="inqCountAll" aria-live="polite" aria-atomic="true">0</span>
                                </button>
                                <button type="button" class="inq-tab-btn inquiry-pill-filter" data-inquiry-status="open">
                                    Open <span id="inqCountOpen" aria-live="polite" aria-atomic="true">0</span>
                                </button>
                                <button type="button" class="inq-tab-btn inquiry-pill-filter" data-inquiry-status="answered">
                                    Answered <span id="inqCountAnswered" aria-live="polite" aria-atomic="true">0</span>
                                </button>
                                <button type="button" class="inq-tab-btn inquiry-pill-filter" data-inquiry-status="closed">
                                    Resolved <span id="inqCountClosed" aria-live="polite" aria-atomic="true">0</span>
                                </button>
                            </div>

                            <div class="inq-split-list" id="inquiriesTableBody" role="listbox" aria-label="Inquiries list">
                                <div class="inq-list-empty">Loading inquiries...</div>
                            </div>
                        </aside>

                        <!-- Right Pane: Active Conversation Thread & Reply Composer -->
                        <div class="inq-split-thread-pane" id="inqSplitThreadPane">
                            <div class="inq-split-empty" id="inqSplitEmpty">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                                <div class="inq-split-empty-title">Select an inquiry</div>
                                <p>Choose a patient conversation from the left pane to read messages, reroute, or send a reply.</p>
                            </div>

                            <div class="inq-split-active" id="inqSplitActive" hidden>
                                <!-- Thread Header Strip -->
                                <div class="inq-thread-head">
                                    <div class="inq-thread-head-main">
                                        <button type="button" class="inq-mobile-back-btn" onclick="closeStaffInquiryThreadModal()" aria-label="Back to inquiry list">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                                            <span>Inbox</span>
                                        </button>
                                        <div class="inq-thread-title-block">
                                            <h3 id="stqModalSubject">Patient Inquiry</h3>
                                            <div class="inq-thread-meta" id="stqModalMeta"></div>
                                        </div>
                                    </div>
                                    <div class="inq-thread-head-actions" id="stqTicketActionsBar">
                                        <button type="button" id="stqMarkAnsweredBtn" class="btn-clean outline sm" onclick="updateStaffInquiryStatus('answered')">Mark Answered</button>
                                        <button type="button" id="stqMarkClosedBtn" class="btn-clean danger-outline sm" style="display:inline-flex;align-items:center;gap:5px;white-space:nowrap;" onclick="updateStaffInquiryStatus('closed')">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                                            <span>Resolve Inquiry</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Patient Info & Department Reroute Sub-strip -->
                                <div class="inq-thread-subbar">
                                    <div class="inq-patient-brief" id="stqPatientBrief"></div>
                                    <div class="inq-reroute-inline" id="stqRerouteWrap">
                                        <select id="stqTransferDept" class="inq-select-compact" aria-label="Reroute department">
                                            <option value="General Medical">General Medical</option>
                                            <option value="Psychiatry">Psychiatry</option>
                                            <option value="Neurology">Neurology</option>
                                        </select>
                                        <button type="button" id="stqTransferBtn" class="btn-clean outline sm" onclick="transferStaffInquiry()">Reroute</button>
                                    </div>
                                </div>

                                <!-- Chronological Message Thread -->
                                <div class="inq-thread-messages" id="stqThreadMessages"></div>

                                <!-- Clean Bottom Reply Composer -->
                                <div class="inq-reply-composer" id="stqReplyFooter">
                                    <div class="inq-composer-top">
                                        <label for="stqReplyText" class="inq-composer-lbl">Reply to patient</label>
                                        <div class="inq-rec-dept-inline">
                                            <label for="stqRecDeptSelect">Recommend dept:</label>
                                            <select id="stqRecDeptSelect" class="inq-select-compact">
                                                <option value="General Medical">General Medical</option>
                                                <option value="Psychiatry">Psychiatry</option>
                                                <option value="Neurology">Neurology</option>
                                            </select>
                                        </div>
                                    </div>
                                    <textarea id="stqReplyText" class="inq-reply-textarea" rows="3" maxlength="2500" placeholder="Write pre-screening guidance, preparation instructions, or next steps..."></textarea>
                                    <div class="inq-composer-actions">
                                        <button type="button" id="stqSendCloseBtn" class="btn-clean danger-outline sm" onclick="submitStaffInquiryReply('closed')">Send &amp; Resolve</button>
                                        <button type="button" id="stqSendReplyBtn" class="btn-clean primary sm" onclick="submitStaffInquiryReply('answered')">Send Reply</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- ═════════ VIEW 2B: CONSULTATION WORKSPACE ═════════ -->
                <section id="view-clinical-consult" class="view-panel">
                    <div class="view-header">
                        <div>
                            <h1>Consultation</h1>
                            <p>Record triage vitals, diagnosis, treatment plan, prescription, and follow-up schedule.</p>
                        </div>
                        <div class="view-header-actions">
                            <button type="button" class="btn-clean outline" onclick="switchView('consultation')">Appointment Queue</button>
                            <button type="button" class="btn-clean outline" onclick="loadData()">Refresh</button>
                        </div>
                    </div>

                    <div class="cc-workspace">
                        <!-- Left Rail: Checked-in & In-Consultation Patients -->
                        <aside class="cc-queue-rail" aria-label="Patients ready for consultation">
                            <div class="cc-rail-head">
                                <span>In Clinic</span>
                                <span class="cc-rail-count" id="ccQueueCount">0</span>
                            </div>
                            <div class="cc-rail-search">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                <input type="search" id="ccPatientSearch" placeholder="Filter in-clinic patients..." aria-label="Filter in-clinic patients" autocomplete="off" data-no-retain="1" data-lpignore="true" oninput="debouncedRenderConsultationWorkspaceList()">
                            </div>
                            <div id="ccPatientList" class="cc-patient-list"></div>
                        </aside>

                        <!-- Right Pane: Clinical Consultation Editor -->
                        <div class="cc-editor-pane">
                            <div id="ccEmptyState" class="cc-empty-state">
                                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.8 2.3A.3.3 0 1 0 5 2H4a2 2 0 0 0-2 2v5a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6V4a2 2 0 0 0-2-2h-1a.2.2 0 1 0 .3.3"></path><path d="M8 15v1a6 6 0 0 0 6 6v0a6 6 0 0 0 6-6v-4"></path><circle cx="20" cy="10" r="2"></circle></svg>
                                <h3>No patient selected</h3>
                                <p>Select a checked-in patient from the left panel or check in a patient from the Appointment Queue to begin consultation.</p>
                                <button type="button" class="btn-clean outline sm" onclick="switchView('consultation')">Open Appointment Queue</button>
                            </div>

                            <div id="ccFormWrap" class="cc-form-wrap" style="display:none;">
                                <input type="hidden" id="notePatientId">

                                <!-- Active Patient Summary Banner -->
                                <div class="cc-patient-banner">
                                    <div class="cc-patient-banner-left">
                                        <div class="cc-patient-avatar" id="ccPatientAvatar" aria-hidden="true">PT</div>
                                        <div class="cc-patient-ident">
                                            <div class="cc-patient-name-row">
                                                <h2 id="notePatientNameText">Patient</h2>
                                                <span id="ccPatientStatusPill"></span>
                                            </div>
                                            <div class="cc-patient-meta" id="ccPatientMeta"></div>
                                        </div>
                                    </div>
                                    <div class="cc-patient-banner-actions">
                                        <button type="button" class="btn-clean outline sm" id="ccViewRecordBtn" onclick="openActiveConsultationRecord()">View Record</button>
                                    </div>
                                </div>

                                <div class="cc-complaint-strip" id="ccComplaintStrip" style="display:none;">
                                    <span class="cc-complaint-label">Chief Complaint</span>
                                    <span class="cc-complaint-val" id="ccComplaintText"></span>
                                </div>

                                <!-- Section 1: Vital Signs -->
                                <div class="cc-section-card">
                                    <div class="cc-section-head">
                                        <span class="cc-section-title">Vital Signs (Triage / For Doctor)</span>
                                    </div>
                                    <div class="cc-vitals-grid">
                                        <div class="form-group-clean">
                                            <label for="vitalBp">BP (mmHg)</label>
                                            <input type="text" id="vitalBp" class="form-control-clean" placeholder="120/80">
                                        </div>
                                        <div class="form-group-clean">
                                            <label for="vitalTemp">Temp (°C)</label>
                                            <input type="text" id="vitalTemp" class="form-control-clean" placeholder="36.5">
                                        </div>
                                        <div class="form-group-clean">
                                            <label for="vitalPulse">Pulse (bpm)</label>
                                            <input type="text" id="vitalPulse" class="form-control-clean" placeholder="78">
                                        </div>
                                        <div class="form-group-clean">
                                            <label for="vitalRr">RR (/min)</label>
                                            <input type="text" id="vitalRr" class="form-control-clean" placeholder="18">
                                        </div>
                                        <div class="form-group-clean">
                                            <label for="vitalSpo2">SpO2 (%)</label>
                                            <input type="text" id="vitalSpo2" class="form-control-clean" placeholder="98">
                                        </div>
                                        <div class="form-group-clean">
                                            <label for="vitalWeight">Weight (kg)</label>
                                            <input type="text" id="vitalWeight" class="form-control-clean" placeholder="60">
                                        </div>
                                    </div>
                                </div>

                                <!-- Section 2: Clinical Assessment -->
                                <div class="cc-section-card">
                                    <div class="cc-section-head">
                                        <span class="cc-section-title">Clinical Assessment</span>
                                    </div>
                                    <div class="cc-assessment-stack">
                                        <div class="form-group-clean">
                                            <label for="noteDiagnosis">Diagnosis <span style="color:#e11d48;">*</span></label>
                                            <input type="text" id="noteDiagnosis" class="form-control-clean" placeholder="Type diagnosis (e.g. Schizophrenia, Hypertension, Migraine)..." autocomplete="off">
                                        </div>
                                        <div class="form-group-clean">
                                            <label for="noteTreatment">Treatment Plan</label>
                                            <textarea id="noteTreatment" class="form-control-clean" rows="2" placeholder="Recommended treatment regimen"></textarea>
                                        </div>
                                    </div>
                                </div>

                                <!-- Section 3: Prescription (Rx) & Medications (Direct Manual Entry) -->
                                <div class="cc-section-card">
                                    <div class="cc-section-head">
                                        <div>
                                            <span class="cc-section-title">Prescription (Rx) &amp; Medications</span>
                                            <span class="cc-followup-sub">Type medications directly from the attending physician's prescription slip.</span>
                                        </div>
                                        <span class="cc-dept-tag" id="dohDeptNotice">General Medicine</span>
                                    </div>

                                    <div id="noteRxRowsList" class="rx-manual-list" aria-label="Prescribed medications"></div>

                                    <div class="rx-manual-toolbar">
                                        <button type="button" class="btn-clean outline sm rx-manual-add-btn" id="btnAddManualRxRow" onclick="addManualRxRow(null, true)">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                                            <span>Add Another Medicine</span>
                                        </button>
                                    </div>

                                    <div class="form-group-clean" style="margin-top:4px;">
                                        <label for="notePrescription">Additional Rx Notes / Pharmacy Instructions (Optional)</label>
                                        <textarea id="notePrescription" class="form-control-clean" rows="2" placeholder="Optional general dispensing notes or non-medication instructions"></textarea>
                                    </div>
                                </div>

                                <!-- Section 4: Follow-Up Schedule -->
                                <div class="cc-section-card">
                                    <div class="cc-section-head">
                                        <div>
                                            <span class="cc-section-title">Follow-Up Schedule</span>
                                            <span id="noteFollowUpStatusBadge" class="cc-followup-sub">(Optional — visible on patient portal)</span>
                                        </div>
                                        <label for="noteFollowUpRequired" class="cc-followup-toggle">
                                            <input type="checkbox" id="noteFollowUpRequired" onchange="toggleFollowUpRequired()">
                                            <span>Requires follow-up</span>
                                        </label>
                                    </div>
                                    <div id="noteFollowUpFields" style="opacity:0.55; transition:opacity 0.15s ease; display:flex; flex-direction:column; gap:12px;">
                                        <div class="settings-grid-2col">
                                            <div class="form-group-clean">
                                                <label for="noteFollowUpDate">Next Follow-Up Date <span class="followup-req-star" style="display:none; color:#e11d48;">*</span></label>
                                                <input type="date" id="noteFollowUpDate" class="form-control-clean" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" disabled>
                                            </div>
                                            <div class="form-group-clean">
                                                <label for="noteFollowUpMode">Follow-Up Mode <span class="followup-req-star" style="display:none; color:#e11d48;">*</span></label>
                                                <select id="noteFollowUpMode" class="form-control-clean" disabled>
                                                    <option value="Face-to-Face">Face-to-Face</option>
                                                    <option value="Teleconsultation">Teleconsultation</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="form-group-clean">
                                            <label for="noteFollowUpNotes">Follow-Up Instructions <span class="followup-req-star" style="display:none; color:#e11d48;">*</span></label>
                                            <input type="text" id="noteFollowUpNotes" class="form-control-clean" placeholder="e.g. Return in 2 weeks for lab review" disabled>
                                        </div>
                                    </div>
                                </div>

                                <!-- Action Footer -->
                                <div class="cc-form-footer">
                                    <button type="button" class="btn-clean outline" onclick="closeClinicalNoteModal()">Clear Selection</button>
                                    <button type="button" class="btn-clean primary" id="btnSubmitClinicalNote" onclick="submitClinicalNote()">Save &amp; Complete</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- ═════════ VIEW 3: PATIENT RECORDS (Two-State: List View <-> Inline EHR Chart View) ═════════ -->
                <section id="view-records" class="view-panel">
                    <!-- State A: Patient Records List View -->
                    <div id="recordsListView">
                        <div class="view-header">
                            <div>
                                <h1>Patient Records</h1>
                                <p>Search, sort, and inspect patient consultation histories and clinical records.</p>
                            </div>
                        </div>

                        <div class="content-card records-list-card">
                            <div class="card-toolbar records-toolbar">
                                <div class="toolbar-left">
                                    <div class="search-input-box records-search-box">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                        <input type="search" id="recordsSearchInput" placeholder="Search patient name, ID, or complaint..." aria-label="Search patient records" autocomplete="off" data-no-retain="1" data-lpignore="true" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')">
                                    </div>
                                </div>
                                <div class="toolbar-right records-toolbar-actions">
                                    <div class="records-date-range" role="group" aria-label="Filter patient records by consult date">
                                        <label for="recordsDateFrom" class="records-date-lbl">From</label>
                                        <input type="date" id="recordsDateFrom" class="records-date-input" aria-label="Filter records from date">
                                        <span class="records-date-sep" aria-hidden="true">&ndash;</span>
                                        <label for="recordsDateTo" class="records-date-lbl">To</label>
                                        <input type="date" id="recordsDateTo" class="records-date-input" aria-label="Filter records to date">
                                        <button type="button" id="recordsDateClearBtn" class="records-date-clear" onclick="clearRecordsDateFilter()" hidden title="Clear date filter">Clear</button>
                                    </div>
                                    <select id="recordsSortSelect" class="select-filter" aria-label="Sort records">
                                        <option value="date_desc">Sort: Newest First</option>
                                        <option value="date_asc">Sort: Oldest First</option>
                                        <option value="name_asc">Sort: Name (A – Z)</option>
                                        <option value="name_desc">Sort: Name (Z – A)</option>
                                    </select>
                                    <button type="button" class="btn-clean outline records-export-btn" onclick="exportRecordsCSV()">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                                        <span>Export CSV</span>
                                    </button>
                                </div>
                            </div>

                            <div class="table-wrap records-table-wrap mobile-scroll-x">
                                <table class="clean-table records-table">
                                    <thead>
                                        <tr>
                                            <th>Patient</th>
                                            <th>Consult Date</th>
                                            <th>Department &amp; Complaint</th>
                                            <th>Attending Physician</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="recordsTableBody">
                                        <tr><td colspan="6" class="table-empty-row">Loading records...</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- State B: Inline Patient Consultation Record View (Modern Tabbed EHR) -->
                    <div id="recordsDetailView" class="rec-ehr-view rec-ehr-v3" hidden>
                        <div class="rec-ehr-v3-header-shell">
                            <!-- Profile Header Row -->
                            <div class="rec-ehr-v3-profile-row">
                                <div class="rec-ehr-v3-profile-left">
                                    <div id="inlineRecAvatar" class="rec-ehr-v3-avatar" aria-hidden="true">PT</div>
                                    <div class="rec-ehr-v3-ident">
                                        <div class="rec-ehr-v3-name-line">
                                            <h2 id="inlineRecPatientName" class="rec-ehr-v3-name">Patient Record</h2>
                                            <span id="inlineRecPatientMeta" class="rec-ehr-v3-meta rec-ehr-tabular"></span>
                                        </div>
                                        <div id="inlineRecClinicalPill" class="rec-ehr-v3-note-pill" style="display:none;"></div>
                                    </div>
                                </div>

                                <div class="rec-ehr-v3-profile-actions" role="group" aria-label="Clinical documents and print actions">
                                    <button type="button" id="inlineRecRxBtn" class="rec-ehr-icon-btn is-rx" style="display:none;" title="Print Prescription (Rx)" aria-label="Print Prescription (Rx)" data-tooltip="Print Prescription (Rx)" onclick="triggerInlinePrintAction('rx', this)">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m10.5 20.5 10-10a4.95 4.95 0 1 0-7-7l-10 10a4.95 4.95 0 1 0 7 7Z"></path><path d="m8.5 8.5 7 7"></path></svg>
                                    </button>
                                    <button type="button" id="inlineRecConsultFormBtn" class="rec-ehr-icon-btn" style="display:none;" title="Print Consultation Form" aria-label="Print Consultation Form" data-tooltip="Print Consultation Form" onclick="triggerInlinePrintAction('consult', this)">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect><line x1="8" y1="11" x2="16" y2="11"></line><line x1="8" y1="15" x2="13" y2="15"></line></svg>
                                    </button>
                                    <button type="button" id="inlineRecSlipBtn" class="rec-ehr-icon-btn" style="display:none;" title="Print Follow-Up Slip" aria-label="Print Follow-Up Slip" data-tooltip="Print Follow-Up Slip" onclick="triggerInlinePrintAction('slip', this)">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line><path d="m9 16 2 2 4-4"></path></svg>
                                    </button>
                                    <button type="button" id="inlineRecMedCertBtn" class="rec-ehr-icon-btn" style="display:none;" title="Print Medical Certificate" aria-label="Print Medical Certificate" data-tooltip="Print Medical Certificate" onclick="triggerInlinePrintAction('medcert', this)">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="6"></circle><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"></path></svg>
                                    </button>
                                </div>
                            </div>

                            <!-- 4 Full-Width Underline Tabs -->
                            <div class="rec-ehr-v3-tabs" role="tablist" aria-label="Patient record sections">
                                <button type="button" class="rec-ehr-v3-tab" data-rec-tab="info" role="tab" aria-selected="false" onclick="setInlineRecordTab('info')">Patient Information</button>
                                <button type="button" class="rec-ehr-v3-tab" data-rec-tab="history" role="tab" aria-selected="false" onclick="setInlineRecordTab('history')">Appointment History <span class="rec-ehr-v3-tab-cnt" id="inlineRecTabHistCnt">0</span></button>
                                <button type="button" class="rec-ehr-v3-tab" data-rec-tab="followup" role="tab" aria-selected="false" onclick="setInlineRecordTab('followup')">Follow-Up &amp; Notes <span class="rec-ehr-v3-tab-cnt" id="inlineRecTabNoteCnt">0</span></button>
                                <button type="button" class="rec-ehr-v3-tab active" data-rec-tab="medical" role="tab" aria-selected="true" onclick="setInlineRecordTab('medical')">Medical Record</button>
                            </div>
                        </div>

                        <div id="recordsDetailBody" class="rec-ehr-body"></div>
                    </div>
                </section>

                <!-- ═════════ VIEW 4: CALENDAR (Department Doctor Schedules) ═════════ -->
                <section id="view-schedules" class="view-panel">
                    <div class="view-header">
                        <div>
                            <h1>Calendar</h1>
                            <p><?= htmlspecialchars(ucwords(strtolower($deptLabel))) ?> &middot; Physician schedules and daily clinic load.</p>
                        </div>
                        <div class="view-header-actions">
                            <div class="sched-summary-pills">
                                <span class="sched-summary-pill available" id="schedSummaryAvailable">0 Available</span>
                                <span class="sched-summary-pill out" id="schedSummaryOut">0 Out</span>
                            </div>
                            <button type="button" class="btn-clean primary" onclick="openStaffBatchScheduleModal()">+ Batch Schedule</button>
                            <button type="button" class="btn-clean outline" onclick="loadData()">Refresh</button>
                        </div>
                    </div>

                    <div class="sched-filter-bar" role="search" aria-label="Filter physician schedules">
                        <div class="sched-search-wrap">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            <input type="search" id="schedSearchInput" class="sched-filter-input" placeholder="Search doctor or specialization..." autocomplete="off" data-no-retain="1" data-lpignore="true" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')">
                        </div>
                        <select id="schedSpecFilter" class="sched-filter-select" aria-label="Filter by specialization">
                            <option value="all">All Specializations</option>
                        </select>
                        <select id="schedStatusFilter" class="sched-filter-select" aria-label="Filter by status">
                            <option value="all">All Statuses</option>
                            <option value="in">Available (IN)</option>
                            <option value="out">Unavailable (OUT)</option>
                        </select>
                        <button type="button" class="sched-reset-btn" onclick="resetScheduleFilters()">Reset</button>
                    </div>

                    <div id="doctorSchedulesContainer" class="dept-schedules-stack">
                        <div class="dept-schedule-card">
                            <div class="modern-table-empty">Loading doctor schedules...</div>
                        </div>
                    </div>
                </section>

                <!-- ═════════ VIEW 4B: FOLLOW-UP APPOINTMENTS ═════════ -->
                <section id="view-followups" class="view-panel">
                    <div class="view-header">
                        <div>
                            <h1>Follow-up Appointments</h1>
                            <p>Track and manage scheduled return visits and post-consultation follow-ups.</p>
                        </div>
                        <div class="view-header-actions">
                            <button type="button" class="btn-clean outline" onclick="loadData()">Refresh</button>
                            <button type="button" class="btn-clean primary" onclick="openFollowUpScheduleModal()">+ Schedule Follow-up</button>
                        </div>
                    </div>

                    <!-- Summary KPI Strip (3 Compact Cards) -->
                    <div class="fu-kpi-grid" role="region" aria-label="Follow-up appointment summary">
                        <button type="button" class="fu-kpi-card" id="fuKpiCardDueToday" onclick="quickFilterFollowUps('due_today')">
                            <div class="fu-kpi-top">
                                <span class="fu-kpi-label">DUE TODAY</span>
                                <span class="fu-kpi-dot is-due" aria-hidden="true"></span>
                            </div>
                            <div class="fu-kpi-value" id="fuKpiDueToday">0</div>
                            <div class="fu-kpi-sub">Scheduled return visits today</div>
                        </button>

                        <button type="button" class="fu-kpi-card" id="fuKpiCardUpcoming" onclick="quickFilterFollowUps('upcoming_7d')">
                            <div class="fu-kpi-top">
                                <span class="fu-kpi-label">UPCOMING (NEXT 7 DAYS)</span>
                                <span class="fu-kpi-dot is-upcoming" aria-hidden="true"></span>
                            </div>
                            <div class="fu-kpi-value" id="fuKpiUpcomingWeek">0</div>
                            <div class="fu-kpi-sub">Return visits due this week</div>
                        </button>

                        <button type="button" class="fu-kpi-card is-overdue" id="fuKpiCardOverdue" onclick="quickFilterFollowUps('overdue')">
                            <div class="fu-kpi-top">
                                <span class="fu-kpi-label">MISSED / OVERDUE</span>
                                <span class="fu-kpi-dot is-overdue" aria-hidden="true"></span>
                            </div>
                            <div class="fu-kpi-value" id="fuKpiOverdue">0</div>
                            <div class="fu-kpi-sub">Past due without check-in</div>
                        </button>
                    </div>

                    <!-- Unified Filter & Search Bar -->
                    <div class="sched-filter-bar fu-filter-bar" role="search" aria-label="Filter follow-up appointments">
                        <div class="sched-search-wrap fu-search-wrap">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            <input type="search" id="fuSearchInput" class="sched-filter-input" placeholder="Search by patient name, ID, or diagnosis..." aria-label="Search follow-up appointments" autocomplete="off" data-no-retain="1" data-lpignore="true" spellcheck="false" readonly onfocus="this.removeAttribute('readonly')">
                        </div>
                        <select id="fuStatusFilter" class="sched-filter-select fu-filter-select" aria-label="Filter by follow-up status">
                            <option value="all">All Statuses</option>
                            <option value="upcoming">Upcoming</option>
                            <option value="due_today">Due Today</option>
                            <option value="completed">Completed</option>
                            <option value="overdue">Overdue</option>
                        </select>
                        <select id="fuModeFilter" class="sched-filter-select fu-filter-select" aria-label="Filter by consultation mode">
                            <option value="all">All Modes</option>
                            <option value="Face-to-Face">Face-to-Face</option>
                            <option value="Teleconsultation">Teleconsultation</option>
                        </select>
                        <select id="fuDateRangeFilter" class="sched-filter-select fu-filter-select" aria-label="Filter by date range">
                            <option value="all">All Dates</option>
                            <option value="today">Today</option>
                            <option value="next_7">Next 7 Days</option>
                            <option value="next_30">Next 30 Days</option>
                            <option value="overdue">Past Due</option>
                        </select>
                        <select id="fuDoctorFilter" class="sched-filter-select fu-filter-select" aria-label="Filter by attending physician">
                            <option value="all">All Physicians</option>
                        </select>
                        <button type="button" class="sched-reset-btn" onclick="resetFollowUpFilters()">Reset</button>
                    </div>

                    <!-- Follow-up Appointments Data Table -->
                    <div class="fu-table-card">
                        <div class="modern-table-scroll mobile-scroll-x">
                            <table class="modern-table fu-table">
                                <thead class="modern-thead fu-thead">
                                    <tr>
                                        <th scope="col">PATIENT INFO</th>
                                        <th scope="col">FOLLOW-UP SCHEDULE</th>
                                        <th scope="col">PREVIOUS VISIT &amp; REASON</th>
                                        <th scope="col">MODE</th>
                                        <th scope="col">STATUS</th>
                                        <th scope="col" class="col-actions">ACTIONS</th>
                                    </tr>
                                </thead>
                                <tbody id="followupsTableBody">
                                    <tr><td colspan="6" class="modern-table-empty">Loading follow-up appointments...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- ═════════ VIEW 2E: SMS APPOINTMENT REMINDERS ═════════ -->
                <section id="view-sms-reminders" class="view-panel">
                    <div class="view-header">
                        <div>
                            <div class="sms-header-title-row">
                                <h1>SMS Appointment Reminders</h1>
                                <span
                                    id="staffSmsGatewayPill"
                                    class="sms-gateway-pill"
                                    tabindex="0"
                                    title="Hardware-ready simulation outbox. Physical USB GSM modem or SMS API can be plugged into sendViaGateway() without changing UI or database code."
                                >
                                    <span class="sms-gateway-dot" aria-hidden="true"></span>
                                    <span id="staffSmsGatewayLabel">Gateway Status: Ready (Simulation / Outbox Mode)</span>
                                </span>
                            </div>
                            <p>Dispatch standardized MMWGH outpatient appointment reminders to confirmed patients with recorded Philippine mobile numbers.</p>
                        </div>
                        <div class="view-header-actions">
                            <button type="button" class="btn-clean outline" id="btnRefreshSmsView" onclick="loadSmsRemindersView(true)">Refresh</button>
                            <button type="button" class="btn-clean primary" id="btnSendBulkTomorrowSms" onclick="sendBulkTomorrowSmsReminders()">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                                <span id="btnSendBulkTomorrowLabel">Send Tomorrow's Reminders</span>
                            </button>
                        </div>
                    </div>

                    <div class="sms-mail-shell">
                        <!-- Left Gmail-Style Folder Rail -->
                        <aside class="sms-mail-rail" aria-label="SMS reminder folders">
                            <button type="button" class="sms-compose-btn" id="btnSmsComposeNew" onclick="openSmsComposePane()">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                                <span>Compose Reminder</span>
                            </button>

                            <nav class="sms-folder-list" role="tablist" aria-label="SMS mailbox folders">
                                <button type="button" class="sms-folder-item active" data-sms-folder="pending" role="tab" aria-selected="true" onclick="setSmsFolder('pending')">
                                    <span class="sms-folder-left">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 12 16 12 14 15 10 15 8 12 2 12"></polyline><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"></path></svg>
                                        <span>Inbox &middot; Pending</span>
                                    </span>
                                    <span class="sms-folder-badge" id="smsFolderCountPending">0</span>
                                </button>
                                <button type="button" class="sms-folder-item" data-sms-folder="tomorrow" role="tab" aria-selected="false" onclick="setSmsFolder('tomorrow')">
                                    <span class="sms-folder-left">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                                        <span>Tomorrow's Visits</span>
                                    </span>
                                    <span class="sms-folder-badge" id="smsFolderCountTomorrow">0</span>
                                </button>
                                <button type="button" class="sms-folder-item" data-sms-folder="sent" role="tab" aria-selected="false" onclick="setSmsFolder('sent')">
                                    <span class="sms-folder-left">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                                        <span>Sent &amp; Outbox</span>
                                    </span>
                                    <span class="sms-folder-badge" id="smsFolderCountSent">0</span>
                                </button>
                                <button type="button" class="sms-folder-item" data-sms-folder="all" role="tab" aria-selected="false" onclick="setSmsFolder('all')">
                                    <span class="sms-folder-left">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                        <span>All Confirmed</span>
                                    </span>
                                    <span class="sms-folder-badge" id="smsFolderCountAll">0</span>
                                </button>
                            </nav>

                            <div class="sms-rail-footer">
                                <div class="sms-rail-stat">
                                    <span>Sent Today</span>
                                    <strong class="sms-mono" id="smsRailSentToday">0</strong>
                                </div>
                                <p class="sms-rail-note">Dependents automatically resolve the primary account holder's recorded +639 mobile number.</p>
                            </div>
                        </aside>

                        <!-- Right Main Mail List & Reading/Compose Pane -->
                        <div class="sms-mail-main">
                            <!-- Gmail-Style Action Toolbar -->
                            <div class="sms-mail-toolbar" id="smsMailToolbar">
                                <div class="sms-mail-toolbar-left">
                                    <label class="sms-select-all-wrap" id="smsSelectAllWrap" title="Select all visible rows with valid mobile numbers">
                                        <input type="checkbox" id="smsSelectAllCheckbox" aria-label="Select all visible appointments" onchange="toggleSmsSelectAll(this.checked)">
                                    </label>
                                    <button type="button" class="btn-clean primary sm sms-batch-btn" id="btnSendSelectedSms" onclick="sendSelectedSmsReminders()" style="display:none;">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                                        <span id="btnSendSelectedSmsLabel">Send Selected</span>
                                    </button>
                                    <button type="button" class="sms-toolbar-clear-btn" id="btnClearSmsSelection" onclick="clearSmsSelection()" style="display:none;">Clear</button>
                                    <span class="sms-folder-heading" id="smsActiveFolderTitle">Inbox &middot; Pending</span>
                                </div>
                                <div class="sms-mail-toolbar-right">
                                    <div class="sms-search-box sms-mail-search">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                        <input type="search" id="smsMailSearchInput" placeholder="Search recipient, +639..., department, or APT ref..." aria-label="Search SMS reminders" autocomplete="off" data-no-retain="1" readonly onfocus="this.removeAttribute('readonly')" oninput="renderSmsMailbox()">
                                    </div>
                                    <span class="sms-mail-range sms-mono" id="smsMailRangeLabel">0 of 0</span>
                                </div>
                            </div>

                            <!-- Scannable Gmail-Style Message Rows -->
                            <div class="sms-mail-list" id="smsMailListPane" role="list">
                                <div class="sms-mail-empty">Loading confirmed appointments...</div>
                            </div>

                            <!-- Inline Reading / Compose / Audit Detail Pane -->
                            <div class="sms-mail-detail" id="smsMailDetailPane" style="display:none;">
                                <div class="sms-detail-topbar">
                                    <button type="button" class="sms-back-btn" onclick="closeSmsDetailPane()">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                                        <span>Back to list</span>
                                    </button>
                                    <div class="sms-detail-topbar-right">
                                        <span class="sms-status-pill is-pending" id="smsDetailStatusPill">Pending</span>
                                        <span class="sms-gateway-pill sms-detail-gw-pill" id="smsDetailGatewayPill">
                                            <span class="sms-gateway-dot" aria-hidden="true"></span>
                                            <span id="smsDetailGatewayText">Simulation / Outbox Mode</span>
                                        </span>
                                    </div>
                                </div>

                                <!-- Recipient selector (shown in Compose mode) -->
                                <div class="sms-compose-recipient-row" id="smsComposeRecipientWrap" style="display:none;">
                                    <label for="smsComposeRecipientSelect">To (Confirmed Patient)</label>
                                    <select id="smsComposeRecipientSelect" class="form-control-clean" onchange="onSmsComposeRecipientChange(this.value)"></select>
                                </div>

                                <!-- Header Metadata Card -->
                                <div class="sms-detail-meta" id="smsDetailMetaCard">
                                    <div class="sms-detail-meta-row">
                                        <span class="sms-detail-meta-lbl">To</span>
                                        <span class="sms-detail-meta-val" id="smsDetailTo">—</span>
                                    </div>
                                    <div class="sms-detail-meta-row">
                                        <span class="sms-detail-meta-lbl">Department &amp; Schedule</span>
                                        <span class="sms-detail-meta-val sms-mono" id="smsDetailDeptSched">—</span>
                                    </div>
                                    <div class="sms-detail-meta-row">
                                        <span class="sms-detail-meta-lbl">Reference</span>
                                        <span class="sms-detail-meta-val sms-mono" id="smsDetailRef">—</span>
                                    </div>
                                    <div class="sms-detail-meta-row" id="smsDetailAuditRow" style="display:none;">
                                        <span class="sms-detail-meta-lbl">Transmission Audit</span>
                                        <span class="sms-detail-meta-val sms-mono" id="smsDetailAudit">—</span>
                                    </div>
                                </div>

                                <div class="sms-guardian-note" id="smsDetailGuardianNote" style="display:none;"></div>
                                <div class="sms-missing-phone-banner" id="smsDetailMissingPhone" style="display:none;">No valid Philippine mobile number (+639XXXXXXXXX) is recorded for this patient or primary account holder.</div>

                                <!-- Editable Compose Area -->
                                <div class="sms-detail-composer" id="smsDetailComposerWrap">
                                    <div class="sms-detail-composer-head">
                                        <label for="smsDetailMessageBody">MMWGH Appointment Reminder Message</label>
                                        <button type="button" class="sms-reset-tpl-btn" onclick="resetSmsDetailTemplate()">Reset Template</button>
                                    </div>
                                    <textarea id="smsDetailMessageBody" class="form-control-clean sms-detail-textarea" rows="5" maxlength="600" oninput="onSmsDetailMessageInput()"></textarea>
                                    <div class="sms-char-row">
                                        <span id="smsDetailGatewayHint">Gateway: Ready (Simulation / Outbox Mode)</span>
                                        <span id="smsDetailCharCount" class="sms-mono">0 chars / 1 SMS</span>
                                    </div>
                                </div>

                                <!-- Read-Only Audit Area (for Sent & Outbox items) -->
                                <div class="sms-detail-audit-box" id="smsDetailAuditBox" style="display:none;">
                                    <div class="sms-detail-audit-label">Transmitted SMS Body</div>
                                    <div class="sms-detail-audit-body" id="smsDetailAuditMessage"></div>
                                </div>

                                <!-- Action Footer -->
                                <div class="sms-detail-footer">
                                    <a id="smsDetailNativeLink" href="#" class="btn-clean outline sm" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px;">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                                        <span>Open in Phone SMS</span>
                                    </a>
                                    <div class="sms-detail-footer-right">
                                        <button type="button" class="btn-clean outline sm" id="btnSmsDetailCancel" onclick="closeSmsDetailPane()">Cancel</button>
                                        <button type="button" class="btn-clean outline sm" id="btnSmsDetailFollowUp" onclick="switchSentLogToFollowUpComposer()" style="display:none;">Send Follow-up Reminder</button>
                                        <button type="button" class="btn-clean primary sm" id="btnSmsDetailSend" onclick="sendSmsFromDetailPane()">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                                            <span>Send SMS Reminder</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- ═════════ VIEW 3: ACCOUNT SETTINGS (Minimalist, No Profile Image) ═════════ -->
                <section id="view-settings" class="view-panel">
                    <div class="view-header">
                        <div>
                            <h1>Account Settings</h1>
                            <p>Manage your staff profile information and security credentials.</p>
                        </div>
                    </div>

                    <div class="settings-stack">
                        <!-- Profile Card -->
                        <div class="settings-card">
                            <div class="settings-card-header">
                                <span class="settings-card-title">Profile</span>
                                <span class="settings-card-sub">Personal identification and assigned hospital department</span>
                            </div>

                            <div class="staff-avatar-bar">
                                <button
                                    type="button"
                                    id="staffSettingsAvatarPreview"
                                    class="staff-avatar-trigger<?= !empty($staffProfileImg) ? ' has-photo' : '' ?>"
                                    aria-label="<?= !empty($staffProfileImg) ? 'View profile photo' : 'Profile avatar' ?>"
                                    title="<?= !empty($staffProfileImg) ? 'Click to view photo' : '' ?>"
                                    data-photo-url="<?= htmlspecialchars((string)($staffProfileImg ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                >
                                    <?php if (!empty($staffProfileImg)): ?>
                                    <img src="<?= htmlspecialchars($staffProfileImg) ?>" alt="<?= htmlspecialchars($userFullName) ?>" />
                                    <?php else: ?>
                                    <span class="staff-avatar-initials-text"><?= htmlspecialchars($staffInitials ?? 'ST') ?></span>
                                    <?php endif; ?>
                                    <span class="staff-avatar-zoom-overlay" aria-hidden="true">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    </span>
                                </button>
                                <div class="staff-avatar-meta">
                                    <div class="staff-avatar-title">Profile Photo</div>
                                    <div class="staff-avatar-sub">PNG, JPG, or WEBP up to 5MB. Click photo to view full size.</div>
                                    <div class="staff-avatar-actions">
                                        <input type="file" id="staffSettingsAvatarInput" accept="image/png,image/jpeg,image/webp" hidden />
                                        <button type="button" class="btn-clean outline sm" id="staffSettingsAvatarUploadBtn" onclick="document.getElementById('staffSettingsAvatarInput').click()">Upload Photo</button>
                                        <button type="button" class="btn-clean outline sm" id="staffSettingsAvatarViewBtn" style="<?= empty($staffProfileImg) ? 'display:none;' : '' ?>">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                            <span>View Photo</span>
                                        </button>
                                        <button type="button" class="btn-clean outline sm" id="staffSettingsAvatarRemoveBtn" style="color:#b91c1c; <?= empty($staffProfileImg) ? 'display:none;' : '' ?>">Remove</button>
                                    </div>
                                </div>
                            </div>

                            <div class="settings-grid-2col">
                                <div class="form-group-clean">
                                    <label for="settingsFullName">Full name</label>
                                    <input type="text" id="settingsFullName" class="form-control-clean" value="<?= htmlspecialchars($userFullName) ?>" readonly>
                                </div>

                                <div class="form-group-clean">
                                    <label for="settingsUsername">Username</label>
                                    <input type="text" id="settingsUsername" class="form-control-clean" value="<?= htmlspecialchars($username) ?>" readonly>
                                </div>

                                <div class="form-group-clean">
                                    <label for="settingsDept">Assigned department</label>
                                    <input type="text" id="settingsDept" class="form-control-clean" value="<?= htmlspecialchars($deptLabel) ?>" readonly>
                                </div>

                                <div class="form-group-clean">
                                    <label for="settingsRole">Account role</label>
                                    <input type="text" id="settingsRole" class="form-control-clean" value="Medical Staff" readonly>
                                </div>
                            </div>

                            <div class="staff-identity-lock-note" role="note">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                <span>Full name and username cannot be edited here. Contact your System Administrator for name corrections.</span>
                            </div>
                        </div>

                        <!-- Security Card -->
                        <div class="settings-card">
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;">
                                <div class="settings-card-header" style="margin:0;">
                                    <span class="settings-card-title">Security</span>
                                    <span class="settings-card-sub">Update your password to keep your staff account secure</span>
                                </div>
                                <button type="button" class="btn-clean primary" onclick="openStaffChangePasswordModal()">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                    <span>Change Password</span>
                                </button>
                            </div>
                        </div>

                        <!-- Patient QR ID Scanner Card -->
                        <div class="settings-card">
                            <div class="settings-card-header">
                                <span class="settings-card-title">Patient QR ID Scanner</span>
                                <span class="settings-card-sub">Scan a patient's Digital ID QR code with the camera or search by patient name</span>
                            </div>

                            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:14px;">
                                <button type="button" class="btn-clean primary" id="btnStartQrScan">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7V5a2 2 0 0 1 2-2h2"></path><path d="M17 3h2a2 2 0 0 1 2 2v2"></path><path d="M21 17v2a2 2 0 0 1-2 2h-2"></path><path d="M7 21H5a2 2 0 0 1-2-2v-2"></path><rect x="7" y="7" width="10" height="10" rx="1"></rect></svg>
                                    <span>Start Camera Scan</span>
                                </button>
                                <button type="button" class="btn-clean outline" id="btnStopQrScan" style="display:none;">
                                    <span>Stop Camera</span>
                                </button>
                                <div style="display:flex; align-items:center; gap:8px; margin-left:auto; flex-wrap:wrap;">
                                    <input type="search" id="manualQrPatientId" class="form-control-clean" placeholder="Search patient name" aria-label="Search patient name" autocomplete="off" data-no-retain="1" data-lpignore="true" readonly onfocus="this.removeAttribute('readonly')" style="width:230px;">
                                    <button type="button" class="btn-clean outline" id="btnManualQrLookup">Search</button>
                                </div>
                            </div>

                            <div id="staffQrReader" style="display:none; max-width:360px; border-radius:10px; overflow:hidden; border:1px solid #e5e7eb; margin-bottom:12px;"></div>
                            <div id="staffQrStatus" style="display:none; font-size:0.82rem; color:#4b5563; margin-bottom:10px;"></div>
                            <div id="staffQrResultCard" style="display:none; padding:16px; background:#f9fafb; border:1px solid #e5e7eb; border-radius:10px;"></div>
                        </div>

                        <!-- Session Card -->
                        <div class="settings-card">
                            <div class="settings-row-item">
                                <div>
                                    <div class="settings-card-title">Active Session</div>
                                    <div class="settings-card-sub">Signed in as <?= htmlspecialchars($userFullName) ?> (<?= htmlspecialchars($deptLabel) ?>)</div>
                                </div>
                                <a href="/sdn/pages/logout.php?portal=staff" class="btn-clean danger-outline">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                                    <span>Sign out</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </main>
    </div>

    <!-- ── MODAL: Calendar Day Doctor Schedule ── -->
    <div id="staffCalDayModal" class="clean-modal-backdrop">
        <div class="clean-modal-box staff-cal-day-modal-box">
            <div class="clean-modal-header">
                <div>
                    <h3 id="staffCalModalTitle">Doctor Schedule</h3>
                    <div id="staffCalModalSub" style="font-size:0.8rem; color:#64748b; margin-top:2px;"></div>
                </div>
                <button type="button" class="clean-modal-close" onclick="closeStaffCalDayModal()">&times;</button>
            </div>
            <div class="clean-modal-body staff-cal-day-modal-body" id="staffCalModalBody"></div>
        </div>
    </div>

    <!-- ── MODAL 1: Patient Details ── -->
    <div id="staffAvatarLightbox" class="clean-modal-backdrop staff-avatar-lightbox" role="dialog" aria-modal="true" aria-labelledby="staffAvatarLightboxTitle">
        <div class="staff-avatar-lb-card">
            <div class="staff-avatar-lb-head">
                <div class="staff-avatar-lb-meta">
                    <h3 id="staffAvatarLightboxTitle"><?= htmlspecialchars($userFullName) ?></h3>
                    <p><?= htmlspecialchars($deptLabel) ?> &middot; @<?= htmlspecialchars($username) ?></p>
                </div>
                <button type="button" class="clean-modal-close pdr-close-btn" id="staffAvatarLbClose" aria-label="Close photo viewer">&times;</button>
            </div>
            <div class="staff-avatar-lb-stage">
                <img id="staffAvatarLbImg" src="" alt="<?= htmlspecialchars($userFullName) ?>" />
            </div>
        </div>
    </div>

    <div id="patientDetailsModal" class="clean-modal-backdrop staff-slideover-drawer" role="presentation">
        <div class="clean-modal-box pdr-modal-box" role="dialog" aria-modal="true" aria-labelledby="patientDetailsModalTitle">
            <div class="clean-modal-header pdr-modal-header">
                <div class="pdr-header-title-group">
                    <h3 id="patientDetailsModalTitle">Patient Consultation Record</h3>
                    <span id="staffDetailsStatusBadge"></span>
                </div>
                <div class="pdr-header-actions">
                    <div class="pdr-history-dropdown" id="staffDetailsHistoryWrap">
                        <button type="button" class="btn-clean outline sm pdr-history-trigger" id="staffDetailsHistoryBtn" aria-haspopup="menu" aria-expanded="false" onclick="toggleStaffDetailsHistoryMenu(event)">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><polyline points="12 7 12 12 15 14"></polyline></svg>
                            <span id="staffDetailsHistoryBtnLabel">History</span>
                            <span class="pdr-history-count" id="staffDetailsHistoryCount">0</span>
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                        </button>
                        <div class="pdr-history-menu" id="staffDetailsHistoryMenu" role="menu" aria-label="Consultation history by mode">
                            <button type="button" class="pdr-history-menu-item" role="menuitem" onclick="openPatientDetailsHistory('face-to-face')">
                                <span>Face-to-Face</span>
                                <span class="pdr-menu-count" id="staffDetailsHistF2fCount">0</span>
                            </button>
                            <button type="button" class="pdr-history-menu-item" role="menuitem" onclick="openPatientDetailsHistory('teleconsultation')">
                                <span>Teleconsultation</span>
                                <span class="pdr-menu-count" id="staffDetailsHistTeleCount">0</span>
                            </button>
                            <button type="button" class="pdr-history-menu-item" role="menuitem" onclick="openPatientDetailsHistory('all')">
                                <span>All History</span>
                                <span class="pdr-menu-count" id="staffDetailsHistAllCount">0</span>
                            </button>
                        </div>
                    </div>
                    <button type="button" class="clean-modal-close pdr-close-btn" aria-label="Close patient consultation record" onclick="closePatientDetailsModal()">&times;</button>
                </div>
            </div>
            <div class="clean-modal-body pdr-modal-body" id="patientDetailsContent"></div>
            <div class="clean-modal-footer pdr-modal-footer">
                <div class="pdr-footer-docs" id="staffDetailsPrintRow" style="display:none;">
                    <button type="button" id="staffDetailsConsultFormBtn" class="btn-clean outline pdr-doc-btn pdr-consult-form-btn" onclick="printPatientSlipFromDetails()" style="display:none;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                        <span>Consultation Form</span>
                    </button>
                    <button type="button" id="staffDetailsSlipBtn" class="btn-clean outline pdr-doc-btn" onclick="openPatientSlipFromDetails()" style="display:none;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                        <span id="staffDetailsSlipBtnLabel">Appointment Slip</span>
                    </button>
                    <button type="button" id="staffDetailsMedCertBtn" class="btn-clean outline pdr-doc-btn" onclick="printMedicalCertificateFromDetails()" style="display:none;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                        <span>Medical Certificate</span>
                    </button>
                    <button type="button" id="staffDetailsRxBtn" class="btn-clean outline pdr-doc-btn" onclick="printPrescriptionFromDetails()" style="display:none;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                        <span>Prescription (Rx)</span>
                    </button>
                </div>
                <div class="pdr-footer-actions" id="staffDetailsFooterActions">
                    <button type="button" class="btn-clean outline pdr-close-footer-btn" onclick="closePatientDetailsModal()">Close</button>
                    <button type="button" id="staffDetailsPrimaryBtn" class="btn-clean primary" style="display:none;"></button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── MODAL 1B: Review Pending Appointment / Inquiry Request (Right Slide-Over Drawer) ── -->
    <div id="appointmentReviewModal" class="clean-modal-backdrop staff-slideover-drawer" role="presentation">
        <div class="clean-modal-box rev-modal-box" role="dialog" aria-modal="true" aria-labelledby="reviewModalTitle">
            <div class="clean-modal-header rev-modal-header">
                <div class="rev-header-left">
                    <h3 id="reviewModalTitle">Review Appointment Request</h3>
                    <span id="reviewModalStatus"></span>
                </div>
                <button type="button" class="clean-modal-close rev-close-btn" aria-label="Close review dialog" onclick="closeAppointmentReviewModal()">&times;</button>
            </div>
            <div class="clean-modal-body rev-modal-body" id="appointmentReviewContent"></div>
            <div class="clean-modal-footer rev-modal-footer">
                <div class="rev-footer-secondary">
                    <button type="button" id="reviewDeclineBtn" class="btn-clean outline sm rev-btn-danger" style="display:none;">Decline</button>
                    <button type="button" id="reviewReschedBtn" class="btn-clean outline sm" style="display:none;">Reschedule</button>
                    <button type="button" id="reviewTransferBtn" class="btn-clean outline sm" style="display:none;">Transfer</button>
                </div>
                <div class="rev-footer-primary">
                    <button type="button" class="btn-clean outline" onclick="closeAppointmentReviewModal()">Close</button>
                    <button type="button" id="reviewPrimaryBtn" class="btn-clean primary" style="display:none;">Approve</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Staff Online Inquiry Thread now rendered inline inside #view-inquiries Two-Pane Split Inbox -->

    <!-- ── MODAL 3: OPD Walk-In Admission (3-Step Workflow) ── -->
    <div id="walkinModal" class="clean-modal-backdrop" role="presentation">
        <div class="clean-modal-box walkin-modal-box" role="dialog" aria-modal="true" aria-labelledby="walkinModalTitle">
            <div class="clean-modal-header">
                <div>
                    <h3 id="walkinModalTitle">OPD Walk-in Appointment</h3>
                    <p class="walkin-modal-sub">Patient lookup, same-day quota verification, and direct confirmation</p>
                </div>
                <button type="button" class="clean-modal-close" onclick="closeWalkinModal()" aria-label="Close walk-in form">&times;</button>
            </div>

            <div class="wk-stepper" role="tablist" aria-label="Walk-in admission steps">
                <div class="wk-step-item is-active" id="wkStepInd1" data-step="1">
                    <span class="wk-step-num">1</span>
                    <span class="wk-step-lbl">Patient Lookup</span>
                </div>
                <span class="wk-step-sep" aria-hidden="true"></span>
                <div class="wk-step-item" id="wkStepInd2" data-step="2">
                    <span class="wk-step-num">2</span>
                    <span class="wk-step-lbl">Slot &amp; Quota</span>
                </div>
                <span class="wk-step-sep" aria-hidden="true"></span>
                <div class="wk-step-item" id="wkStepInd3" data-step="3">
                    <span class="wk-step-num">3</span>
                    <span class="wk-step-lbl">Triage &amp; Confirm</span>
                </div>
            </div>

            <div class="clean-modal-body wk-modal-body">
                <form id="walkinForm" novalidate onsubmit="event.preventDefault(); handleWalkinPrimaryAction();">
                    <div id="walkinFormError" class="walkin-form-error" role="alert" tabindex="-1" hidden></div>

                    <!-- STEP 1: Patient Lookup & Account Resolution -->
                    <section id="walkinStep1" class="wk-step-pane">
                        <div class="wk-mode-tabs" role="tablist" aria-label="Patient record mode">
                            <button type="button" class="wk-mode-tab is-active" id="wkModeExistingBtn" onclick="setWalkinPatientMode('existing')">Search Existing Patient</button>
                            <button type="button" class="wk-mode-tab" id="wkModeNewBtn" onclick="setWalkinPatientMode('new')">+ Register New Patient</button>
                        </div>

                        <div id="wkExistingPane" class="wk-pane-block">
                            <div class="form-group-clean">
                                <label for="wkSearchInput">Find Existing Record</label>
                                <div class="wk-search-box">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                    <input type="search" id="wkSearchInput" class="form-control-clean" autocomplete="off" placeholder="Search by full name, username, or birth date (YYYY-MM-DD)...">
                                </div>
                                <p class="walkin-hint">Search first to link this walk-in visit to the patient's medical record and avoid duplicates.</p>
                            </div>

                            <div id="wkSelectedCard" class="wk-selected-card" hidden></div>
                            <div id="wkSearchResults" class="wk-search-results">
                                <div class="wk-search-empty">Type at least 2 characters to search existing patient profiles.</div>
                            </div>
                        </div>

                        <div id="wkNewPane" class="wk-pane-block" hidden>
                            <div class="wk-info-note">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                                <span>Quick registration automatically creates a system username so this patient can book online in the future.</span>
                            </div>

                            <fieldset class="walkin-fieldset">
                                <legend class="walkin-legend">Patient Demographics</legend>
                                <div class="walkin-name-grid">
                                    <div class="form-group-clean">
                                        <label for="walkinLastName">Surname <span class="walkin-req" aria-hidden="true">*</span></label>
                                        <input type="text" id="walkinLastName" class="form-control-clean" name="last_name" autocomplete="family-name" placeholder="Dela Cruz" aria-describedby="walkinLastNameError">
                                        <p class="walkin-error" id="walkinLastNameError"></p>
                                    </div>
                                    <div class="form-group-clean">
                                        <label for="walkinFirstName">First name <span class="walkin-req" aria-hidden="true">*</span></label>
                                        <input type="text" id="walkinFirstName" class="form-control-clean" name="first_name" autocomplete="given-name" placeholder="Juan" aria-describedby="walkinFirstNameError">
                                        <p class="walkin-error" id="walkinFirstNameError"></p>
                                    </div>
                                    <div class="form-group-clean walkin-mi">
                                        <label for="walkinMiddleInitial">M.I. <span class="walkin-optional">(optional)</span></label>
                                        <input type="text" id="walkinMiddleInitial" class="form-control-clean" name="middle_initial" placeholder="A" maxlength="2" autocapitalize="characters">
                                    </div>
                                </div>
                                <p class="walkin-name-preview" id="walkinNamePreview" aria-live="polite"></p>
                            </fieldset>

                            <div class="settings-grid-2col">
                                <div class="form-group-clean">
                                    <label for="walkinBirthdate">Birth date <span class="walkin-req" aria-hidden="true">*</span></label>
                                    <input type="date" id="walkinBirthdate" class="form-control-clean" autocomplete="bday" max="<?= date('Y-m-d') ?>" aria-describedby="walkinBirthdateError">
                                    <p class="walkin-error" id="walkinBirthdateError"></p>
                                </div>
                                <div class="form-group-clean">
                                    <label for="walkinGender">Sex <span class="walkin-req" aria-hidden="true">*</span></label>
                                    <select id="walkinGender" class="form-control-clean" aria-describedby="walkinGenderError">
                                        <option value="">Select sex</option>
                                        <option value="Male">Male</option>
                                        <option value="Female">Female</option>
                                        <option value="Other">Other</option>
                                    </select>
                                    <p class="walkin-error" id="walkinGenderError"></p>
                                </div>
                            </div>

                            <!-- Conditional Guardian Details (shown automatically when walk-in patient is under 18) -->
                            <div id="walkinGuardianSection" class="wk-guardian-box" hidden>
                                <div class="wk-guardian-head">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                                    <span>Minor patient (<span id="walkinMinorAgeLabel">under 18</span>) &mdash; Parent or legal guardian details required (RA 10173).</span>
                                </div>
                                <div class="settings-grid-2col">
                                    <div class="form-group-clean">
                                        <label for="walkinGuardianName">Parent / Legal Guardian Full Name <span class="walkin-req" aria-hidden="true">*</span></label>
                                        <input type="text" id="walkinGuardianName" class="form-control-clean" name="guardian_name" placeholder="e.g., Maria Dela Cruz" aria-describedby="walkinGuardianNameError">
                                        <p class="walkin-error" id="walkinGuardianNameError"></p>
                                    </div>
                                    <div class="form-group-clean">
                                        <label for="walkinGuardianRelationship">Relationship to Patient <span class="walkin-req" aria-hidden="true">*</span></label>
                                        <select id="walkinGuardianRelationship" class="form-control-clean" name="guardian_relationship" aria-describedby="walkinGuardianRelationshipError">
                                            <option value="">Select relationship</option>
                                            <option value="Parent">Parent</option>
                                            <option value="Legal Guardian">Legal Guardian</option>
                                            <option value="Grandparent">Grandparent</option>
                                            <option value="Sibling (18+)">Sibling (18+)</option>
                                            <option value="Authorized Relative">Authorized Relative</option>
                                        </select>
                                        <p class="walkin-error" id="walkinGuardianRelationshipError"></p>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group-clean">
                                <label for="walkinContact">Contact number <span class="walkin-req" aria-hidden="true">*</span></label>
                                <div class="walkin-phone" id="walkinPhoneWrap">
                                    <span class="walkin-phone-prefix" aria-hidden="true">+63</span>
                                    <input type="tel" id="walkinContact" class="form-control-clean" name="contact_number" inputmode="numeric" autocomplete="tel-national" placeholder="917 123 4567" aria-describedby="walkinContactError">
                                </div>
                                <p class="walkin-error" id="walkinContactError"></p>
                            </div>

                            <div class="form-group-clean">
                                <label for="walkinAddress">Home address <span class="walkin-req" aria-hidden="true">*</span></label>
                                <input type="text" id="walkinAddress" class="form-control-clean" name="address" autocomplete="street-address" placeholder="House no., street, barangay, municipality" aria-describedby="walkinAddressError">
                                <p class="walkin-error" id="walkinAddressError"></p>
                            </div>
                        </div>
                    </section>

                    <!-- STEP 2: Same-Day Slot, Quota & Conflict Validation -->
                    <section id="walkinStep2" class="wk-step-pane" hidden>
                        <div class="wk-patient-strip" id="wkStep2PatientSummary"></div>

                        <div class="settings-grid-2col">
                            <div class="form-group-clean">
                                <label>Visit Date (Locked to Today)</label>
                                <div class="wk-locked-date" id="wkLockedDateText">Today</div>
                            </div>
                            <div class="form-group-clean">
                                <label for="walkinDepartment">Target Department <span class="walkin-req" aria-hidden="true">*</span></label>
                                <select id="walkinDepartment" class="form-control-clean">
                                    <option value="General Medical">General Medical</option>
                                    <option value="Psychiatry">Psychiatry</option>
                                    <option value="Neurology">Neurology</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group-clean">
                            <label>Time Block <span class="walkin-req" aria-hidden="true">*</span></label>
                            <div class="wk-block-grid" role="radiogroup" aria-label="Time block">
                                <button type="button" class="wk-block-card is-selected" id="wkBlockMorning" data-block="morning" onclick="selectWalkinTimeBlock('morning')">
                                    <span class="wk-block-title">Morning Block</span>
                                    <span class="wk-block-hours">8:00 AM – 12:00 PM</span>
                                    <span class="wk-block-slots" id="wkAmSlotsMeta">Checking slots...</span>
                                </button>
                                <button type="button" class="wk-block-card" id="wkBlockAfternoon" data-block="afternoon" onclick="selectWalkinTimeBlock('afternoon')">
                                    <span class="wk-block-title">Afternoon Block</span>
                                    <span class="wk-block-hours">1:00 PM – 5:00 PM</span>
                                    <span class="wk-block-slots" id="wkPmSlotsMeta">Checking slots...</span>
                                </button>
                            </div>
                        </div>

                        <div id="wkQuotaCard" class="wk-quota-card">
                            <div class="wk-quota-main">
                                <span class="wk-quota-label">Department Same-Day Availability</span>
                                <strong id="wkQuotaHeadline">Checking slot allocation...</strong>
                            </div>
                            <div class="wk-quota-meta" id="wkQuotaDetail"></div>
                        </div>

                        <div id="wkDuplicateAlert" class="wk-dup-alert" role="alert" hidden></div>
                    </section>

                    <!-- STEP 3: Direct Triage Encoding & Immediate Confirmation -->
                    <section id="walkinStep3" class="wk-step-pane" hidden>
                        <div class="wk-patient-strip" id="wkStep3Summary"></div>

                        <div class="form-group-clean">
                            <label>Priority Category <span class="walkin-req" aria-hidden="true">*</span></label>
                            <div class="wk-pill-group" id="wkPriorityGroup" role="radiogroup" aria-label="Priority category">
                                <button type="button" class="wk-pill-btn is-selected" data-priority="Regular" onclick="selectWalkinPriority('Regular')">Regular</button>
                                <button type="button" class="wk-pill-btn" data-priority="Senior Citizen" onclick="selectWalkinPriority('Senior Citizen')">Senior Citizen</button>
                                <button type="button" class="wk-pill-btn" data-priority="PWD" onclick="selectWalkinPriority('PWD')">PWD</button>
                                <button type="button" class="wk-pill-btn" data-priority="Pregnant" onclick="selectWalkinPriority('Pregnant')">Pregnant</button>
                            </div>
                        </div>

                        <div class="settings-grid-2col">
                            <div class="form-group-clean">
                                <label for="walkinDoctor">Attending Physician <span class="walkin-req" aria-hidden="true">*</span></label>
                                <select id="walkinDoctor" class="form-control-clean" aria-describedby="walkinDoctorError">
                                    <option value="">Select attending physician</option>
                                </select>
                                <p class="walkin-error" id="walkinDoctorError"></p>
                            </div>
                            <div class="form-group-clean">
                                <label>Direct Queue Status</label>
                                <div class="wk-pill-group wk-status-pills" id="wkStatusGroup" role="radiogroup" aria-label="Initial queue status">
                                    <button type="button" class="wk-pill-btn is-selected" data-status="confirmed" onclick="selectWalkinStatus('confirmed')">Confirmed</button>
                                    <button type="button" class="wk-pill-btn" data-status="arrived" onclick="selectWalkinStatus('arrived')">In Clinic</button>
                                </div>
                                <p class="walkin-hint">Bypasses "For Approval" immediately.</p>
                            </div>
                        </div>

                        <div class="form-group-clean">
                            <label for="walkinComplaint">Chief Complaint / Triage Notes <span class="walkin-req" aria-hidden="true">*</span></label>
                            <textarea id="walkinComplaint" class="form-control-clean" rows="3" placeholder="Primary symptoms, vitals note, or reason for OPD visit" aria-describedby="walkinComplaintError"></textarea>
                            <p class="walkin-error" id="walkinComplaintError"></p>
                        </div>
                    </section>
                </form>
            </div>
            <div class="clean-modal-footer wk-modal-footer">
                <button type="button" class="btn-clean outline" id="walkinBackBtn" onclick="handleWalkinBackAction()">Cancel</button>
                <button type="button" class="btn-clean primary" id="walkinSubmitBtn" onclick="handleWalkinPrimaryAction()">Continue</button>
            </div>
        </div>
    </div>

    <!-- ── MODAL 3B: Printable Digital Queue / Claim Slip ── -->
    <div id="walkinSlipModal" class="clean-modal-backdrop" role="presentation">
        <div class="clean-modal-box wk-slip-modal-box" role="dialog" aria-modal="true" aria-labelledby="wkSlipTitle">
            <div class="clean-modal-header">
                <div>
                    <h3 id="wkSlipTitle">Digital Queue Slip</h3>
                    <p class="walkin-modal-sub">Hand over or print this claim slip for the walk-in patient</p>
                </div>
                <button type="button" class="clean-modal-close" onclick="closeWalkinSlipModal()" aria-label="Close queue slip">&times;</button>
            </div>
            <div class="clean-modal-body" id="wkSlipContent"></div>
            <div class="clean-modal-footer">
                <button type="button" class="btn-clean outline" onclick="printWalkinQueueSlip()">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                    Print Queue Slip
                </button>
                <button type="button" class="btn-clean primary" onclick="closeWalkinSlipModal()">Done</button>
            </div>
        </div>
    </div>

    <!-- ── MODAL 4: Doctors Status ── -->
    <div id="doctorStatusModal" class="clean-modal-backdrop">
        <div class="clean-modal-box" style="max-width: 500px;">
            <div class="clean-modal-header">
                <div>
                    <h3>Doctors Status</h3>
                    <p style="font-size:0.78rem; color:#64748b; margin-top:2px;">Update real-time physician availability</p>
                </div>
                <button type="button" class="clean-modal-close" onclick="closeDoctorStatusModal()">&times;</button>
            </div>
            <div class="clean-modal-body" id="doctorStatusList"></div>
            <div class="clean-modal-footer">
                <button type="button" class="btn-clean outline" onclick="closeDoctorStatusModal()">Done</button>
            </div>
        </div>
    </div>

    <!-- ── MODAL 5: Transfer Patient Department Modal ── -->
    <div id="transferPatientModal" class="clean-modal-backdrop">
        <div class="clean-modal-box" style="max-width: 520px;">
            <div class="clean-modal-header">
                <div>
                    <h3>Transfer Patient</h3>
                    <p style="font-size:0.78rem; color:#64748b; margin-top:2px;">Route patient appointment to another clinical department</p>
                </div>
                <button type="button" class="clean-modal-close" onclick="closeTransferModal()">&times;</button>
            </div>
            <div class="clean-modal-body" style="display:flex; flex-direction:column; gap:1.05rem;">
                <input type="hidden" id="transferPatientId">

                <!-- Patient Snapshot Card -->
                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:0.85rem 1rem; display:flex; justify-content:space-between; align-items:center; gap:10px;">
                    <div>
                        <div id="transferPatientName" style="font-weight:700; color:#0f172a; font-size:0.95rem;">Patient Name</div>
                        <div id="transferPatientMeta" style="font-size:0.78rem; color:#64748b; margin-top:2px;">PT-2026-XXX</div>
                    </div>
                    <span id="transferCurrentDeptBadge" class="table-dept-tag">General Medical</span>
                </div>

                <!-- Chief Complaint Display -->
                <div class="form-group-clean">
                    <label style="font-size:0.76rem; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:4px; display:block;">
                        Reported Chief Complaint
                    </label>
                    <div id="transferComplaintText" style="background:#ffffff; border:1.5px solid #e2e8f0; border-radius:8px; padding:0.85rem 1rem; font-size:0.88rem; color:#0f172a; line-height:1.45; min-height:52px; white-space:pre-wrap;">
                        No complaint specified.
                    </div>
                </div>

                <!-- Receiving Department Selector -->
                <div class="form-group-clean">
                    <label for="transferDepartmentSelect" style="font-size:0.76rem; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:4px; display:block;">
                        Transfer to Department <span style="color:#e11d48;">*</span>
                    </label>
                    <select id="transferDepartmentSelect" class="form-control-clean" style="font-size:0.88rem; font-weight:600; padding:8px 12px; height:42px; border-radius:8px; border:1.5px solid #cbd5e1; width:100%; background:#ffffff;">
                        <option value="General Medical">General Medical</option>
                        <option value="Neurology">Neurology</option>
                        <option value="Psychiatry">Psychiatry</option>
                    </select>
                    <p style="font-size:0.74rem; color:#64748b; margin-top:5px; line-height:1.35;">
                        Use this when a patient selected the wrong clinic or is unsure which department fits their concern. The current record will be marked as Transferred and a new request will be routed to the selected department.
                    </p>
                </div>
            </div>
            <div class="clean-modal-footer">
                <button type="button" class="btn-clean outline" onclick="closeTransferModal()">Cancel</button>
                <button type="button" class="btn-clean primary" id="btnConfirmTransfer" onclick="submitTransferPatient()">
                    Transfer Patient
                </button>
            </div>
        </div>
    </div>

    <!-- Staff Batch Doctor Schedule Modal -->
    <div id="staffBatchScheduleModal" class="clean-modal-backdrop" role="presentation" onclick="if(event.target===this) closeStaffBatchScheduleModal()">
        <div class="clean-modal-box" style="max-width:660px;" role="dialog" aria-modal="true" aria-labelledby="staffBatchModalTitle">
            <div class="clean-modal-header">
                <div>
                    <h3 id="staffBatchModalTitle">Doctor Schedule Batch Manager</h3>
                    <p style="font-size:12px;color:#64748b;margin-top:2px;">Assign date-range or single-day clinic schedules and review upcoming dates</p>
                </div>
                <button type="button" class="clean-modal-close" onclick="closeStaffBatchScheduleModal()" aria-label="Close modal">&times;</button>
            </div>
            <div class="clean-modal-body" style="display:flex;flex-direction:column;gap:14px;max-height:74vh;overflow-y:auto;">
                <div class="sched-batch-box">
                    <div class="form-group-clean" style="margin-bottom:10px;">
                        <label for="stSchedDoctorSelect" style="font-size:12px;font-weight:600;color:#334155;">Department Physician</label>
                        <select id="stSchedDoctorSelect" class="form-control-clean" style="height:36px;font-size:13px;" onchange="onStaffBatchDoctorChange()">
                            <option value="">Select department physician...</option>
                        </select>
                    </div>

                    <input type="hidden" id="stSchedMode" value="range">
                    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
                        <span style="font-size:12px;font-weight:600;color:#334155;">Schedule Pattern</span>
                        <div class="sched-mode-seg" role="tablist" aria-label="Schedule mode">
                            <button type="button" id="stModeRangeBtn" class="sched-mode-btn is-active" onclick="setStaffBatchMode('range')">Date Range (Days / Weeks)</button>
                            <button type="button" id="stModeSingleBtn" class="sched-mode-btn" onclick="setStaffBatchMode('single')">Single Date</button>
                        </div>
                    </div>

                    <div id="stRangeFieldsWrap">
                        <div class="sched-range-grid">
                            <div class="form-group-clean" style="margin:0;">
                                <label for="stDateFrom" style="font-size:12px;font-weight:600;color:#475569;">Start Date</label>
                                <input type="date" id="stDateFrom" class="form-control-clean" style="height:36px;font-size:13px;" onchange="updateStaffBatchPreview()">
                            </div>
                            <div class="form-group-clean" style="margin:0;">
                                <label for="stDateTo" style="font-size:12px;font-weight:600;color:#475569;">End Date</label>
                                <input type="date" id="stDateTo" class="form-control-clean" style="height:36px;font-size:13px;" onchange="updateStaffBatchPreview()">
                            </div>
                        </div>
                        <div class="sched-quick-chips">
                            <button type="button" class="sched-quick-chip" onclick="applyStaffBatchDuration(7)">+1 Week</button>
                            <button type="button" class="sched-quick-chip" onclick="applyStaffBatchDuration(14)">+2 Weeks</button>
                            <button type="button" class="sched-quick-chip" onclick="applyStaffBatchDuration(30)">+1 Month</button>
                        </div>
                        <div style="margin-top:10px;">
                            <span style="display:block;font-size:12px;font-weight:600;color:#475569;">Active Days of Week</span>
                            <div id="stDowGrid" class="sched-dow-grid">
                                <label class="sched-dow-pill"><input type="checkbox" value="mon" checked onchange="updateStaffBatchPreview()"><span>Mon</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="tue" checked onchange="updateStaffBatchPreview()"><span>Tue</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="wed" checked onchange="updateStaffBatchPreview()"><span>Wed</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="thu" checked onchange="updateStaffBatchPreview()"><span>Thu</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="fri" checked onchange="updateStaffBatchPreview()"><span>Fri</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="sat" onchange="updateStaffBatchPreview()"><span>Sat</span></label>
                                <label class="sched-dow-pill"><input type="checkbox" value="sun" onchange="updateStaffBatchPreview()"><span>Sun</span></label>
                            </div>
                        </div>
                    </div>

                    <div id="stSingleFieldWrap" style="display:none;">
                        <div class="form-group-clean" style="margin:0;">
                            <label for="stSingleDate" style="font-size:12px;font-weight:600;color:#475569;">Schedule Date</label>
                            <input type="date" id="stSingleDate" class="form-control-clean" style="height:36px;font-size:13px;" onchange="updateStaffBatchPreview()">
                        </div>
                    </div>

                    <div class="sched-range-grid">
                        <div class="form-group-clean" style="margin:0;">
                            <label for="stShiftPreset" style="font-size:12px;font-weight:600;color:#475569;">Shift / Time</label>
                            <select id="stShiftPreset" class="form-control-clean" style="height:36px;font-size:13px;">
                                <option value="whole_day">Whole Day (8:00 AM - 5:00 PM)</option>
                                <option value="morning">Morning (8:00 AM - 12:00 PM)</option>
                                <option value="afternoon">Afternoon (1:00 PM - 5:00 PM)</option>
                            </select>
                        </div>
                        <div class="form-group-clean" style="margin:0;">
                            <label for="stSlotLimit" style="font-size:12px;font-weight:600;color:#475569;">Slot Limit / Day</label>
                            <input type="number" id="stSlotLimit" class="form-control-clean" style="height:36px;font-size:13px;" min="1" max="100" value="20">
                        </div>
                    </div>

                    <div id="stSchedPreview" class="sched-preview-strip is-muted">Select Start and End dates to preview scheduled clinic days.</div>
                </div>

                <div class="sched-dates-panel">
                    <div class="sched-dates-head">
                        <span class="sched-dates-head-title" id="stDatesCountLabel">Active Upcoming Schedules</span>
                        <button type="button" class="sched-del-btn" onclick="clearStaffBatchUpcoming()">Clear Upcoming</button>
                    </div>
                    <div class="sched-dates-scroll">
                        <table class="sched-dates-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Day</th>
                                    <th>Shift &amp; Hours</th>
                                    <th>Slots Left</th>
                                    <th style="text-align:right;">Action</th>
                                </tr>
                            </thead>
                            <tbody id="stSchedDatesTbody">
                                <tr><td colspan="5" style="text-align:center;color:#64748b;padding:18px;">Select a physician to view scheduled dates.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="clean-modal-footer" style="display:flex;align-items:center;justify-content:flex-end;gap:10px;padding:14px 20px;border-top:1px solid #f1f5f9;">
                <button type="button" class="btn-clean outline" onclick="closeStaffBatchScheduleModal()">Close</button>
                <button type="button" id="btnSubmitStaffBatch" class="btn-clean primary" style="height:36px;" onclick="submitStaffBatchSchedule()">Save Schedule Batch</button>
            </div>
        </div>
    </div>

    <!-- Schedule Availability & Patient Call Assist Modal -->
    <div id="scheduleAssistModal" class="clean-modal-backdrop" role="presentation">
        <div class="clean-modal-box sa-modal-box" role="dialog" aria-modal="true" aria-labelledby="saModalTitle">
            <div class="clean-modal-header">
                <div class="sa-modal-heading">
                    <h3 id="saModalTitle">Schedule Availability &amp; Patient Call Assist</h3>
                    <p id="saModalSubtitle" class="sa-modal-sub">Verify doctor time slots or call the patient to coordinate an available schedule</p>
                </div>
                <button type="button" class="clean-modal-close" onclick="closeScheduleAssistModal()" aria-label="Close schedule assist modal">&times;</button>
            </div>
            <div class="clean-modal-body sa-modal-body">
                <input type="hidden" id="saPatientId">

                <!-- Patient Request & Call Bar -->
                <div id="saCallAlertBox" class="sa-call-bar">
                    <div class="sa-call-bar-text">
                        <div id="saAlertTitle" class="sa-call-bar-title">Requested schedule</div>
                        <p id="saAlertCopy" class="sa-call-bar-copy"></p>
                    </div>
                    <a id="saPatientPhone" href="#" class="btn-clean outline sm sa-call-link">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        <span id="saPatientPhoneText">No phone on file</span>
                    </a>
                </div>

                <!-- Department Physicians & Time Blocks -->
                <div class="sa-dept-box">
                    <div class="sa-dept-box-head">
                        <span id="saDeptHeading">Department Physicians</span>
                        <span class="sa-clinic-days-pill">Clinic Days: Mon – Sat</span>
                    </div>
                    <div id="saDeptAvailabilityList" class="sa-dept-list"></div>
                </div>

                <!-- Schedule & Attending Physician -->
                <div class="sa-form-section">
                    <div class="sa-form-grid">
                        <div class="form-group-clean">
                            <label for="saApptDate">Appointment Date <span class="sa-req" aria-hidden="true">*</span></label>
                            <input type="date" id="saApptDate" class="form-control-clean" min="<?= date('Y-m-d') ?>" onchange="refreshScheduleAssistOptions()">
                        </div>
                        <div class="form-group-clean">
                            <label for="saTimeSlot">Time Block <span class="sa-req" aria-hidden="true">*</span></label>
                            <select id="saTimeSlot" class="form-control-clean" onchange="refreshScheduleAssistOptions()">
                                <option value="Morning (8:00 AM - 12:00 PM)">Morning (8:00 AM – 12:00 PM)</option>
                                <option value="Afternoon (1:00 PM - 5:00 PM)">Afternoon (1:00 PM – 5:00 PM)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group-clean">
                        <label for="saDoctorSelect">Attending Physician <span class="sa-req" aria-hidden="true">*</span></label>
                        <select id="saDoctorSelect" class="form-control-clean" onchange="refreshScheduleAssistOptions(this.value)">
                            <option value="">Select available physician...</option>
                        </select>
                        <p id="saDoctorSlotHint" class="sa-slot-hint" role="status" aria-live="polite"></p>
                    </div>
                </div>

                <!-- Teleconsultation Session Details (shown only for Teleconsultation patients) -->
                <div id="saTeleconsultSection" class="sa-teleconsult-box" style="display:none;">
                    <div class="sa-teleconsult-title">Teleconsultation Session Details</div>
                    <div class="sa-form-grid">
                        <div class="form-group-clean">
                            <label for="saTeleconsultPlatform">Consultation Channel <span class="sa-req" aria-hidden="true">*</span></label>
                            <select id="saTeleconsultPlatform" class="form-control-clean" onchange="toggleSaTeleconsultLinkField()">
                                <option value="Google Meet">Google Meet</option>
                                <option value="Zoom">Zoom</option>
                                <option value="Phone / Viber Call">Phone / Viber Call</option>
                                <option value="Facebook Messenger">Facebook Messenger</option>
                            </select>
                        </div>
                        <div class="form-group-clean" id="saTeleconsultLinkWrap">
                            <label for="saTeleconsultLink">Meeting Link <span class="sa-optional">(https://...)</span></label>
                            <input type="url" id="saTeleconsultLink" class="form-control-clean" placeholder="https://meet.google.com/xxx-xxxx-xxx" maxlength="500">
                        </div>
                    </div>
                    <div class="form-group-clean">
                        <label for="saTeleconsultNotes">Patient Instructions <span class="sa-optional">(Optional)</span></label>
                        <input type="text" id="saTeleconsultNotes" class="form-control-clean" placeholder="e.g., Join 5 mins early and keep your previous prescription ready" maxlength="255">
                    </div>
                </div>
            </div>
            <div class="clean-modal-footer">
                <button type="button" class="btn-clean outline" onclick="closeScheduleAssistModal()">Cancel</button>
                <button type="button" class="btn-clean primary" id="btnSaSaveApprove" onclick="submitScheduleAssist()">Save &amp; Approve</button>
            </div>
        </div>
    </div>

    <!-- Staff Change Password Modal -->
    <div id="staffChangePasswordModal" class="clean-modal-backdrop" role="presentation">
        <div class="clean-modal-box" role="dialog" aria-modal="true" aria-labelledby="staffChangePassTitle" style="max-width: 460px;">
            <div class="clean-modal-header">
                <div>
                    <h3 id="staffChangePassTitle">Change Password</h3>
                    <p style="font-size:0.8rem; color:#64748b; margin-top:2px;">Update your medical staff account password.</p>
                </div>
                <button type="button" class="clean-modal-close" onclick="closeStaffChangePasswordModal()" aria-label="Close change password modal">&times;</button>
            </div>
            <form id="staffChangePasswordForm" onsubmit="event.preventDefault(); submitStaffChangePassword();">
                <div class="clean-modal-body" style="gap:0.95rem;">
                    <div class="form-group-clean" style="margin:0;">
                        <label for="staffCurrentPass">Current Password <span style="color:#e11d48;">*</span></label>
                        <div class="staff-pw-wrap">
                            <input type="password" id="staffCurrentPass" class="form-control-clean" autocomplete="current-password" placeholder="Enter current password" required>
                            <button type="button" class="staff-pw-eye" onclick="toggleStaffPwVisibility('staffCurrentPass')" aria-label="Toggle current password visibility">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                    </div>
                    <div class="form-group-clean" style="margin:0;">
                        <label for="staffNewPass">New Password <span style="color:#e11d48;">*</span></label>
                        <div class="staff-pw-wrap">
                            <input type="password" id="staffNewPass" class="form-control-clean" autocomplete="new-password" placeholder="Min. 8 chars (A-z, 0-9, symbol)" minlength="8" oninput="updateStaffPassPolicy(this.value)" required>
                            <button type="button" class="staff-pw-eye" onclick="toggleStaffPwVisibility('staffNewPass')" aria-label="Toggle new password visibility">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                        <div class="pw-strength-wrap" id="staffPwStrength" data-level="0">
                            <div class="pw-strength-head">
                                <span class="pw-strength-caption">Password strength</span>
                                <span class="pw-strength-label" id="staffPwStrengthLabel" aria-live="polite">
                                    <svg class="pw-strength-check" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                                    <span id="staffPwStrengthText"></span>
                                </span>
                            </div>
                            <div class="pw-strength-bars" aria-hidden="true">
                                <span class="pw-strength-seg"></span>
                                <span class="pw-strength-seg"></span>
                                <span class="pw-strength-seg"></span>
                                <span class="pw-strength-seg"></span>
                            </div>
                        </div>
                        <div class="pw-policy-list" id="staffPwPolicyList">
                            <span class="pw-rule" data-rule="len">8+ chars</span>
                            <span class="pw-rule" data-rule="upper">Uppercase</span>
                            <span class="pw-rule" data-rule="lower">Lowercase</span>
                            <span class="pw-rule" data-rule="num">Number</span>
                            <span class="pw-rule" data-rule="sym">Symbol</span>
                        </div>
                    </div>
                    <div class="form-group-clean" style="margin:0;">
                        <label for="staffConfirmPass">Confirm New Password <span style="color:#e11d48;">*</span></label>
                        <div class="staff-pw-wrap">
                            <input type="password" id="staffConfirmPass" class="form-control-clean" autocomplete="new-password" placeholder="Re-enter new password" minlength="8" required>
                            <button type="button" class="staff-pw-eye" onclick="toggleStaffPwVisibility('staffConfirmPass')" aria-label="Toggle confirm password visibility">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="clean-modal-footer">
                    <button type="button" class="btn-clean outline" onclick="closeStaffChangePasswordModal()">Cancel</button>
                    <button type="submit" id="btnSubmitStaffPass" class="btn-clean primary">Update Password</button>
                </div>
            </form>
        </div>
    </div>

    <div id="staffConfirmModal" class="clean-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="staffConfirmTitle">
        <div class="clean-modal-box confirm-modal-box">
            <div class="clean-modal-header">
                <h3 id="staffConfirmTitle">Confirm</h3>
                <button type="button" class="clean-modal-close" id="staffConfirmClose" aria-label="Close">&times;</button>
            </div>
            <div class="clean-modal-body">
                <p id="staffConfirmMessage" class="confirm-modal-copy"></p>
            </div>
            <div class="clean-modal-footer">
                <button type="button" class="btn-clean outline" id="staffConfirmCancel">Keep visit</button>
                <button type="button" class="btn-clean danger-outline" id="staffConfirmOk">Confirm</button>
            </div>
        </div>
    </div>

    <!-- Walk-in Soft-Delete Cancellation Modal -->
    <div id="walkinCancelModal" class="clean-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="walkinCancelTitle" onclick="if(event.target===this) closeCancelWalkinModal()">
        <div class="clean-modal-box walkin-cancel-modal-box">
            <div class="clean-modal-header">
                <div>
                    <h3 id="walkinCancelTitle">Cancel Walk-in Visit</h3>
                    <p id="walkinCancelSubtitle" class="walkin-cancel-subtitle">Select or enter a brief reason before cancelling this visit.</p>
                </div>
                <button type="button" class="clean-modal-close" onclick="closeCancelWalkinModal()" aria-label="Close cancel visit modal">&times;</button>
            </div>
            <form id="walkinCancelForm" onsubmit="event.preventDefault(); submitCancelWalkinVisit();">
                <div class="clean-modal-body" style="display:flex; flex-direction:column; gap:12px;">
                    <input type="hidden" id="walkinCancelPatientId">
                    <input type="hidden" id="walkinCancelRefLabel">
                    <div class="form-group-clean">
                        <label for="walkinCancelReasonSelect">Cancellation Reason <span style="color:#b91c1c;">*</span></label>
                        <select id="walkinCancelReasonSelect" class="form-control-clean" onchange="syncWalkinCancelReasonUi()">
                            <option value="">Select a reason...</option>
                            <option value="Patient left before consultation">Patient left before consultation</option>
                            <option value="Duplicate walk-in registration">Duplicate walk-in registration</option>
                            <option value="Wrong department / re-routed">Wrong department / re-routed</option>
                            <option value="Patient requested cancellation">Patient requested cancellation</option>
                            <option value="Doctor unavailable / clinic closed">Doctor unavailable / clinic closed</option>
                            <option value="Other">Other (specify below)</option>
                        </select>
                    </div>
                    <div class="form-group-clean">
                        <label for="walkinCancelReasonText" id="walkinCancelReasonTextLabel">Brief Details / Custom Reason</label>
                        <textarea id="walkinCancelReasonText" class="form-control-clean" rows="2" maxlength="255" placeholder="Enter a brief reason for the audit log..." oninput="syncWalkinCancelReasonUi()"></textarea>
                    </div>
                    <p id="walkinCancelError" class="walkin-cancel-error" role="alert" style="display:none;"></p>
                    <p class="walkin-cancel-audit-note">This visit will be marked as <strong>Cancelled</strong> with a timestamp and reason, and retained in historical logs and reports.</p>
                </div>
                <div class="clean-modal-footer">
                    <button type="button" class="btn-clean outline" onclick="closeCancelWalkinModal()">Keep Visit</button>
                    <button type="submit" class="btn-clean danger-outline btn-cancel-visit" id="btnConfirmWalkinCancel">Cancel Visit</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Follow-up Schedule / Reschedule Modal -->
    <div id="followUpScheduleModal" class="clean-modal-backdrop" role="presentation">
        <div class="clean-modal-box" role="dialog" aria-modal="true" aria-labelledby="fuModalTitle" style="max-width: 500px;">
            <div class="clean-modal-header">
                <div>
                    <h3 id="fuModalTitle">Schedule Follow-up</h3>
                    <p id="fuModalSubtitle" style="font-size:0.78rem; color:#64748b; margin-top:2px;">Set or update a patient's return consultation date and instructions.</p>
                </div>
                <button type="button" class="clean-modal-close" onclick="closeFollowUpScheduleModal()" aria-label="Close follow-up modal">&times;</button>
            </div>
            <form id="followUpScheduleForm" onsubmit="event.preventDefault(); submitFollowUpSchedule();">
                <div class="clean-modal-body" style="display:flex; flex-direction:column; gap:14px;">
                    <input type="hidden" id="fuModalPatientId">
                    <div class="form-group-clean" id="fuModalPatientSelectWrap">
                        <label for="fuModalPatientSelect">Patient Record <span style="color:#e11d48;">*</span></label>
                        <select id="fuModalPatientSelect" class="form-control-clean">
                            <option value="">Select completed patient visit...</option>
                        </select>
                    </div>
                    <div id="fuModalPatientSummary" class="fu-modal-patient-chip" style="display:none;"></div>
                    <div class="settings-grid-2col">
                        <div class="form-group-clean">
                            <label for="fuModalDate">Follow-up Date <span style="color:#e11d48;">*</span></label>
                            <input type="date" id="fuModalDate" class="form-control-clean" min="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="form-group-clean">
                            <label for="fuModalMode">Consultation Mode <span style="color:#e11d48;">*</span></label>
                            <select id="fuModalMode" class="form-control-clean" required>
                                <option value="Face-to-Face">Face-to-Face</option>
                                <option value="Teleconsultation">Teleconsultation</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group-clean">
                        <label for="fuModalDoctor">Attending Physician</label>
                        <select id="fuModalDoctor" class="form-control-clean">
                            <option value="">Keep current physician</option>
                        </select>
                    </div>
                    <div class="form-group-clean">
                        <label for="fuModalNotes">Follow-up Reason / Instructions</label>
                        <input type="text" id="fuModalNotes" class="form-control-clean" maxlength="500" placeholder="e.g. BP recheck, lab review, medication adjustment">
                    </div>
                </div>
                <div class="clean-modal-footer">
                    <button type="button" class="btn-clean outline" onclick="closeFollowUpScheduleModal()">Cancel</button>
                    <button type="submit" class="btn-clean primary" id="btnSubmitFollowUpModal">Save Follow-up</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Standardized SMS Reminder Preview & Send Modal -->
    <div id="smsReminderPreviewModal" class="clean-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="smsPreviewTitle" onclick="if(event.target===this) closeSmsReminderModal()">
        <div class="clean-modal-box" style="max-width:540px;">
            <div class="clean-modal-header">
                <div>
                    <h3 id="smsPreviewTitle">Preview &amp; Send SMS Reminder</h3>
                    <p style="font-size:0.78rem; color:#64748b; margin-top:2px;">Review or lightly customize the official MMWGH reminder message before dispatch.</p>
                </div>
                <button type="button" class="clean-modal-close" onclick="closeSmsReminderModal()" aria-label="Close SMS preview modal">&times;</button>
            </div>
            <div class="clean-modal-body" style="display:flex; flex-direction:column; gap:14px;">
                <input type="hidden" id="smsPreviewApptId">
                <div class="sms-preview-meta-grid">
                    <div class="sms-preview-meta-item">
                        <span class="sms-preview-meta-lbl">Patient</span>
                        <span class="sms-preview-meta-val" id="smsPreviewPatient">—</span>
                    </div>
                    <div class="sms-preview-meta-item">
                        <span class="sms-preview-meta-lbl">Mobile Number</span>
                        <span class="sms-preview-meta-val sms-mono" id="smsPreviewMobile">—</span>
                    </div>
                    <div class="sms-preview-meta-item">
                        <span class="sms-preview-meta-lbl">Department &amp; Ref</span>
                        <span class="sms-preview-meta-val sms-mono" id="smsPreviewDeptRef">—</span>
                    </div>
                    <div class="sms-preview-meta-item">
                        <span class="sms-preview-meta-lbl">Visit Schedule</span>
                        <span class="sms-preview-meta-val sms-mono" id="smsPreviewSchedule">—</span>
                    </div>
                </div>
                <div id="smsPreviewGuardianNote" class="sms-guardian-note" style="display:none;"></div>
                <div class="form-group-clean">
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                        <label for="smsPreviewMessageBody">MMWGH Reminder Message</label>
                        <button type="button" class="sms-reset-tpl-btn" onclick="resetSmsPreviewTemplate()">Reset Template</button>
                    </div>
                    <textarea id="smsPreviewMessageBody" class="form-control-clean" rows="4" maxlength="600" oninput="syncSmsPreviewCharCount()"></textarea>
                    <div class="sms-char-row">
                        <span id="smsPreviewGatewayHint">Gateway: Ready (Simulation / Outbox Mode)</span>
                        <span id="smsPreviewCharCount" class="sms-mono">0 / 160 chars (1 SMS)</span>
                    </div>
                </div>
            </div>
            <div class="clean-modal-footer" style="justify-content:space-between; flex-wrap:wrap; gap:8px;">
                <a id="smsPreviewNativeLink" href="#" class="btn-clean outline sm" style="text-decoration:none; display:inline-flex; align-items:center; gap:5px;">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                    <span>Open in Phone SMS</span>
                </a>
                <div style="display:inline-flex; align-items:center; gap:8px;">
                    <button type="button" class="btn-clean outline" onclick="closeSmsReminderModal()">Cancel</button>
                    <button type="button" class="btn-clean primary" id="btnConfirmSendSmsModal" onclick="confirmSendSmsFromModal()">Send Reminder</button>
                </div>
            </div>
        </div>
    </div>

    <div id="cleanToast" class="toast-clean" role="status" aria-live="polite"></div>

    <script>
        window.STAFF_DEPT = <?= json_encode($deptLabel) ?>;
        window.STAFF_USER_ID = <?= json_encode($userId) ?>;
        window.STAFF_FIRST_NAME = <?= json_encode($firstName) ?>;
    </script>
    <script defer src="<?= assetUrl('/sdn/public/js/avatar-cropper.js') ?>"></script>
    <script defer src="<?= assetUrl('/sdn/public/js/patient-slip.js') ?>"></script>
    <script defer src="<?= assetUrl('/sdn/public/js/spreadsheet-export.js') ?>"></script>
    <script defer src="<?= assetUrl('/sdn/public/js/live-sync.js') ?>"></script>
    <script defer src="<?= assetUrl('/sdn/public/js/staff-dashboard-clean.js') ?>"></script>
    <script defer src="<?= assetUrl('/sdn/public/js/search-no-retain.js') ?>"></script>
</body>
</html>
