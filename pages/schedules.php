<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$isPatientLoggedIn = !empty($_SESSION['patient_logged_in']) && (!empty($_SESSION['patient_id']) || !empty($_SESSION['patient_email']));
require_once __DIR__ . '/../api/config/assets.php';
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Hospital Schedule | MMWGH</title>
    <link rel="icon" type="image/png" href="/sdn/public/assets/mmwgh_logo.png" />
    <link rel="apple-touch-icon" href="/sdn/public/assets/mmwgh_logo.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Figtree:wght@500;600;700;800&family=Noto+Sans:wght@400;500;600;700&display=swap"
      rel="stylesheet"
    />

    <style>
      :root {
        --color-bg: #f1f6f3;
        --color-surface: #ffffff;
        --color-surface-subtle: #f8fbf9;
        --color-text: #0f2417;
        --color-text-muted: #47584e;
        --color-text-faint: #64748b;
        --color-hairline: #d6e3da;
        --color-grid-line: #dce5df;
        --color-accent: #15803d;
        --color-accent-dark: #14532d;
        --color-accent-soft: #e7f6ec;
        --color-hover: rgba(21, 128, 61, 0.08);

        /* Unavailable / Past muted tones */
        --color-gray-cell: #eef2f0;
        --color-gray-outside: #f6f8f7;
        --color-gray-text: #7c8b82;

        /* Department semantic palette (WCAG AA >= 4.5:1 on solid bars & soft pills) */
        --dept-general: #0f7a58;
        --dept-general-soft: #ecfdf5;
        --dept-general-border: #a7f3d0;
        --dept-neuro: #1d5fa7;
        --dept-neuro-soft: #eff6ff;
        --dept-neuro-border: #bfdbfe;
        --dept-psych: #6d3ab8;
        --dept-psych-soft: #f5f3ff;
        --dept-psych-border: #ddd6fe;

        --font-heading: 'Figtree', 'Segoe UI', sans-serif;
        --font-sans: 'Noto Sans', 'Segoe UI', sans-serif;
        --shadow-card: 0 1px 3px rgba(15, 36, 23, 0.04), 0 14px 34px rgba(15, 36, 23, 0.06);
        --shadow-popover: 0 18px 42px rgba(15, 23, 42, 0.16), 0 4px 12px rgba(15, 36, 23, 0.08);
        --radius: 16px;
      }

      *, *::before, *::after {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
      }

      body, body * { caret-color: transparent; }
      input, textarea, select, [contenteditable="true"] { caret-color: auto; }

      html, body {
        min-height: 100%;
        background-color: var(--color-bg);
        color: var(--color-text);
        font-family: var(--font-sans);
        font-size: 16px;
        line-height: 1.5;
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
      }

      body {
        display: flex;
        flex-direction: column;
        min-height: 100dvh;
      }

      /* ── Top Header ── */
      .sched-header {
        position: sticky;
        top: 0;
        z-index: 30;
        box-shadow: 0 4px 18px rgba(15, 36, 23, 0.07);
      }

      .sched-header-top {
        background: linear-gradient(90deg, #25ba50 0%, #7ed957 50%, #047023 100%);
      }

      .sched-header-top-inner {
        max-width: 1260px;
        margin: 0 auto;
        padding: 15px 24px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
      }

      .sched-header-left {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
      }

      .sched-header-badge {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 6px 13px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.24);
        color: #ffffff;
        font-size: 0.78rem;
        font-weight: 600;
        white-space: nowrap;
        flex-shrink: 0;
      }

      .sched-header-badge-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #86efac;
        flex-shrink: 0;
      }

      .btn-home {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        border-radius: 12px;
        border: 1px solid rgba(255, 255, 255, 0.28);
        background: rgba(255, 255, 255, 0.14);
        color: #ffffff;
        text-decoration: none;
        transition: background-color 0.15s ease, border-color 0.15s ease, transform 0.12s ease;
        flex-shrink: 0;
      }

      .btn-home:hover {
        background-color: rgba(255, 255, 255, 0.24);
        border-color: rgba(255, 255, 255, 0.5);
      }

      .btn-home:focus-visible {
        outline: 2px solid #ffffff;
        outline-offset: 2px;
      }

      .btn-back-portal {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        min-height: 44px;
        padding: 0 16px 0 13px;
        border-radius: 999px;
        border: 1px solid rgba(255, 255, 255, 0.42);
        background: rgba(255, 255, 255, 0.16);
        color: #ffffff;
        font-family: var(--font-sans);
        font-size: 0.875rem;
        font-weight: 600;
        text-decoration: none;
        white-space: nowrap;
        flex-shrink: 0;
        touch-action: manipulation;
        transition: background-color 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease, transform 0.12s ease;
      }

      .btn-back-portal svg {
        flex-shrink: 0;
        transition: transform 0.15s ease;
      }

      .btn-back-portal:hover {
        background-color: rgba(255, 255, 255, 0.26);
        border-color: rgba(255, 255, 255, 0.65);
        box-shadow: 0 4px 12px rgba(4, 38, 12, 0.2);
      }

      .btn-back-portal:hover svg {
        transform: translateX(-2px);
      }

      .btn-back-portal:active {
        transform: scale(0.98);
      }

      .btn-back-portal:focus-visible {
        outline: 2px solid #ffffff;
        outline-offset: 2px;
      }

      .sched-title {
        font-family: var(--font-heading);
        font-size: 1.42rem;
        font-weight: 800;
        color: #ffffff;
        line-height: 1.18;
        letter-spacing: -0.025em;
      }

      .sched-subtitle {
        font-size: 0.84rem;
        color: rgba(255, 255, 255, 0.88);
        margin-top: 2px;
        line-height: 1.35;
      }

      /* ── Filter Control Bar ── */
      .sched-filter-bar {
        background: #ffffff;
        border-bottom: 1px solid #d9e5dd;
      }

      .sched-filter-inner {
        max-width: 1260px;
        margin: 0 auto;
        padding: 10px 24px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
      }

      .dept-tabs-nav {
        min-width: 0;
        max-width: 100%;
      }

      .dept-tabs-track {
        display: inline-flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 4px;
        padding: 4px;
        background: #f1f6f3;
        border: 1px solid #dde8e0;
        border-radius: 12px;
      }

      .dept-tab {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        min-height: 36px;
        padding: 7px 14px;
        border: 1px solid transparent;
        border-radius: 9px;
        background: transparent;
        font-family: var(--font-sans);
        font-size: 0.84rem;
        font-weight: 600;
        color: #42564b;
        cursor: pointer;
        white-space: nowrap;
        transition: background-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
      }

      .dept-tab:hover {
        color: #0f2417;
        background: rgba(255, 255, 255, 0.72);
      }

      .dept-tab:focus-visible {
        outline: 2px solid var(--color-accent);
        outline-offset: 2px;
      }

      .dept-tab.active {
        color: #0f2417;
        background: #ffffff;
        border-color: #d6e4da;
        font-weight: 700;
        box-shadow: 0 1px 3px rgba(15, 36, 23, 0.08), 0 1px 2px rgba(15, 36, 23, 0.04);
      }

      .dept-tab.active[data-dept="General Medical"] { color: var(--dept-general); }
      .dept-tab.active[data-dept="Neurology"] { color: var(--dept-neuro); }
      .dept-tab.active[data-dept="Psychiatry"] { color: var(--dept-psych); }

      .dept-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        flex-shrink: 0;
      }

      .dot-general { background-color: var(--dept-general); }
      .dot-neuro { background-color: var(--dept-neuro); }
      .dot-psych { background-color: var(--dept-psych); }

      .sched-search-wrap {
        position: relative;
        display: flex;
        align-items: center;
        flex-shrink: 0;
      }

      .sched-search-icon {
        position: absolute;
        left: 13px;
        width: 16px;
        height: 16px;
        color: #64748b;
        pointer-events: none;
      }

      .sched-search-input {
        width: 290px;
        height: 44px;
        padding: 0 14px 0 38px;
        font-family: var(--font-sans);
        font-size: 0.875rem;
        color: var(--color-text);
        background: var(--color-surface-subtle);
        border: 1px solid #d5e2d9;
        border-radius: 11px;
        outline: none;
        transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
      }

      .sched-search-input:hover {
        border-color: #b7ccb9;
      }

      .sched-search-input:focus {
        border-color: var(--color-accent);
        background: #ffffff;
        box-shadow: 0 0 0 3px rgba(21, 128, 61, 0.14);
      }

      .sched-search-input::placeholder {
        color: #6b7d72;
      }

      /* ── Main Calendar Workspace ── */
      .sched-main {
        flex: 1 1 auto;
        width: 100%;
        max-width: 1260px;
        margin: 0 auto;
        padding: 22px 24px 36px;
        display: flex;
        flex-direction: column;
        gap: 14px;
      }

      .calendar-board {
        width: 100%;
        background: var(--color-surface);
        border: 1px solid var(--color-hairline);
        border-radius: var(--radius);
        box-shadow: var(--shadow-card);
        overflow: hidden;
      }

      /* Calendar Top Toolbar */
      .cal-toolbar {
        display: grid;
        grid-template-columns: 1fr auto 1fr;
        align-items: center;
        gap: 12px;
        padding: 15px 20px;
        background: var(--color-surface);
        border-bottom: 1px solid var(--color-hairline);
      }

      .cal-toolbar-left {
        display: flex;
        align-items: center;
        gap: 8px;
      }

      .cal-month-title {
        font-family: var(--font-heading);
        font-size: 1.32rem;
        font-weight: 800;
        color: var(--color-text);
        letter-spacing: -0.02em;
        text-align: center;
        font-variant-numeric: tabular-nums;
      }

      .cal-toolbar-right {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
      }

      .cal-btn {
        height: 40px;
        min-width: 40px;
        padding: 0 13px;
        border: 1px solid var(--color-hairline);
        border-radius: 10px;
        background: var(--color-surface);
        color: var(--color-text);
        font-family: var(--font-sans);
        font-size: 0.85rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        cursor: pointer;
        transition: background-color 0.15s ease, border-color 0.15s ease;
      }

      .cal-btn:hover:not(:disabled) {
        background: var(--color-hover);
        border-color: #b7dcc4;
      }

      .cal-btn:disabled {
        opacity: 0.4;
        cursor: not-allowed;
      }

      .cal-btn:focus-visible {
        outline: 2px solid var(--color-accent);
        outline-offset: 2px;
      }

      .cal-btn-today {
        color: var(--color-accent-dark);
        border-color: #b7dcc4;
        background: var(--color-accent-soft);
      }

      .cal-btn-today:hover {
        background: #d5eedd;
      }

      /* Legend & Guidance Bar */
      .cal-legend {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px 16px;
        padding: 10px 20px;
        background: var(--color-surface-subtle);
        border-bottom: 1px solid var(--color-hairline);
        font-size: 0.8rem;
        color: var(--color-text-muted);
      }

      .cal-legend-items {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
      }

      .legend-item {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-weight: 600;
      }

      .legend-swatch {
        width: 11px;
        height: 11px;
        border-radius: 3px;
        flex-shrink: 0;
      }

      .swatch-general { background: var(--dept-general); }
      .swatch-neuro { background: var(--dept-neuro); }
      .swatch-psych { background: var(--dept-psych); }
      .swatch-unavailable {
        background: var(--color-gray-cell);
        border: 1px solid #cbd5e1;
      }

      .cal-legend-hint {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.78rem;
        font-weight: 500;
        color: #47584e;
      }

      .cal-legend-hint svg {
        width: 14px;
        height: 14px;
        color: var(--color-accent);
        flex-shrink: 0;
      }

      /* Scroll wrapper */
      .cal-scroll-wrap {
        width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
      }

      .cal-grid-frame {
        min-width: 780px;
      }

      /* Weekday Header Bar */
      .cal-weekdays {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
        background: var(--color-accent);
        color: #ffffff;
      }

      .cal-weekday {
        text-align: center;
        font-family: var(--font-heading);
        font-size: 0.8rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        padding: 11px 6px;
        border-right: 1px solid rgba(255, 255, 255, 0.16);
      }

      .cal-weekday:last-child {
        border-right: none;
      }

      /* Monthly Day Grid */
      .cal-grid {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
        background: var(--color-grid-line);
        gap: 1px;
      }

      .cal-cell {
        min-height: 136px;
        background: var(--color-surface);
        padding: 8px 8px 10px;
        display: flex;
        flex-direction: column;
        gap: 6px;
        text-align: left;
        position: relative;
        transition: background-color 0.15s ease;
      }

      .cal-cell.is-unavailable {
        background: var(--color-gray-cell);
        color: var(--color-gray-text);
      }

      .cal-cell.is-outside {
        background: var(--color-gray-outside);
        color: #cbd5e1;
      }

      .cal-cell.is-today {
        background: #f4fbf6;
      }

      /* Cell Day Number Header */
      .cell-head {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        margin-bottom: 2px;
      }

      .cell-day-num {
        font-family: var(--font-heading);
        font-size: 0.94rem;
        font-weight: 700;
        line-height: 1;
        color: var(--color-text);
        font-variant-numeric: tabular-nums;
      }

      .cal-cell.is-unavailable .cell-day-num {
        color: #6b7280;
        font-weight: 600;
      }

      .cal-cell.is-outside .cell-day-num {
        color: #9ca3af;
        font-weight: 500;
      }

      .cell-today-pill {
        font-size: 0.64rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 2px 6px;
        border-radius: 999px;
        background: var(--color-accent);
        color: #ffffff;
      }

      .cell-status-note {
        margin-top: auto;
        margin-bottom: auto;
        text-align: center;
        font-size: 0.72rem;
        font-weight: 600;
        color: #6b7280;
        letter-spacing: 0.01em;
      }

      /* Department / Specialization Bars inside each day cell */
      .cell-bars {
        display: flex;
        flex-direction: column;
        gap: 5px;
        width: 100%;
      }

      .spec-bar {
        width: 100%;
        border: none;
        border-radius: 7px;
        padding: 6px 8px;
        color: #ffffff;
        font-family: var(--font-sans);
        font-size: 0.73rem;
        font-weight: 600;
        line-height: 1.25;
        text-align: left;
        display: flex;
        flex-direction: column;
        gap: 2px;
        cursor: default;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
        transition: filter 0.15s ease, transform 0.15s ease, box-shadow 0.15s ease;
      }

      .spec-bar:hover,
      .spec-bar:focus-visible,
      .spec-bar.is-active {
        filter: brightness(1.06);
        transform: translateY(-1px);
        box-shadow: 0 4px 10px rgba(15, 23, 42, 0.16);
      }

      .spec-bar:focus-visible {
        outline: 2px solid #0f172a;
        outline-offset: 2px;
      }

      .spec-bar.is-general { background-color: var(--dept-general); }
      .spec-bar.is-neuro { background-color: var(--dept-neuro); }
      .spec-bar.is-psych { background-color: var(--dept-psych); }

      .spec-bar-title {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 4px;
        font-weight: 700;
      }

      .spec-bar-name {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        min-width: 0;
      }

      .spec-bar-count {
        font-size: 0.65rem;
        font-weight: 700;
        background: rgba(255, 255, 255, 0.2);
        padding: 0 5px;
        border-radius: 999px;
        flex-shrink: 0;
        font-variant-numeric: tabular-nums;
      }

      .spec-bar-meta {
        font-size: 0.66rem;
        font-weight: 500;
        opacity: 0.92;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        font-variant-numeric: tabular-nums;
      }

      .spec-more-bar {
        width: 100%;
        border: 1px dashed #94a3b8;
        background: #f8fbf9;
        color: #1e293b;
        border-radius: 7px;
        padding: 4px 8px;
        font-family: var(--font-sans);
        font-size: 0.7rem;
        font-weight: 700;
        text-align: center;
        cursor: default;
        transition: background-color 0.14s ease, border-color 0.14s ease, color 0.14s ease;
      }

      .spec-more-bar:hover,
      .spec-more-bar:focus-visible,
      .spec-more-bar.is-active {
        background: var(--color-accent-soft);
        border-color: var(--color-accent);
        color: var(--color-accent-dark);
        outline: none;
      }

      /* Footer Strip */
      .cal-board-footer {
        background: var(--color-accent-dark);
        color: rgba(255, 255, 255, 0.94);
        padding: 11px 20px;
        font-size: 0.8rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
      }

      /* ── Floating Hover / Focus Inspection Popover ── */
      .sched-popover {
        position: fixed;
        top: 0;
        left: 0;
        z-index: 80;
        width: min(340px, calc(100vw - 24px));
        background: #ffffff;
        border: 1px solid #d5e3da;
        border-radius: 14px;
        box-shadow: var(--shadow-popover);
        overflow: hidden;
        opacity: 0;
        transform: translateY(4px) scale(0.985);
        pointer-events: none;
        transition: opacity 0.14s ease, transform 0.16s cubic-bezier(0.22, 1, 0.36, 1);
      }

      .sched-popover.is-visible {
        opacity: 1;
        transform: translateY(0) scale(1);
        pointer-events: auto;
      }

      .sched-popover.is-general { --pop-color: var(--dept-general); --pop-soft: var(--dept-general-soft); --pop-border: var(--dept-general-border); }
      .sched-popover.is-neuro { --pop-color: var(--dept-neuro); --pop-soft: var(--dept-neuro-soft); --pop-border: var(--dept-neuro-border); }
      .sched-popover.is-psych { --pop-color: var(--dept-psych); --pop-soft: var(--dept-psych-soft); --pop-border: var(--dept-psych-border); }

      .pop-header {
        padding: 12px 14px 10px;
        background: var(--pop-soft);
        border-bottom: 1px solid var(--pop-border);
        display: flex;
        flex-direction: column;
        gap: 4px;
      }

      .pop-header-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
      }

      .pop-dept-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-family: var(--font-heading);
        font-size: 0.72rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--pop-color);
      }

      .pop-dept-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: var(--pop-color);
        flex-shrink: 0;
      }

      .pop-date {
        font-size: 0.72rem;
        font-weight: 600;
        color: #47584e;
        white-space: nowrap;
      }

      .pop-title {
        font-family: var(--font-heading);
        font-size: 0.96rem;
        font-weight: 800;
        color: #0f2417;
        line-height: 1.28;
      }

      .pop-body {
        padding: 10px 12px 12px;
        display: flex;
        flex-direction: column;
        gap: 8px;
        max-height: 290px;
        overflow-y: auto;
        background: #ffffff;
      }

      .pop-item {
        padding: 9px 10px;
        border-radius: 10px;
        background: #f8fbf9;
        border: 1px solid #e3ece6;
        display: flex;
        flex-direction: column;
        gap: 4px;
      }

      .pop-item-title {
        font-family: var(--font-heading);
        font-size: 0.84rem;
        font-weight: 700;
        color: #0f2417;
        line-height: 1.3;
      }

      .pop-item-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        flex-wrap: wrap;
      }

      .pop-time {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 0.76rem;
        font-weight: 700;
        color: var(--pop-color);
        font-variant-numeric: tabular-nums;
      }

      .pop-time svg {
        width: 13px;
        height: 13px;
        flex-shrink: 0;
      }

      .pop-session-chip {
        font-size: 0.68rem;
        font-weight: 700;
        color: #475569;
        background: #e9f0ec;
        padding: 2px 7px;
        border-radius: 999px;
      }

      .pop-meta {
        font-size: 0.74rem;
        color: #52645a;
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
      }

      /* ── Responsive ── */
      @media (max-width: 900px) {
        .sched-header-top-inner,
        .sched-filter-inner,
        .sched-main {
          padding-left: 14px;
          padding-right: 14px;
        }

        .sched-header-badge {
          display: none;
        }

        .sched-filter-inner {
          flex-direction: column;
          align-items: stretch;
          gap: 10px;
        }

        .dept-tabs-track {
          width: 100%;
          justify-content: flex-start;
        }

        .sched-search-wrap,
        .sched-search-input {
          width: 100%;
        }

        .cal-toolbar {
          grid-template-columns: auto 1fr auto;
          padding: 12px 14px;
        }

        .cal-month-title {
          font-size: 1.1rem;
        }
      }

      @media (max-width: 640px) {
        .sched-header {
          position: static;
        }
        .sched-header-top-inner {
          padding: 10px 12px;
        }
        .sched-header-left {
          gap: 10px;
        }
        .btn-home {
          width: 36px;
          height: 36px;
          border-radius: 9px;
        }
        .btn-home svg {
          width: 17px;
          height: 17px;
        }
        .btn-back-portal {
          min-height: 36px;
          padding: 0 11px 0 9px;
          font-size: 0.78rem;
          gap: 5px;
        }
        .btn-back-portal svg {
          width: 15px;
          height: 15px;
        }
        .btn-back-portal-ext {
          display: none;
        }
        .sched-title {
          font-size: 1.08rem;
        }
        .sched-subtitle {
          font-size: 0.74rem;
          line-height: 1.3;
        }
        .sched-filter-inner {
          padding: 8px 12px;
          gap: 8px;
        }
        .dept-tabs-track {
          display: grid;
          grid-template-columns: repeat(2, minmax(0, 1fr));
          gap: 4px;
          padding: 3px;
          border-radius: 10px;
        }
        .dept-tab {
          min-height: 34px;
          padding: 5px 8px;
          font-size: 0.75rem;
          justify-content: center;
          gap: 5px;
          border-radius: 7px;
        }
        .sched-search-input {
          height: 38px;
          font-size: 0.82rem;
          padding: 0 10px 0 32px;
          border-radius: 9px;
        }
        .sched-search-icon {
          left: 10px;
          width: 14px;
          height: 14px;
        }
        .sched-main {
          padding: 10px 10px 24px;
        }
        .calendar-board {
          border-radius: 12px;
        }
        .cal-toolbar {
          padding: 10px 12px;
          gap: 8px;
        }
        .cal-month-title {
          font-size: 0.96rem;
        }
        .cal-btn {
          height: 34px;
          min-width: 34px;
          padding: 0 10px;
          font-size: 0.76rem;
          border-radius: 8px;
        }
        .cal-legend {
          padding: 8px 12px;
          gap: 6px 10px;
          font-size: 0.72rem;
        }
        .cal-grid-frame {
          min-width: 0;
          width: 100%;
        }
        .cal-weekday {
          font-size: 0.64rem;
          padding: 7px 2px;
          letter-spacing: 0.02em;
        }
        .cal-cell {
          min-height: 68px;
          padding: 5px 3px 6px;
          gap: 3px;
        }
        .cell-day-num {
          font-size: 0.78rem;
        }
        .cell-today-pill {
          font-size: 0.52rem;
          padding: 1px 4px;
        }
        .cell-status-note {
          font-size: 0.58rem;
        }
        .cell-bars {
          gap: 3px;
        }
        .spec-bar {
          padding: 3px 4px;
          font-size: 0.58rem;
          border-radius: 4px;
        }
        .spec-bar-count {
          display: none;
        }
      }

      @media (prefers-reduced-motion: reduce) {
        *, *::before, *::after {
          transition: none !important;
          animation: none !important;
        }
      }
    </style>
  </head>
  <body>
    <header class="sched-header">
      <div class="sched-header-top">
        <div class="sched-header-top-inner">
          <div class="sched-header-left">
            <?php if ($isPatientLoggedIn): ?>
            <a href="/sdn/pages/patient-dashboard.php" class="btn-back-portal" aria-label="Back to Patient Portal">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="19" y1="12" x2="5" y2="12"></line>
                <polyline points="12 19 5 12 12 5"></polyline>
              </svg>
              <span>Back<span class="btn-back-portal-ext"> to Portal</span></span>
            </a>
            <?php else: ?>
            <a href="/sdn/index.php" class="btn-home" aria-label="Back to Homepage" title="Home">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                <polyline points="9 22 9 12 15 12 15 22"></polyline>
              </svg>
            </a>
            <?php endif; ?>
            <div>
              <h1 class="sched-title">Hospital Schedule</h1>
              <p class="sched-subtitle">Monthly calendar of hospital departments, specializations, and consultation hours.</p>
            </div>
          </div>
          <div class="sched-header-badge" aria-label="Operating days">
            <span class="sched-header-badge-dot" aria-hidden="true"></span>
            <span>Mon &ndash; Sat &bull; Outpatient Hours</span>
          </div>
        </div>
      </div>

      <div class="sched-filter-bar">
        <div class="sched-filter-inner">
          <nav class="dept-tabs-nav" aria-label="Hospital department filter">
            <div class="dept-tabs-track" role="group">
              <button type="button" class="dept-tab active" data-dept="ALL" aria-pressed="true">All clinics</button>
              <button type="button" class="dept-tab" data-dept="General Medical" aria-pressed="false">
                <span class="dept-dot dot-general" aria-hidden="true"></span>General Medical
              </button>
              <button type="button" class="dept-tab" data-dept="Neurology" aria-pressed="false">
                <span class="dept-dot dot-neuro" aria-hidden="true"></span>Neurology
              </button>
              <button type="button" class="dept-tab" data-dept="Psychiatry" aria-pressed="false">
                <span class="dept-dot dot-psych" aria-hidden="true"></span>Psychiatry
              </button>
            </div>
          </nav>

          <div class="sched-search-wrap">
            <svg class="sched-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="11" cy="11" r="8"></circle>
              <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <input
              type="search"
              id="sched-search-input"
              class="sched-search-input"
              placeholder="Search specialization or department"
              aria-label="Search specialization or department"
              autocomplete="off"
              data-no-retain="1"
              readonly
              onfocus="this.removeAttribute('readonly')"
            />
          </div>
        </div>
      </div>
    </header>

    <main class="sched-main">
      <section class="calendar-board" aria-label="Monthly Hospital Schedule Calendar">
        <div class="cal-toolbar">
          <div class="cal-toolbar-left">
            <button type="button" class="cal-btn cal-btn-today" id="btn-today">Today</button>
          </div>

          <h2 class="cal-month-title" id="cal-month-label">December 2026</h2>

          <div class="cal-toolbar-right">
            <button type="button" class="cal-btn" id="btn-prev-month" aria-label="Previous Month" title="Previous Month">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="15 18 9 12 15 6"></polyline>
              </svg>
            </button>
            <button type="button" class="cal-btn" id="btn-next-month" aria-label="Next Month" title="Next Month">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="9 18 15 12 9 6"></polyline>
              </svg>
            </button>
          </div>
        </div>

        <div class="cal-legend">
          <div class="cal-legend-items">
            <span class="legend-item"><span class="legend-swatch swatch-general" aria-hidden="true"></span>General Medical</span>
            <span class="legend-item"><span class="legend-swatch swatch-neuro" aria-hidden="true"></span>Neurology</span>
            <span class="legend-item"><span class="legend-swatch swatch-psych" aria-hidden="true"></span>Psychiatry</span>
            <span class="legend-item"><span class="legend-swatch swatch-unavailable" aria-hidden="true"></span>Past / Closed</span>
          </div>
          <span class="cal-legend-hint" id="cal-legend-hint">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="12" cy="12" r="10"></circle>
              <line x1="12" y1="16" x2="12" y2="12"></line>
              <line x1="12" y1="8" x2="12.01" y2="8"></line>
            </svg>
            <span id="cal-hint-text">Hover over a department to view its specializations</span>
          </span>
        </div>

        <div class="cal-scroll-wrap">
          <div class="cal-grid-frame">
            <div class="cal-weekdays" aria-hidden="true">
              <div class="cal-weekday">Sun</div>
              <div class="cal-weekday">Mon</div>
              <div class="cal-weekday">Tue</div>
              <div class="cal-weekday">Wed</div>
              <div class="cal-weekday">Thu</div>
              <div class="cal-weekday">Fri</div>
              <div class="cal-weekday">Sat</div>
            </div>
            <div class="cal-grid" id="cal-days-grid" role="grid" aria-label="Monthly hospital schedule"></div>
          </div>
        </div>

        <footer class="cal-board-footer">
          <span>Mariveles Mental Wellness and General Hospital &mdash; Hospital Schedule</span>
          <span>Reference schedule only &bull; Mon&ndash;Sat</span>
        </footer>
      </section>
    </main>

    <!-- Hover / Focus Inspection Popover -->
    <div id="schedPopover" class="sched-popover" role="tooltip" aria-hidden="true"></div>

    <script>
      document.addEventListener('DOMContentLoaded', () => {
        const monthNames = [
          'January', 'February', 'March', 'April', 'May', 'June',
          'July', 'August', 'September', 'October', 'November', 'December'
        ];

        let apiSchedules = [];
        let activeDept = 'ALL';
        let searchQuery = '';

        const today = new Date();
        today.setHours(0, 0, 0, 0);

        let currentMonth = today.getMonth();
        let currentYear = today.getFullYear();

        const gridEl = document.getElementById('cal-days-grid');
        const monthLabelEl = document.getElementById('cal-month-label');
        const prevBtn = document.getElementById('btn-prev-month');
        const nextBtn = document.getElementById('btn-next-month');
        const todayBtn = document.getElementById('btn-today');
        const hintTextEl = document.getElementById('cal-hint-text');
        const popoverEl = document.getElementById('schedPopover');

        let hidePopoverTimer = null;
        let activeAnchorEl = null;

        function toYMD(dateObj) {
          const y = dateObj.getFullYear();
          const m = String(dateObj.getMonth() + 1).padStart(2, '0');
          const d = String(dateObj.getDate()).padStart(2, '0');
          return `${y}-${m}-${d}`;
        }

        function parseTimeMinutes(t, fallbackMinutes) {
          if (!t) return fallbackMinutes;
          const raw = String(t).trim().toUpperCase();
          const match = raw.match(/^(\d{1,2}):(\d{2})(?::\d{2})?\s*(AM|PM)?$/);
          if (!match) return fallbackMinutes;
          let h = parseInt(match[1], 10);
          const m = parseInt(match[2], 10);
          const mer = match[3];
          if (isNaN(h) || isNaN(m)) return fallbackMinutes;
          if (mer === 'PM' && h < 12) h += 12;
          if (mer === 'AM' && h === 12) h = 0;
          return h * 60 + m;
        }

        function minutesTo24(mins) {
          const h = Math.floor(mins / 60);
          const m = mins % 60;
          return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
        }

        function formatTime12(time24) {
          if (!time24) return '';
          const [hStr, mStr] = time24.split(':');
          let h = parseInt(hStr, 10);
          const ampm = h >= 12 ? 'PM' : 'AM';
          h = h % 12 || 12;
          return `${h}:${mStr} ${ampm}`;
        }

        function formatDuration(startTime, endTime) {
          if (!startTime || !endTime) return '';
          const [sh, sm] = startTime.split(':').map(Number);
          const [eh, em] = endTime.split(':').map(Number);
          const mins = (eh * 60 + em) - (sh * 60 + sm);
          if (mins <= 0) return '';
          const hrs = Math.floor(mins / 60);
          const rem = mins % 60;
          if (hrs && rem) return `${hrs}h ${rem}m`;
          if (hrs) return `${hrs} ${hrs === 1 ? 'hr' : 'hrs'}`;
          return `${rem} mins`;
        }

        function formatSessionLabel(coversMorning, coversAfternoon) {
          if (coversMorning && coversAfternoon) return 'Morning & Afternoon';
          if (coversMorning) return 'Morning';
          if (coversAfternoon) return 'Afternoon';
          return 'Scheduled';
        }

        function isDocAvailable(status) {
          const s = String(status || '').toLowerCase().trim();
          return s === 'in' || s === 'in_clinic' || s === 'available' || s === 'on duty';
        }

        function normalizeDeptName(rawDept) {
          const lower = (rawDept || '').toLowerCase();
          if (lower.includes('psych') || lower.includes('opu')) return 'Psychiatry';
          if (lower.includes('neuro')) return 'Neurology';
          return 'General Medical';
        }

        function deptToneClass(dept) {
          if (dept === 'Psychiatry') return 'is-psych';
          if (dept === 'Neurology') return 'is-neuro';
          return 'is-general';
        }

        function escapeHtml(str) {
          return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
        }

        function getSlotsForDate(dateObj) {
          const dow = dateObj.getDay();
          if (dow === 0 || dateObj < today) return [];

          const ymd = toYMD(dateObj);
          const todayYMD = toYMD(today);
          const slots = [];

          apiSchedules.forEach(item => {
            if (!isDocAvailable(item.status)) return;
            const sDate = item.schedule_date ? String(item.schedule_date).slice(0, 10) : '';
            if (ymd === todayYMD) {
              if (sDate !== todayYMD) return;
            } else if (sDate && sDate >= todayYMD && sDate !== ymd) {
              return;
            }

            const deptName = normalizeDeptName(item.department);
            const spec = String(item.specialization || '').trim() || `${deptName} Consultation`;
            const rawName = String(item.name || '').trim();
            const docName = rawName ? (/^dr\.?\s/i.test(rawName) ? rawName : `Dr. ${rawName}`) : '';
            const startMin = parseTimeMinutes(item.schedule_start, 480);
            const endMin = parseTimeMinutes(item.schedule_end, 1020);
            const startTime = minutesTo24(startMin);
            const endTime = minutesTo24(endMin);
            const coversMorning = startMin < 720 && endMin > 480;
            const coversAfternoon = startMin < 1020 && endMin > 780;
            const totalSlots = Math.min(100, Math.max(1, parseInt(item.total_slots, 10) || 20));

            slots.push({
              dept: deptName,
              service: spec,
              doctorName: docName,
              totalSlots,
              startMin,
              endMin,
              startTime,
              endTime,
              coversMorning,
              coversAfternoon
            });
          });

          slots.sort((a, b) =>
            a.startMin - b.startMin ||
            a.service.localeCompare(b.service) ||
            a.doctorName.localeCompare(b.doctorName)
          );

          const q = searchQuery.trim().toLowerCase();
          return slots.filter(s => {
            const matchDept = activeDept === 'ALL' || s.dept === activeDept;
            const timeLabel = `${formatTime12(s.startTime)} ${formatTime12(s.endTime)}`.toLowerCase();
            const matchSearch = !q ||
              s.service.toLowerCase().includes(q) ||
              s.dept.toLowerCase().includes(q) ||
              s.doctorName.toLowerCase().includes(q) ||
              timeLabel.includes(q);
            return matchDept && matchSearch;
          });
        }

        function groupSpecializationsByDept(slots) {
          const deptOrder = ['General Medical', 'Neurology', 'Psychiatry'];
          const groups = new Map();
          slots.forEach(slot => {
            if (!groups.has(slot.dept)) groups.set(slot.dept, []);
            groups.get(slot.dept).push(slot);
          });
          const result = [];
          deptOrder.forEach(dept => {
            if (groups.has(dept)) result.push({ dept, items: groups.get(dept) });
          });
          return result;
        }

        function groupSlotsBySpecialization(slots) {
          const map = new Map();
          slots.forEach(slot => {
            const key = slot.service.toLowerCase();
            if (!map.has(key)) {
              map.set(key, { dept: slot.dept, service: slot.service, blocks: [] });
            }
            map.get(key).blocks.push(slot);
          });
          return Array.from(map.values());
        }

        const clockSvg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><polyline points="12 7 12 12 15.5 14"></polyline></svg>';

        function positionPopover(anchorEl) {
          if (!anchorEl || !popoverEl) return;
          const rect = anchorEl.getBoundingClientRect();
          const pad = 12;
          const gap = 8;

          const popRect = popoverEl.getBoundingClientRect();
          const popW = popRect.width || 320;
          const popH = popRect.height || 180;

          // Prefer right or left when space allows, otherwise below/above
          let left = rect.left + (rect.width / 2) - (popW / 2);
          left = Math.max(pad, Math.min(left, window.innerWidth - popW - pad));

          let top = rect.bottom + gap;
          if (top + popH > window.innerHeight - pad) {
            const aboveTop = rect.top - popH - gap;
            top = aboveTop >= pad ? aboveTop : Math.max(pad, window.innerHeight - popH - pad);
          }

          popoverEl.style.left = `${Math.round(left)}px`;
          popoverEl.style.top = `${Math.round(top)}px`;
        }

        function showPopover(anchorEl, toneClass, htmlContent) {
          clearTimeout(hidePopoverTimer);
          if (activeAnchorEl && activeAnchorEl !== anchorEl) {
            activeAnchorEl.classList.remove('is-active');
          }
          activeAnchorEl = anchorEl;
          anchorEl.classList.add('is-active');

          popoverEl.className = `sched-popover ${toneClass}`;
          popoverEl.innerHTML = htmlContent;
          popoverEl.setAttribute('aria-hidden', 'false');

          // Position after content layout, then reveal
          positionPopover(anchorEl);
          requestAnimationFrame(() => {
            positionPopover(anchorEl);
            popoverEl.classList.add('is-visible');
          });
        }

        function scheduleHidePopover(delay = 110) {
          clearTimeout(hidePopoverTimer);
          hidePopoverTimer = setTimeout(() => {
            hidePopover();
          }, delay);
        }

        function hidePopover() {
          clearTimeout(hidePopoverTimer);
          popoverEl.classList.remove('is-visible');
          popoverEl.setAttribute('aria-hidden', 'true');
          if (activeAnchorEl) {
            activeAnchorEl.classList.remove('is-active');
            activeAnchorEl = null;
          }
        }

        popoverEl.addEventListener('mouseenter', () => clearTimeout(hidePopoverTimer));
        popoverEl.addEventListener('mouseleave', () => scheduleHidePopover(110));

        function buildDeptPopoverHtml(dept, dateLabel, items) {
          const bySpec = groupSlotsBySpecialization(items);
          const countLabel = `${bySpec.length} ${bySpec.length === 1 ? 'specialization' : 'specializations'}`;
          const rows = bySpec.map(group => {
            const timeRanges = group.blocks.map(b => {
              const range = `${formatTime12(b.startTime)} – ${formatTime12(b.endTime)}`;
              const session = formatSessionLabel(b.coversMorning, b.coversAfternoon);
              const metaParts = [];
              if (b.doctorName) metaParts.push(b.doctorName);
              metaParts.push(`${b.totalSlots} slots`);
              return `
                <div class="pop-item-row">
                  <span class="pop-time">${clockSvg}${escapeHtml(range)}</span>
                  <span class="pop-session-chip">${escapeHtml(session)}</span>
                </div>
                <div class="pop-meta">${escapeHtml(metaParts.join(' · '))}</div>
              `;
            }).join('');

            return `
              <div class="pop-item">
                <div class="pop-item-title">${escapeHtml(group.service)}</div>
                ${timeRanges}
              </div>
            `;
          }).join('');

          return `
            <div class="pop-header">
              <div class="pop-header-top">
                <span class="pop-dept-pill"><span class="pop-dept-dot" aria-hidden="true"></span>${escapeHtml(dept)}</span>
                <span class="pop-date">${escapeHtml(dateLabel)}</span>
              </div>
              <div class="pop-title">${escapeHtml(countLabel)}</div>
            </div>
            <div class="pop-body">${rows}</div>
          `;
        }

        function buildSpecPopoverHtml(specGroup, dateLabel) {
          const rows = specGroup.blocks.map(b => {
            const range = `${formatTime12(b.startTime)} – ${formatTime12(b.endTime)}`;
            const duration = formatDuration(b.startTime, b.endTime);
            const session = formatSessionLabel(b.coversMorning, b.coversAfternoon);
            const metaParts = [];
            if (b.doctorName) metaParts.push(b.doctorName);
            if (duration) metaParts.push(duration);
            metaParts.push(`${b.totalSlots} slots`);

            return `
              <div class="pop-item">
                <div class="pop-item-row">
                  <span class="pop-time">${clockSvg}${escapeHtml(range)}</span>
                  <span class="pop-session-chip">${escapeHtml(session)}</span>
                </div>
                <div class="pop-meta">${escapeHtml(metaParts.join(' · '))}</div>
              </div>
            `;
          }).join('');

          return `
            <div class="pop-header">
              <div class="pop-header-top">
                <span class="pop-dept-pill"><span class="pop-dept-dot" aria-hidden="true"></span>${escapeHtml(specGroup.dept)}</span>
                <span class="pop-date">${escapeHtml(dateLabel)}</span>
              </div>
              <div class="pop-title">${escapeHtml(specGroup.service)}</div>
            </div>
            <div class="pop-body">${rows}</div>
          `;
        }

        function attachPopoverEvents(barEl, toneClass, buildHtmlFn) {
          const open = () => showPopover(barEl, toneClass, buildHtmlFn());
          barEl.addEventListener('mouseenter', open);
          barEl.addEventListener('mouseleave', () => scheduleHidePopover(110));
          barEl.addEventListener('focus', open);
          barEl.addEventListener('blur', () => scheduleHidePopover(80));
          // Touch / click parity so mobile users can inspect without hover
          barEl.addEventListener('click', (e) => {
            e.stopPropagation();
            if (activeAnchorEl === barEl && popoverEl.classList.contains('is-visible')) {
              hidePopover();
            } else {
              open();
            }
          });
        }

        function updateHintCopy() {
          if (!hintTextEl) return;
          hintTextEl.textContent = activeDept === 'ALL'
            ? 'Hover over a department to view its specializations'
            : `Hover over a ${activeDept} specialization to view time blocks & details`;
        }

        function renderCalendar() {
          hidePopover();
          updateHintCopy();
          monthLabelEl.textContent = `${monthNames[currentMonth]} ${currentYear}`;
          prevBtn.disabled = (currentYear === today.getFullYear() && currentMonth <= today.getMonth());

          gridEl.innerHTML = '';

          const firstDayOfMonth = new Date(currentYear, currentMonth, 1).getDay();
          const daysInMonth = new Date(currentYear, currentMonth + 1, 0).getDate();
          const daysInPrevMonth = new Date(currentYear, currentMonth, 0).getDate();
          const todayYMD = toYMD(today);

          // Leading out-of-month cells
          for (let i = firstDayOfMonth - 1; i >= 0; i--) {
            const cell = document.createElement('div');
            cell.className = 'cal-cell is-outside';
            cell.setAttribute('aria-hidden', 'true');
            cell.innerHTML = `<div class="cell-head"><span class="cell-day-num">${daysInPrevMonth - i}</span></div>`;
            gridEl.appendChild(cell);
          }

          // Current month days
          for (let day = 1; day <= daysInMonth; day++) {
            const cellDate = new Date(currentYear, currentMonth, day);
            cellDate.setHours(0, 0, 0, 0);
            const cellYMD = toYMD(cellDate);
            const isToday = cellYMD === todayYMD;
            const isPast = cellDate < today;
            const isSunday = cellDate.getDay() === 0;
            const slots = getSlotsForDate(cellDate);
            const isOpen = slots.length > 0;
            const shortDateLabel = cellDate.toLocaleDateString('en-US', {
              weekday: 'short',
              month: 'short',
              day: 'numeric',
              year: 'numeric'
            });

            const cell = document.createElement('div');
            cell.className = `cal-cell ${isOpen ? 'is-open' : 'is-unavailable'}${isToday ? ' is-today' : ''}`;
            cell.setAttribute('role', 'gridcell');

            const headHtml = `
              <div class="cell-head">
                <span class="cell-day-num">${day}</span>
                ${isToday ? '<span class="cell-today-pill">Today</span>' : ''}
              </div>
            `;

            if (!isOpen) {
              const reason = isPast ? '' : isToday ? 'Same-day closed' : isSunday ? 'Closed' : 'Not available';
              cell.setAttribute('aria-disabled', 'true');
              cell.innerHTML = `${headHtml}${reason ? `<div class="cell-status-note">${reason}</div>` : ''}`;
              gridEl.appendChild(cell);
              continue;
            }

            cell.innerHTML = headHtml;
            const barsWrap = document.createElement('div');
            barsWrap.className = 'cell-bars';

            if (activeDept === 'ALL') {
              // All clinics view: one bar per department; hovering reveals its specializations
              const grouped = groupSpecializationsByDept(slots);
              grouped.forEach(group => {
                const tone = deptToneClass(group.dept);
                const uniqueSpecs = Array.from(new Set(group.items.map(s => s.service)));
                const bar = document.createElement('button');
                bar.type = 'button';
                bar.className = `spec-bar ${tone}`;
                bar.setAttribute('aria-label', `${group.dept} on ${shortDateLabel}: ${uniqueSpecs.join(', ')}`);
                bar.innerHTML = `
                  <span class="spec-bar-title">
                    <span class="spec-bar-name">${escapeHtml(group.dept)}</span>
                    <span class="spec-bar-count">${uniqueSpecs.length}</span>
                  </span>
                  <span class="spec-bar-meta">${escapeHtml(uniqueSpecs.join(', '))}</span>
                `;
                attachPopoverEvents(bar, tone, () => buildDeptPopoverHtml(group.dept, shortDateLabel, group.items));
                barsWrap.appendChild(bar);
              });
            } else {
              // Department-specific view: cap to 3 visible bars to keep calendar rows compact; "+N more" reveals the rest on hover
              const bySpec = groupSlotsBySpecialization(slots);
              const maxVisible = 3;
              const visibleSpecs = bySpec.slice(0, maxVisible);
              const extraSpecs = bySpec.slice(maxVisible);
              const deptTone = deptToneClass(activeDept);

              visibleSpecs.forEach(specGroup => {
                const tone = deptToneClass(specGroup.dept);
                const firstBlock = specGroup.blocks[0];
                const timeSummary = specGroup.blocks.length === 1
                  ? `${formatTime12(firstBlock.startTime)}–${formatTime12(firstBlock.endTime)}`
                  : `${specGroup.blocks.length} time blocks`;
                const bar = document.createElement('button');
                bar.type = 'button';
                bar.className = `spec-bar ${tone}`;
                bar.setAttribute('aria-label', `${specGroup.service} on ${shortDateLabel}, ${timeSummary}`);
                bar.innerHTML = `
                  <span class="spec-bar-title">
                    <span class="spec-bar-name">${escapeHtml(specGroup.service)}</span>
                    ${specGroup.blocks.length > 1 ? `<span class="spec-bar-count">${specGroup.blocks.length}</span>` : ''}
                  </span>
                  <span class="spec-bar-meta">${escapeHtml(timeSummary)}</span>
                `;
                attachPopoverEvents(bar, tone, () => buildSpecPopoverHtml(specGroup, shortDateLabel));
                barsWrap.appendChild(bar);
              });

              if (extraSpecs.length > 0) {
                const extraItems = extraSpecs.flatMap(g => g.blocks);
                const moreBtn = document.createElement('button');
                moreBtn.type = 'button';
                moreBtn.className = 'spec-more-bar';
                moreBtn.textContent = `+${extraSpecs.length} more`;
                moreBtn.setAttribute('aria-label', `${extraSpecs.length} more ${activeDept} specializations on ${shortDateLabel}`);
                attachPopoverEvents(moreBtn, deptTone, () => buildDeptPopoverHtml(activeDept, shortDateLabel, extraItems));
                barsWrap.appendChild(moreBtn);
              }
            }

            cell.appendChild(barsWrap);
            gridEl.appendChild(cell);
          }

          // Trailing out-of-month cells
          const totalCells = firstDayOfMonth + daysInMonth;
          const trailingCount = (7 - (totalCells % 7)) % 7;
          for (let d = 1; d <= trailingCount; d++) {
            const cell = document.createElement('div');
            cell.className = 'cal-cell is-outside';
            cell.setAttribute('aria-hidden', 'true');
            cell.innerHTML = `<div class="cell-head"><span class="cell-day-num">${d}</span></div>`;
            gridEl.appendChild(cell);
          }
        }

        async function fetchApiSchedule() {
          try {
            const res = await fetch('/sdn/api/schedule.php?all=1&_=' + Date.now()).then(r => r.json());
            if (res && res.success && Array.isArray(res.data)) {
              apiSchedules = res.data;
            }
          } catch (err) {
            apiSchedules = [];
          } finally {
            renderCalendar();
          }
        }

        prevBtn.addEventListener('click', () => {
          if (currentYear === today.getFullYear() && currentMonth <= today.getMonth()) return;
          currentMonth--;
          if (currentMonth < 0) {
            currentMonth = 11;
            currentYear--;
          }
          renderCalendar();
        });

        nextBtn.addEventListener('click', () => {
          currentMonth++;
          if (currentMonth > 11) {
            currentMonth = 0;
            currentYear++;
          }
          renderCalendar();
        });

        todayBtn.addEventListener('click', () => {
          currentMonth = today.getMonth();
          currentYear = today.getFullYear();
          renderCalendar();
        });

        document.querySelectorAll('.dept-tab').forEach(btn => {
          btn.addEventListener('click', () => {
            document.querySelectorAll('.dept-tab').forEach(b => {
              b.classList.remove('active');
              b.setAttribute('aria-pressed', 'false');
            });
            btn.classList.add('active');
            btn.setAttribute('aria-pressed', 'true');
            activeDept = btn.getAttribute('data-dept') || 'ALL';
            renderCalendar();
          });
        });

        let searchTimeout = null;
        document.getElementById('sched-search-input').addEventListener('input', (e) => {
          clearTimeout(searchTimeout);
          searchTimeout = setTimeout(() => {
            searchQuery = e.target.value || '';
            renderCalendar();
          }, 120);
        });

        document.addEventListener('click', (e) => {
          if (!popoverEl.contains(e.target) && (!activeAnchorEl || !activeAnchorEl.contains(e.target))) {
            hidePopover();
          }
        });

        document.addEventListener('keydown', (e) => {
          if (e.key === 'Escape') hidePopover();
        });

        window.addEventListener('scroll', (e) => {
          if (popoverEl.contains(e.target)) return;
          hidePopover();
        }, true);
        window.addEventListener('resize', hidePopover);

        fetchApiSchedule();
      });
    </script>
    <script src="<?= assetUrl('/sdn/public/js/search-no-retain.js') ?>"></script>
  </body>
</html>
