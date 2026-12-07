/**
 * public/js/staff-dashboard-clean.js
 * Minimalist Clinical Staff Portal Controller
 */

document.addEventListener('DOMContentLoaded', () => {
  const staffDebounce = (fn, delay = 250) => {
    let t = null;
    return (...args) => {
      clearTimeout(t);
      t = setTimeout(() => fn(...args), delay);
    };
  };
  const staffInquiryThreadCache = new Map();
  let isSavingClinicalNote = false;

  let allPatients = [];
  let allDoctors = [];
  let departmentDoctors = [];
  let currentView = 'overview';

  // Filter & Sort State
  let consultSearch = '';
  let consultStatus = 'all';
  let consultDate = '';
  let consultSort = 'schedule_asc';
  let walkinSearch = '';
  let walkinStatus = 'all';
  let inquirySearch = '';
  let inquiryStatus = 'all';
  let staffCalCursor = new Date();
  staffCalCursor.setDate(1);

  let recordsSearch = '';
  let recordsSort = 'date_desc';
  let recordsStatus = 'all';
  let recordsDateFrom = '';
  let recordsDateTo = '';

  let schedDept = 'all';
  let schedSearch = '';
  let schedSpec = 'all';
  let schedStatus = 'all';
  let schedSort = 'dept_name';

  let fuSearch = '';
  let fuStatus = 'all';
  let fuMode = 'all';
  let fuDateRange = 'all';
  let fuDoctor = 'all';

  // DOM References
  const viewOverview = document.getElementById('view-overview');
  const viewConsultation = document.getElementById('view-consultation');
  const viewWalkins = document.getElementById('view-walkins');
  const viewInquiries = document.getElementById('view-inquiries');
  const viewClinicalConsult = document.getElementById('view-clinical-consult');
  const viewRecords = document.getElementById('view-records');
  const viewSchedules = document.getElementById('view-schedules');
  const viewFollowups = document.getElementById('view-followups');
  const viewSmsReminders = document.getElementById('view-sms-reminders');
  const viewSettings = document.getElementById('view-settings');
  const toastEl = document.getElementById('cleanToast');

  // Clear browser-autofilled credentials (e.g. "admin") from search inputs
  ['globalStaffSearchInput', 'consultSearchInput', 'walkinsSearchInput', 'inquiriesSearchInput', 'ccPatientSearch', 'recordsSearchInput', 'schedSearchInput', 'fuSearchInput', 'smsMailSearchInput', 'manualQrPatientId'].forEach(id => {
    const el = document.getElementById(id);
    if (el && el.value) el.value = '';
  });
  setTimeout(() => {
    ['globalStaffSearchInput', 'consultSearchInput', 'walkinsSearchInput', 'inquiriesSearchInput', 'recordsSearchInput', 'schedSearchInput', 'fuSearchInput', 'smsMailSearchInput'].forEach(id => {
      const el = document.getElementById(id);
      if (el && el.value && el.value.toLowerCase() === (window.STAFF_USERNAME || 'admin').toLowerCase()) {
        el.value = '';
      }
    });
  }, 150);

  function formatMedicationsReadable(raw) {
    if (!raw) return '';
    if (Array.isArray(raw)) {
      return raw.map(item => {
        if (!item) return '';
        if (typeof item === 'string') return item;
        const name = item.name || item.medicine || item.drug || '';
        const dosage = item.dosage || item.instructions || '';
        const qty = item.quantity ? ` (Qty: ${item.quantity})` : '';
        return [name, dosage].filter(Boolean).join(' — ') + qty;
      }).filter(Boolean).join('; ');
    }
    if (typeof raw === 'object') {
      return formatMedicationsReadable([raw]);
    }
    const str = String(raw).trim();
    if (!str) return '';
    if (str.startsWith('[') || str.startsWith('{')) {
      try {
        return formatMedicationsReadable(JSON.parse(str));
      } catch (e) {
        return str;
      }
    }
    return str;
  }

  // ── Dashboard Quick QR & Name Lookup ──
  window.openDashboardQrScanner = function () {
    switchView('settings');
    setTimeout(() => {
      const startBtn = document.getElementById('btnStartQrScan');
      if (startBtn) {
        startBtn.scrollIntoView({ behavior: 'smooth', block: 'center' });
        startBtn.click();
      }
    }, 150);
  };

  function closeOverviewLookupResults() {
    const box = document.getElementById('overviewLookupResults');
    if (box) box.style.display = 'none';
  }

  document.addEventListener('click', (e) => {
    if (!e.target.closest('.ov-quick-lookup-search')) {
      closeOverviewLookupResults();
    }
  });

  function buildLookupPersonKey(p) {
    const name = String(p.full_name || '').trim().toLowerCase().replace(/\s+/g, ' ');
    const birth = String(p.birthdate || '').trim();
    const email = String(p.email || '').trim().toLowerCase();
    if (name && birth && birth !== '0000-00-00') return `nb:${name}|${birth}`;
    if (name && email) return `ne:${name}|${email}`;
    return `pid:${String(p.canonical_patient_id || p.patient_id || p.id || '')}`;
  }

  function isOtherPatientRecord(p) {
    if (!p) return false;
    const recip = String(p.appointment_recipient || '').trim().toLowerCase();
    return recip === 'other patient' || recip === 'someone else / dependent';
  }

  function getPatientDisplayPhoto(p) {
    if (!p || !p.profile_image) return '';
    if (isWalkinRecord(p) || isOtherPatientRecord(p)) return '';
    return String(p.profile_image).trim();
  }

  function renderPatientMiniAvatar(p, size = 34) {
    const name = String(p.full_name || 'Patient').trim();
    const parts = name.split(/\s+/).filter(Boolean);
    const initials = parts.length >= 2
      ? (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
      : (name.slice(0, 2) || 'PT').toUpperCase();
    const fs = Math.max(10, Math.round(size * 0.34));
    const photoUrl = getPatientDisplayPhoto(p);
    if (photoUrl) {
      return `<span class="staff-patient-avatar has-photo" style="width:${size}px;height:${size}px;font-size:${fs}px;"><img src="${escapeHtml(photoUrl)}" alt="" onerror="this.style.display='none';if(this.nextElementSibling){this.nextElementSibling.style.display='inline-flex';}"><span class="staff-patient-avatar-init" style="display:none;">${escapeHtml(initials)}</span></span>`;
    }
    return `<span class="staff-patient-avatar" style="width:${size}px;height:${size}px;font-size:${fs}px;"><span class="staff-patient-avatar-init">${escapeHtml(initials)}</span></span>`;
  }

  window.runOverviewPatientLookup = async function () {
    const inp = document.getElementById('overviewQuickLookup');
    const box = document.getElementById('overviewLookupResults');
    const rawQ = (inp ? inp.value : '').trim();
    const q = rawQ.toLowerCase();
    if (!q) {
      closeOverviewLookupResults();
      showToast('Enter a patient name or ID to search.', 2200, 'info');
      return;
    }

    const pool = (allPatients || []).filter(p => String(p.status || '').toLowerCase() !== 'registered');
    const exactIdMatches = pool.filter(p =>
      String(p.patient_id || '').toLowerCase() === q ||
      String(p.reference_no || '').toLowerCase() === q
    );
    if (exactIdMatches.length === 1) {
      closeOverviewLookupResults();
      openPatientDetailsModal(exactIdMatches[0].patient_id);
      return;
    }

    const localMatches = pool.filter(p =>
      String(p.patient_id || '').toLowerCase().includes(q) ||
      String(p.reference_no || '').toLowerCase().includes(q) ||
      String(p.hrn || '').toLowerCase().includes(q) ||
      String(p.full_name || '').toLowerCase().includes(q)
    );

    let apiMatches = [];
    try {
      const res = await fetch(`/sdn/api/patients.php?q=${encodeURIComponent(rawQ)}`).then(r => r.json());
      if (res && res.success && Array.isArray(res.data)) {
        apiMatches = res.data;
      }
    } catch (_) { }

    const byPerson = new Map();
    const addMatch = (rec) => {
      if (!rec || !rec.patient_id) return;
      const key = buildLookupPersonKey(rec);
      const existing = byPerson.get(key);
      if (!existing) {
        byPerson.set(key, rec);
      } else {
        const recPhoto = getPatientDisplayPhoto(rec);
        const existingPhoto = getPatientDisplayPhoto(existing);
        if (!existingPhoto && recPhoto && !isWalkinRecord(existing) && !isOtherPatientRecord(existing)) {
          existing.profile_image = recPhoto;
        }
        if (String(existing.status || '').toLowerCase() === 'registered' && String(rec.status || '').toLowerCase() !== 'registered') {
          const keepImg = (isWalkinRecord(rec) || isOtherPatientRecord(rec)) ? null : (existingPhoto || recPhoto || null);
          byPerson.set(key, Object.assign({}, rec, { profile_image: keepImg }));
        }
      }
    };
    localMatches.forEach(addMatch);
    apiMatches.forEach(addMatch);

    const uniquePatients = Array.from(byPerson.values());

    if (!uniquePatients.length) {
      closeOverviewLookupResults();
      showToast('No matching patient found in this department.', 2600, 'warning');
      return;
    }

    if (uniquePatients.length === 1 || !box) {
      closeOverviewLookupResults();
      openPatientDetailsModal(uniquePatients[0].patient_id);
      return;
    }

    box.innerHTML = `
        <div style="padding:8px 12px; font-size:0.72rem; font-weight:700; color:#475569; background:#f8fafc; text-transform:uppercase; letter-spacing:0.03em; border-bottom:1px solid #e2e8f0;">
          ${uniquePatients.length} Patients Found &mdash; Select a patient first
        </div>
        ${uniquePatients.slice(0, 12).map(p => {
      const dt = formatDateBadge(p.appointment_date || p.created_at);
      const slot = p.preferred_time_slot || formatTime12(p.scheduled_time) || '8:00 AM';
      const ref = p.reference_no || p.patient_id || '';
      const modeTag = String(p.consultation_mode || '').trim().toLowerCase() === 'teleconsultation' ? ' · Teleconsult' : '';
      const subLine = p.birthdate && p.birthdate !== '0000-00-00'
        ? `DOB ${p.birthdate} · ${dt.monthDay}${modeTag}`
        : `${dt.monthDay} · ${slot}${modeTag}`;
      return `
            <button type="button" role="option"
                    onclick="document.getElementById('overviewLookupResults').style.display='none'; openPatientDetailsModal('${escapeHtml(p.patient_id)}')"
                    style="width:100%; text-align:left; background:#ffffff; border:0; border-bottom:1px solid #f1f5f9; padding:10px 12px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; gap:10px;"
                    onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='#ffffff'">
              <div style="display:flex; align-items:center; gap:10px; min-width:0;">
                ${renderPatientMiniAvatar(p, 34)}
                <div style="min-width:0;">
                  <div style="font-size:0.84rem; font-weight:700; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${escapeHtml(p.full_name || 'Patient')} <span style="font-weight:600; color:#15803d; font-size:0.75rem;">(${escapeHtml(ref)})</span></div>
                  <div style="font-size:0.73rem; color:#64748b; margin-top:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${escapeHtml(subLine)}</div>
                </div>
              </div>
              <div style="flex-shrink:0;">${renderOverviewStatusPill(p.status || 'pending')}</div>
            </button>
          `;
    }).join('')}
      `;
    box.style.display = 'block';
  };

  // ── Staff Patient Count Calendar & Date Filter ──
  window.setConsultDateFilter = function (isoDate) {
    consultDate = (isoDate || '').trim();
    const inp = document.getElementById('consultDateFilter');
    if (inp) inp.value = consultDate;
    const clr = document.getElementById('btnClearConsultDate');
    if (clr) clr.style.display = consultDate ? 'inline-flex' : 'none';
    if (consultDate && /^\d{4}-\d{2}-\d{2}$/.test(consultDate)) {
      const [y, m] = consultDate.split('-').map(Number);
      staffCalCursor = new Date(y, m - 1, 1);
    }
    renderStaffQueueCalendar();
    renderConsultations();
  };

  window.setConsultDateFilterToday = function () {
    const now = new Date();
    const todayIso = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    window.setConsultDateFilter(todayIso);
  };

  window.shiftStaffCalMonth = function (delta) {
    staffCalCursor = new Date(staffCalCursor.getFullYear(), staffCalCursor.getMonth() + delta, 1);
    renderStaffQueueCalendar();
  };

  function renderStaffQueueCalendar() {
    const grid = document.getElementById('staffCalGrid');
    const title = document.getElementById('staffCalMonthTitle');
    if (!grid || !title) return;

    const year = staffCalCursor.getFullYear();
    const month = staffCalCursor.getMonth();
    title.textContent = staffCalCursor.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });

    const countsByDate = {};
    (allPatients || []).forEach(p => {
      if (isInquiryRecord(p) || isWalkinRecord(p)) return;
      const d = String(p.appointment_date || p.created_at || '').split(' ')[0];
      if (/^\d{4}-\d{2}-\d{2}$/.test(d)) countsByDate[d] = (countsByDate[d] || 0) + 1;
    });

    const firstDow = new Date(year, month, 1).getDay();
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const today = new Date();
    const todayIso = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;

    const headers = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
      .map(h => `<div style="text-align:center; font-size:0.7rem; font-weight:700; color:#64748b; padding:4px 0;">${h}</div>`).join('');

    let cells = '';
    for (let i = 0; i < firstDow; i++) {
      cells += '<div></div>';
    }
    for (let day = 1; day <= daysInMonth; day++) {
      const iso = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
      const cnt = countsByDate[iso] || 0;
      const isSel = consultDate === iso;
      const isToday = todayIso === iso;
      const border = isSel ? '2px solid #15803d' : (isToday ? '1.5px solid #16a34a' : '1px solid #e2e8f0');
      const bg = isSel ? '#dcfce7' : (cnt > 0 ? '#f8fafc' : '#ffffff');
      cells += `
          <button type="button" onclick="setConsultDateFilter('${iso}')" style="display:flex; flex-direction:column; align-items:center; justify-content:center; padding:6px 4px; min-height:46px; border:${border}; border-radius:8px; background:${bg}; cursor:pointer; font-family:inherit;">
            <span style="font-size:0.78rem; font-weight:${isSel || isToday ? '700' : '600'}; color:#0f172a;">${day}</span>
            ${cnt > 0 ? `<span title="${cnt} ${cnt === 1 ? 'patient' : 'patients'}" aria-label="${cnt} ${cnt === 1 ? 'patient' : 'patients'}" style="margin-top:2px; display:inline-flex; align-items:center; gap:3px; font-size:0.66rem; font-weight:700; color:#15803d; background:#dcfce7; padding:1px 6px; border-radius:999px;"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>${cnt}</span>` : '<span style="height:14px;"></span>'}
          </button>`;
    }
    grid.innerHTML = headers + cells;
  }

  // ── 1. Time-of-Day Greeting ──
  function updateGreeting() {
    const greetEl = document.getElementById('staffGreetingTitle');
    if (!greetEl) return;
    const hour = new Date().getHours();
    const prefix = hour < 12 ? 'Good Morning' : (hour < 18 ? 'Good Afternoon' : 'Good Evening');
    const firstName = window.STAFF_FIRST_NAME || 'Staff';
    greetEl.textContent = `${prefix}, ${firstName}!`;
  }
  updateGreeting();

  // ── 2. Toast Feedback ──
  let toastTimer = null;
  let toastHovered = false;
  function dismissToast() {
    clearTimeout(toastTimer);
    if (toastEl) toastEl.classList.remove('is-visible');
  }

  function inferToastTone(msg) {
    const s = String(msg || '').trim().toLowerCase();
    if (!s) return 'success';
    if (/^(error|failed|unable|could not|cannot|network error|server error|invalid|security check)/.test(s)
      || s.includes('not found')
      || s.includes('failed')
      || s.includes('could not')) {
      return 'error';
    }
    if (/^(please |no physician|assign an available|set the teleconsultation|clinics are closed|slip is not available|medical certificate is not available|prescription is not available)/.test(s)
      || s.includes('not available')) {
      return 'warning';
    }
    return 'success';
  }

  function showToast(msg, duration = 2400, tone = null) {
    if (!toastEl) return;
    if (typeof duration === 'string') {
      tone = duration;
      duration = 2400;
    }
    const resolvedTone = tone ? tone : inferToastTone(msg);
    const t = resolvedTone === 'error' || resolvedTone === 'warning' || resolvedTone === 'info' ? resolvedTone : 'success';
    const defaultMs = t === 'error' ? 3000 : 2400;
    const ms = Math.max(1500, Math.min(Number(duration) || defaultMs, 3400));
    const titles = {
      success: 'Success',
      error: 'Action Failed',
      warning: 'Attention',
      info: 'Notice'
    };
    const icons = {
      success: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
      error: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
      warning: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
      info: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'
    };

    if (!toastEl.dataset.hoverBound) {
      toastEl.dataset.hoverBound = '1';
      toastEl.addEventListener('mouseenter', () => {
        toastHovered = true;
        clearTimeout(toastTimer);
      });
      toastEl.addEventListener('mouseleave', () => {
        toastHovered = false;
        if (toastEl.classList.contains('is-visible')) {
          toastTimer = setTimeout(dismissToast, 1800);
        }
      });
    }

    clearTimeout(toastTimer);
    toastEl.classList.remove('is-error', 'is-warning', 'is-info', 'is-success', 'is-visible');
    toastEl.classList.add(`is-${t}`);
    toastEl.style.setProperty('--toast-duration', `${ms}ms`);
    toastEl.innerHTML = `
      <span class="toast-clean-mark" aria-hidden="true">${icons[t]}</span>
      <div class="toast-clean-body">
        <span class="toast-clean-title">${titles[t]}</span>
        <span class="toast-clean-desc">${escapeHtml(String(msg || ''))}</span>
      </div>
      <button type="button" class="toast-clean-close" aria-label="Dismiss notification">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
      <div class="toast-clean-progress" aria-hidden="true"></div>
    `;
    toastEl.querySelector('.toast-clean-close')?.addEventListener('click', dismissToast);

    void toastEl.offsetWidth;
    toastEl.classList.add('is-visible');
    if (!toastHovered) {
      toastTimer = setTimeout(dismissToast, ms);
    }
  }
  window.showToast = showToast;

  function showConfirm({ title, message, confirmText, cancelText, danger }) {
    const modal = document.getElementById('staffConfirmModal');
    const titleEl = document.getElementById('staffConfirmTitle');
    const messageEl = document.getElementById('staffConfirmMessage');
    const okBtn = document.getElementById('staffConfirmOk');
    const cancelBtn = document.getElementById('staffConfirmCancel');
    const closeBtn = document.getElementById('staffConfirmClose');
    if (!modal || !okBtn || !cancelBtn) {
      return Promise.resolve(false);
    }

    titleEl.textContent = title || 'Confirm';
    messageEl.textContent = message || '';
    okBtn.textContent = confirmText || 'Confirm';
    cancelBtn.textContent = cancelText || 'Go back';
    okBtn.className = danger ? 'btn-clean danger-outline' : 'btn-clean primary';
    modal.classList.add('open');

    return new Promise((resolve) => {
      const finish = (accepted) => {
        modal.classList.remove('open');
        okBtn.removeEventListener('click', onOk);
        cancelBtn.removeEventListener('click', onCancel);
        closeBtn.removeEventListener('click', onCancel);
        modal.removeEventListener('click', onBackdrop);
        document.removeEventListener('keydown', onKey);
        resolve(accepted);
      };
      const onOk = () => finish(true);
      const onCancel = () => finish(false);
      const onBackdrop = (e) => {
        if (e.target === modal) finish(false);
      };
      const onKey = (e) => {
        if (e.key === 'Escape') finish(false);
      };
      okBtn.addEventListener('click', onOk);
      cancelBtn.addEventListener('click', onCancel);
      closeBtn.addEventListener('click', onCancel);
      modal.addEventListener('click', onBackdrop);
      document.addEventListener('keydown', onKey);
    });
  }

  // ── 3. View Navigation & Header Menus ──
  function switchView(viewName) {
    currentView = viewName;
    document.querySelectorAll('.sidebar-nav-item').forEach(btn => {
      btn.classList.toggle('active', btn.dataset.view === viewName);
    });

    if (viewOverview) viewOverview.classList.toggle('active', viewName === 'overview');
    if (viewConsultation) viewConsultation.classList.toggle('active', viewName === 'consultation');
    if (viewWalkins) viewWalkins.classList.toggle('active', viewName === 'walkins');
    if (viewInquiries) viewInquiries.classList.toggle('active', viewName === 'inquiries');
    if (viewClinicalConsult) viewClinicalConsult.classList.toggle('active', viewName === 'clinical-consult');
    if (viewRecords) viewRecords.classList.toggle('active', viewName === 'records');
    if (viewSchedules) viewSchedules.classList.toggle('active', viewName === 'schedules');
    if (viewFollowups) viewFollowups.classList.toggle('active', viewName === 'followups');
    if (viewSmsReminders) viewSmsReminders.classList.toggle('active', viewName === 'sms-reminders');
    if (viewSettings) viewSettings.classList.toggle('active', viewName === 'settings');

    closeStaffNotif();

    const headerSearchWrap = document.querySelector('.staff-header .header-search-wrap');
    if (headerSearchWrap) {
      headerSearchWrap.style.display = (viewName === 'overview') ? '' : 'none';
    }

    if (viewName === 'overview') renderOverview();
    if (viewName === 'consultation') renderConsultations();
    if (viewName === 'walkins') renderWalkins();
    if (viewName === 'inquiries') renderInquiries();
    if (viewName === 'clinical-consult') renderConsultationWorkspace();
    if (viewName === 'records') {
      closeInlinePatientRecord(true);
      renderRecords();
    } else if (typeof closeInlinePatientRecord === 'function') {
      closeInlinePatientRecord(true);
    }
    if (viewName === 'schedules') renderDoctorSchedules();
    if (viewName === 'followups') renderFollowUps();
    if (viewName === 'sms-reminders') loadSmsRemindersView(false);
    if (viewName !== 'settings' && typeof stopStaffQrScanner === 'function') stopStaffQrScanner();
  }
  window.switchView = switchView;

  const staffProfileBtn = document.getElementById('staffProfileBtn');
  const staffProfileDropdown = document.getElementById('staffProfileDropdown');
  const staffProfileSettings = document.getElementById('staffProfileSettings');
  const staffNotifBtn = document.getElementById('staffNotifBtn');
  const staffNotifDropdown = document.getElementById('staffNotifDropdown');

  function closeStaffProfile() {
    staffProfileDropdown?.classList.remove('show');
    staffProfileBtn?.setAttribute('aria-expanded', 'false');
  }

  function closeStaffNotif() {
    staffNotifDropdown?.classList.remove('show');
    staffNotifBtn?.setAttribute('aria-expanded', 'false');
  }

  staffProfileBtn?.addEventListener('click', (e) => {
    e.stopPropagation();
    closeStaffNotif();
    const willOpen = !staffProfileDropdown.classList.contains('show');
    staffProfileDropdown.classList.toggle('show', willOpen);
    staffProfileBtn.setAttribute('aria-expanded', String(willOpen));
  });

  staffNotifBtn?.addEventListener('click', (e) => {
    e.stopPropagation();
    closeStaffProfile();
    const willOpen = !staffNotifDropdown.classList.contains('show');
    staffNotifDropdown.classList.toggle('show', willOpen);
    staffNotifBtn.setAttribute('aria-expanded', String(willOpen));
  });

  staffProfileSettings?.addEventListener('click', () => {
    closeStaffProfile();
    switchView('settings');
  });

  document.addEventListener('click', (e) => {
    if (!e.target.closest('#staffProfileContainer')) closeStaffProfile();
    if (!e.target.closest('#staffNotifContainer')) closeStaffNotif();
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      closeStaffProfile();
      closeStaffNotif();
    }
  });

  document.querySelectorAll('.sidebar-nav-item').forEach(btn => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      switchView(btn.dataset.view);
    });
  });

  // ── 4. Data Fetching ──
  function refreshActiveViews() {
    updateKPIsAndPillCounts();
    updateNotifications();
    renderOverview();
    if (currentView === 'consultation') renderConsultations();
    if (currentView === 'walkins') renderWalkins();
    if (currentView === 'inquiries') renderInquiries();
    if (currentView === 'clinical-consult') renderConsultationWorkspace();
    if (currentView === 'records') renderRecords();
    if (currentView === 'schedules') renderDoctorSchedules();
    if (currentView === 'followups') renderFollowUps();
    if (currentView === 'sms-reminders') loadSmsRemindersView(false);
    updateSmsNavBadgeFromPatients();
  }

  let patientsSyncTimer = null;
  async function refreshPatientsOnly() {
    try {
      const res = await fetch('/sdn/api/patients.php?_=' + Date.now());
      const data = await res.json();
      if (data && data.success && Array.isArray(data.data)) {
        allPatients = data.data;
        patientDetailsCache.clear();
        refreshActiveViews();
      }
    } catch (err) {
      // keep existing UI state on background sync hiccup
    }
  }

  function schedulePatientsSync() {
    clearTimeout(patientsSyncTimer);
    patientsSyncTimer = setTimeout(refreshPatientsOnly, 400);
  }

  let staffOnlineInquiries = [];

  async function loadData() {
    try {
      const ts = Date.now();
      const [patRes, docRes, inqRes] = await Promise.all([
        fetch('/sdn/api/patients.php?_=' + ts).then(r => r.json()).catch(() => null),
        fetch('/sdn/api/schedule.php?all=1&_=' + ts).then(r => r.json()).catch(() => null),
        fetch('/sdn/api/inquiries.php?scope=staff&_=' + ts).then(r => r.json()).catch(() => null)
      ]);
      if (inqRes && inqRes.success && Array.isArray(inqRes.inquiries)) {
        staffOnlineInquiries = inqRes.inquiries;
      }
      if (patRes && patRes.success && Array.isArray(patRes.data)) {
        allPatients = patRes.data;
        patientDetailsCache.clear();
      } else {
        showToast((patRes && patRes.message) || 'Unable to fetch patient records.', 3200, 'error');
      }

      if (docRes && docRes.success && Array.isArray(docRes.data)) {
        allDoctors = docRes.data;
        const userDept = (window.STAFF_DEPT || '').toLowerCase();
        departmentDoctors = allDoctors.filter(d => {
          const dDept = (d.department || '').toLowerCase();
          return !userDept || dDept.includes(userDept) || userDept.includes(dDept);
        });
      } else if (!allDoctors.length) {
        allDoctors = [];
        departmentDoctors = [];
      }

      refreshActiveViews();
      syncStaffLiveBaseline();
    } catch (err) {
      showToast('Unable to fetch clinic records.', 3200, 'error');
    }
  }
  window.loadData = loadData;

  let staffLivePoller = null;
  let lastStaffPatSig = '';
  let lastStaffDocSig = '';
  let lastStaffInqSig = '';
  let knownStaffPendingIds = new Set();
  let knownStaffUnreadInqMap = new Map();

  function buildStaffPatSig(list) {
    if (!window.LingkodLiveSync) return '';
    return window.LingkodLiveSync.signature((list || []).map(p => [
      p.patient_id, p.status, p.department, p.assigned_doctor,
      p.appointment_date, p.preferred_time_slot, p.updated_at,
      p.rescheduled_by_staff, p.next_visit_date, p.inquiry_only
    ]));
  }

  function buildStaffDocSig(list) {
    if (!window.LingkodLiveSync) return '';
    return window.LingkodLiveSync.signature((list || []).map(d => [
      d.id, d.status, d.schedule_date, d.slots_left, d.morning_slots_left, d.afternoon_slots_left
    ]));
  }

  function buildStaffInqSig(list) {
    if (!window.LingkodLiveSync) return '';
    return window.LingkodLiveSync.signature((list || []).map(i => [
      i.id, i.status, Boolean(i.staff_unread), i.message_count, i.updated_at, i.department
    ]));
  }

  function syncStaffLiveBaseline() {
    lastStaffPatSig = buildStaffPatSig(allPatients);
    lastStaffDocSig = buildStaffDocSig(allDoctors);
    lastStaffInqSig = buildStaffInqSig(staffOnlineInquiries);
    knownStaffPendingIds = new Set(
      (allPatients || [])
        .filter(p => !isInquiryRecord(p) && inApprovalStatus(p.status))
        .map(p => String(p.patient_id || p.id))
    );
    const nextInqMap = new Map();
    (staffOnlineInquiries || []).forEach(i => {
      if (i && i.id != null) {
        nextInqMap.set(Number(i.id), { unread: Boolean(i.staff_unread), count: Number(i.message_count || 0) });
      }
    });
    knownStaffUnreadInqMap = nextInqMap;
  }

  function startStaffLiveSync() {
    if (staffLivePoller || !window.LingkodLiveSync) return;
    staffLivePoller = window.LingkodLiveSync.createPoller({
      intervalMs: 5000,
      onTick: async (ctrl) => {
        const ts = Date.now();
        const [patResp, docResp, inqResp] = await Promise.all([
          fetch('/sdn/api/patients.php?_=' + ts, { credentials: 'same-origin', cache: 'no-store' }),
          fetch('/sdn/api/schedule.php?all=1&_=' + ts, { credentials: 'same-origin', cache: 'no-store' }),
          fetch('/sdn/api/inquiries.php?scope=staff&_=' + ts, { credentials: 'same-origin', cache: 'no-store' })
        ]);
        if (patResp.status === 401 || patResp.status === 403 || inqResp.status === 401) {
          ctrl.stop();
          return;
        }
        const [patRes, docRes, inqRes] = await Promise.all([
          patResp.ok ? patResp.json().catch(() => null) : null,
          docResp.ok ? docResp.json().catch(() => null) : null,
          inqResp.ok ? inqResp.json().catch(() => null) : null
        ]);

        const nextPatients = (patRes && patRes.success && Array.isArray(patRes.data)) ? patRes.data : null;
        const nextDoctors = (docRes && docRes.success && Array.isArray(docRes.data)) ? docRes.data : null;
        const nextInquiries = (inqRes && inqRes.success && Array.isArray(inqRes.inquiries)) ? inqRes.inquiries : null;

        const nextPatSig = nextPatients ? buildStaffPatSig(nextPatients) : lastStaffPatSig;
        const nextDocSig = nextDoctors ? buildStaffDocSig(nextDoctors) : lastStaffDocSig;
        const nextInqSig = nextInquiries ? buildStaffInqSig(nextInquiries) : lastStaffInqSig;

        const patChanged = Boolean(nextPatients && nextPatSig !== lastStaffPatSig);
        const docChanged = Boolean(nextDoctors && nextDocSig !== lastStaffDocSig);
        const inqChanged = Boolean(nextInquiries && nextInqSig !== lastStaffInqSig);

        if (!patChanged && !docChanged && !inqChanged) return;

        // Protect open row action popovers and doctor picker dropdowns from DOM replacement
        const hasOpenRowPopover = window.LingkodLiveSync.hasOpenElement('.row-menu-pop.open, .doc-picker-pop.open');

        let toastMsg = '';
        if (patChanged) {
          const newPending = nextPatients.filter(p =>
            !isInquiryRecord(p) && inApprovalStatus(p.status) && !knownStaffPendingIds.has(String(p.patient_id || p.id))
          );
          if (newPending.length > 0) {
            toastMsg = `${newPending.length} new appointment request${newPending.length > 1 ? 's' : ''} received.`;
          }
          allPatients = nextPatients;
          patientDetailsCache.clear();
        }

        if (docChanged) {
          allDoctors = nextDoctors;
          const userDept = (window.STAFF_DEPT || '').toLowerCase();
          departmentDoctors = allDoctors.filter(d => {
            const dDept = (d.department || '').toLowerCase();
            return !userDept || dDept.includes(userDept) || userDept.includes(dDept);
          });
        }

        let activeInqGainedMessages = false;
        if (inqChanged) {
          let newUnreadCount = 0;
          nextInquiries.forEach(i => {
            if (!i || i.id == null) return;
            const prev = knownStaffUnreadInqMap.get(Number(i.id));
            const curCount = Number(i.message_count || 0);
            if (i.staff_unread && (!prev || !prev.unread || curCount > prev.count)) {
              newUnreadCount++;
            }
            if (activeStaffInqId && Number(i.id) === Number(activeStaffInqId) && (!prev || curCount > prev.count)) {
              activeInqGainedMessages = true;
            }
          });
          if (!toastMsg && newUnreadCount > 0) {
            toastMsg = `${newUnreadCount} new patient inquiry update${newUnreadCount > 1 ? 's' : ''}.`;
          }
          staffOnlineInquiries = nextInquiries;
        }

        if (hasOpenRowPopover) {
          // Only update counters & notification bell while a row menu/picker is open; re-render tables next tick
          updateKPIsAndPillCounts();
          updateNotifications();
          return;
        }

        syncStaffLiveBaseline();
        refreshActiveViews();

        // If the currently viewed inquiry thread received a new patient reply, append/refresh messages without touching #stqReplyText
        if (activeInqGainedMessages && currentView === 'inquiries' && activeStaffInqId) {
          try {
            const tResp = await fetch(`/sdn/api/inquiries.php?scope=staff&id=${encodeURIComponent(activeStaffInqId)}&_=${Date.now()}`, {
              credentials: 'same-origin',
              cache: 'no-store'
            });
            const tData = tResp.ok ? await tResp.json().catch(() => null) : null;
            if (tData && tData.success && tData.inquiry && Number(activeStaffInqId) === Number(tData.inquiry.id)) {
              const replyBox = document.getElementById('stqReplyText');
              const draftText = replyBox ? replyBox.value : '';
              paintStaffInquiryModal(tData.inquiry, tData.messages || [], tData.patient_snapshot || activeStaffInqSnapshot);
              if (replyBox && replyBox.value !== draftText) replyBox.value = draftText;
            }
          } catch (_) { }
        }

        if (toastMsg) {
          showToast(toastMsg, 3200);
        }
      }
    });
    staffLivePoller.start();
  }

  function inApprovalStatus(st) {
    const s = (st || '').toLowerCase().trim();
    return s === 'for_approval' || s === 'pending' || s === 'for approval';
  }

  function isConfirmedStatus(st) {
    const s = (st || '').toLowerCase().trim();
    return s === 'approved' || s === 'confirmed';
  }

  function isInClinicStatus(st) {
    const s = (st || '').toLowerCase().trim();
    return s === 'arrived' || s === 'ongoing';
  }

  function isCancelledStatus(st) {
    const s = (st || '').toLowerCase().trim();
    return s === 'rejected' || s === 'cancelled' || s === 'no-show';
  }

  function isInquiryRecord(p) {
    if (!p) return false;
    return Boolean(
      p.inquiry_only == 1
      || p.inquiry_only === true
      || p.inquiry_only === '1'
      || String(p.consultation_nature || '').trim().toLowerCase() === 'general inquiry'
      || String(p.appointment_type || '').trim().toLowerCase() === 'inquiry'
      || String(p.reference_no || '').trim().toUpperCase().startsWith('INQ-')
    );
  }

  function isWalkinRecord(p) {
    if (!p || isInquiryRecord(p)) return false;
    return Boolean(
      p.unscheduled_walkin == 1
      || p.unscheduled_walkin === true
      || p.unscheduled_walkin === '1'
      || String(p.appointment_type || '').trim().toLowerCase() === 'walk-in'
    );
  }

  function getManilaTodayStr() {
    try {
      return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila' }).format(new Date());
    } catch (e) {
      return new Date().toISOString().split('T')[0];
    }
  }

  // ── 5. KPI, Notifications & Overview Renderer ──
  function updateKPIsAndPillCounts() {
    const todayStr = getManilaTodayStr();

    const todayVisits = allPatients.filter(p => {
      const st = (p.status || '').toLowerCase();
      if (st === 'registered' || isCancelledStatus(st)) return false;
      const apptDate = p.appointment_date ? String(p.appointment_date).split(' ')[0] : '';
      if (apptDate) return apptDate === todayStr;
      return Boolean(p.unscheduled_walkin && p.created_at && String(p.created_at).startsWith(todayStr));
    }).length;
    const onlineAppts = allPatients.filter(p => !isInquiryRecord(p) && !isWalkinRecord(p));
    const walkinAppts = allPatients.filter(p => isWalkinRecord(p));
    const legacyInquiries = allPatients.filter(p => isInquiryRecord(p));

    const forApproval = onlineAppts.filter(p => inApprovalStatus(p.status)).length;
    const confirmed = onlineAppts.filter(p => isConfirmedStatus(p.status)).length;
    const inClinic = onlineAppts.filter(p => isInClinicStatus(p.status)).length;
    const completed = onlineAppts.filter(p => (p.status || '').toLowerCase() === 'completed').length;
    const totalCompleted = allPatients.filter(p => (p.status || '').toLowerCase() === 'completed').length;
    const todayQueue = allPatients.filter(p => {
      if (isInquiryRecord(p)) return false;
      if (isInClinicStatus(p.status)) return true;
      if (!isConfirmedStatus(p.status)) return false;
      const apptDate = p.appointment_date ? String(p.appointment_date).split(' ')[0] : '';
      return apptDate === todayStr;
    }).length;
    const transferred = onlineAppts.filter(p => (p.status || '').toLowerCase() === 'transferred').length;
    const cancelled = onlineAppts.filter(p => isCancelledStatus(p.status)).length;

    const walkinConfirmed = walkinAppts.filter(p => isConfirmedStatus(p.status) || inApprovalStatus(p.status)).length;
    const walkinInClinic = walkinAppts.filter(p => isInClinicStatus(p.status)).length;
    const walkinCompleted = walkinAppts.filter(p => (p.status || '').toLowerCase() === 'completed').length;
    const walkinCancelled = walkinAppts.filter(p => isCancelledStatus(p.status)).length;

    const inqOpenCount = staffOnlineInquiries.filter(i => (i.status_key || 'open') === 'open').length
      + legacyInquiries.filter(p => inApprovalStatus(p.status)).length;
    const inqAnsweredCount = staffOnlineInquiries.filter(i => i.status_key === 'answered').length;
    const inqClosedCount = staffOnlineInquiries.filter(i => i.status_key === 'closed').length
      + legacyInquiries.filter(p => !inApprovalStatus(p.status)).length;
    const inquiries = staffOnlineInquiries.length + legacyInquiries.length;

    const setElText = (id, val) => {
      const el = document.getElementById(id);
      if (el) el.textContent = val;
    };

    setElText('kpiTotal', todayVisits);
    setElText('kpiPending', forApproval);
    setElText('kpiQueue', todayQueue);
    setElText('kpiCompleted', totalCompleted);

    setElText('kpiTotalSub', forApproval > 0 ? `${forApproval} awaiting confirmation` : 'Scheduled for today');
    setElText('kpiCompletedSub', 'Diagnosed and recorded');
    setElText('kpiQueueSub', 'Across all hospital wings');

    // Appointment Queue filter pills (online appointments only)
    setElText('pillCountAll', onlineAppts.length);
    setElText('pillCountPending', forApproval);
    setElText('pillCountApproved', confirmed);
    setElText('pillCountInClinic', inClinic);
    setElText('pillCountCompleted', completed);
    setElText('pillCountTransferred', transferred);
    setElText('pillCountCancelled', cancelled);

    // Walk-in Patients tab filter pills
    setElText('walkinCountAll', walkinAppts.length);
    setElText('walkinCountConfirmed', walkinConfirmed);
    setElText('walkinCountInClinic', walkinInClinic);
    setElText('walkinCountCompleted', walkinCompleted);
    setElText('walkinCountCancelled', walkinCancelled);

    // Inquiries tab filter pills
    setElText('inqCountAll', inquiries);
    setElText('inqCountOpen', inqOpenCount);
    setElText('inqCountAnswered', inqAnsweredCount);
    setElText('inqCountClosed', inqClosedCount);
  }

  const STAFF_NOTIF_READ_KEY = 'sdn_staff_notif_read_ids';
  let latestStaffNotifItems = [];

  function getStaffReadNotifSet() {
    try {
      const raw = localStorage.getItem(STAFF_NOTIF_READ_KEY);
      const arr = raw ? JSON.parse(raw) : [];
      return new Set(Array.isArray(arr) ? arr : []);
    } catch (e) {
      return new Set();
    }
  }

  function saveStaffReadNotifSet(setObj) {
    try {
      localStorage.setItem(STAFF_NOTIF_READ_KEY, JSON.stringify(Array.from(setObj).slice(-80)));
    } catch (e) { }
  }

  function formatStaffNotifTitle(raw) {
    const code = String(raw || '').trim();
    const map = {
      PATIENT_INQUIRY_SUBMITTED: 'New Patient Inquiry',
      PATIENT_BOOK_APPOINTMENT: 'New Appointment Booking',
      APPOINTMENT_CANCELLED: 'Appointment Cancelled',
      CONSULTATION_COMPLETED: 'Consultation Completed'
    };
    const upper = code.toUpperCase();
    if (map[upper]) return map[upper];
    if (/^[A-Z0-9]+(?:_[A-Z0-9]+)+$/.test(code)) {
      return code.toLowerCase().split('_').map(w => w ? w[0].toUpperCase() + w.slice(1) : '').join(' ');
    }
    return code || 'Clinic Notification';
  }

  function formatStaffNotifRelativeTime(rawTs) {
    if (!rawTs) return 'Just now';
    const str = String(rawTs).trim();
    const dt = new Date(/^\d{4}-\d{2}-\d{2}$/.test(str) ? str + 'T08:00:00' : str.replace(' ', 'T'));
    if (isNaN(dt.getTime())) return str;
    const diffSec = Math.floor((Date.now() - dt.getTime()) / 1000);
    if (diffSec < 60 && diffSec >= 0) return 'Just now';
    if (diffSec < 3600 && diffSec >= 0) return `${Math.floor(diffSec / 60)}m ago`;
    if (diffSec < 86400 && diffSec >= 0) return `${Math.floor(diffSec / 3600)}h ago`;
    return dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
  }

  window.markAllStaffNotificationsRead = function (e) {
    if (e) e.stopPropagation();
    const readSet = getStaffReadNotifSet();
    latestStaffNotifItems.forEach(item => readSet.add(item.id));
    saveStaffReadNotifSet(readSet);
    updateNotifications();
  };

  window.handleStaffNotificationClick = function (notifId, kind, targetRef) {
    if (notifId) {
      const readSet = getStaffReadNotifSet();
      readSet.add(notifId);
      saveStaffReadNotifSet(readSet);
    }
    closeStaffNotif();
    updateNotifications();
    if (kind === 'inquiry') {
      switchView('inquiries');
      const idNum = Number(targetRef);
      if (idNum > 0 && typeof window.openStaffInquiryThreadModal === 'function') {
        setTimeout(() => window.openStaffInquiryThreadModal(idNum), 60);
      } else if (targetRef && typeof window.openLegacyInquiryInSplitPane === 'function') {
        setTimeout(() => window.openLegacyInquiryInSplitPane(targetRef), 60);
      }
      return;
    }
    switchView('consultation');
    if (targetRef && typeof window.openAppointmentReviewModal === 'function') {
      setTimeout(() => window.openAppointmentReviewModal(targetRef), 60);
    } else if (targetRef && typeof window.openPatientDetailsModal === 'function') {
      setTimeout(() => window.openPatientDetailsModal(targetRef), 60);
    }
  };

  function updateNotifications() {
    const pendingOnline = allPatients.filter(p => !isInquiryRecord(p) && !isWalkinRecord(p) && inApprovalStatus(p.status));
    const activeWalkins = allPatients.filter(p => isWalkinRecord(p) && (isConfirmedStatus(p.status) || isInClinicStatus(p.status) || inApprovalStatus(p.status))).length;
    const openOnlineInquiries = staffOnlineInquiries.filter(i => (i.status_key || 'open') === 'open');
    const legacyPendingInq = allPatients.filter(p => isInquiryRecord(p) && inApprovalStatus(p.status));
    const openInquiries = openOnlineInquiries.length + legacyPendingInq.length;
    const pendingAll = allPatients.filter(p => inApprovalStatus(p.status));
    const inClinicCount = allPatients.filter(p => !isInquiryRecord(p) && isInClinicStatus(p.status)).length;
    const dotEl = document.getElementById('staffNotifDot');
    const badgeEl = document.getElementById('navQueueBadge');
    const walkinsBadgeEl = document.getElementById('navWalkinsBadge');
    const inquiriesBadgeEl = document.getElementById('navInquiriesBadge');
    const consultBadgeEl = document.getElementById('navConsultBadge');
    const followupsBadgeEl = document.getElementById('navFollowupsBadge');
    const listEl = document.getElementById('staffNotifList');

    if (badgeEl) {
      badgeEl.style.display = pendingOnline.length > 0 ? 'inline-flex' : 'none';
      badgeEl.textContent = pendingOnline.length;
    }
    if (walkinsBadgeEl) {
      walkinsBadgeEl.style.display = activeWalkins > 0 ? 'inline-flex' : 'none';
      walkinsBadgeEl.textContent = activeWalkins;
    }
    if (inquiriesBadgeEl) {
      inquiriesBadgeEl.style.display = openInquiries > 0 ? 'inline-flex' : 'none';
      inquiriesBadgeEl.textContent = openInquiries;
    }
    if (consultBadgeEl) {
      consultBadgeEl.style.display = inClinicCount > 0 ? 'inline-flex' : 'none';
      consultBadgeEl.textContent = inClinicCount;
    }
    if (followupsBadgeEl) {
      const fuSummary = computeFollowUpSummary();
      followupsBadgeEl.style.display = fuSummary.activeCount > 0 ? 'inline-flex' : 'none';
      followupsBadgeEl.textContent = fuSummary.activeCount;
    }

    const items = [];
    pendingOnline.forEach(p => {
      const dept = formatDeptLabel(p.department);
      const sched = formatRelativeRequestTime(p.appointment_date || p.created_at, p.scheduled_time, p.preferred_time_slot);
      const complaint = (p.chief_complaints || '').trim();
      items.push({
        id: `appt-${p.id || p.patient_id}`,
        kind: 'appointment',
        ref: String(p.patient_id || ''),
        title: formatStaffNotifTitle('PATIENT_BOOK_APPOINTMENT'),
        summary: `${p.full_name || 'Patient'} requested ${dept} (${sched})${complaint ? ` — ${complaint}` : ''}.`,
        time: formatStaffNotifRelativeTime(p.created_at || p.appointment_date),
        sortTs: new Date(String(p.created_at || p.appointment_date || '').replace(' ', 'T')).getTime() || 0
      });
    });

    openOnlineInquiries.forEach(inq => {
      const dept = formatDeptLabel(inq.department);
      const sla = getInquirySlaInfo(inq);
      items.push({
        id: `inq-${inq.id}`,
        kind: 'inquiry',
        ref: String(inq.id),
        title: sla.overdue ? 'Patient Inquiry · Needs Reply (>24h)' : formatStaffNotifTitle('PATIENT_INQUIRY_SUBMITTED'),
        summary: `${inq.patient_name || 'Patient'} (${dept}): ${inq.subject || inq.last_message_preview || 'New online inquiry.'}`,
        time: sla.relativeTime || formatStaffNotifRelativeTime(inq.latest_patient_message_at || inq.last_message_at || inq.created_at),
        sortTs: new Date(String(inq.latest_patient_message_at || inq.last_message_at || inq.created_at || '').replace(' ', 'T')).getTime() || 0
      });
    });

    legacyPendingInq.forEach(p => {
      const dept = formatDeptLabel(p.department);
      const sla = getInquirySlaInfo({ status_key: 'open', created_at: p.created_at || p.appointment_date });
      items.push({
        id: `linq-${p.id || p.patient_id}`,
        kind: 'inquiry',
        ref: String(p.patient_id || ''),
        title: sla.overdue ? 'Patient Inquiry · Needs Reply (>24h)' : formatStaffNotifTitle('PATIENT_INQUIRY_SUBMITTED'),
        summary: `${p.full_name || 'Patient'} (${dept}): ${p.chief_complaints || 'Online portal inquiry awaiting response.'}`,
        time: sla.relativeTime || formatStaffNotifRelativeTime(p.created_at || p.appointment_date),
        sortTs: new Date(String(p.created_at || p.appointment_date || '').replace(' ', 'T')).getTime() || 0
      });
    });

    items.sort((a, b) => b.sortTs - a.sortTs);
    latestStaffNotifItems = items.slice(0, 12);

    const readSet = getStaffReadNotifSet();
    const unreadCount = latestStaffNotifItems.filter(it => !readSet.has(it.id)).length;
    if (dotEl) dotEl.style.display = unreadCount > 0 ? 'block' : 'none';

    if (!listEl) return;
    if (!latestStaffNotifItems.length) {
      listEl.innerHTML = '<div class="staff-notif-empty">All caught up — no pending bookings or inquiries.</div>';
      return;
    }

    listEl.innerHTML = latestStaffNotifItems.map(item => {
      const isUnread = !readSet.has(item.id);
      const safeId = escapeHtml(item.id).replace(/'/g, '&#39;');
      const safeRef = escapeHtml(item.ref).replace(/'/g, '&#39;');
      return `
        <button type="button" class="staff-notif-item ${isUnread ? 'is-unread' : 'is-read'}" onclick="handleStaffNotificationClick('${safeId}', '${item.kind}', '${safeRef}')">
          <span class="staff-notif-indicator" aria-hidden="true"></span>
          <span class="staff-notif-body">
            <span class="staff-notif-top">
              <span class="staff-notif-item-title">${escapeHtml(item.title)}</span>
              <span class="staff-notif-time">${escapeHtml(item.time)}</span>
            </span>
            <span class="staff-notif-item-meta">${escapeHtml(item.summary)}</span>
          </span>
        </button>
      `;
    }).join('');
  }

  function formatDeptLabel(raw) {
    const s = String(raw || '').replace(/\bOPU\s+/gi, '').replace(/\s*\(OPU\)/gi, '').trim();
    if (!s || s.toLowerCase().includes('triage') || s.toLowerCase().includes('pending')) return 'General Medical';
    const low = s.toLowerCase();
    if (low === 'general' || low === 'general medical' || low === 'general medicine') return 'General Medical';
    if (low === 'neurology' || low === 'neuro') return 'Neurology';
    if (low === 'psychiatry' || low.includes('psych')) return 'Psychiatry';
    return s.replace(/\w\S*/g, w => w.charAt(0).toUpperCase() + w.slice(1).toLowerCase());
  }

  function formatRelativeRequestTime(dateStr, timeStr, preferredSlot) {
    const todayStr = new Date().toISOString().split('T')[0];
    const cleanDate = dateStr ? String(dateStr).split(' ')[0] : '';
    const timeLabel = preferredSlot || formatTime12(timeStr) || '8:00 AM';
    if (!cleanDate || cleanDate === todayStr) {
      return `Today, ${timeLabel}`;
    }
    const parts = formatDateBadge(cleanDate);
    return `${parts.monthDay}, ${timeLabel}`;
  }

  function renderOverviewStatusPill(st) {
    const s = (st || 'pending').toLowerCase();
    if (inApprovalStatus(s)) return '<span class="ov-status-pill is-pending">Pending</span>';
    if (isConfirmedStatus(s)) return '<span class="ov-status-pill is-confirmed">Confirmed</span>';
    if (s === 'arrived') return '<span class="ov-status-pill is-clinic">Checked In</span>';
    if (s === 'ongoing') return '<span class="ov-status-pill is-clinic">In Consultation</span>';
    return renderStatusPill(s);
  }

  function renderOverview() {
    const tbody = document.getElementById('overviewRequestsTableBody');
    if (!tbody) return;

    const rows = allPatients.filter(p => inApprovalStatus(p.status)).slice(0, 8);

    if (!rows.length) {
      tbody.innerHTML = '<tr><td colspan="4" class="modern-table-empty">No pending appointment requests awaiting confirmation right now.</td></tr>';
      return;
    }

    tbody.innerHTML = rows.map(p => {
      const s = (p.status || 'pending').toLowerCase();
      const isPending = inApprovalStatus(s);
      const isInquiry = isInquiryRecord(p);
      const timeText = isInquiry
        ? 'Inquiry Only · Online Portal'
        : formatRelativeRequestTime(p.appointment_date || p.created_at, p.scheduled_time, p.preferred_time_slot);
      const pid = escapeHtml(p.patient_id);
      const inquiryBadge = isInquiry
        ? '<span class="patient-type-badge" style="margin-left:6px;background:#fef3c7;color:#92400e;border:1px solid #fde68a;">Inquiry</span>'
        : '';

      const actionBtn = isPending
        ? `<button type="button" class="ov-action-link" onclick="openAppointmentReviewModal('${pid}')">Review</button>`
        : `<button type="button" class="ov-action-link" onclick="openPatientDetailsModal('${pid}')">Manage</button>`;

      return `
        <tr>
          <td class="cell-primary">
            <div class="staff-patient-cell">
              ${renderPatientMiniAvatar(p, 34)}
              <div class="staff-patient-cell-text">
                <div>${escapeHtml(p.full_name || 'Patient')}${inquiryBadge}</div>
                <div class="ov-row-meta">${escapeHtml(p.reference_no || p.patient_id || '')}</div>
              </div>
            </div>
          </td>
          <td>${escapeHtml(timeText)}</td>
          <td>${renderOverviewStatusPill(s)}</td>
          <td class="col-actions">${actionBtn}</td>
        </tr>
      `;
    }).join('');
  }

  // ── 5B. Doctor Schedules (Organized per Department) ──
  function normalizeSchedDept(raw) {
    const s = String(raw || '').toLowerCase();
    if (s.includes('psych') || s.includes('opu')) return 'psychiatry';
    if (s.includes('neuro')) return 'neurology';
    if (s.includes('general')) return 'general';
    return 'other';
  }

  function isDocAvailable(status) {
    const s = String(status || '').toLowerCase().trim();
    return s === 'in' || s === 'in_clinic' || s === 'available' || s === 'on duty';
  }

  function normalizeDoctorName(name) {
    return String(name || '')
      .toLowerCase()
      .replace(/^dr\.?\s*/i, '')
      .replace(/,?\s*md$/i, '')
      .replace(/\s+/g, ' ')
      .trim();
  }

  function getDoctorTodayLoad(docName) {
    const todayStr = getManilaTodayStr();
    const cleanTarget = normalizeDoctorName(docName);
    if (!cleanTarget) return 0;
    return allPatients.filter(p => {
      const st = (p.status || '').toLowerCase();
      if (isCancelledStatus(st) || st === 'transferred') return false;
      const pDate = (p.appointment_date || p.created_at || '').split(' ')[0];
      if (pDate !== todayStr) return false;
      const assigned = normalizeDoctorName(p.assigned_doctor);
      return assigned && assigned === cleanTarget;
    }).length;
  }

  window.setSchedDeptCategory = function (dept) {
    schedDept = dept || 'all';
    document.querySelectorAll('#view-schedules .dept-category-tabs .dept-tab').forEach(btn => {
      btn.classList.toggle('active', btn.dataset.dept === schedDept);
    });
    renderDoctorSchedules();
  };

  window.resetScheduleFilters = function () {
    schedDept = 'all';
    schedSearch = '';
    schedSpec = 'all';
    schedStatus = 'all';
    schedSort = 'dept_name';

    const sInput = document.getElementById('schedSearchInput');
    if (sInput) sInput.value = '';
    const spSelect = document.getElementById('schedSpecFilter');
    if (spSelect) spSelect.value = 'all';
    const stSelect = document.getElementById('schedStatusFilter');
    if (stSelect) stSelect.value = 'all';
    const soSelect = document.getElementById('schedSortSelect');
    if (soSelect) soSelect.value = 'dept_name';

    document.querySelectorAll('#view-schedules .dept-category-tabs .dept-tab').forEach(btn => {
      btn.classList.toggle('active', btn.dataset.dept === 'all');
    });
    renderDoctorSchedules();
  };

  function getStaffDeptKey() {
    return normalizeSchedDept(window.STAFF_DEPT || 'General Medical');
  }

  function getStaffDeptDoctors() {
    const deptKey = getStaffDeptKey();
    const matched = (allDoctors || []).filter(d => normalizeSchedDept(d.department) === deptKey);
    return matched.length ? matched : (departmentDoctors || []);
  }

  function populateScheduleSpecializations() {
    const selectEl = document.getElementById('schedSpecFilter');
    if (!selectEl) return;
    const specs = [...new Set(
      getStaffDeptDoctors()
        .map(d => String(d.specialization || '').trim())
        .filter(Boolean)
    )].sort((a, b) => a.localeCompare(b));

    const prev = schedSpec;
    selectEl.innerHTML = '<option value="all">All Specializations</option>' +
      specs.map(sp => `<option value="${escapeHtml(sp)}">${escapeHtml(sp)}</option>`).join('');
    if (specs.includes(prev)) {
      selectEl.value = prev;
    } else {
      schedSpec = 'all';
      selectEl.value = 'all';
    }
  }

  let staffCalYear = new Date().getFullYear();
  let staffCalMonth = new Date().getMonth();
  let staffCalActiveYmd = null;
  let staffCalSelectedYmd = null;

  function toLocalYmd(dateObj) {
    const y = dateObj.getFullYear();
    const m = String(dateObj.getMonth() + 1).padStart(2, '0');
    const d = String(dateObj.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }

  function getPatientsForDateInDept(ymd) {
    const deptKey = getStaffDeptKey();
    return (allPatients || []).filter(p => {
      if (!p.appointment_date || String(p.appointment_date).slice(0, 10) !== ymd) return false;
      const st = String(p.status || '').toLowerCase();
      if (st === 'cancelled' || st === 'rejected' || st === 'no-show') return false;
      return normalizeSchedDept(p.department) === deptKey;
    });
  }

  function getDoctorLoadForDate(docName, ymd) {
    const normDoc = normalizeDoctorName(docName);
    if (!normDoc) return 0;
    return getPatientsForDateInDept(ymd).filter(p => normalizeDoctorName(p.assigned_doctor) === normDoc).length;
  }

  function formatMinutes12(mins) {
    const h24 = Math.floor(mins / 60);
    const m = mins % 60;
    const ampm = h24 >= 12 ? 'PM' : 'AM';
    const h12 = h24 % 12 || 12;
    return `${h12}:${String(m).padStart(2, '0')} ${ampm}`;
  }

  function getClinicBlocksForDate(filteredDocs, dateObj, todayDate, todayYmd, dayPatients) {
    const dow = dateObj.getDay();
    if (dow === 0) return []; // Sundays closed
    const ymd = toLocalYmd(dateObj);

    const maxHorizonDate = new Date(todayDate);
    maxHorizonDate.setDate(maxHorizonDate.getDate() + 60);
    const withinHorizon = dateObj <= maxHorizonDate;
    const hasBookedPatients = (dayPatients || []).length > 0;
    const explicitFutureDocs = filteredDocs.filter(d => {
      if (Array.isArray(d.schedule_dates) && d.schedule_dates.length > 0) {
        return d.schedule_dates.some(sd => String(sd.schedule_date || '').slice(0, 10) === ymd);
      }
      return d.schedule_date && String(d.schedule_date).slice(0, 10) === ymd;
    });

    if (!withinHorizon && !hasBookedPatients && !explicitFutureDocs.length) {
      return [];
    }

    const activeDocs = [];
    filteredDocs.forEach(d => {
      if (Array.isArray(d.schedule_dates) && d.schedule_dates.length > 0) {
        const match = d.schedule_dates.find(sd => String(sd.schedule_date || '').slice(0, 10) === ymd);
        if (match) {
          activeDocs.push(Object.assign({}, d, {
            schedule_start: match.start_time || d.schedule_start,
            schedule_end: match.end_time || d.schedule_end,
            schedule_start_fmt: formatTime12(match.start_time || d.schedule_start),
            schedule_end_fmt: formatTime12(match.end_time || d.schedule_end),
            _totalSlots: Math.min(100, Math.max(1, parseInt(match.total_slots, 10) || d._totalSlots || 20))
          }));
        }
        return;
      }
      const sDate = d.schedule_date ? String(d.schedule_date).slice(0, 10) : '';
      if (!(sDate && sDate >= todayYmd && sDate !== ymd)) {
        activeDocs.push(d);
      }
    });

    return groupDoctorsBySpecialization(activeDocs).map(({ spec, docs }) => {
      const starts = docs.map(d => parseTimeMinutes(d.schedule_start, 480));
      const ends = docs.map(d => parseTimeMinutes(d.schedule_end, 1020));
      const clinicHours = `${formatMinutes12(Math.min(...starts))} – ${formatMinutes12(Math.max(...ends))}`;
      return {
        spec,
        shortLabel: spec,
        clinicHours,
        docs
      };
    });
  }

  window.changeStaffCalMonth = function (delta) {
    staffCalMonth += delta;
    if (staffCalMonth < 0) {
      staffCalMonth = 11;
      staffCalYear--;
    } else if (staffCalMonth > 11) {
      staffCalMonth = 0;
      staffCalYear++;
    }
    renderDoctorSchedules();
  };

  window.jumpStaffCalToday = function () {
    const now = new Date();
    staffCalYear = now.getFullYear();
    staffCalMonth = now.getMonth();
    staffCalSelectedYmd = toLocalYmd(now);
    renderDoctorSchedules();
  };

  window.closeStaffCalDayModal = function () {
    const m = document.getElementById('staffCalDayModal');
    if (m) m.classList.remove('open');
    staffCalActiveYmd = null;
  };

  function openStaffCalDayModal(dateObj, dayDocs, dayPatients) {
    const modal = document.getElementById('staffCalDayModal');
    const titleEl = document.getElementById('staffCalModalTitle');
    const subEl = document.getElementById('staffCalModalSub');
    const bodyEl = document.getElementById('staffCalModalBody');
    if (!modal || !bodyEl) return;

    const ymd = toLocalYmd(dateObj);
    staffCalActiveYmd = ymd;
    const formatted = dateObj.toLocaleDateString('en-US', {
      weekday: 'long',
      month: 'long',
      day: 'numeric',
      year: 'numeric'
    });
    const availCount = dayDocs.filter(d => d._isIn).length;
    const deptTitle = window.STAFF_DEPT || 'General Medical';
    if (titleEl) titleEl.textContent = formatted;
    if (subEl) {
      subEl.textContent = `${deptTitle} · ${dayDocs.length} physician${dayDocs.length === 1 ? '' : 's'} (${availCount} available) · ${dayPatients.length} booked`;
    }

    const rowsHtml = dayDocs.map(d => {
      const docName = d.name && d.name.startsWith('Dr.') ? d.name : `Dr. ${d.name || 'Physician'}`;
      const spec = d.specialization || 'General Practice';
      const startFmt = d.schedule_start_fmt || formatTime12(d.schedule_start);
      const endFmt = d.schedule_end_fmt || formatTime12(d.schedule_end);
      const hours = (startFmt && endFmt) ? `${startFmt} – ${endFmt}` : '8:00 AM – 5:00 PM';
      const dayLoad = getDoctorLoadForDate(d.name, ymd);
      const pct = Math.min(100, Math.round((dayLoad / d._totalSlots) * 100));

      const cleanDocName = String(docName || '').replace(/^dr\.?\s*/i, '').replace(/,?\s*md$/i, '').trim();
      const docParts = cleanDocName.split(/\s+/).filter(Boolean);
      const docInit = docParts.length > 1
        ? (docParts[0][0] + docParts[docParts.length - 1][0]).toUpperCase()
        : (cleanDocName.slice(0, 2).toUpperCase() || 'DR');
      const avatarThumb = d.profile_image
        ? `<span class="entity-avatar-sm"><img src="${escapeHtml(d.profile_image)}" alt="${escapeHtml(docName)}" onerror="this.style.display='none';this.nextElementSibling.style.display='inline';"><span style="display:none;">${escapeHtml(docInit)}</span></span>`
        : `<span class="entity-avatar-sm">${escapeHtml(docInit)}</span>`;

      return `
        <tr>
          <td class="cell-primary">
            <div class="table-person-cell">
              ${avatarThumb}
              <span>${escapeHtml(docName)}</span>
            </div>
          </td>
          <td class="cell-secondary">${escapeHtml(spec)}</td>
          <td class="cell-tabular">${escapeHtml(hours)}</td>
          <td class="cell-tabular">
            <div class="sched-cap-wrap">
              <span class="sched-cap-text"><strong>${dayLoad}</strong> <span class="capacity-total">/ ${d._totalSlots}</span></span>
              <div class="sched-cap-bar"><div class="sched-cap-fill" style="width:${pct}%"></div></div>
            </div>
          </td>
          <td>
            <span class="table-status-indicator ${d._isIn ? 'is-active' : 'is-inactive'}">
              <span class="status-dot"></span>${d._isIn ? 'Available' : 'Out'}
            </span>
          </td>
          <td class="col-actions">
            <select class="staff-cal-status-pill ${d._isIn ? 'status-in' : 'status-out'}" onchange="updateDocStatus(${Number(d.id)}, this.value, this)" aria-label="Availability for ${escapeHtml(docName)}">
              <option value="in" ${d._isIn ? 'selected' : ''}>&#9679; On Duty</option>
              <option value="out" ${!d._isIn ? 'selected' : ''}>&#9679; Off Duty</option>
            </select>
          </td>
        </tr>
      `;
    }).join('');

    const doctorsSection = dayDocs.length ? `
      <div class="staff-cal-modal-card">
        <div class="staff-cal-modal-card-head">
          <span>Physicians on Schedule</span>
          <span class="staff-cal-modal-count">${dayDocs.length}</span>
        </div>
        <div class="table-wrap staff-cal-modal-scroll">
          <table class="clean-table staff-cal-modal-table is-docs">
            <thead>
              <tr>
                <th>Physician</th>
                <th>Specialization</th>
                <th>Schedule Hours</th>
                <th>Booked / Cap</th>
                <th>Status</th>
                <th>Availability</th>
              </tr>
            </thead>
            <tbody>${rowsHtml}</tbody>
          </table>
        </div>
      </div>
    ` : '';

    const patientsSection = dayPatients.length ? `
      <div class="staff-cal-modal-card">
        <div class="staff-cal-modal-card-head">
          <span>Booked Patients</span>
          <span class="staff-cal-modal-count">${dayPatients.length}</span>
        </div>
        <div class="table-wrap staff-cal-modal-booked-scroll">
          <table class="clean-table staff-cal-modal-table is-booked">
            <thead>
              <tr>
                <th>Patient</th>
                <th>Assigned Physician</th>
                <th>Time</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              ${dayPatients.map(p => `
                <tr class="staff-cal-modal-patient-row" onclick="closeStaffCalDayModal(); openPatientDetailsModal('${escapeHtml(p.patient_id)}')">
                  <td class="cell-primary">${escapeHtml(p.full_name || 'Patient')}</td>
                  <td class="cell-secondary">${escapeHtml(p.assigned_doctor || 'Unassigned')}</td>
                  <td class="cell-tabular">${escapeHtml(p.preferred_time_slot || (p.scheduled_time ? formatTime12(p.scheduled_time) : '8:00 AM'))}</td>
                  <td class="col-status-right">${renderOverviewStatusPill(p.status || 'pending')}</td>
                </tr>
              `).join('')}
            </tbody>
          </table>
        </div>
      </div>
    ` : '';

    bodyEl.innerHTML = (doctorsSection + patientsSection) || '<div style="padding:24px;text-align:center;color:#64748b;">No doctor schedules for this date.</div>';
    modal.classList.add('open');
  }

  function groupDoctorsBySpecialization(docs) {
    const map = new Map();
    docs.forEach(d => {
      const spec = String(d.specialization || 'General Practice').trim() || 'General Practice';
      if (!map.has(spec)) map.set(spec, []);
      map.get(spec).push(d);
    });
    return Array.from(map.entries()).map(([spec, list]) => ({ spec, docs: list }));
  }

  function renderStaffCalInspector(panelEl, entry, deptTitle) {
    if (!panelEl) return;
    if (!entry) {
      panelEl.innerHTML = `
        <div class="staff-cal-panel-head">
          <div>
            <div class="staff-cal-panel-date">Select a Clinic Day</div>
            <div class="staff-cal-panel-meta">${escapeHtml(deptTitle)}</div>
          </div>
        </div>
        <div class="staff-cal-empty">Click any open date on the calendar to inspect scheduled physicians, specializations, and booked patients.</div>
      `;
      return;
    }

    const { dateObj, docs, patients } = entry;
    const ymd = toLocalYmd(dateObj);
    const fullDate = dateObj.toLocaleDateString('en-US', {
      weekday: 'long',
      month: 'short',
      day: 'numeric',
      year: 'numeric'
    });
    const availCount = docs.filter(d => d._isIn).length;
    const metaText = docs.length
      ? `${availCount} of ${docs.length} on duty · ${patients.length} booked`
      : `${patients.length} recorded visit${patients.length === 1 ? '' : 's'}`;

    const bookedHtml = patients.length ? `
      <div>
        <div class="staff-cal-panel-section-title">
          <span>Booked Patients</span>
          <span>${patients.length}</span>
        </div>
        <div class="staff-cal-booked-list">
          ${patients.map(p => {
      const nameParts = String(p.full_name || 'PT').trim().split(/\s+/).filter(Boolean);
      const init = (nameParts.slice(0, 2).map(w => w[0]).join('') || 'PT').toUpperCase();
      return `
            <button type="button" class="staff-cal-booked-item" onclick="openPatientDetailsModal('${escapeHtml(p.patient_id)}')">
              <span class="staff-cal-booked-avatar" aria-hidden="true">${escapeHtml(init)}</span>
              <div class="staff-cal-booked-info">
                <div class="staff-cal-booked-name">${escapeHtml(p.full_name || 'Patient')}</div>
                <div class="staff-cal-booked-meta">${escapeHtml(p.preferred_time_slot || (p.scheduled_time ? formatTime12(p.scheduled_time) : '8:00 AM'))} &middot; ${escapeHtml(p.assigned_doctor || 'Unassigned')}</div>
              </div>
              <div class="staff-cal-booked-status">${renderOverviewStatusPill(p.status || 'pending')}</div>
            </button>
          `;
    }).join('')}
        </div>
      </div>
    ` : '';

    const docsHtml = docs.length ? `
      <div>
        <div class="staff-cal-panel-section-title">
          <span>Physicians &amp; Specializations</span>
          <span>${docs.length}</span>
        </div>
        <div class="staff-cal-doc-list">
          ${docs.map(d => {
      const docName = d.name && d.name.startsWith('Dr.') ? d.name : `Dr. ${d.name || 'Physician'}`;
      const spec = d.specialization || 'General Practice';
      const startFmt = d.schedule_start_fmt || formatTime12(d.schedule_start);
      const endFmt = d.schedule_end_fmt || formatTime12(d.schedule_end);
      const hours = (startFmt && endFmt) ? `${startFmt} – ${endFmt}` : '8:00 AM – 5:00 PM';
      const dayLoad = getDoctorLoadForDate(d.name, ymd);
      const pct = Math.min(100, Math.round((dayLoad / d._totalSlots) * 100));
      const cleanName = String(docName).replace(/^dr\.?\s*/i, '').replace(/,?\s*md$/i, '').trim();
      const parts = cleanName.split(/\s+/).filter(Boolean);
      const init = parts.length > 1 ? (parts[0][0] + parts[parts.length - 1][0]).toUpperCase() : (cleanName.slice(0, 2).toUpperCase() || 'DR');
      const avatar = d.profile_image
        ? `<img src="${escapeHtml(d.profile_image)}" alt="" onerror="this.remove();">`
        : escapeHtml(init);

      return `
              <div class="staff-cal-doc-card${d._isIn ? '' : ' is-out'}">
                <div class="staff-cal-doc-top">
                  <div class="staff-cal-doc-person">
                    <span class="staff-cal-doc-avatar" aria-hidden="true">${avatar}</span>
                    <div class="staff-cal-doc-text">
                      <div class="staff-cal-doc-name">${escapeHtml(docName)}</div>
                      <div class="staff-cal-doc-spec">${escapeHtml(spec)}</div>
                    </div>
                  </div>
                  <select class="staff-cal-status-pill ${d._isIn ? 'status-in' : 'status-out'}" onchange="updateDocStatus(${Number(d.id)}, this.value, this)" aria-label="Availability for ${escapeHtml(docName)}">
                    <option value="in" ${d._isIn ? 'selected' : ''}>&#9679; On Duty</option>
                    <option value="out" ${!d._isIn ? 'selected' : ''}>&#9679; Off Duty</option>
                  </select>
                </div>
                <div class="staff-cal-doc-foot">
                  <span class="staff-cal-doc-hours">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>
                    ${escapeHtml(hours)}
                  </span>
                  <div class="staff-cal-doc-load" title="Booked slots / daily capacity">
                    <span class="staff-cal-load-text"><strong>${dayLoad}</strong> / ${d._totalSlots}</span>
                    <span class="staff-cal-mini-bar" aria-hidden="true"><span class="staff-cal-mini-fill" style="width:${pct}%"></span></span>
                  </div>
                </div>
              </div>
            `;
    }).join('')}
        </div>
      </div>
    ` : (!patients.length ? '<div class="staff-cal-empty">No matching physicians scheduled on this date.</div>' : '');

    panelEl.innerHTML = `
      <div class="staff-cal-panel-head">
        <div>
          <div class="staff-cal-panel-date">${escapeHtml(fullDate)}</div>
          <div class="staff-cal-panel-meta">${escapeHtml(metaText)}</div>
        </div>
        <button type="button" class="btn-clean outline sm" id="staffCalExpandDayBtn">Expand</button>
      </div>
      <div class="staff-cal-panel-body">
        ${bookedHtml}
        ${docsHtml}
      </div>
    `;

    document.getElementById('staffCalExpandDayBtn')?.addEventListener('click', () => {
      openStaffCalDayModal(dateObj, docs, patients);
    });
  }

  function renderDoctorSchedules() {
    const container = document.getElementById('doctorSchedulesContainer');
    if (!container) return;

    const docs = getStaffDeptDoctors();
    const setText = (id, val) => {
      const el = document.getElementById(id);
      if (el) el.textContent = val;
    };

    const availTotal = docs.filter(d => isDocAvailable(d.status)).length;
    setText('schedSummaryAvailable', `${availTotal} Available`);
    setText('schedSummaryOut', `${docs.length - availTotal} Out`);

    populateScheduleSpecializations();

    let filtered = docs.map(d => {
      const isIn = isDocAvailable(d.status);
      const totalSlots = Math.min(100, Math.max(1, parseInt(d.total_slots, 10) || 20));
      return Object.assign({}, d, {
        _isIn: isIn,
        _totalSlots: totalSlots
      });
    });

    if (schedSearch) {
      const q = schedSearch.toLowerCase();
      filtered = filtered.filter(d =>
        (d.name || '').toLowerCase().includes(q) ||
        (d.specialization || '').toLowerCase().includes(q)
      );
    }

    if (schedSpec !== 'all') {
      filtered = filtered.filter(d => String(d.specialization || '').trim() === schedSpec);
    }

    if (schedStatus !== 'all') {
      filtered = filtered.filter(d => (schedStatus === 'in' ? d._isIn : !d._isIn));
    }

    filtered.sort((a, b) => (a.specialization || '').localeCompare(b.specialization || '') || (a.name || '').localeCompare(b.name || ''));

    const monthNames = [
      'January', 'February', 'March', 'April', 'May', 'June',
      'July', 'August', 'September', 'October', 'November', 'December'
    ];
    const todayDate = new Date();
    todayDate.setHours(0, 0, 0, 0);
    const todayYmd = toLocalYmd(todayDate);

    const firstDay = new Date(staffCalYear, staffCalMonth, 1).getDay();
    const daysInMonth = new Date(staffCalYear, staffCalMonth + 1, 0).getDate();
    const daysInPrev = new Date(staffCalYear, staffCalMonth, 0).getDate();

    const dayLookupMap = new Map();
    const dayMeta = [];
    let firstSelectableYmd = null;

    for (let day = 1; day <= daysInMonth; day++) {
      const cellDate = new Date(staffCalYear, staffCalMonth, day);
      cellDate.setHours(0, 0, 0, 0);
      const ymd = toLocalYmd(cellDate);
      const isPast = cellDate < todayDate;
      const isToday = ymd === todayYmd;
      const isSunday = cellDate.getDay() === 0;
      const dayPatients = getPatientsForDateInDept(ymd);
      const clinicBlocks = isPast ? [] : getClinicBlocksForDate(filtered, cellDate, todayDate, todayYmd, dayPatients);
      const dayDocsMap = new Map();
      clinicBlocks.forEach(b => b.docs.forEach(d => dayDocsMap.set(d.id, d)));
      const dayDocs = Array.from(dayDocsMap.values());
      const isOpen = !isPast && !isSunday && clinicBlocks.length > 0;
      const hasHistory = !isOpen && isPast && dayPatients.length > 0;

      if (isOpen || hasHistory) {
        dayLookupMap.set(ymd, { dateObj: cellDate, docs: isOpen ? dayDocs : [], patients: dayPatients });
        if (!firstSelectableYmd && isOpen) firstSelectableYmd = ymd;
      }
      dayMeta.push({ day, ymd, isPast, isToday, isSunday, dayPatients, dayDocs, isOpen, hasHistory });
    }

    if (!staffCalSelectedYmd || !dayLookupMap.has(staffCalSelectedYmd)) {
      staffCalSelectedYmd = dayLookupMap.has(todayYmd)
        ? todayYmd
        : (firstSelectableYmd || Array.from(dayLookupMap.keys())[0] || null);
    }

    let cellsHtml = '';
    for (let i = firstDay - 1; i >= 0; i--) {
      cellsHtml += `<div class="staff-cal-cell is-outside" aria-hidden="true"><div class="staff-cal-cell-head"><span class="staff-cal-day-num">${daysInPrev - i}</span></div></div>`;
    }

    for (const info of dayMeta) {
      const { day, ymd, isPast, isToday, isSunday, dayPatients, dayDocs, isOpen, hasHistory } = info;
      const isSelected = ymd === staffCalSelectedYmd;
      const headHtml = `
        <div class="staff-cal-cell-head">
          <span class="staff-cal-day-num">${day}</span>
          ${isToday ? '<span class="staff-cal-today-tag">Today</span>' : ''}
        </div>
      `;

      if (!isOpen) {
        const closedFoot = hasHistory
          ? `<div class="staff-cal-cell-foot"><span class="staff-cal-booked-pill is-history">${dayPatients.length} visit${dayPatients.length === 1 ? '' : 's'}</span></div>`
          : (!isPast && isSunday ? '<div class="staff-cal-closed-note">Closed</div>' : (!isPast ? '<div class="staff-cal-closed-note">No clinic</div>' : ''));
        if (hasHistory) {
          cellsHtml += `<button type="button" class="staff-cal-cell is-closed has-history${isSelected ? ' is-selected' : ''}" data-cal-ymd="${ymd}" aria-pressed="${isSelected}">${headHtml}${closedFoot}</button>`;
        } else {
          cellsHtml += `<div class="staff-cal-cell is-closed">${headHtml}${closedFoot}</div>`;
        }
        continue;
      }

      const inCount = dayDocs.filter(d => d._isIn).length;
      const outCount = dayDocs.length - inCount;
      let dutyHtml = '';
      if (inCount === 0) {
        dutyHtml = `<span class="staff-cal-duty-line is-out">All out</span>`;
      } else if (outCount > 0) {
        dutyHtml = `<span class="staff-cal-duty-line is-partial">${inCount} on duty &middot; ${outCount} out</span>`;
      } else {
        dutyHtml = `<span class="staff-cal-duty-line">${inCount} on duty</span>`;
      }

      const bookedBadge = dayPatients.length > 0
        ? `<span class="staff-cal-booked-pill">${dayPatients.length} booked</span>`
        : '';

      cellsHtml += `
        <button type="button" class="staff-cal-cell is-open${isToday ? ' is-today' : ''}${isSelected ? ' is-selected' : ''}" data-cal-ymd="${ymd}" aria-pressed="${isSelected}" aria-label="${monthNames[staffCalMonth]} ${day}, ${staffCalYear}: ${inCount} on duty, ${dayPatients.length} booked">
          ${headHtml}
          <div class="staff-cal-cell-foot">
            ${bookedBadge}
            ${dutyHtml}
          </div>
        </button>
      `;
    }

    const totalCells = firstDay + daysInMonth;
    const trailing = (7 - (totalCells % 7)) % 7;
    for (let d = 1; d <= trailing; d++) {
      cellsHtml += `<div class="staff-cal-cell is-outside" aria-hidden="true"><div class="staff-cal-cell-head"><span class="staff-cal-day-num">${d}</span></div></div>`;
    }

    const deptTitle = window.STAFF_DEPT || 'General Medical';
    container.innerHTML = `
      <div class="staff-cal-workspace">
        <div class="staff-cal-board">
          <div class="staff-cal-toolbar">
            <div class="staff-cal-month-title">${monthNames[staffCalMonth]} ${staffCalYear}</div>
            <div class="staff-cal-nav-group">
              <button type="button" class="staff-cal-nav-btn is-icon" id="staffCalPrevBtn" aria-label="Previous month" title="Previous month">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
              </button>
              <button type="button" class="staff-cal-nav-btn" id="staffCalTodayBtn">Today</button>
              <button type="button" class="staff-cal-nav-btn is-icon" id="staffCalNextBtn" aria-label="Next month" title="Next month">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
              </button>
            </div>
          </div>
          <div class="staff-cal-legend">
            <div class="staff-cal-legend-items">
              <span class="staff-cal-legend-item"><span class="staff-cal-dot is-open"></span>On Duty</span>
              <span class="staff-cal-legend-item"><span class="staff-cal-dot is-booked"></span>Booked Patients</span>
              <span class="staff-cal-legend-item"><span class="staff-cal-dot is-partial"></span>Partial Out</span>
              <span class="staff-cal-legend-item"><span class="staff-cal-dot is-closed"></span>Closed / Past</span>
            </div>
            <span>Select a date to view doctors &amp; specializations</span>
          </div>
          <div class="staff-cal-scroll">
            <div class="staff-cal-frame">
              <div class="staff-cal-weekdays">
                <div class="staff-cal-weekday">Sun</div>
                <div class="staff-cal-weekday">Mon</div>
                <div class="staff-cal-weekday">Tue</div>
                <div class="staff-cal-weekday">Wed</div>
                <div class="staff-cal-weekday">Thu</div>
                <div class="staff-cal-weekday">Fri</div>
                <div class="staff-cal-weekday">Sat</div>
              </div>
              <div class="staff-cal-grid">${cellsHtml}</div>
            </div>
          </div>
        </div>
        <aside class="staff-cal-panel" id="staffCalDayPanel" aria-label="Selected day schedule"></aside>
      </div>
    `;

    document.getElementById('staffCalPrevBtn')?.addEventListener('click', () => window.changeStaffCalMonth(-1));
    document.getElementById('staffCalNextBtn')?.addEventListener('click', () => window.changeStaffCalMonth(1));
    document.getElementById('staffCalTodayBtn')?.addEventListener('click', () => window.jumpStaffCalToday());

    const panelEl = document.getElementById('staffCalDayPanel');
    renderStaffCalInspector(panelEl, staffCalSelectedYmd ? dayLookupMap.get(staffCalSelectedYmd) : null, deptTitle);

    container.querySelectorAll('.staff-cal-cell[data-cal-ymd]').forEach(cell => {
      cell.addEventListener('click', () => {
        const ymd = cell.getAttribute('data-cal-ymd');
        if (!ymd || !dayLookupMap.has(ymd)) return;
        staffCalSelectedYmd = ymd;
        container.querySelectorAll('.staff-cal-cell.is-selected').forEach(el => {
          el.classList.remove('is-selected');
          el.setAttribute('aria-pressed', 'false');
        });
        cell.classList.add('is-selected');
        cell.setAttribute('aria-pressed', 'true');
        renderStaffCalInspector(panelEl, dayLookupMap.get(ymd), deptTitle);
      });
    });

    if (staffCalActiveYmd && dayLookupMap.has(staffCalActiveYmd)) {
      const modal = document.getElementById('staffCalDayModal');
      if (modal && modal.classList.contains('open')) {
        const entry = dayLookupMap.get(staffCalActiveYmd);
        openStaffCalDayModal(entry.dateObj, entry.docs, entry.patients);
      }
    }
  }

  document.getElementById('staffCalDayModal')?.addEventListener('click', (e) => {
    if (e.target && e.target.id === 'staffCalDayModal') closeStaffCalDayModal();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && document.getElementById('staffCalDayModal')?.classList.contains('open')) {
      closeStaffCalDayModal();
    }
  });

  // ── 6. Consultations View Renderer (Online Appointments Only) ──
  function renderConsultations() {
    renderStaffQueueCalendar();
    const tbody = document.getElementById('consultationsTableBody');
    if (!tbody) return;

    const filtered = allPatients.filter(p => {
      if (isInquiryRecord(p) || isWalkinRecord(p)) return false;
      if (consultDate) {
        const pDate = String(p.appointment_date || p.created_at || '').split(' ')[0];
        if (pDate !== consultDate) return false;
      }

      if (consultSearch) {
        const q = consultSearch.toLowerCase();
        const mName = (p.full_name || '').toLowerCase().includes(q);
        const mId = (p.patient_id || '').toLowerCase().includes(q) || (p.reference_no || '').toLowerCase().includes(q);
        const mPhone = (p.contact_number || '').includes(q);
        if (!mName && !mId && !mPhone) return false;
      }

      if (consultStatus !== 'all') {
        const s = (p.status || '').toLowerCase();
        if (consultStatus === 'for_approval' && !inApprovalStatus(s)) return false;
        if (consultStatus === 'approved' && !isConfirmedStatus(s)) return false;
        if (consultStatus === 'in_clinic' && !isInClinicStatus(s)) return false;
        if (consultStatus === 'completed' && s !== 'completed') return false;
        if (consultStatus === 'transferred' && s !== 'transferred') return false;
        if (consultStatus === 'cancelled' && !isCancelledStatus(s)) return false;
      }
      return true;
    });

    const getScheduleSortKey = (p) => {
      const dateStr = String(p.appointment_date || p.created_at || '').split(' ')[0];
      const dateMs = /^\d{4}-\d{2}-\d{2}$/.test(dateStr) ? Date.parse(dateStr + 'T00:00:00') : Number.MAX_SAFE_INTEGER;
      const slotRaw = String(p.preferred_time_slot || '').toLowerCase();
      let mins = 480;
      if (slotRaw.includes('afternoon')) mins = 780;
      else if (slotRaw.includes('morning')) mins = 480;
      else if (p.scheduled_time) mins = parseTimeMinutes(p.scheduled_time, 480);
      return dateMs + mins * 60000;
    };

    const getStatusPriority = (st) => {
      const s = String(st || '').toLowerCase().trim();
      if (s === 'ongoing') return 0;
      if (s === 'arrived') return 1;
      if (inApprovalStatus(s)) return 2;
      if (isConfirmedStatus(s)) return 3;
      if (s === 'completed') return 4;
      if (s === 'transferred') return 5;
      if (isCancelledStatus(s)) return 6;
      return 7;
    };

    filtered.sort((a, b) => {
      const idTie = (Number(b.id) || 0) - (Number(a.id) || 0);
      switch (consultSort) {
        case 'schedule_desc':
          return (getScheduleSortKey(b) - getScheduleSortKey(a)) || idTie;
        case 'status_priority':
          return (getStatusPriority(a.status) - getStatusPriority(b.status))
            || (getScheduleSortKey(a) - getScheduleSortKey(b))
            || idTie;
        case 'name_asc':
          return String(a.full_name || '').localeCompare(String(b.full_name || '')) || (getScheduleSortKey(a) - getScheduleSortKey(b));
        case 'name_desc':
          return String(b.full_name || '').localeCompare(String(a.full_name || '')) || (getScheduleSortKey(a) - getScheduleSortKey(b));
        case 'doctor_asc':
          return String(a.assigned_doctor || 'zzz').localeCompare(String(b.assigned_doctor || 'zzz')) || (getScheduleSortKey(a) - getScheduleSortKey(b));
        case 'created_desc':
          return (Date.parse(b.created_at || '') || 0) - (Date.parse(a.created_at || '') || 0) || idTie;
        case 'schedule_asc':
        default:
          return (getScheduleSortKey(a) - getScheduleSortKey(b)) || idTie;
      }
    });

    // Sync sortable column header states
    document.querySelectorAll('.consult-table thead th[data-consult-sort]').forEach(th => {
      const col = th.dataset.consultSort;
      let dir = 'none';
      if (col === 'schedule' && (consultSort === 'schedule_asc' || consultSort === 'schedule_desc')) {
        dir = consultSort === 'schedule_asc' ? 'ascending' : 'descending';
      } else if (col === 'name' && (consultSort === 'name_asc' || consultSort === 'name_desc')) {
        dir = consultSort === 'name_asc' ? 'ascending' : 'descending';
      } else if (col === 'doctor' && consultSort === 'doctor_asc') {
        dir = 'ascending';
      } else if (col === 'status' && consultSort === 'status_priority') {
        dir = 'ascending';
      }
      th.setAttribute('aria-sort', dir);
    });

    if (!filtered.length) {
      tbody.innerHTML = `
        <tr>
          <td colspan="6" class="table-empty-row">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
            <div>No consultations matching current filter criteria.</div>
          </td>
        </tr>
      `;
      return;
    }

    tbody.innerHTML = filtered.map(p => {
      const isInquiry = isInquiryRecord(p);
      const isOnline = !p.unscheduled_walkin;
      const isTeleconsult = !isInquiry && String(p.consultation_mode || '').trim().toLowerCase() === 'teleconsultation';
      const teleBadge = isTeleconsult
        ? '<span class="aq-tag is-tele">Teleconsult</span>'
        : '';
      const rawPriority = String(p.priority_category || '').trim();
      const priorityBadge = (rawPriority && rawPriority.toLowerCase() !== 'regular')
        ? `<span class="aq-tag is-priority" title="Priority Lane: ${escapeHtml(rawPriority)}">${escapeHtml(rawPriority)}</span>`
        : '';
      const typeTag = isInquiry
        ? '<span class="aq-tag is-inquiry">Inquiry</span>'
        : (isOnline
          ? `<span class="aq-tag is-online">Online</span>${teleBadge}${priorityBadge}`
          : `<span class="aq-tag is-walkin">Walk-in</span>${priorityBadge}${teleBadge}`);

      const dateParts = formatDateBadge(p.appointment_date || p.created_at);
      const timeLabel = p.preferred_time_slot || formatTime12(p.scheduled_time) || '8:00 AM';
      const statusNorm = (p.status || 'pending').toLowerCase();
      const statusPill = renderStatusPill(statusNorm);
      const isForApproval = inApprovalStatus(statusNorm);

      let primaryAction = '';
      let menuItems = '';
      const isLockedDoc = statusNorm === 'completed' || statusNorm === 'transferred' || isCancelledStatus(statusNorm);

      if (isInquiry && !isLockedDoc) {
        primaryAction = `<button type="button" class="btn-clean primary sm" onclick="openResolveInquiryModal('${escapeHtml(p.patient_id)}', '${escapeHtml(p.full_name)}')">Resolve</button>`;
        menuItems = `<button type="button" class="row-menu-item danger" onclick="handleReject('${escapeHtml(p.patient_id)}')">${isForApproval ? 'Decline' : 'Cancel'}</button>`;
      } else if (isForApproval) {
        primaryAction = `<button type="button" class="btn-clean primary sm" onclick="handleApprove('${escapeHtml(p.patient_id)}', this)">Approve</button>`;
        menuItems = `<button type="button" class="row-menu-item danger" onclick="handleReject('${escapeHtml(p.patient_id)}')">Decline</button>`;
      } else if (statusNorm === 'approved' || statusNorm === 'confirmed') {
        primaryAction = `<button type="button" class="btn-clean primary sm" onclick="handleCheckIn('${escapeHtml(p.patient_id)}', this)">Check in</button>`
          + `<button type="button" class="btn-clean outline sm" title="Preview &amp; Send SMS Reminder" onclick="openSmsPreviewForPatient('${escapeHtml(p.patient_id)}', ${Number(p.id) || 0})">Send SMS</button>`;
        menuItems = `<button type="button" class="row-menu-item danger" onclick="handleReject('${escapeHtml(p.patient_id)}')">Cancel</button>`;
      } else if (statusNorm === 'arrived' || statusNorm === 'ongoing') {
        menuItems = `<button type="button" class="row-menu-item" onclick="openConsultationWorkspace('${escapeHtml(p.patient_id)}')">Open in Consultation</button>`
          + `<button type="button" class="row-menu-item danger" onclick="handleReject('${escapeHtml(p.patient_id)}')">Cancel</button>`;
      }
      if (!isLockedDoc) {
        if (!isInquiry && (isForApproval || isTeleconsult)) {
          menuItems += `<button type="button" class="row-menu-item" onclick="openScheduleAssistModal('${escapeHtml(p.patient_id)}')">${isTeleconsult && !isForApproval ? 'Edit Teleconsult Link' : 'Call &amp; Reschedule'}</button>`;
        }
        if (!isInClinicStatus(statusNorm)) {
          menuItems += `<button type="button" class="row-menu-item" onclick="openTransferModal('${escapeHtml(p.patient_id)}')">Transfer Department</button>`;
        }
      }
      if (!isOnline && !isInquiry) {
        menuItems += `<button type="button" class="row-menu-item" onclick="openWalkinSlipForRecord('${escapeHtml(p.patient_id)}')">Digital Queue Slip</button>`;
      }
      menuItems += isForApproval
        ? `<button type="button" class="row-menu-item" onclick="openAppointmentReviewModal('${escapeHtml(p.patient_id)}')">Review Request</button>`
        : `<button type="button" class="row-menu-item" onclick="openPatientDetailsModal('${escapeHtml(p.patient_id)}')">View Record</button>`;

      const deptLabel = formatDeptLabel(p.department);

      let docCellHtml = '';
      if (isInquiry) {
        docCellHtml = '<span class="aq-doc-name is-muted">General Inquiry</span>';
      } else if (!isForApproval || isLockedDoc) {
        const hasDoc = Boolean(p.assigned_doctor && p.assigned_doctor !== 'None');
        const assignedName = hasDoc
          ? (p.assigned_doctor.startsWith('Dr.') ? p.assigned_doctor : 'Dr. ' + p.assigned_doctor)
          : 'Unassigned';
        docCellHtml = `<span class="aq-doc-name${hasDoc ? '' : ' is-muted'}" title="${escapeHtml(assignedName)}">${escapeHtml(assignedName)}</span>`;
      } else {
        docCellHtml = renderDocPickerCell(p);
      }

      const prevBadge = p.previous_appointment_date
        ? `<div class="aq-schedule-prev" title="Previous appointment">Prev: ${escapeHtml(p.previous_appointment_date)}</div>`
        : '';

      const scheduleCellHtml = isInquiry
        ? `<div class="aq-schedule"><div class="aq-schedule-date is-inquiry">Inquiry Only</div><div class="aq-schedule-time">No clinic slot</div></div>`
        : `<div class="aq-schedule"><div class="aq-schedule-date">${escapeHtml(dateParts.full)}</div><div class="aq-schedule-time">${escapeHtml(timeLabel)}</div>${prevBadge}</div>`;

      const complaintText = p.chief_complaints || (isInquiry ? 'General clinic inquiry' : 'General consultation');
      const safeRowPid = escapeHtml(p.patient_id);
      const rowOpenCall = isForApproval
        ? `openAppointmentReviewModal('${safeRowPid}')`
        : `openPatientDetailsModal('${safeRowPid}')`;

      return `
        <tr class="queue-row-clickable" onclick="if(!event.target.closest('button,select,input,a,.row-menu')){${rowOpenCall}}">
          <td>
            <div class="aq-patient-row">
              ${renderPatientMiniAvatar(p, 36)}
              <div class="aq-patient-info">
                <div class="aq-patient-head">
                  <span class="aq-patient-name">${escapeHtml(p.full_name || 'Patient')}</span>
                  ${typeTag}
                </div>
                <div class="aq-meta-line">
                  <span class="aq-ref-code">${escapeHtml(p.reference_no || p.patient_id)}</span>
                  ${p.contact_number ? `<span aria-hidden="true">&middot;</span><span>${escapeHtml(p.contact_number)}</span>` : ''}
                </div>
              </div>
            </div>
          </td>
          <td>${scheduleCellHtml}</td>
          <td>
            <div class="aq-dept-wrap">
              <span class="aq-dept-name"><span class="aq-dept-dot" aria-hidden="true"></span>${escapeHtml(deptLabel)}</span>
              <div class="aq-complaint" title="${escapeHtml(complaintText)}">${escapeHtml(complaintText)}</div>
            </div>
          </td>
          <td>${docCellHtml}</td>
          <td>${statusPill}</td>
          <td>
            <div class="row-actions">
              ${primaryAction}
              <div class="row-menu">
                <button type="button" class="row-menu-btn" aria-label="More actions" onclick="toggleRowMenu(event, this)">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.6"></circle><circle cx="12" cy="12" r="1.6"></circle><circle cx="19" cy="12" r="1.6"></circle></svg>
                </button>
                <div class="row-menu-pop">${menuItems}</div>
              </div>
            </div>
          </td>
        </tr>
      `;
    }).join('');
  }

  // ── 6B. Walk-in Patients View Renderer ──
  function renderWalkins() {
    const tbody = document.getElementById('walkinsTableBody');
    if (!tbody) return;

    const q = (walkinSearch || '').toLowerCase().trim();
    const filtered = allPatients.filter(p => {
      if (!isWalkinRecord(p)) return false;
      if (q) {
        const hay = `${p.full_name || ''} ${p.patient_id || ''} ${p.reference_no || ''} ${p.contact_number || ''} ${p.chief_complaints || ''} ${p.priority_category || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      if (walkinStatus !== 'all') {
        const s = (p.status || '').toLowerCase();
        if (walkinStatus === 'confirmed' && !(isConfirmedStatus(s) || inApprovalStatus(s))) return false;
        if (walkinStatus === 'in_clinic' && !isInClinicStatus(s)) return false;
        if (walkinStatus === 'completed' && s !== 'completed') return false;
        if (walkinStatus === 'cancelled' && !isCancelledStatus(s)) return false;
      }
      return true;
    });

    filtered.sort((a, b) => (Date.parse(b.created_at || '') || 0) - (Date.parse(a.created_at || '') || 0) || ((Number(b.id) || 0) - (Number(a.id) || 0)));

    if (!filtered.length) {
      tbody.innerHTML = `
        <tr>
          <td colspan="6" class="table-empty-row">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle></svg>
            <div>No walk-in patients matching current filter criteria.</div>
          </td>
        </tr>
      `;
      return;
    }

    tbody.innerHTML = filtered.map(p => {
      const rawPriority = String(p.priority_category || '').trim();
      const priorityBadge = (rawPriority && rawPriority.toLowerCase() !== 'regular')
        ? `<span class="aq-tag is-priority" title="Priority Lane: ${escapeHtml(rawPriority)}">${escapeHtml(rawPriority)}</span>`
        : '';
      const dateParts = formatDateBadge(p.appointment_date || p.created_at);
      const timeLabel = p.preferred_time_slot || formatTime12(p.scheduled_time) || '8:00 AM';
      const statusNorm = (p.status || 'confirmed').toLowerCase();
      const statusPill = renderStatusPill(statusNorm);
      const isLockedDoc = statusNorm === 'completed' || statusNorm === 'transferred' || isCancelledStatus(statusNorm);
      const deptLabel = formatDeptLabel(p.department);
      const hasDoc = Boolean(p.assigned_doctor && p.assigned_doctor !== 'None');
      const assignedName = hasDoc
        ? (p.assigned_doctor.startsWith('Dr.') ? p.assigned_doctor : 'Dr. ' + p.assigned_doctor)
        : 'Unassigned';

      const safePid = escapeHtml(p.patient_id);
      const safeRef = escapeHtml(p.reference_no || p.patient_id);
      const isCancelled = isCancelledStatus(statusNorm);

      let inlineButtons = '';
      if (isConfirmedStatus(statusNorm) || inApprovalStatus(statusNorm)) {
        inlineButtons =
          `<button type="button" class="btn-clean primary sm" onclick="handleCheckIn('${safePid}', this)">Check in</button>` +
          `<button type="button" class="btn-clean outline sm" onclick="openWalkinSlipForRecord('${safePid}')">Queue Slip</button>` +
          `<button type="button" class="btn-clean outline sm" onclick="openPatientDetailsModal('${safePid}')">View</button>` +
          `<button type="button" class="btn-clean danger-outline sm" onclick="handleReject('${safePid}')">Cancel</button>`;
      } else if (isInClinicStatus(statusNorm)) {
        inlineButtons =
          `<button type="button" class="btn-clean primary sm" onclick="openConsultationWorkspace('${safePid}')">Consult</button>` +
          `<button type="button" class="btn-clean outline sm" onclick="openWalkinSlipForRecord('${safePid}')">Queue Slip</button>` +
          `<button type="button" class="btn-clean danger-outline sm" onclick="handleReject('${safePid}')">Cancel</button>`;
      } else if (isCancelled) {
        inlineButtons =
          `<button type="button" class="btn-clean outline sm" onclick="openWalkinSlipForRecord('${safePid}')">Queue Slip</button>` +
          `<button type="button" class="btn-clean danger-outline sm px-2.5 py-1.5 text-xs font-medium text-rose-600 bg-white border border-rose-200 rounded-md hover:bg-rose-50" onclick="removeCancelledWalkin('${safePid}', '${safeRef}', this)">Remove</button>`;
      } else {
        inlineButtons =
          `<button type="button" class="btn-clean outline sm" onclick="openWalkinSlipForRecord('${safePid}')">Queue Slip</button>` +
          `<button type="button" class="btn-clean outline sm" onclick="openPatientDetailsModal('${safePid}')">View Record</button>`;
      }

      const complaintText = p.chief_complaints || 'OPD Walk-in consultation';
      return `
        <tr>
          <td>
            <div class="aq-patient-row">
              ${renderPatientMiniAvatar(p, 36)}
              <div class="aq-patient-info">
                <div class="aq-patient-head">
                  <span class="aq-patient-name">${escapeHtml(p.full_name || 'Patient')}</span>
                  <span class="aq-tag is-walkin">Walk-in</span>${priorityBadge}
                </div>
                <div class="aq-meta-line">
                  <span class="aq-ref-code">${safeRef}</span>
                  ${p.contact_number ? `<span aria-hidden="true">&middot;</span><span>${escapeHtml(p.contact_number)}</span>` : ''}
                </div>
              </div>
            </div>
          </td>
          <td>
            <div class="aq-schedule">
              <div class="aq-schedule-date">${escapeHtml(dateParts.full)}</div>
              <div class="aq-schedule-time">${escapeHtml(timeLabel)}</div>
            </div>
          </td>
          <td>
            <div class="aq-dept-wrap">
              <span class="aq-dept-name"><span class="aq-dept-dot" aria-hidden="true"></span>${escapeHtml(deptLabel)}</span>
              <div class="aq-complaint" title="${escapeHtml(complaintText)}">${escapeHtml(complaintText)}</div>
            </div>
          </td>
          <td><span class="aq-doc-name${hasDoc ? '' : ' is-muted'}" title="${escapeHtml(assignedName)}">${escapeHtml(assignedName)}</span></td>
          <td>${statusPill}</td>
          <td style="text-align:right; white-space:nowrap;">
            <div class="row-actions inline-flex items-center justify-end gap-1.5 whitespace-nowrap" style="display:inline-flex; align-items:center; justify-content:flex-end; gap:6px; white-space:nowrap;">
              ${inlineButtons}
            </div>
          </td>
        </tr>
      `;
    }).join('');
  }

  window.removeCancelledWalkin = async function (patientId, refLabel, triggerBtn) {
    if (!patientId) return;
    const accepted = await showConfirm({
      title: 'Remove Cancelled Walk-in',
      message: 'Permanently remove this cancelled walk-in entry from the Walk-in Patients list?',
      confirmText: 'Remove',
      cancelText: 'Cancel',
      danger: true
    });
    if (!accepted) return;

    if (triggerBtn) setButtonLoading(triggerBtn, true, 'Removing...');
    try {
      const res = await fetch('/sdn/api/patients.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'delete_cancelled_walkin', patient_id: patientId })
      }).then(r => r.json());
      if (!res || !res.success) {
        showToast((res && res.message) || 'Could not remove cancelled walk-in entry.', 3200, 'error');
        return;
      }
      allPatients = (allPatients || []).filter(p => String(p.patient_id) !== String(patientId));
      patientDetailsCache.delete(patientId);
      refreshActiveViews();
      syncStaffLiveBaseline();
      showToast(res.message || `Cancelled walk-in ${refLabel || patientId} removed.`);
      schedulePatientsSync();
    } catch (e) {
      showToast('Network error removing walk-in entry.', 3200, 'error');
    } finally {
      if (triggerBtn && triggerBtn.isConnected) setButtonLoading(triggerBtn, false);
    }
  };

  // ── 6C. Dedicated Inquiries View Renderer (Minimal Two-Pane Split Inbox) ──
  let activeStaffInqKey = null; // 'ticket:<id>' | 'legacy:<patient_id>'

  function formatInqRelativeElapsed(sec) {
    const s = Math.max(0, Math.floor(Number(sec) || 0));
    if (s < 60) return 'Just now';
    const mins = Math.floor(s / 60);
    if (mins < 60) return `${mins}m ago`;
    const hours = Math.floor(s / 3600);
    if (hours < 24) return `${hours}h ago`;
    const days = Math.floor(hours / 24);
    const remH = hours % 24;
    return remH > 0 ? `${days}d ${remH}h ago` : `${days}d ago`;
  }

  function getInquirySlaInfo(inq) {
    const stKey = String((inq && inq.status_key) || 'open').toLowerCase();
    const refRaw = (inq && (inq.latest_patient_message_at || inq.last_message_at || inq.created_at)) || '';
    const refMs = refRaw ? new Date(String(refRaw).replace(' ', 'T')).getTime() : NaN;
    const elapsedSec = Number.isFinite(refMs) ? Math.max(0, Math.floor((Date.now() - refMs) / 1000)) : 0;
    const isOpen = stKey === 'open';
    const overdue = isOpen && (Boolean(inq && inq.sla_overdue) || (Number.isFinite(refMs) && elapsedSec >= 86400));
    const relativeTime = (inq && inq.relative_time) || (Number.isFinite(refMs) ? formatInqRelativeElapsed(elapsedSec) : '');
    return { isOpen, overdue, relativeTime };
  }

  function renderInquiries() {
    const listEl = document.getElementById('inquiriesTableBody');
    if (!listEl) return;

    const q = (inquirySearch || '').toLowerCase().trim();
    const matchingTickets = staffOnlineInquiries.filter(item => {
      const sk = (item.status_key || 'open').toLowerCase();
      if (inquiryStatus === 'open' && sk !== 'open') return false;
      if (inquiryStatus === 'answered' && sk !== 'answered') return false;
      if (inquiryStatus === 'closed' && sk !== 'closed' && sk !== 'resolved') return false;
      if (q) {
        const hay = `${item.patient_name || ''} ${item.reference_no || ''} ${item.department || ''} ${item.subject || ''} ${item.last_message_preview || ''} ${item.patient_contact || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    const legacyRows = allPatients.filter(p => {
      if (!isInquiryRecord(p)) return false;
      const isPending = inApprovalStatus(p.status);
      if (inquiryStatus === 'open' && !isPending) return false;
      if (inquiryStatus === 'answered') return false;
      if (inquiryStatus === 'closed' && isPending) return false;
      if (q) {
        const hay = `${p.full_name || ''} ${p.patient_id || ''} ${p.reference_no || ''} ${p.chief_complaints || ''} ${p.contact_number || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    if (!matchingTickets.length && !legacyRows.length) {
      listEl.innerHTML = `
        <div class="inq-list-empty">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
          <div>No inquiries matching current filter.</div>
        </div>
      `;
      return;
    }

    const ticketHtml = matchingTickets.map(inq => {
      const key = `ticket:${Number(inq.id)}`;
      const isSelected = activeStaffInqKey === key;
      const stKey = (inq.status_key || 'open').toLowerCase();
      const dotCls = stKey === 'answered' ? 'is-answered' : (stKey === 'closed' ? 'is-closed' : 'is-open');
      const snippet = inq.subject || inq.last_message_preview || 'General inquiry';
      const ts = inq.last_activity_date || inq.submitted_date || '';
      const tm = inq.last_activity_time || inq.submitted_time || '';
      const sla = getInquirySlaInfo(inq);
      const topTimeLabel = sla.isOpen && sla.relativeTime ? sla.relativeTime : ts;
      const midRightHtml = sla.overdue
        ? '<span class="inq-sla-badge" title="Unanswered for more than 24 hours">Needs Reply &middot; &gt;24h</span>'
        : (tm ? `<span class="inq-item-subtime">${escapeHtml(tm)}</span>` : '');
      return `
        <button type="button" class="inq-list-item${isSelected ? ' is-active' : ''}${inq.staff_unread ? ' is-unread' : ''}" role="option" aria-selected="${isSelected ? 'true' : 'false'}" onclick="openStaffInquiryThreadModal(${Number(inq.id)})">
          <div class="inq-item-top">
            <span class="inq-item-name">
              <span class="inq-status-dot ${dotCls}" title="${escapeHtml(inq.status || 'Open')}" aria-hidden="true"></span>
              <span class="inq-item-name-text">${escapeHtml(inq.patient_name || 'Patient')}</span>
            </span>
            <span class="inq-item-time" title="${escapeHtml(`${ts} ${tm}`.trim())}">${escapeHtml(topTimeLabel)}</span>
          </div>
          <div class="inq-item-mid">
            <span class="inq-item-ref">${escapeHtml(inq.reference_no)}</span>
            ${midRightHtml}
          </div>
          <div class="inq-item-snippet">${escapeHtml(snippet)}</div>
        </button>
      `;
    }).join('');

    const legacyHtml = legacyRows.map(p => {
      const key = `legacy:${p.patient_id}`;
      const isSelected = activeStaffInqKey === key;
      const statusNorm = (p.status || 'pending').toLowerCase();
      const isPending = inApprovalStatus(statusNorm);
      const dotCls = isPending ? 'is-open' : 'is-closed';
      const dateParts = formatDateBadge(p.created_at || p.appointment_date);
      const safePid = escapeHtml(p.patient_id);
      const sla = getInquirySlaInfo({ status_key: isPending ? 'open' : 'closed', created_at: p.created_at || p.appointment_date });
      const topTimeLabel = isPending && sla.relativeTime ? sla.relativeTime : (dateParts.monthDay || '');
      const midRightHtml = sla.overdue
        ? '<span class="inq-sla-badge" title="Unanswered for more than 24 hours">Needs Reply &middot; &gt;24h</span>'
        : '<span class="inq-item-subtime">Portal Inquiry</span>';
      return `
        <button type="button" class="inq-list-item${isSelected ? ' is-active' : ''}" role="option" aria-selected="${isSelected ? 'true' : 'false'}" onclick="openLegacyInquiryInSplitPane('${safePid}')">
          <div class="inq-item-top">
            <span class="inq-item-name">
              <span class="inq-status-dot ${dotCls}" title="${escapeHtml(isPending ? 'For Approval' : 'Resolved')}" aria-hidden="true"></span>
              <span class="inq-item-name-text">${escapeHtml(p.full_name || 'Patient')}</span>
            </span>
            <span class="inq-item-time" title="${escapeHtml(dateParts.full || '')}">${escapeHtml(topTimeLabel)}</span>
          </div>
          <div class="inq-item-mid">
            <span class="inq-item-ref">${escapeHtml(p.reference_no || p.patient_id)}</span>
            ${midRightHtml}
          </div>
          <div class="inq-item-snippet">${escapeHtml(p.chief_complaints || 'General clinic inquiry')}</div>
        </button>
      `;
    }).join('');

    listEl.innerHTML = ticketHtml + legacyHtml;

    // On desktop, auto-select the first visible inquiry when the Inquiries view is open and nothing is selected
    const inqViewActive = document.getElementById('view-inquiries')?.classList.contains('active');
    if (inqViewActive && !activeStaffInqKey && window.innerWidth >= 1024) {
      if (matchingTickets.length) {
        openStaffInquiryThreadModal(Number(matchingTickets[0].id));
      } else if (legacyRows.length) {
        openLegacyInquiryInSplitPane(legacyRows[0].patient_id);
      }
    }
  }

  // ── 7. Records View Renderer (Grouped by Unique Patient, With Search & Sorting) ──
  function renderRecords() {
    const tbody = document.getElementById('recordsTableBody');
    if (!tbody) return;

    const completedRows = allPatients.filter(p => {
      if ((p.status || '').toLowerCase() !== 'completed') return false;
      if (recordsDateFrom || recordsDateTo) {
        const dStr = String(p.appointment_date || p.created_at || '').split(' ')[0];
        if (!/^\d{4}-\d{2}-\d{2}$/.test(dStr)) return false;
        if (recordsDateFrom && dStr < recordsDateFrom) return false;
        if (recordsDateTo && dStr > recordsDateTo) return false;
      }
      return true;
    });

    // Deduplicate by person-scoped identity (never merge different people on shared email/user_id)
    const groupedMap = new Map();
    const aliasMap = new Map();
    for (const row of completedRows) {
      const nameNorm = String(row.full_name || '').trim().toLowerCase().replace(/\s+/g, ' ');
      const birthVal = String(row.birthdate || '').trim();
      const emailNorm = String(row.email || '').trim().toLowerCase();
      const genderNorm = String(row.gender || '').trim().toLowerCase();

      const candidates = [];
      if (nameNorm && birthVal && birthVal !== '0000-00-00') candidates.push(`nb:${nameNorm}|${birthVal}`);
      if (nameNorm && emailNorm) candidates.push(`ne:${nameNorm}|${emailNorm}`);
      if (!candidates.length) {
        if (nameNorm && genderNorm) candidates.push(`ng:${nameNorm}|${genderNorm}`);
        else if (nameNorm) candidates.push(`n:${nameNorm}`);
        else if (row.hrn) candidates.push(`hrn:${String(row.hrn).trim().toLowerCase()}`);
        else candidates.push(`id:${row.id || row.patient_id}`);
      }

      let identityKey = null;
      for (const c of candidates) {
        if (aliasMap.has(c)) { identityKey = aliasMap.get(c); break; }
      }
      if (!identityKey) identityKey = candidates[0];
      for (const c of candidates) aliasMap.set(c, identityKey);

      const rowTs = new Date(row.appointment_date || row.created_at || 0).getTime() || 0;
      const existing = groupedMap.get(identityKey);

      if (!existing) {
        groupedMap.set(identityKey, {
          ...row,
          _latestTs: rowTs,
          _earliestId: Number(row.id) || Number.MAX_SAFE_INTEGER,
          _displayPatientId: row.canonical_patient_id || row.patient_id,
          _completedCount: 1,
          _allIds: [row.patient_id, row.reference_no].filter(Boolean)
        });
      } else {
        existing._completedCount += 1;
        if (row.patient_id) existing._allIds.push(row.patient_id);
        if (row.reference_no) existing._allIds.push(row.reference_no);

        // Preserve earliest original PT- ID
        const rowNumId = Number(row.id) || Number.MAX_SAFE_INTEGER;
        if (rowNumId < existing._earliestId) {
          existing._earliestId = rowNumId;
          existing._displayPatientId = row.canonical_patient_id || row.patient_id || existing._displayPatientId;
        }

        // Keep the most recent completed visit as the primary row summary
        if (rowTs > existing._latestTs || (rowTs === existing._latestTs && rowNumId > (Number(existing.id) || 0))) {
          const prevCount = existing._completedCount;
          const prevEarliest = existing._earliestId;
          const prevDisplayPid = existing._displayPatientId;
          const prevAllIds = existing._allIds;
          groupedMap.set(identityKey, {
            ...row,
            _latestTs: rowTs,
            _earliestId: prevEarliest,
            _displayPatientId: prevDisplayPid,
            _completedCount: prevCount,
            _allIds: prevAllIds
          });
        }
      }
    }

    const filtered = Array.from(groupedMap.values()).filter(p => {
      if (recordsSearch) {
        const q = recordsSearch.toLowerCase();
        const mName = (p.full_name || '').toLowerCase().includes(q);
        const mEmail = (p.email || '').toLowerCase().includes(q);
        const mId = (p._displayPatientId || '').toLowerCase().includes(q)
          || (p._allIds || []).some(id => String(id).toLowerCase().includes(q));
        const mHrn = (p.hrn || '').toLowerCase().includes(q);
        const mDoc = (p.assigned_doctor || '').toLowerCase().includes(q);
        const mComplaint = (p.chief_complaints || '').toLowerCase().includes(q);
        const mRecipient = (p.appointment_recipient || '').toLowerCase().includes(q)
          || (p.relationship_to_patient || '').toLowerCase().includes(q);
        if (!mName && !mEmail && !mId && !mHrn && !mDoc && !mComplaint && !mRecipient) return false;
      }

      return true;
    });

    filtered.sort((a, b) => {
      if (recordsSort === 'date_desc') {
        return new Date(b.appointment_date || b.created_at || 0) - new Date(a.appointment_date || a.created_at || 0);
      } else if (recordsSort === 'date_asc') {
        return new Date(a.appointment_date || a.created_at || 0) - new Date(b.appointment_date || b.created_at || 0);
      } else if (recordsSort === 'name_asc') {
        return (a.full_name || '').localeCompare(b.full_name || '');
      } else if (recordsSort === 'name_desc') {
        return (b.full_name || '').localeCompare(a.full_name || '');
      } else if (recordsSort === 'status') {
        return (a.status || '').localeCompare(b.status || '');
      }
      return 0;
    });

    if (!filtered.length) {
      tbody.innerHTML = `
        <tr>
          <td colspan="6" class="table-empty-row">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
            <div>No patient records match your search or sort filter.</div>
          </td>
        </tr>
      `;
      return;
    }

    tbody.innerHTML = filtered.map(p => {
      const dateParts = formatDateBadge(p.appointment_date || p.created_at);
      const timeLabel = p.preferred_time_slot || formatTime12(p.scheduled_time) || '8:00 AM';
      const statusPill = renderStatusPill(p.status);
      const docName = p.assigned_doctor && p.assigned_doctor !== 'None'
        ? (p.assigned_doctor.startsWith('Dr.') ? p.assigned_doctor : 'Dr. ' + p.assigned_doctor)
        : 'Attending Physician';

      const visitCount = Math.max(p._completedCount || 1, Number(p.completed_visit_count) || 1);
      const visitMeta = visitCount > 1 ? ` · ${visitCount} visits` : '';
      const displayPid = p._displayPatientId || p.canonical_patient_id || p.patient_id;
      const prevRecBadge = p.previous_appointment_date
        ? `<div class="date-stack-sub">Previous ${escapeHtml(p.previous_appointment_date)}${p.previous_appointment_time ? ' · ' + escapeHtml(p.previous_appointment_time) : ''}</div>`
        : '';

      const isOtherPatient = ['other patient', 'someone else / dependent'].includes(
        String(p.appointment_recipient || '').trim().toLowerCase()
      );
      const otherRelLabel = String(p.relationship_to_patient || '').trim() || 'Other Patient';
      const otherBadge = isOtherPatient
        ? `<span class="other-patient-pill">${escapeHtml(otherRelLabel)}</span>`
        : '';

      const safeRowPid = escapeHtml(p.patient_id);
      return `
        <tr class="records-row-clickable" onclick="openInlinePatientRecord('${safeRowPid}')">
          <td>
            <div class="staff-patient-cell">
              ${renderPatientMiniAvatar(p, 34)}
              <div class="staff-patient-cell-text">
                <div class="patient-cell-name"><span>${escapeHtml(p.full_name || 'Patient')}</span>${otherBadge}</div>
                <div class="patient-cell-meta">${escapeHtml(displayPid)} · ${escapeHtml(p.gender || '-')}${escapeHtml(visitMeta)}</div>
              </div>
            </div>
          </td>
          <td>
            <div class="date-stack">
              <div class="date-stack-main">${escapeHtml(dateParts.monthDay)}</div>
              <div class="date-stack-sub">${escapeHtml(dateParts.year)} · ${escapeHtml(timeLabel)}</div>
              ${prevRecBadge}
            </div>
          </td>
          <td>
            <div style="font-size:0.75rem; font-weight:700; color:#0369a1; margin-bottom:2px;">${escapeHtml(formatDeptLabel(p.department))}</div>
            <div style="max-width:240px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; color:#334155;">
              ${escapeHtml(p.chief_complaints || 'Routine Consultation')}
            </div>
          </td>
          <td>
            <div style="font-weight:500; color:#0f172a;">${escapeHtml(docName)}</div>
          </td>
          <td>${statusPill}</td>
          <td>
            <div class="table-action-group">
              <button type="button" class="btn-clean outline sm" onclick="event.stopPropagation(); openInlinePatientRecord('${safeRowPid}')">View Record</button>
            </div>
          </td>
        </tr>
      `;
    }).join('');
  }

  // ── 8. Formatting Helpers ──
  function formatDateBadge(rawDate) {
    if (!rawDate) return { month: 'NOW', day: '--', full: 'Today', monthDay: 'Today', year: '' };
    const clean = String(rawDate).split(' ')[0];
    const d = new Date(clean + 'T00:00:00');
    if (isNaN(d.getTime())) return { month: 'TBD', day: '--', full: rawDate, monthDay: String(rawDate), year: '' };
    const month = d.toLocaleDateString('en-US', { month: 'short' }).toUpperCase();
    const day = String(d.getDate());
    const monthDay = d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    const year = String(d.getFullYear());
    const full = d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    return { month, day, monthDay, year, full };
  }

  function formatTime12(t) {
    if (!t) return '';
    const parts = String(t).split(':');
    if (parts.length < 2) return t;
    let h = parseInt(parts[0], 10);
    const m = parts[1];
    if (isNaN(h)) return t;
    const ampm = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12;
    return `${h}:${m} ${ampm}`;
  }

  function renderStatusPill(st) {
    const s = (st || 'pending').toLowerCase();
    if (inApprovalStatus(s)) return '<span class="status-pill for_approval">For Approval</span>';
    if (isConfirmedStatus(s)) return '<span class="status-pill approved">Confirmed</span>';
    if (s === 'arrived') return '<span class="status-pill arrived">Checked In</span>';
    if (s === 'ongoing') return '<span class="status-pill ongoing">In Consultation</span>';
    if (s === 'completed') return '<span class="status-pill completed">Completed</span>';
    if (isCancelledStatus(s)) return '<span class="status-pill rejected">Cancelled</span>';
    return `<span class="status-pill transferred">${escapeHtml(ucFirst(s))}</span>`;
  }

  function parseTimeMinutes(t, fallbackMinutes = 480) {
    if (!t) return fallbackMinutes;
    const raw = String(t).trim().toUpperCase();
    const ampmMatch = raw.match(/^(\d{1,2}):(\d{2})(?::\d{2})?\s*(AM|PM)?$/);
    if (!ampmMatch) return fallbackMinutes;
    let h = parseInt(ampmMatch[1], 10);
    const m = parseInt(ampmMatch[2], 10);
    const mer = ampmMatch[3];
    if (isNaN(h) || isNaN(m)) return fallbackMinutes;
    if (mer === 'PM' && h < 12) h += 12;
    if (mer === 'AM' && h === 12) h = 0;
    return h * 60 + m;
  }

  function formatCompactHour(t, fallback) {
    const mins = parseTimeMinutes(t, fallback);
    const h24 = Math.floor(mins / 60);
    const m = mins % 60;
    const ampm = h24 >= 12 ? 'PM' : 'AM';
    const h12 = h24 % 12 || 12;
    return m === 0 ? `${h12}${ampm}` : `${h12}:${String(m).padStart(2, '0')}${ampm}`;
  }

  function getPatientPreferredSlot(p) {
    const pref = String(p?.preferred_time_slot || '').toLowerCase();
    if (pref.includes('morning')) return 'Morning';
    if (pref.includes('afternoon')) return 'Afternoon';
    const sched = String(p?.scheduled_time || '').trim();
    if (sched) {
      return parseTimeMinutes(sched, 480) >= 720 ? 'Afternoon' : 'Morning';
    }
    const leadingTimeMatch = pref.match(/\b(\d{1,2}:\d{2}\s*(?:am|pm)?)/i);
    if (leadingTimeMatch) {
      return parseTimeMinutes(leadingTimeMatch[1], 480) >= 720 ? 'Afternoon' : 'Morning';
    }
    return 'Morning';
  }

  function getDoctorsForDept(dept) {
    const key = normalizeSchedDept(dept);
    const all = allDoctors || [];
    if (key !== 'other') {
      const matched = all.filter(d => normalizeSchedDept(d.department) === key);
      if (matched.length) return matched;
    }
    if (departmentDoctors && departmentDoctors.length) return departmentDoctors;
    return all;
  }

  function getDoctorLoadOnDate(docName, dateStr, excludePatientId) {
    const cleanTarget = normalizeDoctorName(docName);
    const cleanDate = String(dateStr || '').split(' ')[0];
    if (!cleanTarget || !cleanDate) return 0;
    return (allPatients || []).filter(item => {
      if (excludePatientId && item.patient_id === excludePatientId) return false;
      const st = (item.status || '').toLowerCase();
      if (isCancelledStatus(st) || st === 'transferred') return false;
      const itemDate = String(item.appointment_date || item.created_at || '').split(' ')[0];
      if (itemDate !== cleanDate) return false;
      const assigned = normalizeDoctorName(item.assigned_doctor);
      return assigned && assigned === cleanTarget;
    }).length;
  }

  function evaluateDoctorSlotForPatient(doc, dateStr, slotBlock, excludePatientId) {
    const isIn = isDocAvailable(doc.status);
    const startMin = parseTimeMinutes(doc.schedule_start, 480);
    const endMin = parseTimeMinutes(doc.schedule_end, 1020);
    const coversMorning = startMin < 720 && endMin > 480;
    const coversAfternoon = startMin < 1020 && endMin > 780;
    const coversSlot = slotBlock === 'Afternoon' ? coversAfternoon : coversMorning;

    const cleanDate = String(dateStr || '').split(' ')[0];
    const todayNow = new Date();
    const todayYmd = `${todayNow.getFullYear()}-${String(todayNow.getMonth() + 1).padStart(2, '0')}-${String(todayNow.getDate()).padStart(2, '0')}`;
    const effectiveDate = cleanDate || todayYmd;
    let isOpenDay = true;
    if (effectiveDate) {
      const parsed = new Date(effectiveDate + 'T00:00:00');
      if (!isNaN(parsed.getTime()) && parsed.getDay() === 0) {
        isOpenDay = false;
      }
    }
    const docSchedDate = doc.schedule_date ? String(doc.schedule_date).slice(0, 10) : '';
    const isScheduledDate = !(docSchedDate && docSchedDate >= todayYmd && docSchedDate !== effectiveDate);

    const totalSlots = Math.min(100, Math.max(1, parseInt(doc.total_slots, 10) || 20));
    const bookedCount = getDoctorLoadOnDate(doc.name, effectiveDate, excludePatientId);
    const remainingSlots = Math.max(0, totalSlots - bookedCount);

    const startFmt = doc.schedule_start_fmt || formatTime12(doc.schedule_start) || '8:00 AM';
    const endFmt = doc.schedule_end_fmt || formatTime12(doc.schedule_end) || '5:00 PM';
    const hoursFull = `${startFmt} – ${endFmt}`;
    const hoursCompact = `${formatCompactHour(doc.schedule_start, 480)}-${formatCompactHour(doc.schedule_end, 1020)}`;
    const cleanName = String(doc.name || '').replace(/^Dr\.\s*/, '').trim();
    const docLabel = cleanName ? `Dr. ${cleanName}` : 'Physician';

    let shortReason = '';
    let reason = '';
    if (!isIn) {
      shortReason = 'Doctor Out';
      reason = `${docLabel} is currently Out / Unavailable`;
    } else if (!isOpenDay) {
      shortReason = 'Sunday Closed';
      reason = 'Hospital clinics are closed on Sundays (Mon–Sat only)';
    } else if (!isScheduledDate) {
      shortReason = 'Not Scheduled';
      reason = `${docLabel} is scheduled for ${docSchedDate}, not ${effectiveDate}`;
    } else if (!coversSlot) {
      shortReason = 'Outside Hours';
      reason = `${docLabel} (${hoursFull}) does not cover the ${slotBlock} time block`;
    } else if (remainingSlots <= 0) {
      shortReason = 'Slots Full';
      reason = `${docLabel} has 0 remaining slots on ${effectiveDate}`;
    }

    return {
      isIn,
      isOpenDay,
      isScheduledDate,
      coversMorning,
      coversAfternoon,
      coversSlot,
      totalSlots,
      bookedCount,
      remainingSlots,
      hoursFull,
      hoursCompact,
      isAvailable: isIn && isOpenDay && isScheduledDate && coversSlot && remainingSlots > 0,
      shortReason,
      reason
    };
  }

  function evaluateDepartmentAvailabilityForPatient(p) {
    const deptDocs = getDoctorsForDept(p?.department);
    const slotBlock = getPatientPreferredSlot(p);
    const cleanDate = String(p?.appointment_date || '').split(' ')[0];
    const evaluated = deptDocs.map(doc => {
      const cleanName = String(doc.name || '').replace(/^Dr\.\s*/, '').trim();
      const normName = normalizeDoctorName(doc.name);
      return {
        doc,
        cleanName,
        normName,
        eval: evaluateDoctorSlotForPatient(doc, cleanDate, slotBlock, p?.patient_id)
      };
    });
    const hasAnyAvailable = evaluated.some(item => item.eval.isAvailable);
    return { deptDocs, evaluated, hasAnyAvailable, slotBlock, cleanDate };
  }

  function renderDocPickerCell(p) {
    const deptAvail = evaluateDepartmentAvailabilityForPatient(p);
    const assignedRaw = String(p.assigned_doctor || '').trim();
    const assignedNorm = normalizeDoctorName(assignedRaw);
    const hasAssigned = Boolean(assignedNorm && assignedNorm !== 'none');
    const assignedEntry = hasAssigned
      ? deptAvail.evaluated.find(item => item.normName === assignedNorm)
      : null;
    const assignedHasIssue = Boolean(assignedEntry && !assignedEntry.eval.isAvailable);
    const pidEsc = escapeHtml(p.patient_id);

    let triggerCls = 'doc-picker-trigger';
    let dotHtml = '';
    let labelText = 'Assign Physician';

    if (hasAssigned) {
      const displayDoc = assignedRaw.startsWith('Dr.') ? assignedRaw : `Dr. ${assignedRaw}`;
      labelText = displayDoc;
      if (assignedHasIssue) {
        triggerCls += ' is-warn';
        dotHtml = '<span class="doc-picker-dot is-warn" aria-hidden="true"></span>';
      } else {
        triggerCls += ' is-assigned';
        dotHtml = '<span class="doc-picker-dot is-ok" aria-hidden="true"></span>';
      }
    } else if (!deptAvail.hasAnyAvailable) {
      triggerCls += ' is-warn';
      dotHtml = '<span class="doc-picker-dot is-warn" aria-hidden="true"></span>';
      labelText = 'No Slot · Reschedule';
    } else {
      triggerCls += ' is-unassigned';
    }

    const availableEntries = deptAvail.evaluated.filter(entry => entry.eval.isAvailable);
    const itemsHtml = availableEntries.map(entry => {
      const { doc, cleanName, normName, eval: ev } = entry;
      const isSelected = hasAssigned && normName === assignedNorm;
      return `
        <button type="button"
                class="doc-picker-item${isSelected ? ' is-selected' : ''}"
                onclick="closeAllDocPickers(); handleAssignDoctor('${pidEsc}', '${escapeHtml(doc.name)}')">
          <div class="doc-picker-item-info">
            <div class="doc-picker-item-name">Dr. ${escapeHtml(cleanName)}</div>
            <div class="doc-picker-item-hours">${escapeHtml(ev.hoursFull)}</div>
          </div>
          <span class="doc-picker-badge is-open">${escapeHtml(`${ev.remainingSlots} slots`)}</span>
        </button>
      `;
    }).join('');

    return `
      <div class="doc-picker-wrap">
        <button type="button"
                class="${triggerCls}"
                data-patient-id="${pidEsc}"
                aria-expanded="false"
                onclick="toggleDocPicker(event, this)"
                title="${escapeHtml(labelText)}">
          <span class="doc-picker-trigger-label">${dotHtml}<span class="doc-picker-trigger-text">${escapeHtml(labelText)}</span></span>
          <svg class="doc-picker-caret" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
        </button>
        <div class="doc-picker-pop" role="listbox" onclick="event.stopPropagation()">
          <div class="doc-picker-head">
            <span>Select Physician</span>
            <span class="doc-picker-slot-tag">${escapeHtml(deptAvail.slotBlock)}</span>
          </div>
          <div class="doc-picker-list">${itemsHtml || '<div style="padding:12px;font-size:0.78rem;color:#64748b;">No available physicians for this schedule.</div>'}</div>
          <div class="doc-picker-foot">
            <button type="button" class="doc-picker-resched-btn" onclick="closeAllDocPickers(); openScheduleAssistModal('${pidEsc}')">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
              <span>Call &amp; Reschedule Patient</span>
            </button>
          </div>
        </div>
      </div>
    `;
  }

  // ── 9. Consultation Workflow Actions ──
  window.handleAssignDepartment = async function (patientId, newDept) {
    const p = (allPatients || []).find(item => item.patient_id === patientId);
    if (p) {
      const s = (p.status || '').toLowerCase();
      if (s === 'completed' || isCancelledStatus(s)) {
        showToast('Department cannot be changed for completed or cancelled appointments.');
        return;
      }
    }
    if (!newDept || newDept === 'Triage Pending') {
      showToast('Please select a valid department to assign.');
      return;
    }
    try {
      const res = await fetch('/sdn/api/patients.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'assign_department', patient_id: patientId, department: newDept })
      }).then(r => r.json());

      if (res.success) {
        showToast(res.message || `Assigned to ${newDept}`);
        loadData();
        if (detailsModal && detailsModal.classList.contains('open') && currentDetailsPatientId === patientId) {
          openPatientDetailsModal(patientId);
        }
      } else {
        showToast(res.message || 'Could not update department.', 2800, 'error');
      }
    } catch (e) {
      showToast('Network error.', 2800, 'error');
    }
  };

  // ── 9.1 Transfer Patient Department Modal UI ──
  const transferModal = document.getElementById('transferPatientModal');

  window.openTransferModal = function (patientId) {
    const p = (allPatients || []).find(item => item.patient_id === patientId);
    if (!p) return;

    const s = (p.status || '').toLowerCase();
    if (s === 'completed' || s === 'transferred' || isCancelledStatus(s)) {
      showToast('This patient appointment cannot be transferred.', 2800, 'error');
      return;
    }

    const pidInput = document.getElementById('transferPatientId');
    if (pidInput) pidInput.value = p.patient_id;

    const nameEl = document.getElementById('transferPatientName');
    if (nameEl) nameEl.textContent = p.full_name || 'Patient';

    const dateParts = formatDateBadge(p.appointment_date || p.created_at);
    const timeLabel = formatTime12(p.scheduled_time) || '8:00 AM';
    const metaEl = document.getElementById('transferPatientMeta');
    if (metaEl) metaEl.textContent = `${p.patient_id} • ${dateParts.full} (${timeLabel})`;

    const complaintEl = document.getElementById('transferComplaintText');
    if (complaintEl) {
      const complaintStr = (p.chief_complaints || '').trim();
      complaintEl.textContent = (complaintStr && complaintStr.toLowerCase() !== 'none')
        ? complaintStr
        : 'General consultation / No specific complaint provided';
    }

    const currentDeptKey = normalizeSchedDept(p.department);
    const currentBadge = document.getElementById('transferCurrentDeptBadge');
    if (currentBadge) {
      currentBadge.textContent = formatDeptLabel(p.department);
    }

    const deptSelect = document.getElementById('transferDepartmentSelect');
    if (deptSelect) {
      let firstAvailable = '';
      Array.from(deptSelect.options).forEach(opt => {
        const optKey = normalizeSchedDept(opt.value);
        const isSame = currentDeptKey !== 'other' && optKey === currentDeptKey;
        opt.disabled = isSame;
        if (!isSame && !firstAvailable) {
          firstAvailable = opt.value;
        }
      });
      if (firstAvailable) {
        deptSelect.value = firstAvailable;
      }
    }

    if (transferModal) transferModal.classList.add('open');
  };

  window.closeTransferModal = function () {
    if (transferModal) transferModal.classList.remove('open');
  };

  if (transferModal) {
    transferModal.addEventListener('click', (e) => {
      if (e.target === transferModal) closeTransferModal();
    });
  }

  window.submitTransferPatient = async function () {
    const pidInput = document.getElementById('transferPatientId');
    const deptSelect = document.getElementById('transferDepartmentSelect');
    const btn = document.getElementById('btnConfirmTransfer');

    const patientId = pidInput ? pidInput.value : '';
    const selectedDept = deptSelect ? deptSelect.value : '';

    if (!patientId || !selectedDept) {
      showToast('Please select a receiving department.', 2800, 'error');
      return;
    }

    setButtonLoading(btn, true, 'Transferring...');

    try {
      const res = await fetch('/sdn/api/patients.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'referral', patient_id: patientId, department: selectedDept })
      }).then(r => r.json());

      if (res.success) {
        showToast(res.message || `Patient transferred to ${selectedDept}.`);
        closeTransferModal();
        loadData();
      } else {
        showToast(res.message || 'Could not transfer patient.', 3200, 'error');
      }
    } catch (e) {
      showToast('Network error transferring patient.', 2800, 'error');
    } finally {
      setButtonLoading(btn, false);
    }
  };

  const pendingAssignPromises = new Map();
  const inFlightPatientActions = new Set();

  async function executeApprove(patientId, department, assignedDoctor, triggerBtn) {
    if (inFlightPatientActions.has(patientId)) return;
    inFlightPatientActions.add(patientId);

    const local = (allPatients || []).find(item => item.patient_id === patientId);
    const snapshot = local ? {
      status: local.status,
      department: local.department,
      assigned_doctor: local.assigned_doctor
    } : null;

    if (local) {
      local.status = 'approved';
      if (department) local.department = department;
      if (assignedDoctor && assignedDoctor !== 'None') local.assigned_doctor = assignedDoctor;
      refreshActiveViews();
    } else if (triggerBtn) {
      triggerBtn.disabled = true;
    }

    try {
      const payload = { action: 'approve', patient_id: patientId, department: department, defer_notify: true };
      if (assignedDoctor && assignedDoctor !== 'None') {
        payload.assigned_doctor = assignedDoctor;
      }
      const res = await fetch('/sdn/api/patients.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      }).then(r => r.json());

      if (res.success) {
        showToast('Appointment confirmed. The patient now sees Confirmed.');
        if (res.notify_deferred) {
          fetch('/sdn/api/patients.php', {
            method: 'POST',
            keepalive: true,
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'send_approval_notice', patient_id: patientId })
          }).catch(() => { });
        }
        if (!local) schedulePatientsSync();
      } else {
        if (local && snapshot) {
          Object.assign(local, snapshot);
          refreshActiveViews();
        }
        showToast(res.message || 'Could not confirm appointment.', 3200, 'error');
      }
    } catch (e) {
      if (local && snapshot) {
        Object.assign(local, snapshot);
        refreshActiveViews();
      }
      showToast('Network error.', 2800, 'error');
    } finally {
      inFlightPatientActions.delete(patientId);
      if (triggerBtn && triggerBtn.isConnected) {
        triggerBtn.disabled = false;
      }
    }
  }

  function restoreDocSelectValue(selectEl, prevDoctor) {
    if (!selectEl) return;
    const normPrev = normalizeDoctorName(prevDoctor);
    if (!normPrev || normPrev === 'none') {
      selectEl.value = '';
      return;
    }
    const matchingOpt = Array.from(selectEl.options).find(o => {
      const valNorm = normalizeDoctorName(o.value);
      return valNorm && valNorm === normPrev;
    });
    selectEl.value = matchingOpt ? matchingOpt.value : '';
  }

  window.handleApprove = async function (patientId, triggerBtn) {
    if (pendingAssignPromises.has(patientId)) {
      try {
        await pendingAssignPromises.get(patientId);
      } catch (e) { }
    }

    const p = (allPatients || []).find(item => item.patient_id === patientId);
    if (!p) {
      await executeApprove(patientId, window.STAFF_DEPT || 'General Medical', '', triggerBtn);
      return;
    }

    if (!isInquiryRecord(p)) {
      const assignedNorm = normalizeDoctorName(p.assigned_doctor);
      const deptAvail = evaluateDepartmentAvailabilityForPatient(p);

      if (!assignedNorm || assignedNorm === 'none') {
        if (!deptAvail.hasAnyAvailable) {
          showToast('No physician is available on the patient\'s preferred schedule. Call the patient to offer available clinic days and time blocks.', 4200, 'error');
          openScheduleAssistModal(patientId);
          return;
        }
        const rowTrigger = Array.from(document.querySelectorAll('#consultationsTableBody .doc-picker-trigger'))
          .find(el => el.dataset.patientId === patientId);
        if (rowTrigger && rowTrigger.offsetParent !== null) {
          rowTrigger.focus();
          rowTrigger.classList.add('is-required-highlight');
          setTimeout(() => rowTrigger.classList.remove('is-required-highlight'), 2200);
          toggleDocPicker(null, rowTrigger, true);
          showToast('Please select an Attending Physician for this time slot before approving.', 3600, 'warning');
          return;
        }
        openScheduleAssistModal(patientId);
        showToast('Assign an available Attending Physician, then click Save & Approve.', 3600);
        return;
      }

      const assignedEntry = deptAvail.evaluated.find(item => item.normName === assignedNorm);
      if (assignedEntry && !assignedEntry.eval.isAvailable) {
        showToast(`${assignedEntry.eval.reason}. Call the patient to confirm an available schedule.`, 4000, 'error');
        openScheduleAssistModal(patientId, assignedEntry.doc.name);
        return;
      }

      const isTele = String(p.consultation_mode || '').trim().toLowerCase() === 'teleconsultation';
      if (isTele && !p.teleconsult_platform && !p.teleconsult_link) {
        showToast('Set the Teleconsultation channel or meeting link before approving.', 3400);
        openScheduleAssistModal(patientId, p.assigned_doctor || '');
        return;
      }
    }

    const currentDept = (p.department || '').trim();
    await executeApprove(patientId, currentDept || window.STAFF_DEPT || 'General Medical', p.assigned_doctor || '', triggerBtn);
  };

  window.handleReject = async function (patientId) {
    const p = (allPatients || []).find(item => item.patient_id === patientId);
    const waiting = inApprovalStatus(p?.status);
    const patientName = p?.full_name || 'this patient';
    const accepted = await showConfirm({
      title: waiting ? 'Decline this request?' : 'Cancel this visit?',
      message: waiting
        ? `${patientName} is still waiting for approval. Declining it marks the visit as cancelled in the patient portal.`
        : `${patientName} will see this visit as cancelled in the patient portal.`,
      confirmText: waiting ? 'Decline request' : 'Cancel visit',
      cancelText: 'Keep visit',
      danger: true
    });
    if (!accepted) return;
    try {
      const res = await fetch('/sdn/api/patients.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'cancel', patient_id: patientId })
      });
      const data = await res.json();

      if (data.success) {
        showToast(waiting ? 'Request declined. The patient will see it as cancelled.' : 'Visit cancelled.');
        loadData();
      } else {
        showToast(data.message || 'Could not cancel appointment.', 2800, 'error');
      }
    } catch (e) {
      console.error('Cancel error:', e);
      showToast('Error connecting to server.', 2800, 'error');
    }
  };

  window.handleCheckIn = async function (patientId, triggerBtn) {
    if (inFlightPatientActions.has(patientId)) return;
    inFlightPatientActions.add(patientId);

    const local = (allPatients || []).find(item => item.patient_id === patientId);
    const prevStatus = local ? local.status : null;
    const origText = triggerBtn ? triggerBtn.textContent : '';

    if (local) {
      local.status = 'ongoing';
      updateKPIsAndPillCounts();
      updateNotifications();
      openConsultationWorkspace(patientId);
    } else if (triggerBtn) {
      setButtonLoading(triggerBtn, true, 'Checking in...');
    }

    try {
      const res = await fetch('/sdn/api/patients.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'arrived', patient_id: patientId })
      });
      const data = await res.json();

      if (data.success) {
        showToast('Patient checked in. Opened in Consultation.');
        if (!local) {
          await loadData();
          openConsultationWorkspace(patientId);
        }
      } else {
        if (local && prevStatus !== null) {
          local.status = prevStatus;
          if (activeConsultPatientId === patientId) closeClinicalNoteModal();
          refreshActiveViews();
        }
        showToast(data.message || 'Error checking in.', 2800, 'error');
      }
    } catch (e) {
      console.error('Check-in error:', e);
      if (local && prevStatus !== null) {
        local.status = prevStatus;
        if (activeConsultPatientId === patientId) closeClinicalNoteModal();
        refreshActiveViews();
      }
      showToast('Error connecting to server.', 2800, 'error');
    } finally {
      inFlightPatientActions.delete(patientId);
      if (triggerBtn && triggerBtn.isConnected) {
        setButtonLoading(triggerBtn, false);
      }
    }
  };

  window.handleStartConsult = async function (patientId, triggerBtn) {
    if (inFlightPatientActions.has(patientId)) return;
    inFlightPatientActions.add(patientId);

    const local = (allPatients || []).find(item => item.patient_id === patientId);
    const prevStatus = local ? local.status : null;
    const origText = triggerBtn ? triggerBtn.textContent : '';

    if (local) {
      local.status = 'ongoing';
      refreshActiveViews();
    } else if (triggerBtn) {
      setButtonLoading(triggerBtn, true, 'Starting...');
    }

    try {
      const res = await fetch('/sdn/api/patients.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'ongoing', patient_id: patientId })
      });
      const data = await res.json();

      if (data.success) {
        showToast('Consultation started. Their portal now shows In Consultation.');
        if (!local) schedulePatientsSync();
      } else {
        if (local && prevStatus !== null) {
          local.status = prevStatus;
          refreshActiveViews();
        }
        showToast(data.message || 'Error starting consultation.', 2800, 'error');
      }
    } catch (e) {
      console.error('Start consult error:', e);
      if (local && prevStatus !== null) {
        local.status = prevStatus;
        refreshActiveViews();
      }
      showToast('Error starting consultation. Please try again.', 2800, 'error');
    } finally {
      inFlightPatientActions.delete(patientId);
      if (triggerBtn && triggerBtn.isConnected) {
        setButtonLoading(triggerBtn, false);
      }
    }
  };

  window.handleAssignDoctor = async function (patientId, doctorName, selectEl) {
    const p = (allPatients || []).find(item => item.patient_id === patientId);
    const prevDoc = p ? (p.assigned_doctor || '') : '';

    if (doctorName === '__reschedule__') {
      restoreDocSelectValue(selectEl, prevDoc);
      openScheduleAssistModal(patientId);
      return;
    }

    if (!doctorName) return;

    if (p && inApprovalStatus(p.status)) {
      const targetNorm = normalizeDoctorName(doctorName);
      const docObj = (allDoctors || []).find(d => normalizeDoctorName(d.name) === targetNorm);
      if (docObj) {
        const evalRes = evaluateDoctorSlotForPatient(docObj, p.appointment_date, getPatientPreferredSlot(p), patientId);
        if (!evalRes.isAvailable) {
          restoreDocSelectValue(selectEl, prevDoc);
          showToast(`${evalRes.reason}. Call the patient to inform them and offer an available schedule.`, 4200, 'error');
          openScheduleAssistModal(patientId, docObj.name);
          return;
        }
      }
    }

    if (p) {
      p.assigned_doctor = doctorName;
      if (currentView === 'consultation') renderConsultations();
    }

    const assignPromise = (async () => {
      try {
        const res = await fetch('/sdn/api/patients.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'assign', patient_id: patientId, doctor: doctorName })
        }).then(r => r.json());

        if (res.success) {
          if (p) p.assigned_doctor = res.assigned_doctor || doctorName;
          refreshActiveViews();
          showToast(`Assigned ${res.assigned_doctor || doctorName}`);
        } else {
          if (p) {
            p.assigned_doctor = prevDoc;
            if (currentView === 'consultation') renderConsultations();
          }
          restoreDocSelectValue(selectEl, prevDoc);
          showToast(res.message || 'Could not assign physician.', 3200, 'error');
        }
      } catch (e) {
        if (p) {
          p.assigned_doctor = prevDoc;
          if (currentView === 'consultation') renderConsultations();
        }
        restoreDocSelectValue(selectEl, prevDoc);
        showToast('Network error.', 2800, 'error');
      } finally {
        pendingAssignPromises.delete(patientId);
      }
    })();

    pendingAssignPromises.set(patientId, assignPromise);
    await assignPromise;
  };

  // ── 9.2 Schedule Availability & Patient Call Assist Modal ──
  const scheduleAssistModal = document.getElementById('scheduleAssistModal');
  let saApproveOnSubmit = true;

  function getNextClinicDateStr(rawDate) {
    const clean = String(rawDate || '').split(' ')[0];
    if (/^\d{4}-\d{2}-\d{2}$/.test(clean)) return clean;
    const d = new Date();
    d.setDate(d.getDate() + 1);
    if (d.getDay() === 0) d.setDate(d.getDate() + 1);
    return d.toISOString().split('T')[0];
  }

  window.openScheduleAssistModal = function (patientId, preselectDoctorName) {
    const p = (allPatients || []).find(item => item.patient_id === patientId);
    if (!p || !scheduleAssistModal) return;

    const pidInput = document.getElementById('saPatientId');
    if (pidInput) pidInput.value = p.patient_id;

    const subtitleEl = document.getElementById('saModalSubtitle');
    if (subtitleEl) {
      subtitleEl.textContent = `${p.full_name || 'Patient'} (${p.reference_no || p.patient_id}) · ${formatDeptLabel(p.department)}`;
    }

    const prefDate = p.appointment_date ? formatDateBadge(p.appointment_date).full : 'No date specified';
    const prefSlot = p.preferred_time_slot || (getPatientPreferredSlot(p) === 'Afternoon' ? 'Afternoon (1:00 PM - 5:00 PM)' : 'Morning (8:00 AM - 12:00 PM)');
    const deptAvail = evaluateDepartmentAvailabilityForPatient(p);

    const alertBox = document.getElementById('saCallAlertBox');
    const alertTitle = document.getElementById('saAlertTitle');
    const alertCopy = document.getElementById('saAlertCopy');
    if (alertTitle && alertCopy) {
      if (alertBox) alertBox.classList.toggle('is-unavailable', !deptAvail.hasAnyAvailable);
      if (!deptAvail.hasAnyAvailable) {
        alertTitle.textContent = 'Preferred schedule unavailable';
        alertCopy.textContent = `Requested ${prefDate} · ${prefSlot}. Call ${p.full_name || 'the patient'} to coordinate an open slot below.`;
      } else {
        alertTitle.textContent = 'Requested schedule';
        alertCopy.textContent = `${prefDate} · ${prefSlot}. Call ${p.full_name || 'the patient'} if rescheduling is needed.`;
      }
    }

    const phoneLink = document.getElementById('saPatientPhone');
    const phoneText = document.getElementById('saPatientPhoneText');
    const rawPhone = String(p.contact_number || '').trim();
    if (phoneLink && phoneText) {
      if (rawPhone && rawPhone.toLowerCase() !== 'none') {
        phoneLink.href = `tel:${rawPhone.replace(/[^+\d]/g, '')}`;
        phoneLink.classList.remove('is-disabled');
        phoneLink.removeAttribute('aria-disabled');
        phoneText.textContent = `Call ${rawPhone}`;
      } else {
        phoneLink.href = '#';
        phoneLink.classList.add('is-disabled');
        phoneLink.setAttribute('aria-disabled', 'true');
        phoneText.textContent = 'No phone number';
      }
    }

    const deptHead = document.getElementById('saDeptHeading');
    if (deptHead) {
      deptHead.textContent = `${formatDeptLabel(p.department)} · Physicians`;
    }

    const dateInput = document.getElementById('saApptDate');
    if (dateInput) {
      dateInput.value = getNextClinicDateStr(p.appointment_date);
    }

    const slotSelect = document.getElementById('saTimeSlot');
    if (slotSelect) {
      slotSelect.value = getPatientPreferredSlot(p) === 'Afternoon'
        ? 'Afternoon (1:00 PM - 5:00 PM)'
        : 'Morning (8:00 AM - 12:00 PM)';
    }

    const canApproveNow = inApprovalStatus(p.status);
    saApproveOnSubmit = canApproveNow;
    const approveBtn = document.getElementById('btnSaSaveApprove');
    if (approveBtn) {
      approveBtn.textContent = canApproveNow ? 'Save & Approve' : 'Save Changes';
    }

    const isTele = String(p.consultation_mode || '').trim().toLowerCase() === 'teleconsultation';
    const tcSection = document.getElementById('saTeleconsultSection');
    const tcPlatform = document.getElementById('saTeleconsultPlatform');
    const tcLink = document.getElementById('saTeleconsultLink');
    const tcNotes = document.getElementById('saTeleconsultNotes');
    if (tcSection) {
      tcSection.style.display = isTele ? 'flex' : 'none';
      if (isTele) {
        if (tcPlatform) tcPlatform.value = p.teleconsult_platform || 'Google Meet';
        if (tcLink) tcLink.value = p.teleconsult_link || '';
        if (tcNotes) tcNotes.value = p.teleconsult_notes || '';
        toggleSaTeleconsultLinkField();
      }
    }

    refreshScheduleAssistOptions(preselectDoctorName || p.assigned_doctor || '');
    scheduleAssistModal.classList.add('open');
  };

  window.toggleSaTeleconsultLinkField = function () {
    const platform = document.getElementById('saTeleconsultPlatform')?.value || '';
    const linkWrap = document.getElementById('saTeleconsultLinkWrap');
    if (!linkWrap) return;
    const isPhoneOnly = platform === 'Phone / Viber Call';
    linkWrap.style.display = isPhoneOnly ? 'none' : '';
  };

  window.closeScheduleAssistModal = function () {
    if (scheduleAssistModal) scheduleAssistModal.classList.remove('open');
  };

  if (scheduleAssistModal) {
    scheduleAssistModal.addEventListener('click', (e) => {
      if (e.target === scheduleAssistModal) closeScheduleAssistModal();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && scheduleAssistModal.classList.contains('open')) {
        closeScheduleAssistModal();
      }
    });
  }

  window.pickDeptDoctorBlock = function (doctorName, slotBlock) {
    const slotSelect = document.getElementById('saTimeSlot');
    if (slotSelect) {
      slotSelect.value = slotBlock === 'Afternoon'
        ? 'Afternoon (1:00 PM - 5:00 PM)'
        : 'Morning (8:00 AM - 12:00 PM)';
    }
    refreshScheduleAssistOptions(doctorName);
  };

  window.refreshScheduleAssistOptions = function (preferredDocName) {
    const patientId = document.getElementById('saPatientId')?.value || '';
    const p = (allPatients || []).find(item => item.patient_id === patientId);
    const selectedDate = document.getElementById('saApptDate')?.value || '';
    const slotVal = document.getElementById('saTimeSlot')?.value || '';
    const slotBlock = slotVal.toLowerCase().includes('afternoon') ? 'Afternoon' : 'Morning';

    const listEl = document.getElementById('saDeptAvailabilityList');
    const docSelect = document.getElementById('saDoctorSelect');
    const hintEl = document.getElementById('saDoctorSlotHint');

    const docs = getDoctorsForDept(p?.department);
    let selectedDocNorm = '';

    if (docSelect) {
      const currentChoice = preferredDocName !== undefined ? preferredDocName : docSelect.value;
      const currentNorm = normalizeDoctorName(currentChoice);
      let firstAvailableVal = '';
      let matchedVal = '';

      const availOpts = [];
      docs.forEach(d => {
        const cleanName = String(d.name || '').replace(/^Dr\.\s*/, '').trim();
        const ev = evaluateDoctorSlotForPatient(d, selectedDate, slotBlock, patientId);
        if (!ev.isAvailable) return;
        if (!firstAvailableVal) firstAvailableVal = d.name;
        if (currentNorm && currentNorm === normalizeDoctorName(d.name)) matchedVal = d.name;
        availOpts.push(`<option value="${escapeHtml(d.name)}">Dr. ${escapeHtml(cleanName)} (${escapeHtml(ev.hoursCompact)} · ${escapeHtml(`${ev.remainingSlots} slots available`)})</option>`);
      });
      const placeholder = availOpts.length ? 'Select available physician...' : 'No available physicians for this schedule';
      docSelect.innerHTML = [`<option value="">${placeholder}</option>`, ...availOpts].join('');

      if (matchedVal) {
        docSelect.value = matchedVal;
      } else {
        docSelect.value = firstAvailableVal || '';
      }
      selectedDocNorm = normalizeDoctorName(docSelect.value);

      if (hintEl) {
        hintEl.className = 'sa-slot-hint';
        const parsed = selectedDate ? new Date(selectedDate + 'T00:00:00') : null;
        if (parsed && !isNaN(parsed.getTime()) && parsed.getDay() === 0) {
          hintEl.classList.add('is-error');
          hintEl.textContent = 'Clinics are closed on Sundays. Choose a Monday–Saturday date.';
        } else if (!firstAvailableVal) {
          hintEl.classList.add('is-warn');
          hintEl.textContent = `No physician available for ${slotBlock} on ${selectedDate || 'this date'}. Choose another date or time block.`;
        } else {
          hintEl.classList.add('is-ok');
          hintEl.textContent = `Open ${slotBlock.toLowerCase()} slots available on ${selectedDate}.`;
        }
      }
    }

    if (listEl) {
      const schedRows = docs.map(d => {
        const mEval = evaluateDoctorSlotForPatient(d, selectedDate, 'Morning', patientId);
        const aEval = evaluateDoctorSlotForPatient(d, selectedDate, 'Afternoon', patientId);
        return { d, mEval, aEval, isDateAvailable: mEval.isAvailable || aEval.isAvailable };
      }).filter(item => item.isDateAvailable);

      if (!schedRows.length) {
        listEl.innerHTML = '<div class="sa-dept-empty">No available physicians scheduled for this date.</div>';
      } else {
        listEl.innerHTML = schedRows.map(({ d, mEval, aEval }) => {
          const cleanName = String(d.name || '').replace(/^Dr\.\s*/, '').trim();
          const isSelectedDoc = selectedDocNorm && selectedDocNorm === normalizeDoctorName(d.name);
          const metaText = `${d.specialization || 'General Practice'} · ${mEval.hoursFull}`;

          const renderBlock = (label, ev, covers) => {
            if (!covers) {
              return `<span class="sa-block-none">No ${label}</span>`;
            }
            if (ev.isAvailable) {
              const isSelected = isSelectedDoc && slotBlock === label;
              return `<button type="button" class="sa-block-btn is-open${isSelected ? ' is-selected' : ''}" aria-pressed="${isSelected ? 'true' : 'false'}" onclick="pickDeptDoctorBlock('${escapeHtml(d.name)}', '${label}')">${label} · ${ev.remainingSlots} slots</button>`;
            }
            return `<span class="sa-block-chip is-closed">${label} · ${escapeHtml(ev.shortReason)}</span>`;
          };

          return `
            <div class="sa-dept-doc-row">
              <div class="sa-dept-doc-info">
                <div class="sa-dept-doc-name">
                  <span class="sa-doc-title">Dr. ${escapeHtml(cleanName)}</span>
                  <span class="sa-doc-status-badge is-in">Available</span>
                </div>
                <div class="sa-dept-doc-meta" title="${escapeHtml(metaText)}">${escapeHtml(metaText)}</div>
              </div>
              <div class="sa-dept-doc-blocks">
                ${renderBlock('Morning', mEval, mEval.coversMorning)}
                ${renderBlock('Afternoon', aEval, aEval.coversAfternoon)}
              </div>
            </div>
          `;
        }).join('');
      }
    }
  };

  window.submitScheduleAssist = async function (approveNow) {
    const shouldApprove = approveNow !== undefined ? Boolean(approveNow) : saApproveOnSubmit;
    const patientId = document.getElementById('saPatientId')?.value || '';
    const newDate = document.getElementById('saApptDate')?.value || '';
    const slotVal = document.getElementById('saTimeSlot')?.value || '';
    const doctorName = document.getElementById('saDoctorSelect')?.value || '';

    if (!patientId) return;
    if (!newDate) {
      showToast('Please select an appointment date.', 2800, 'error');
      return;
    }
    const todayNow = new Date();
    const todayStr = `${todayNow.getFullYear()}-${String(todayNow.getMonth() + 1).padStart(2, '0')}-${String(todayNow.getDate()).padStart(2, '0')}`;
    if (newDate < todayStr) {
      showToast('Appointment date cannot be in the past.', 3200, 'error');
      return;
    }
    const parsedDate = new Date(newDate + 'T00:00:00');
    if (!isNaN(parsedDate.getTime()) && parsedDate.getDay() === 0) {
      showToast('Clinics are closed on Sundays. Please pick a Monday to Saturday date.', 3200, 'error');
      return;
    }
    if (!doctorName) {
      showToast('Please select an available attending physician for that day and time block.', 3200, 'error');
      return;
    }

    const tcSection = document.getElementById('saTeleconsultSection');
    const isTeleVisible = tcSection && tcSection.style.display !== 'none';
    const tcPlatform = isTeleVisible ? (document.getElementById('saTeleconsultPlatform')?.value || '').trim() : '';
    const tcLinkRaw = isTeleVisible ? (document.getElementById('saTeleconsultLink')?.value || '').trim() : '';
    const tcLink = tcPlatform === 'Phone / Viber Call' ? '' : tcLinkRaw;
    const tcNotes = isTeleVisible ? (document.getElementById('saTeleconsultNotes')?.value || '').trim() : '';
    if (isTeleVisible && tcLink && !/^https?:\/\/\S+$/i.test(tcLink)) {
      showToast('Please enter a valid https:// teleconsultation meeting link.', 3200, 'error');
      return;
    }

    const btnApprove = document.getElementById('btnSaSaveApprove');
    setButtonLoading(btnApprove, true, shouldApprove ? 'Approving...' : 'Saving...');

    try {
      const reqPayload = {
        action: 'reschedule_assign',
        patient_id: patientId,
        doctor: doctorName,
        appointment_date: newDate,
        preferred_time_slot: slotVal,
        approve_now: shouldApprove,
        defer_notify: true
      };
      if (isTeleVisible) {
        reqPayload.teleconsult_platform = tcPlatform;
        reqPayload.teleconsult_link = tcLink;
        reqPayload.teleconsult_notes = tcNotes;
      }
      const resp = await fetch('/sdn/api/patients.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(reqPayload)
      });
      let res = null;
      try { res = await resp.json(); } catch (_) { res = null; }

      if (resp.ok && res && res.success) {
        showToast(res.message || 'Schedule and physician updated.');
        if (res.notify_deferred) {
          fetch('/sdn/api/patients.php', {
            method: 'POST',
            keepalive: true,
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'send_approval_notice', patient_id: patientId })
          }).catch(() => { });
        }
        closeScheduleAssistModal();
        await loadData();
        const updatedP = allPatients.find(x => x.patient_id === patientId);
        if (updatedP && window.PatientSlip && window.PatientSlip.canGenerateSlip(updatedP)) {
          window.PatientSlip.openModal({
            slipType: window.PatientSlip.resolveSlipType(updatedP),
            patientId: updatedP.patient_id || patientId || '',
            patientName: updatedP.full_name || '',
            patientType: updatedP.patient_type || 'Old',
            appointmentDate: res.appointment_date || newDate,
            appointmentTime: res.preferred_time_slot || slotVal || '',
            specialty: updatedP.department || window.STAFF_DEPT || '',
            consultType: updatedP.consultation_nature || updatedP.consultation_mode || 'Face-to-Face',
            consultationMode: updatedP.consultation_mode || 'Face-to-Face',
            teleconsultPlatform: updatedP.teleconsult_platform || '',
            teleconsultLink: updatedP.teleconsult_link || '',
            teleconsultNotes: updatedP.teleconsult_notes || '',
            encodedBy: window.STAFF_FIRST_NAME || 'Medical Staff'
          });
        }
      } else {
        showToast(res?.message || 'Could not update schedule.', 3200, 'error');
      }
    } catch (e) {
      showToast('Network error updating schedule.', 2800, 'error');
    } finally {
      setButtonLoading(btnApprove, false);
    }
  };

  // ── DOH DPRI 2026 Formulary Lists by Department ──
  const DOH_MEDICINES = {
    general: [
      { name: "AMOXICILLIN 500 mg capsule (as trihydrate)", defaultDose: "1 cap TID x 7 days", defaultQty: "21 caps" },
      { name: "CO-AMOXICLAV 500 mg amoxicillin + 125 mg potassium clavulanate tablet", defaultDose: "1 tab BID after meals x 7 days", defaultQty: "14 tabs" },
      { name: "CEFALEXIN (CEPHALEXIN) 500 mg capsule (as monohydrate)", defaultDose: "1 cap QID x 7 days", defaultQty: "28 caps" },
      { name: "CEFUROXIME 500 mg tablet (as axetil)", defaultDose: "1 tab BID x 7 days", defaultQty: "14 tabs" },
      { name: "AZITHROMYCIN 500 mg tablet", defaultDose: "1 tab OD 1 hr before meals x 3-5 days", defaultQty: "3-5 tabs" },
      { name: "CIPROFLOXACIN 500 mg tablet (as hydrochloride)", defaultDose: "1 tab BID x 7 days", defaultQty: "14 tabs" },
      { name: "PARACETAMOL 500 mg tablet", defaultDose: "1-2 tabs q4-6h PRN for fever/pain", defaultQty: "20 tabs" },
      { name: "IBUPROFEN 400 mg tablet", defaultDose: "1 tab TID after meals PRN pain", defaultQty: "15 tabs" },
      { name: "MEFENAMIC ACID 500 mg capsule", defaultDose: "1 cap TID after meals PRN pain", defaultQty: "15 caps" },
      { name: "TRAMADOL 50 mg capsule (as hydrochloride)", defaultDose: "1 cap BID-TID PRN moderate-severe pain", defaultQty: "10 caps" },
      { name: "AMLODIPINE 5 mg tablet (as besilate / camsylate)", defaultDose: "1 tab OD in the morning", defaultQty: "30 tabs" },
      { name: "AMLODIPINE 10 mg tablet (as besilate / camsylate)", defaultDose: "1 tab OD in the morning", defaultQty: "30 tabs" },
      { name: "LOSARTAN 50 mg tablet (as potassium salt)", defaultDose: "1 tab OD in the morning", defaultQty: "30 tabs" },
      { name: "LOSARTAN 100 mg tablet (as potassium salt)", defaultDose: "1 tab OD in the morning", defaultQty: "30 tabs" },
      { name: "METFORMIN 500 mg tablet (as hydrochloride)", defaultDose: "1 tab BID with or after meals", defaultQty: "60 tabs" },
      { name: "METFORMIN 850 mg tablet (as hydrochloride)", defaultDose: "1 tab OD-BID with meals", defaultQty: "30-60 tabs" },
      { name: "GLICLAZIDE 30 mg MR tablet", defaultDose: "1-2 tabs OD with breakfast", defaultQty: "30 tabs" },
      { name: "ATORVASTATIN 20 mg tablet (as calcium)", defaultDose: "1 tab OD at bedtime", defaultQty: "30 tabs" },
      { name: "ROSUVASTATIN 10 mg tablet (as calcium salt)", defaultDose: "1 tab OD at bedtime", defaultQty: "30 tabs" },
      { name: "OMEPRAZOLE 20 mg capsule", defaultDose: "1 cap OD 30 mins before breakfast", defaultQty: "14-30 caps" },
      { name: "OMEPRAZOLE 40 mg capsule", defaultDose: "1 cap OD 30 mins before breakfast", defaultQty: "14-30 caps" },
      { name: "PANTOPRAZOLE 40 mg Enteric coated tablet", defaultDose: "1 tab OD before breakfast", defaultQty: "14-30 tabs" },
      { name: "SALBUTAMOL 2 mg/5 mL syrup, 60 mL", defaultDose: "5-10 mL TID-QID PRN", defaultQty: "1 bottle" },
      { name: "SALBUTAMOL MDI: 100 mcg per dose x 200 doses", defaultDose: "1-2 puffs q4-6h PRN bronchospasm", defaultQty: "1 canister" },
      { name: "CETIRIZINE 10 mg tablet (as dihydrochloride)", defaultDose: "1 tab OD at bedtime", defaultQty: "10-20 tabs" },
      { name: "METOCLOPRAMIDE 10 mg tablet", defaultDose: "1 tab TID 30 mins before meals", defaultQty: "10 tabs" },
      { name: "HYOSCINE 10 mg tablet", defaultDose: "1-2 tabs TID-QID PRN abdominal cramps", defaultQty: "12 tabs" },
      { name: "ORAL REHYDRATION SALT (ORS 75) sachet", defaultDose: "Dissolve 1 sachet in 1L clean water, drink as needed", defaultQty: "5 sachets" },
      { name: "ASCORBIC ACID (VITAMIN C) 500 mg tablet", defaultDose: "1 tab OD daily", defaultQty: "30 tabs" },
      { name: "MULTIVITAMINS, Capsule", defaultDose: "1 cap OD after meals", defaultQty: "30 caps" }
    ],
    neurology: [
      { name: "GABAPENTIN 100 mg capsule", defaultDose: "1 cap TID, titrate as directed", defaultQty: "30-60 caps" },
      { name: "GABAPENTIN 300 mg capsule", defaultDose: "1 cap TID for neuropathic pain", defaultQty: "30-90 caps" },
      { name: "PREGABALIN 75 mg capsule", defaultDose: "1 cap BID at bedtime", defaultQty: "30 caps" },
      { name: "CARBAMAZEPINE 200 mg tablet", defaultDose: "1 tab BID, titrate as directed", defaultQty: "60 tabs" },
      { name: "VALPROATE DISODIUM 500 mg tablet", defaultDose: "1 tab BID with meals", defaultQty: "60 tabs" },
      { name: "VALPROATE DISODIUM 250 mg tablet", defaultDose: "1 tab BID with meals", defaultQty: "60 tabs" },
      { name: "VALPROIC ACID 500 mg extended release tablet (as divalproex sodium)", defaultDose: "1 tab BID with meals", defaultQty: "60 tabs" },
      { name: "LEVETIRACETAM 500 mg Film-coated tablet", defaultDose: "1 tab BID for seizure prophylaxis", defaultQty: "60 tabs" },
      { name: "LEVETIRACETAM 1 g Film-coated tablet", defaultDose: "1 tab BID as directed", defaultQty: "60 tabs" },
      { name: "LAMOTRIGINE 50 mg tablet", defaultDose: "1 tab OD-BID as titrated", defaultQty: "30-60 tabs" },
      { name: "LAMOTRIGINE 100 mg tablet", defaultDose: "1 tab BID as directed", defaultQty: "60 tabs" },
      { name: "PHENYTOIN 100 mg capsule (as sodium salt)", defaultDose: "1 cap TID or 300mg at bedtime", defaultQty: "90 caps" },
      { name: "TOPIRAMATE 25 mg Tablet", defaultDose: "1 tab OD at bedtime x 1 week then BID", defaultQty: "30 tabs" },
      { name: "TOPIRAMATE 50 mg Tablet", defaultDose: "1 tab BID as directed", defaultQty: "60 tabs" },
      { name: "LEVODOPA + CARBIDOPA 100 mg / 25 mg tablet", defaultDose: "1 tab TID 30 mins before meals", defaultQty: "90 tabs" },
      { name: "LEVODOPA + CARBIDOPA 250 mg / 25 mg tablet", defaultDose: "1 tab TID-QID as directed", defaultQty: "90 tabs" },
      { name: "DONEPEZIL 5 mg Tablet", defaultDose: "1 tab OD at bedtime", defaultQty: "30 tabs" },
      { name: "DONEPEZIL 10 mg Tablet", defaultDose: "1 tab OD at bedtime", defaultQty: "30 tabs" },
      { name: "MEMANTINE 10 mg Film coated tablet", defaultDose: "1 tab BID with or without food", defaultQty: "60 tabs" },
      { name: "BIPERIDEN 2 mg tablet (as hydrochloride)", defaultDose: "1 tab BID for extrapyramidal symptoms", defaultQty: "30-60 tabs" },
      { name: "BETAHISTINE 16 mg Tablet", defaultDose: "1 tab TID with food", defaultQty: "30 tabs" },
      { name: "BETAHISTINE 24 mg Tablet", defaultDose: "1 tab BID with meals", defaultQty: "30 tabs" },
      { name: "CINNARIZINE 25 mg Tablet", defaultDose: "1 tab TID after meals for vertigo", defaultQty: "30 tabs" },
      { name: "BACLOFEN 10 mg tablet", defaultDose: "1 tab TID with meals for spasticity", defaultQty: "30 tabs" },
      { name: "EPERISONE 50 mg tablet (as hydrochloride)", defaultDose: "1 tab TID after meals", defaultQty: "21-30 tabs" },
      { name: "CLONAZEPAM 2 mg tablet", defaultDose: "0.5mg-1mg at bedtime as directed", defaultQty: "30 tabs" },
      { name: "CLOPIDOGREL 75 mg tablet", defaultDose: "1 tab OD daily after meals", defaultQty: "30 tabs" },
      { name: "ASPIRIN 80 mg / 100 mg tablet", defaultDose: "1 tab OD after lunch", defaultQty: "30 tabs" },
      { name: "CILOSTAZOL 100 mg tablet", defaultDose: "1 tab BID 30 mins before breakfast/dinner", defaultQty: "60 tabs" },
      { name: "CITICOLINE 500 mg tablet", defaultDose: "1 tab BID after meals", defaultQty: "60 tabs" },
      { name: "MECOBALAMIN 500 mcg tablet", defaultDose: "1 tab TID for peripheral neuropathy", defaultQty: "90 tabs" },
      { name: "VITAMIN B1 B6 B12 tablet", defaultDose: "1 tab OD-BID daily", defaultQty: "30 tabs" }
    ],
    psychiatry: [
      { name: "RISPERIDONE 1 mg tablet", defaultDose: "1 tab OD at bedtime, titrate as directed", defaultQty: "30 tabs" },
      { name: "RISPERIDONE 2 mg tablet", defaultDose: "1 tab OD at bedtime or BID", defaultQty: "30-60 tabs" },
      { name: "OLANZAPINE 5 mg tablet", defaultDose: "1 tab OD at bedtime", defaultQty: "30 tabs" },
      { name: "OLANZAPINE 10 mg tablet", defaultDose: "1 tab OD at bedtime", defaultQty: "30 tabs" },
      { name: "QUETIAPINE 25 mg tablet (as fumarate)", defaultDose: "1 tab at bedtime for sleep/anxiety", defaultQty: "30 tabs" },
      { name: "QUETIAPINE 100 mg tablet (as fumarate)", defaultDose: "1 tab BID or at bedtime", defaultQty: "60 tabs" },
      { name: "QUETIAPINE 200 mg tablet (as fumarate)", defaultDose: "1-2 tabs at bedtime as directed", defaultQty: "30-60 tabs" },
      { name: "ARIPIPRAZOLE 10 mg tablet", defaultDose: "1 tab OD in the morning with food", defaultQty: "30 tabs" },
      { name: "ARIPIPRAZOLE 15 mg tablet", defaultDose: "1 tab OD in the morning", defaultQty: "30 tabs" },
      { name: "CLOZAPINE 25 mg tablet", defaultDose: "Initial 25-50mg at bedtime, titrate with CBC monitoring", defaultQty: "30 tabs" },
      { name: "CLOZAPINE 100 mg tablet", defaultDose: "As directed, strict CBC monitoring", defaultQty: "60 tabs" },
      { name: "HALOPERIDOL 5 mg tablet", defaultDose: "1 tab OD-BID as directed", defaultQty: "30-60 tabs" },
      { name: "CHLORPROMAZINE 100 mg tablet (as hydrochloride)", defaultDose: "1 tab at bedtime or BID", defaultQty: "30-60 tabs" },
      { name: "FLUOXETINE 20 mg dispersible capsule", defaultDose: "1 cap OD in the morning after breakfast", defaultQty: "30 caps" },
      { name: "SERTRALINE 50 mg tablet (as Hydrochloride)", defaultDose: "1 tab OD in the morning or bedtime", defaultQty: "30 tabs" },
      { name: "ESCITALOPRAM 10 mg tablet (as Oxalate)", defaultDose: "1 tab OD morning or bedtime", defaultQty: "30 tabs" },
      { name: "LITHIUM CARBONATE 450 mg MR tablet", defaultDose: "1 tab BID with meals, monitor serum level", defaultQty: "60 tabs" },
      { name: "VALPROATE DISODIUM 500 mg tablet", defaultDose: "1 tab BID with meals (bipolar / mood stabilization)", defaultQty: "60 tabs" },
      { name: "VALPROATE DISODIUM 250 mg tablet", defaultDose: "1 tab BID with meals", defaultQty: "60 tabs" },
      { name: "VALPROIC ACID 500 mg controlled release tablet", defaultDose: "1 tab BID with meals (bipolar stabilization)", defaultQty: "60 tabs" },
      { name: "LAMOTRIGINE 50 mg tablet", defaultDose: "1 tab OD-BID (bipolar depression)", defaultQty: "30-60 tabs" },
      { name: "CLONAZEPAM 2 mg tablet", defaultDose: "0.5mg-1mg at bedtime PRN panic/anxiety", defaultQty: "30 tabs" },
      { name: "ALPRAZOLAM 250 mcg tablet", defaultDose: "1 tab BID-TID PRN acute anxiety", defaultQty: "20-30 tabs" },
      { name: "ALPRAZOLAM 500 mcg tablet", defaultDose: "1 tab BID-TID PRN acute panic/anxiety", defaultQty: "20-30 tabs" },
      { name: "DIAZEPAM 5 mg tablet", defaultDose: "1 tab OD at bedtime PRN acute agitation", defaultQty: "10-20 tabs" },
      { name: "BIPERIDEN 2 mg tablet (as hydrochloride)", defaultDose: "1 tab BID for drug-induced parkinsonism", defaultQty: "30-60 tabs" },
      { name: "DIPHENHYDRAMINE 50 mg capsule", defaultDose: "1 cap at bedtime PRN insomnia/EPS", defaultQty: "14 caps" },
      { name: "ZOLPIDEM 10 mg tablet", defaultDose: "1 tab at bedtime PRN severe insomnia", defaultQty: "14 tabs" }
    ]
  };

  const CLINICAL_DIAGNOSIS_GUIDELINES = [
    // General Medical
    {
      diagnosis: 'Essential Hypertension',
      department: 'General Medical',
      treatment_plan: 'Low-sodium DASH diet, daily home blood pressure monitoring, stress reduction, regular aerobic exercise, and follow-up BP recheck after 2-4 weeks.',
      medicine_name: 'LOSARTAN 50 mg tablet (as potassium salt)',
      dosage_instructions: '1 tab OD in the morning',
      default_quantity: '30 tabs',
      suggested_medicines: [
        { name: 'LOSARTAN 50 mg tablet (as potassium salt)', dosage: '1 tab OD in the morning', quantity: '30 tabs' },
        { name: 'AMLODIPINE 5 mg tablet (as besilate / camsylate)', dosage: '1 tab OD in the morning', quantity: '30 tabs' },
        { name: 'LOSARTAN 100 mg tablet (as potassium salt)', dosage: '1 tab OD in the morning', quantity: '30 tabs' }
      ]
    },
    {
      diagnosis: 'Stage 2 Hypertension',
      department: 'General Medical',
      treatment_plan: 'Strict low-salt diet, daily BP log, cardiovascular risk screening, and outpatient BP review after 2 weeks.',
      medicine_name: 'AMLODIPINE 10 mg tablet (as besilate / camsylate)',
      dosage_instructions: '1 tab OD in the morning',
      default_quantity: '30 tabs',
      suggested_medicines: [
        { name: 'AMLODIPINE 10 mg tablet (as besilate / camsylate)', dosage: '1 tab OD in the morning', quantity: '30 tabs' },
        { name: 'LOSARTAN 100 mg tablet (as potassium salt)', dosage: '1 tab OD in the morning', quantity: '30 tabs' },
        { name: 'AMLODIPINE 5 mg tablet (as besilate / camsylate)', dosage: '1 tab OD in the morning', quantity: '30 tabs' }
      ]
    },
    {
      diagnosis: 'Type 2 Diabetes Mellitus',
      department: 'General Medical',
      treatment_plan: 'Medical nutrition therapy (low glycemic index diet), 150 mins/week moderate exercise, foot care education, and fasting blood sugar / HbA1c monitoring in 3 months.',
      medicine_name: 'METFORMIN 500 mg tablet (as hydrochloride)',
      dosage_instructions: '1 tab BID with or after meals',
      default_quantity: '60 tabs',
      suggested_medicines: [
        { name: 'METFORMIN 500 mg tablet (as hydrochloride)', dosage: '1 tab BID with or after meals', quantity: '60 tabs' },
        { name: 'METFORMIN 850 mg tablet (as hydrochloride)', dosage: '1 tab OD-BID with meals', quantity: '30-60 tabs' },
        { name: 'GLICLAZIDE 30 mg MR tablet', dosage: '1-2 tabs OD with breakfast', quantity: '30 tabs' }
      ]
    },
    {
      diagnosis: 'Acute Upper Respiratory Tract Infection (URTI)',
      department: 'General Medical',
      treatment_plan: 'Adequate oral hydration, warm saline gargle, rest, fever/pain control, and return precautions for persistent fever >3 days or shortness of breath.',
      medicine_name: 'PARACETAMOL 500 mg tablet',
      dosage_instructions: '1-2 tabs q4-6h PRN for fever/pain',
      default_quantity: '20 tabs',
      suggested_medicines: [
        { name: 'PARACETAMOL 500 mg tablet', dosage: '1-2 tabs q4-6h PRN for fever/pain', quantity: '20 tabs' },
        { name: 'CETIRIZINE 10 mg tablet (as dihydrochloride)', dosage: '1 tab OD at bedtime', quantity: '10-20 tabs' },
        { name: 'ASCORBIC ACID (VITAMIN C) 500 mg tablet', dosage: '1 tab OD daily', quantity: '30 tabs' }
      ]
    },
    {
      diagnosis: 'Community-Acquired Pneumonia (Mild-Moderate)',
      department: 'General Medical',
      treatment_plan: 'Complete full antibiotic course, increase oral fluid intake, rest, monitor temperature and respiratory status; return immediately for dyspnea.',
      medicine_name: 'AMOXICILLIN 500 mg capsule (as trihydrate)',
      dosage_instructions: '1 cap TID x 7 days',
      default_quantity: '21 caps',
      suggested_medicines: [
        { name: 'AMOXICILLIN 500 mg capsule (as trihydrate)', dosage: '1 cap TID x 7 days', quantity: '21 caps' },
        { name: 'CO-AMOXICLAV 500 mg amoxicillin + 125 mg potassium clavulanate tablet', dosage: '1 tab BID after meals x 7 days', quantity: '14 tabs' },
        { name: 'AZITHROMYCIN 500 mg tablet', dosage: '1 tab OD 1 hr before meals x 3-5 days', quantity: '3-5 tabs' },
        { name: 'PARACETAMOL 500 mg tablet', dosage: '1-2 tabs q4-6h PRN for fever/pain', quantity: '20 tabs' }
      ]
    },
    {
      diagnosis: 'Acute Bronchitis / Bronchial Asthma',
      department: 'General Medical',
      treatment_plan: 'Avoid airway triggers and smoke exposure, oral hydration, bronchodilator relief as needed, and return if wheezing worsens.',
      medicine_name: 'SALBUTAMOL MDI: 100 mcg per dose x 200 doses',
      dosage_instructions: '1-2 puffs q4-6h PRN bronchospasm',
      default_quantity: '1 canister',
      suggested_medicines: [
        { name: 'SALBUTAMOL MDI: 100 mcg per dose x 200 doses', dosage: '1-2 puffs q4-6h PRN bronchospasm', quantity: '1 canister' },
        { name: 'SALBUTAMOL 2 mg/5 mL syrup, 60 mL', dosage: '5-10 mL TID-QID PRN', quantity: '1 bottle' },
        { name: 'CETIRIZINE 10 mg tablet (as dihydrochloride)', dosage: '1 tab OD at bedtime', quantity: '10-20 tabs' }
      ]
    },
    {
      diagnosis: 'Acute Gastroenteritis',
      department: 'General Medical',
      treatment_plan: 'Aggressive oral rehydration solution after every loose stool, bland BRAT diet, hand hygiene education, and red-flag precautions for dehydration.',
      medicine_name: 'ORAL REHYDRATION SALT (ORS 75) sachet',
      dosage_instructions: 'Dissolve 1 sachet in 1L clean water, drink as needed',
      default_quantity: '5 sachets',
      suggested_medicines: [
        { name: 'ORAL REHYDRATION SALT (ORS 75) sachet', dosage: 'Dissolve 1 sachet in 1L clean water, drink as needed', quantity: '5 sachets' },
        { name: 'HYOSCINE 10 mg tablet', dosage: '1-2 tabs TID-QID PRN abdominal cramps', quantity: '12 tabs' },
        { name: 'METOCLOPRAMIDE 10 mg tablet', dosage: '1 tab TID 30 mins before meals', quantity: '10 tabs' }
      ]
    },
    {
      diagnosis: 'Uncomplicated Urinary Tract Infection (UTI)',
      department: 'General Medical',
      treatment_plan: 'Complete full antimicrobial regimen, increase water intake (2-3L/day), avoid holding urine, and follow-up if dysuria persists.',
      medicine_name: 'CIPROFLOXACIN 500 mg tablet (as hydrochloride)',
      dosage_instructions: '1 tab BID x 7 days',
      default_quantity: '14 tabs',
      suggested_medicines: [
        { name: 'CIPROFLOXACIN 500 mg tablet (as hydrochloride)', dosage: '1 tab BID x 7 days', quantity: '14 tabs' },
        { name: 'CEFUROXIME 500 mg tablet (as axetil)', dosage: '1 tab BID x 7 days', quantity: '14 tabs' },
        { name: 'CEFALEXIN (CEPHALEXIN) 500 mg capsule (as monohydrate)', dosage: '1 cap QID x 7 days', quantity: '28 caps' }
      ]
    },
    {
      diagnosis: 'Gastroesophageal Reflux Disease (GERD) / Gastritis',
      department: 'General Medical',
      treatment_plan: 'Avoid spicy, fatty, acidic foods, coffee, and late-night meals; elevate head of bed and avoid lying down within 3 hours after eating.',
      medicine_name: 'OMEPRAZOLE 20 mg capsule',
      dosage_instructions: '1 cap OD 30 mins before breakfast',
      default_quantity: '14-30 caps',
      suggested_medicines: [
        { name: 'OMEPRAZOLE 20 mg capsule', dosage: '1 cap OD 30 mins before breakfast', quantity: '14-30 caps' },
        { name: 'OMEPRAZOLE 40 mg capsule', dosage: '1 cap OD 30 mins before breakfast', quantity: '14-30 caps' },
        { name: 'PANTOPRAZOLE 40 mg Enteric coated tablet', dosage: '1 tab OD before breakfast', quantity: '14-30 tabs' }
      ]
    },
    {
      diagnosis: 'Allergic Rhinitis',
      department: 'General Medical',
      treatment_plan: 'Allergen and dust avoidance, saline nasal hygiene, adequate hydration, and bedtime antihistamine therapy.',
      medicine_name: 'CETIRIZINE 10 mg tablet (as dihydrochloride)',
      dosage_instructions: '1 tab OD at bedtime',
      default_quantity: '10-20 tabs',
      suggested_medicines: [
        { name: 'CETIRIZINE 10 mg tablet (as dihydrochloride)', dosage: '1 tab OD at bedtime', quantity: '10-20 tabs' },
        { name: 'ASCORBIC ACID (VITAMIN C) 500 mg tablet', dosage: '1 tab OD daily', quantity: '30 tabs' }
      ]
    },
    {
      diagnosis: 'Dyslipidemia',
      department: 'General Medical',
      treatment_plan: 'Low-saturated-fat high-fiber diet, regular aerobic exercise, tobacco cessation, and repeat lipid profile after 8-12 weeks.',
      medicine_name: 'ATORVASTATIN 20 mg tablet (as calcium)',
      dosage_instructions: '1 tab OD at bedtime',
      default_quantity: '30 tabs',
      suggested_medicines: [
        { name: 'ATORVASTATIN 20 mg tablet (as calcium)', dosage: '1 tab OD at bedtime', quantity: '30 tabs' },
        { name: 'ROSUVASTATIN 10 mg tablet (as calcium salt)', dosage: '1 tab OD at bedtime', quantity: '30 tabs' }
      ]
    },
    {
      diagnosis: 'Musculoskeletal Strain / Osteoarthritis',
      department: 'General Medical',
      treatment_plan: 'Rest affected joint/muscle, warm/cold compress therapy, gentle stretching, and short-term analgesic after meals.',
      medicine_name: 'IBUPROFEN 400 mg tablet',
      dosage_instructions: '1 tab TID after meals PRN pain',
      default_quantity: '15 tabs',
      suggested_medicines: [
        { name: 'IBUPROFEN 400 mg tablet', dosage: '1 tab TID after meals PRN pain', quantity: '15 tabs' },
        { name: 'MEFENAMIC ACID 500 mg capsule', dosage: '1 cap TID after meals PRN pain', quantity: '15 caps' },
        { name: 'PARACETAMOL 500 mg tablet', dosage: '1-2 tabs q4-6h PRN for fever/pain', quantity: '20 tabs' }
      ]
    },

    // Neurology
    {
      diagnosis: 'Migraine without Aura',
      department: 'Neurology',
      treatment_plan: 'Maintain headache diary, identify and avoid triggers (sleep deprivation, dehydration, bright glare), adequate hydration, and prophylactic/abortive regimen.',
      medicine_name: 'TOPIRAMATE 25 mg Tablet',
      dosage_instructions: '1 tab OD at bedtime x 1 week then BID',
      default_quantity: '30 tabs',
      suggested_medicines: [
        { name: 'TOPIRAMATE 25 mg Tablet', dosage: '1 tab OD at bedtime x 1 week then BID', quantity: '30 tabs' },
        { name: 'TOPIRAMATE 50 mg Tablet', dosage: '1 tab BID as directed', quantity: '60 tabs' },
        { name: 'PARACETAMOL 500 mg tablet', dosage: '1-2 tabs q4-6h PRN for fever/pain', quantity: '20 tabs' }
      ]
    },
    {
      diagnosis: 'Tension-Type Headache',
      department: 'Neurology',
      treatment_plan: 'Stress management, ergonomic posture correction, adequate sleep hygiene, hydration, and non-narcotic acute pain relief.',
      medicine_name: 'PARACETAMOL 500 mg tablet',
      dosage_instructions: '1-2 tabs q4-6h PRN for fever/pain',
      default_quantity: '20 tabs',
      suggested_medicines: [
        { name: 'PARACETAMOL 500 mg tablet', dosage: '1-2 tabs q4-6h PRN for fever/pain', quantity: '20 tabs' },
        { name: 'IBUPROFEN 400 mg tablet', dosage: '1 tab TID after meals PRN pain', quantity: '15 tabs' },
        { name: 'EPERISONE 50 mg tablet (as hydrochloride)', dosage: '1 tab TID after meals', quantity: '21-30 tabs' }
      ]
    },
    {
      diagnosis: 'Epilepsy / Seizure Disorder',
      department: 'Neurology',
      treatment_plan: 'Strict anti-epileptic medication adherence without missed doses, seizure precautions (avoid swimming alone/heights/driving), sleep hygiene, and neuro follow-up.',
      medicine_name: 'LEVETIRACETAM 500 mg Film-coated tablet',
      dosage_instructions: '1 tab BID for seizure prophylaxis',
      default_quantity: '60 tabs',
      suggested_medicines: [
        { name: 'LEVETIRACETAM 500 mg Film-coated tablet', dosage: '1 tab BID for seizure prophylaxis', quantity: '60 tabs' },
        { name: 'VALPROIC ACID 500 mg extended release tablet (as divalproex sodium)', dosage: '1 tab BID with meals', quantity: '60 tabs' },
        { name: 'CARBAMAZEPINE 200 mg tablet', dosage: '1 tab BID, titrate as directed', quantity: '60 tabs' },
        { name: 'LAMOTRIGINE 50 mg tablet', dosage: '1 tab OD-BID as titrated', quantity: '30-60 tabs' }
      ]
    },
    {
      diagnosis: 'Peripheral Neuropathy',
      department: 'Neurology',
      treatment_plan: 'Nerve protection care, glycemic/vitamin optimization, daily foot inspection for sensory loss, and neuropathic agent titration.',
      medicine_name: 'GABAPENTIN 300 mg capsule',
      dosage_instructions: '1 cap TID for neuropathic pain',
      default_quantity: '30-90 caps',
      suggested_medicines: [
        { name: 'GABAPENTIN 300 mg capsule', dosage: '1 cap TID for neuropathic pain', quantity: '30-90 caps' },
        { name: 'PREGABALIN 75 mg capsule', dosage: '1 cap BID at bedtime', quantity: '30 caps' },
        { name: 'MECOBALAMIN 500 mcg tablet', dosage: '1 tab TID for peripheral neuropathy', quantity: '90 tabs' },
        { name: 'VITAMIN B1 B6 B12 tablet', dosage: '1 tab OD-BID daily', quantity: '30 tabs' }
      ]
    },
    {
      diagnosis: 'Trigeminal / Neuropathic Neuralgia',
      department: 'Neurology',
      treatment_plan: 'Avoid facial cold/touch triggers, adhere strictly to neuropathic stabilizer schedule, and review liver/hematologic labs on follow-up.',
      medicine_name: 'CARBAMAZEPINE 200 mg tablet',
      dosage_instructions: '1 tab BID, titrate as directed',
      default_quantity: '60 tabs',
      suggested_medicines: [
        { name: 'CARBAMAZEPINE 200 mg tablet', dosage: '1 tab BID, titrate as directed', quantity: '60 tabs' },
        { name: 'GABAPENTIN 100 mg capsule', dosage: '1 cap TID, titrate as directed', quantity: '30-60 caps' },
        { name: 'PREGABALIN 75 mg capsule', dosage: '1 cap BID at bedtime', quantity: '30 caps' }
      ]
    },
    {
      diagnosis: 'Post-Ischemic Stroke (CVA) Secondary Prevention',
      department: 'Neurology',
      treatment_plan: 'Strict blood pressure and lipid control, daily antiplatelet adherence, physical/occupational rehabilitation, and aspiration/fall precautions.',
      medicine_name: 'CLOPIDOGREL 75 mg tablet',
      dosage_instructions: '1 tab OD daily after meals',
      default_quantity: '30 tabs',
      suggested_medicines: [
        { name: 'CLOPIDOGREL 75 mg tablet', dosage: '1 tab OD daily after meals', quantity: '30 tabs' },
        { name: 'ASPIRIN 80 mg / 100 mg tablet', dosage: '1 tab OD after lunch', quantity: '30 tabs' },
        { name: 'CITICOLINE 500 mg tablet', dosage: '1 tab BID after meals', quantity: '60 tabs' }
      ]
    },
    {
      diagnosis: 'Benign Paroxysmal Positional Vertigo (BPPV)',
      department: 'Neurology',
      treatment_plan: 'Slow head position changes, fall precautions, vestibular habituation (Brandt-Daroff/Epley maneuvers), and short-term vestibular suppressant.',
      medicine_name: 'BETAHISTINE 16 mg Tablet',
      dosage_instructions: '1 tab TID with food',
      default_quantity: '30 tabs',
      suggested_medicines: [
        { name: 'BETAHISTINE 16 mg Tablet', dosage: '1 tab TID with food', quantity: '30 tabs' },
        { name: 'BETAHISTINE 24 mg Tablet', dosage: '1 tab BID with meals', quantity: '30 tabs' },
        { name: 'CINNARIZINE 25 mg Tablet', dosage: '1 tab TID after meals for vertigo', quantity: '30 tabs' }
      ]
    },
    {
      diagnosis: "Parkinson's Disease",
      department: 'Neurology',
      treatment_plan: 'Administer dopaminergic therapy 30 minutes before meals for optimal absorption, physical therapy gait/balance training, and fall prevention.',
      medicine_name: 'LEVODOPA + CARBIDOPA 100 mg / 25 mg tablet',
      dosage_instructions: '1 tab TID 30 mins before meals',
      default_quantity: '90 tabs',
      suggested_medicines: [
        { name: 'LEVODOPA + CARBIDOPA 100 mg / 25 mg tablet', dosage: '1 tab TID 30 mins before meals', quantity: '90 tabs' },
        { name: 'LEVODOPA + CARBIDOPA 250 mg / 25 mg tablet', dosage: '1 tab TID-QID as directed', quantity: '90 tabs' },
        { name: 'BIPERIDEN 2 mg tablet (as hydrochloride)', dosage: '1 tab BID for extrapyramidal symptoms', quantity: '30-60 tabs' }
      ]
    },
    {
      diagnosis: "Alzheimer's Disease / Mild Cognitive Impairment",
      department: 'Neurology',
      treatment_plan: 'Structured daily cognitive routine, caregiver supervision for medications and safety, hydration, and neurocognitive follow-up.',
      medicine_name: 'DONEPEZIL 5 mg Tablet',
      dosage_instructions: '1 tab OD at bedtime',
      default_quantity: '30 tabs',
      suggested_medicines: [
        { name: 'DONEPEZIL 5 mg Tablet', dosage: '1 tab OD at bedtime', quantity: '30 tabs' },
        { name: 'DONEPEZIL 10 mg Tablet', dosage: '1 tab OD at bedtime', quantity: '30 tabs' },
        { name: 'MEMANTINE 10 mg Film coated tablet', dosage: '1 tab BID with or without food', quantity: '60 tabs' }
      ]
    },

    // OPU Psychiatry
    {
      diagnosis: 'Generalized Anxiety Disorder (GAD)',
      department: 'Psychiatry',
      treatment_plan: 'Cognitive behavioral coping techniques, structured sleep and breathing hygiene, caffeine reduction, and daily SSRI maintenance with 4-week reassessment.',
      medicine_name: 'ESCITALOPRAM 10 mg tablet (as Oxalate)',
      dosage_instructions: '1 tab OD morning or bedtime',
      default_quantity: '30 tabs',
      suggested_medicines: [
        { name: 'ESCITALOPRAM 10 mg tablet (as Oxalate)', dosage: '1 tab OD morning or bedtime', quantity: '30 tabs' },
        { name: 'SERTRALINE 50 mg tablet (as Hydrochloride)', dosage: '1 tab OD in the morning or bedtime', quantity: '30 tabs' },
        { name: 'ALPRAZOLAM 250 mcg tablet', dosage: '1 tab BID-TID PRN acute anxiety', quantity: '20-30 tabs' }
      ]
    },
    {
      diagnosis: 'Major Depressive Disorder (MDD)',
      department: 'Psychiatry',
      treatment_plan: 'Supportive psychotherapy, behavioral activation and daily routine building, suicide safety check, and continuous SSRI adherence.',
      medicine_name: 'SERTRALINE 50 mg tablet (as Hydrochloride)',
      dosage_instructions: '1 tab OD in the morning or bedtime',
      default_quantity: '30 tabs',
      suggested_medicines: [
        { name: 'SERTRALINE 50 mg tablet (as Hydrochloride)', dosage: '1 tab OD in the morning or bedtime', quantity: '30 tabs' },
        { name: 'ESCITALOPRAM 10 mg tablet (as Oxalate)', dosage: '1 tab OD morning or bedtime', quantity: '30 tabs' },
        { name: 'FLUOXETINE 20 mg dispersible capsule', dosage: '1 cap OD in the morning after breakfast', quantity: '30 caps' }
      ]
    },
    {
      diagnosis: 'Panic Disorder',
      department: 'Psychiatry',
      treatment_plan: 'Psychoeducation on panic cycle, diaphragmatic breathing during attacks, SSRI maintenance, and short-term PRN acute anxiolytic only if severe.',
      medicine_name: 'FLUOXETINE 20 mg dispersible capsule',
      dosage_instructions: '1 cap OD in the morning after breakfast',
      default_quantity: '30 caps',
      suggested_medicines: [
        { name: 'FLUOXETINE 20 mg dispersible capsule', dosage: '1 cap OD in the morning after breakfast', quantity: '30 caps' },
        { name: 'ALPRAZOLAM 250 mcg tablet', dosage: '1 tab BID-TID PRN acute anxiety', quantity: '20-30 tabs' },
        { name: 'CLONAZEPAM 2 mg tablet', dosage: '0.5mg-1mg at bedtime PRN panic/anxiety', quantity: '30 tabs' }
      ]
    },
    {
      diagnosis: 'Schizophrenia / Psychotic Spectrum Disorder',
      department: 'Psychiatry',
      treatment_plan: 'Long-term antipsychotic adherence, family psychoeducation, metabolic/weight monitoring, and outpatient psychiatric follow-up in 2-4 weeks.',
      medicine_name: 'RISPERIDONE 2 mg tablet',
      dosage_instructions: '1 tab OD at bedtime or BID',
      default_quantity: '30-60 tabs',
      suggested_medicines: [
        { name: 'RISPERIDONE 2 mg tablet', dosage: '1 tab OD at bedtime or BID', quantity: '30-60 tabs' },
        { name: 'OLANZAPINE 5 mg tablet', dosage: '1 tab OD at bedtime', quantity: '30 tabs' },
        { name: 'ARIPIPRAZOLE 10 mg tablet', dosage: '1 tab OD in the morning with food', quantity: '30 tabs' },
        { name: 'VALPROATE DISODIUM 500 mg tablet', dosage: '1 tab BID with meals (adjunct mood stabilization)', quantity: '60 tabs' }
      ]
    },
    {
      diagnosis: 'Bipolar I / II Disorder',
      department: 'Psychiatry',
      treatment_plan: 'Mood charting, regular sleep-wake schedule, mood stabilizer adherence, and periodic serum level / renal-thyroid monitoring.',
      medicine_name: 'VALPROATE DISODIUM 500 mg tablet',
      dosage_instructions: '1 tab BID with meals (bipolar stabilization)',
      default_quantity: '60 tabs',
      suggested_medicines: [
        { name: 'VALPROATE DISODIUM 500 mg tablet', dosage: '1 tab BID with meals (bipolar stabilization)', quantity: '60 tabs' },
        { name: 'VALPROATE DISODIUM 250 mg tablet', dosage: '1 tab BID with meals', quantity: '60 tabs' },
        { name: 'VALPROIC ACID 500 mg controlled release tablet', dosage: '1 tab BID with meals (bipolar stabilization)', quantity: '60 tabs' },
        { name: 'LITHIUM CARBONATE 450 mg MR tablet', dosage: '1 tab BID with meals, monitor serum level', quantity: '60 tabs' },
        { name: 'QUETIAPINE 100 mg tablet (as fumarate)', dosage: '1 tab BID or at bedtime', quantity: '60 tabs' }
      ]
    },
    {
      diagnosis: 'Insomnia Disorder',
      department: 'Psychiatry',
      treatment_plan: 'Strict sleep hygiene (fixed wake time, dark quiet bedroom, avoid screens/caffeine before bed) alongside short-term sleep-onset support.',
      medicine_name: 'QUETIAPINE 25 mg tablet (as fumarate)',
      dosage_instructions: '1 tab at bedtime for sleep/anxiety',
      default_quantity: '30 tabs',
      suggested_medicines: [
        { name: 'QUETIAPINE 25 mg tablet (as fumarate)', dosage: '1 tab at bedtime for sleep/anxiety', quantity: '30 tabs' },
        { name: 'ZOLPIDEM 10 mg tablet', dosage: '1 tab at bedtime PRN severe insomnia', quantity: '14 tabs' },
        { name: 'DIPHENHYDRAMINE 50 mg capsule', dosage: '1 cap at bedtime PRN insomnia/EPS', quantity: '14 caps' }
      ]
    },
    {
      diagnosis: 'Drug-Induced Extrapyramidal Symptoms (EPS)',
      department: 'Psychiatry',
      treatment_plan: 'Administer anticholinergic therapy, review offending antipsychotic dose with psychiatrist, and monitor resolution of stiffness/tremor.',
      medicine_name: 'BIPERIDEN 2 mg tablet (as hydrochloride)',
      dosage_instructions: '1 tab BID for drug-induced parkinsonism',
      default_quantity: '30-60 tabs',
      suggested_medicines: [
        { name: 'BIPERIDEN 2 mg tablet (as hydrochloride)', dosage: '1 tab BID for drug-induced parkinsonism', quantity: '30-60 tabs' },
        { name: 'DIPHENHYDRAMINE 50 mg capsule', dosage: '1 cap at bedtime PRN insomnia/EPS', quantity: '14 caps' }
      ]
    }
  ];

  let activeSuggestedMedicines = [];
  let formularyLastSyncedAt = 0;

  async function syncHospitalFormularyFromApi(force = false) {
    const now = Date.now();
    if (!force && formularyLastSyncedAt && (now - formularyLastSyncedAt) < 60000) return;
    formularyLastSyncedAt = now;
    try {
      const resp = await fetch('/sdn/api/formulary.php?available_only=1', { credentials: 'same-origin' });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.success || !Array.isArray(data.data) || !data.data.length) return;

      const nextBuckets = { general: [], neurology: [], psychiatry: [] };
      data.data.forEach(item => {
        const key = item.dept_key && nextBuckets[item.dept_key] ? item.dept_key : getDepartmentDrugKey(item.department);
        const name = item.display_name || `${item.generic_name || ''} ${item.dosage_form || ''}`.trim();
        if (!name) return;
        nextBuckets[key].push({
          name,
          defaultDose: item.default_sig || '',
          defaultQty: item.default_qty || ''
        });
      });

      if (nextBuckets.general.length) DOH_MEDICINES.general = nextBuckets.general;
      if (nextBuckets.neurology.length) DOH_MEDICINES.neurology = nextBuckets.neurology;
      if (nextBuckets.psychiatry.length) DOH_MEDICINES.psychiatry = nextBuckets.psychiatry;
    } catch (e) {
      // Keep built-in DOH_MEDICINES fallback intact if API is unavailable
    }
  }
  syncHospitalFormularyFromApi(true);

  function getDepartmentDrugKey(dept) {
    const d = (dept || window.STAFF_DEPT || '').toLowerCase();
    if (d.includes('neuro')) return 'neurology';
    if (d.includes('psych') || d.includes('opu')) return 'psychiatry';
    return 'general';
  }

  function findMedFromAllLists(medName) {
    const target = String(medName || '').toLowerCase().trim();
    if (!target) return null;
    for (const bucket of Object.values(DOH_MEDICINES)) {
      const exact = bucket.find(m => m.name.toLowerCase() === target);
      if (exact) return exact;
    }
    for (const bucket of Object.values(DOH_MEDICINES)) {
      const partial = bucket.find(m => m.name.toLowerCase().includes(target) || target.includes(m.name.toLowerCase()));
      if (partial) return partial;
    }
    return null;
  }

  function renderSuggestedMedChips(meds) {
    const wrap = document.getElementById('noteSuggestedMedsWrap');
    const listEl = document.getElementById('noteSuggestedMedsList');
    if (!wrap || !listEl) return;

    if (!meds || !meds.length) {
      wrap.style.display = 'none';
      listEl.innerHTML = '';
      return;
    }

    const checkedNames = new Set(
      Array.from(document.querySelectorAll('#noteMedicineCheckboxes .note-med-checkbox:checked'))
        .map(cb => String(cb.dataset.medName || '').toLowerCase().trim())
    );

    listEl.innerHTML = meds.map((m, idx) => {
      const isSelected = checkedNames.has(String(m.name || '').toLowerCase().trim());
      return `
        <button type="button"
                class="diag-med-chip${isSelected ? ' is-selected' : ''}"
                data-sug-idx="${idx}"
                aria-pressed="${isSelected ? 'true' : 'false'}"
                style="display:inline-flex;align-items:center;gap:5px;padding:4px 9px;border-radius:999px;font-size:0.74rem;font-weight:600;cursor:pointer;border:1px solid ${isSelected ? '#15803d' : '#cbd5e1'};background:${isSelected ? '#15803d' : '#f8fafc'};color:${isSelected ? '#ffffff' : '#334155'};transition:all 0.14s ease;">
          <span>${isSelected ? '✓ ' : '+ '}${escapeHtml(m.name)}</span>
        </button>
      `;
    }).join('');

    listEl.querySelectorAll('.diag-med-chip').forEach(btn => {
      btn.addEventListener('click', () => {
        const idx = parseInt(btn.getAttribute('data-sug-idx'), 10);
        const med = activeSuggestedMedicines[idx];
        if (!med) return;
        toggleSuggestedMedicineCheckbox(med);
      });
    });

    wrap.style.display = 'flex';
  }

  function toggleSuggestedMedicineCheckbox(med) {
    const cbWrap = document.getElementById('noteMedicineCheckboxes');
    if (!cbWrap || !med || !med.name) return;
    const targetLower = String(med.name).toLowerCase().trim();
    let cb = Array.from(cbWrap.querySelectorAll('.note-med-checkbox')).find(
      el => String(el.dataset.medName || '').toLowerCase().trim() === targetLower
    );

    if (!cb) {
      const label = document.createElement('label');
      label.style.cssText = 'display:flex; align-items:flex-start; gap:8px; font-size:0.8rem; color:#1e293b; cursor:pointer; padding:3px 2px;';
      label.innerHTML = `
        <input type="checkbox" class="note-med-checkbox" data-med-name="${escapeHtml(med.name)}" style="accent-color:#15803d; margin-top:2px; flex-shrink:0;" onchange="onMedicineCheckboxChange()" checked>
        <span>
          <strong style="font-weight:600;">${escapeHtml(med.name)}</strong>
          <span style="margin-left:5px; font-size:0.68rem; font-weight:700; color:#15803d; background:#dcfce7; padding:1px 6px; border-radius:999px;">Suggested</span>
        </span>
      `;
      cbWrap.prepend(label);
    } else {
      cb.checked = !cb.checked;
    }

    renderSuggestedMedChips(activeSuggestedMedicines);
  }

  window.onMedicineCheckboxChange = function () {
    renderSuggestedMedChips(activeSuggestedMedicines);
  };

  function createCustomMedLabel(medName) {
    const label = document.createElement('label');
    label.dataset.customMed = '1';
    label.style.cssText = 'display:flex; align-items:flex-start; gap:8px; font-size:0.8rem; color:#1e293b; cursor:pointer; padding:3px 2px;';
    label.innerHTML = `
      <input type="checkbox" class="note-med-checkbox" data-med-name="${escapeHtml(medName)}" data-custom-med="1" style="accent-color:#15803d; margin-top:2px; flex-shrink:0;" onchange="onMedicineCheckboxChange()" checked>
      <span style="flex:1; min-width:0;">
        <strong style="font-weight:600;">${escapeHtml(medName)}</strong>
        <span style="margin-left:5px; font-size:0.68rem; font-weight:700; color:#166534; background:#dcfce7; padding:1px 6px; border-radius:999px;">Custom</span>
      </span>
      <button type="button" aria-label="Remove ${escapeHtml(medName)}" title="Remove" style="border:0;background:transparent;color:#94a3b8;cursor:pointer;font-size:0.9rem;line-height:1;padding:0 4px;" onclick="event.preventDefault(); this.closest('label').remove(); onMedicineCheckboxChange();">&times;</button>
    `;
    return label;
  }

  window.addCustomMedicineItem = function () {
    const input = document.getElementById('noteCustomMedicineInput');
    const cbWrap = document.getElementById('noteMedicineCheckboxes');
    if (!input || !cbWrap) return;
    const raw = input.value.trim();
    if (!raw) {
      input.focus();
      return;
    }

    const entries = raw.split(/[,;]+/).map(s => s.trim()).filter(Boolean);
    if (!entries.length) return;

    if (cbWrap.dataset.populated !== '1' && !cbWrap.querySelector('.note-med-checkbox')) {
      cbWrap.innerHTML = '';
    }

    entries.forEach(medName => {
      const targetLower = medName.toLowerCase();
      const existing = Array.from(cbWrap.querySelectorAll('.note-med-checkbox')).find(
        el => String(el.dataset.medName || '').toLowerCase().trim() === targetLower
      );
      if (existing) {
        existing.checked = true;
      } else {
        cbWrap.prepend(createCustomMedLabel(medName));
      }
    });

    input.value = '';
    input.focus();
    renderSuggestedMedChips(activeSuggestedMedicines);
  };

  function renderMedicinePlaceholder(cbWrap) {
    if (!cbWrap) return;
    if (cbWrap.querySelector('.note-med-checkbox[data-custom-med="1"]')) return;
    cbWrap.dataset.populated = '0';
    cbWrap.innerHTML = '<div style="font-size:0.78rem; color:#64748b; padding:10px 6px; text-align:center;">Enter a Diagnosis and Treatment Plan above to view suggested formulary medicines, or add a specific medicine below.</div>';
  }

  function populateMedicineDropdown(dept, forcePopulate = false) {
    syncHospitalFormularyFromApi(false);
    const key = getDepartmentDrugKey(dept);
    const list = DOH_MEDICINES[key] || DOH_MEDICINES.general;

    const noticeEl = document.getElementById('dohDeptNotice');
    if (noticeEl) {
      const labels = { general: 'General Medicine', neurology: 'Neurology', psychiatry: 'Psychiatry & Mental Health' };
      noticeEl.textContent = labels[key] || 'General Medicine';
    }

    const cbWrap = document.getElementById('noteMedicineCheckboxes');
    if (!cbWrap) return;

    const diagText = (document.getElementById('noteDiagnosis')?.value || '').trim();
    const treatText = (document.getElementById('noteTreatment')?.value || '').trim();
    if (!forcePopulate && (!diagText || !treatText)) {
      renderMedicinePlaceholder(cbWrap);
      return;
    }

    // Preserve already-checked medicines (including custom entries) when refreshing while typing
    const prevChecked = new Set();
    const prevCustomNames = [];
    Array.from(cbWrap.querySelectorAll('.note-med-checkbox:checked')).forEach(cb => {
      const n = String(cb.dataset.medName || '').trim();
      if (!n) return;
      prevChecked.add(n.toLowerCase());
      if (cb.dataset.customMed === '1') prevCustomNames.push(n);
    });

    const seen = new Set();
    const combined = [];
    list.forEach(m => {
      const n = String(m.name || '').trim();
      if (n && !seen.has(n.toLowerCase())) {
        seen.add(n.toLowerCase());
        combined.push({ name: n, dose: m.defaultDose || '', qty: m.defaultQty || '' });
      }
    });

    cbWrap.dataset.populated = '1';
    cbWrap.innerHTML = combined.map(m => {
      const isChecked = prevChecked.has(m.name.toLowerCase()) ? ' checked' : '';
      return `
        <label style="display:flex; align-items:flex-start; gap:8px; font-size:0.8rem; color:#1e293b; cursor:pointer; padding:3px 2px;">
          <input type="checkbox" class="note-med-checkbox" data-med-name="${escapeHtml(m.name)}" style="accent-color:#15803d; margin-top:2px; flex-shrink:0;" onchange="onMedicineCheckboxChange()"${isChecked}>
          <span>
            <strong style="font-weight:600;">${escapeHtml(m.name)}</strong>
            ${m.dose ? `<div style="font-size:0.72rem; color:#64748b;">${escapeHtml(m.dose)}${m.qty ? ' · #' + escapeHtml(m.qty) : ''}</div>` : ''}
          </span>
        </label>
      `;
    }).join('');

    prevCustomNames.forEach(customName => {
      if (!seen.has(customName.toLowerCase())) {
        cbWrap.prepend(createCustomMedLabel(customName));
      }
    });
  }

  function getCheckedMedicines() {
    const dose = (document.getElementById('noteDosage')?.value || '').trim();
    const qty = (document.getElementById('noteQuantity')?.value || '').trim();
    const selected = Array.from(document.querySelectorAll('#noteMedicineCheckboxes .note-med-checkbox:checked')).map(cb => ({
      medicine_name: cb.dataset.medName || '',
      dosage: dose,
      quantity: qty
    })).filter(m => m.medicine_name);

    const seen = new Set(selected.map(m => m.medicine_name.toLowerCase().trim()));
    const pendingCustom = (document.getElementById('noteCustomMedicineInput')?.value || '').trim();
    if (pendingCustom) {
      pendingCustom.split(/[,;]+/).map(s => s.trim()).filter(Boolean).forEach(name => {
        if (!seen.has(name.toLowerCase())) {
          seen.add(name.toLowerCase());
          selected.push({ medicine_name: name, dosage: dose, quantity: qty });
        }
      });
    }
    return selected;
  }

  // ── 9.9 Live Medicine Suggestions from Diagnosis & Treatment Plan (No Auto-Fill) ──
  const diagInput = document.getElementById('noteDiagnosis');
  const treatInputEl = document.getElementById('noteTreatment');
  let medSuggestTimer = null;

  function buildRecordedDiagnosesFromPatients() {
    const recorded = [];
    const seen = new Set();
    (allPatients || []).forEach(p => {
      const diag = String(p.medical_history_diagnosis || '').trim();
      if (!diag) return;
      const key = diag.toLowerCase();
      if (seen.has(key)) return;
      seen.add(key);

      let medName = '';
      if (p.active_medications) {
        try {
          const parsed = typeof p.active_medications === 'string'
            ? JSON.parse(p.active_medications)
            : p.active_medications;
          if (Array.isArray(parsed) && parsed[0]) {
            medName = parsed[0].medicine_name || '';
          } else if (parsed && parsed.medicine_name) {
            medName = parsed.medicine_name;
          }
        } catch (e) { }
      }
      if (!medName && p.medical_history_prescription) {
        const firstLine = String(p.medical_history_prescription).split('\n')[0] || '';
        medName = firstLine.replace(/^Rx:\s*/i, '').split('#')[0].trim();
      }
      const catalogMed = medName ? findMedFromAllLists(medName) : null;
      const resolvedName = catalogMed ? catalogMed.name : medName;

      recorded.push({
        diagnosis: diag,
        department: formatDeptLabel(p.department),
        treatment_plan: String(p.medical_history_treatment || '').trim(),
        medicine_name: resolvedName,
        suggested_medicines: resolvedName ? [{ name: resolvedName }] : [],
        source: 'recorded'
      });
    });
    return recorded;
  }

  function normalizeGuidelineEntry(g) {
    const baseName = String(g.medicine_name || '').trim();
    let meds = Array.isArray(g.suggested_medicines) && g.suggested_medicines.length
      ? g.suggested_medicines.map(m => ({ ...m }))
      : [];

    if (!meds.length && g.diagnosis) {
      const localMatch = CLINICAL_DIAGNOSIS_GUIDELINES.find(item =>
        item.diagnosis.toLowerCase() === String(g.diagnosis).toLowerCase().trim()
      );
      if (localMatch && Array.isArray(localMatch.suggested_medicines)) {
        meds = localMatch.suggested_medicines.map(m => ({ ...m }));
      }
    }

    if (!meds.length && baseName) {
      const cat = findMedFromAllLists(baseName);
      meds = [{ name: cat ? cat.name : baseName }];
    }

    return { ...g, suggested_medicines: meds };
  }

  const MED_SUGGEST_STOPWORDS = new Set([
    'and', 'for', 'the', 'with', 'from', 'that', 'this', 'take', 'daily', 'twice',
    'once', 'after', 'before', 'meals', 'days', 'week', 'weeks', 'oral', 'rest',
    'care', 'plan', 'follow', 'patient', 'mild', 'acute', 'chronic', 'pain', 'give'
  ]);

  function extractClinicalTokens(text) {
    return Array.from(new Set(
      String(text || '')
        .toLowerCase()
        .replace(/[^a-z0-9\s/-]+/g, ' ')
        .split(/[\s/]+/)
        .map(t => t.trim())
        .filter(t => t.length >= 3 && !MED_SUGGEST_STOPWORDS.has(t))
    ));
  }

  function getSuggestedMedicinesFromClinicalText(diagText, treatText, dept) {
    const diagLower = String(diagText || '').toLowerCase().trim();
    const treatLower = String(treatText || '').toLowerCase().trim();
    if (!diagLower && !treatLower) return [];

    const combinedLower = `${diagLower} ${treatLower}`.trim();
    const tokens = extractClinicalTokens(combinedLower);
    const deptKey = getDepartmentDrugKey(dept);
    const medScores = new Map();

    const addMed = (name, score) => {
      const clean = String(name || '').trim();
      if (!clean) return;
      const k = clean.toLowerCase();
      const prev = medScores.get(k);
      if (!prev || score > prev.score) {
        medScores.set(k, { name: clean, score });
      }
    };

    const pool = [...CLINICAL_DIAGNOSIS_GUIDELINES, ...buildRecordedDiagnosesFromPatients()];
    pool.forEach(raw => {
      const g = normalizeGuidelineEntry(raw);
      if (!g.suggested_medicines.length) return;
      const dLow = String(g.diagnosis || '').toLowerCase();
      const pLow = String(g.treatment_plan || '').toLowerCase();
      const itemDept = getDepartmentDrugKey(g.department);

      let score = 0;
      if (diagLower && dLow && (dLow.includes(diagLower) || diagLower.includes(dLow))) {
        score += 12;
      }
      if (treatLower && pLow && (pLow.includes(treatLower) || treatLower.includes(pLow))) {
        score += 8;
      }
      tokens.forEach(tok => {
        if (dLow.includes(tok)) score += 4;
        if (pLow.includes(tok)) score += 2;
      });

      if (score > 0) {
        if (itemDept === deptKey) score += 2;
        g.suggested_medicines.forEach((m, idx) => addMed(m.name, score - idx * 0.2));
      }
    });

    // Also suggest formulary medicines directly mentioned in diagnosis or treatment plan
    Object.entries(DOH_MEDICINES).forEach(([bucketKey, list]) => {
      list.forEach(m => {
        const mLow = m.name.toLowerCase();
        const firstWord = mLow.split(/[\s(]+/)[0];
        if ((firstWord.length >= 4 && combinedLower.includes(firstWord)) || tokens.some(tok => tok.length >= 4 && mLow.includes(tok))) {
          addMed(m.name, bucketKey === deptKey ? 10 : 6);
        }
      });
    });

    return Array.from(medScores.values())
      .sort((a, b) => b.score - a.score || a.name.localeCompare(b.name))
      .slice(0, 8)
      .map(item => ({ name: item.name }));
  }

  function refreshSuggestedMedicines() {
    const diagText = diagInput ? diagInput.value.trim() : '';
    const treatText = treatInputEl ? treatInputEl.value.trim() : '';
    const dept = window.activeConcludePatientDept || window.STAFF_DEPT || '';
    const cbWrap = document.getElementById('noteMedicineCheckboxes');

    if (!diagText || !treatText) {
      activeSuggestedMedicines = [];
      renderSuggestedMedChips([]);
      renderMedicinePlaceholder(cbWrap);
      return;
    }

    if (cbWrap && cbWrap.dataset.populated !== '1') {
      populateMedicineDropdown(dept, true);
    }
    activeSuggestedMedicines = getSuggestedMedicinesFromClinicalText(diagText, treatText, dept);
    renderSuggestedMedChips(activeSuggestedMedicines);
  }

  function scheduleMedicineSuggestionRefresh() {
    if (medSuggestTimer) clearTimeout(medSuggestTimer);
    medSuggestTimer = setTimeout(refreshSuggestedMedicines, 180);
  }

  if (diagInput) diagInput.addEventListener('input', scheduleMedicineSuggestionRefresh);
  if (treatInputEl) treatInputEl.addEventListener('input', scheduleMedicineSuggestionRefresh);

  window.toggleFollowUpRequired = function () {
    const cb = document.getElementById('noteFollowUpRequired');
    const dateEl = document.getElementById('noteFollowUpDate');
    const modeEl = document.getElementById('noteFollowUpMode');
    const notesEl = document.getElementById('noteFollowUpNotes');
    const fieldsWrap = document.getElementById('noteFollowUpFields');
    const badge = document.getElementById('noteFollowUpStatusBadge');
    const stars = document.querySelectorAll('#view-clinical-consult .followup-req-star');
    const isReq = !!(cb && cb.checked);

    if (dateEl) {
      dateEl.disabled = !isReq;
      dateEl.required = isReq;
    }
    if (modeEl) {
      modeEl.disabled = !isReq;
      modeEl.required = isReq;
    }
    if (notesEl) {
      notesEl.disabled = !isReq;
      notesEl.required = isReq;
    }
    if (fieldsWrap) fieldsWrap.style.opacity = isReq ? '1' : '0.55';
    if (badge) {
      badge.textContent = isReq ? '(Required — visible on patient portal)' : '(Optional — visible on patient portal)';
      badge.style.color = isReq ? '#dc2626' : '#64748b';
    }
    stars.forEach(s => { s.style.display = isReq ? 'inline' : 'none'; });
  };

  // ── 10. Consultation Workspace (Full-Page View) ──
  let activeConsultPatientId = '';

  function getConsultationQueuePatients() {
    return (allPatients || [])
      .filter(p => !isInquiryRecord(p) && isInClinicStatus(p.status))
      .sort((a, b) => {
        const aOng = String(a.status || '').toLowerCase() === 'ongoing' ? 0 : 1;
        const bOng = String(b.status || '').toLowerCase() === 'ongoing' ? 0 : 1;
        if (aOng !== bOng) return aOng - bOng;
        return String(a.full_name || '').localeCompare(String(b.full_name || ''));
      });
  }

  function populateConsultationBanner(patientObj) {
    if (!patientObj) return;
    const fullName = patientObj.full_name || 'Patient';
    const parts = fullName.trim().split(/\s+/);
    const initials = ((parts[0]?.[0] || '') + (parts[parts.length - 1]?.[0] || '')).toUpperCase() || 'PT';
    const statusNorm = String(patientObj.status || 'arrived').toLowerCase();
    const deptLabel = formatDeptLabel(patientObj.department);
    const docName = patientObj.assigned_doctor && patientObj.assigned_doctor !== 'None'
      ? (patientObj.assigned_doctor.startsWith('Dr.') ? patientObj.assigned_doctor : 'Dr. ' + patientObj.assigned_doctor)
      : 'Unassigned';
    const modeLabel = (!patientObj.consultation_mode || /^in-person$/i.test(patientObj.consultation_mode))
      ? 'Face-to-Face' : patientObj.consultation_mode;

    const avEl = document.getElementById('ccPatientAvatar');
    if (avEl) avEl.textContent = initials;
    const nameEl = document.getElementById('notePatientNameText');
    if (nameEl) nameEl.textContent = fullName;
    const pillEl = document.getElementById('ccPatientStatusPill');
    if (pillEl) pillEl.innerHTML = renderStatusPill(statusNorm);
    const metaEl = document.getElementById('ccPatientMeta');
    if (metaEl) metaEl.textContent = `${patientObj.patient_id || ''} · ${deptLabel} · ${docName} · ${modeLabel}`;

    const complaint = String(patientObj.chief_complaint || patientObj.reason_for_visit || '').trim();
    const stripEl = document.getElementById('ccComplaintStrip');
    const textEl = document.getElementById('ccComplaintText');
    if (stripEl && textEl) {
      if (complaint) {
        textEl.textContent = complaint;
        stripEl.style.display = '';
      } else {
        stripEl.style.display = 'none';
      }
    }
  }

  window.renderConsultationWorkspaceList = function () {
    const listEl = document.getElementById('ccPatientList');
    const countEl = document.getElementById('ccQueueCount');
    const searchEl = document.getElementById('ccPatientSearch');
    if (!listEl) return;

    const queue = getConsultationQueuePatients();
    if (countEl) countEl.textContent = String(queue.length);

    const q = (searchEl ? searchEl.value : '').trim().toLowerCase();
    const filtered = q
      ? queue.filter(p =>
        String(p.full_name || '').toLowerCase().includes(q)
        || String(p.patient_id || '').toLowerCase().includes(q)
        || formatDeptLabel(p.department).toLowerCase().includes(q))
      : queue;

    if (!filtered.length) {
      listEl.innerHTML = `<div class="cc-rail-empty">${queue.length ? 'No matching patients.' : 'No checked-in patients right now. Check in a patient from the Appointment Queue.'}</div>`;
      return;
    }

    listEl.innerHTML = filtered.map(p => {
      const st = String(p.status || 'arrived').toLowerCase();
      const isSelected = p.patient_id === activeConsultPatientId;
      const complaint = String(p.chief_complaint || p.reason_for_visit || '').trim();
      return `
        <button type="button" class="cc-patient-item${isSelected ? ' is-selected' : ''}" onclick="openConsultationWorkspace('${escapeHtml(p.patient_id)}')">
          <div class="cc-patient-item-top">
            <span class="cc-patient-item-name">${escapeHtml(p.full_name || 'Patient')}</span>
            ${renderStatusPill(st)}
          </div>
          <div class="cc-patient-item-meta">${escapeHtml(p.patient_id || '')} &middot; ${escapeHtml(formatDeptLabel(p.department))}</div>
          ${complaint ? `<div class="cc-patient-item-complaint">${escapeHtml(complaint)}</div>` : ''}
        </button>
      `;
    }).join('');
  };

  function renderConsultationWorkspace() {
    renderConsultationWorkspaceList();
    const emptyEl = document.getElementById('ccEmptyState');
    const formEl = document.getElementById('ccFormWrap');
    if (!emptyEl || !formEl) return;

    if (activeConsultPatientId) {
      const patientObj = (allPatients || []).find(x => x.patient_id === activeConsultPatientId);
      if (patientObj && isInClinicStatus(patientObj.status)) {
        populateConsultationBanner(patientObj);
        emptyEl.style.display = 'none';
        formEl.style.display = '';
        return;
      }
      activeConsultPatientId = '';
    }
    formEl.style.display = 'none';
    emptyEl.style.display = '';
  }

  window.openConsultationWorkspace = function (patientId) {
    const patientObj = (allPatients || []).find(x => x.patient_id === patientId);
    const isNewSelection = activeConsultPatientId !== patientId;
    activeConsultPatientId = patientId || '';

    if (currentView !== 'clinical-consult') {
      switchView('clinical-consult');
    }

    if (!patientObj) {
      renderConsultationWorkspace();
      return;
    }

    window.activeConcludePatientDept = patientObj.department || (window.STAFF_DEPT || '');
    const idInput = document.getElementById('notePatientId');
    if (idInput) idInput.value = patientId;
    populateConsultationBanner(patientObj);

    const emptyEl = document.getElementById('ccEmptyState');
    const formEl = document.getElementById('ccFormWrap');
    if (emptyEl) emptyEl.style.display = 'none';
    if (formEl) formEl.style.display = '';

    if (isNewSelection) {
      document.getElementById('noteDiagnosis').value = '';
      document.getElementById('noteTreatment').value = '';
      document.getElementById('notePrescription').value = '';
      if (document.getElementById('noteCustomMedicineInput')) document.getElementById('noteCustomMedicineInput').value = '';
      if (document.getElementById('noteDosage')) document.getElementById('noteDosage').value = '';
      if (document.getElementById('noteQuantity')) document.getElementById('noteQuantity').value = '';

      let hasExistingFollowUp = false;
      if (document.getElementById('noteFollowUpDate')) {
        const tomorrowLocal = new Date();
        tomorrowLocal.setDate(tomorrowLocal.getDate() + 1);
        const minFollowUp = `${tomorrowLocal.getFullYear()}-${String(tomorrowLocal.getMonth() + 1).padStart(2, '0')}-${String(tomorrowLocal.getDate()).padStart(2, '0')}`;
        const fuEl = document.getElementById('noteFollowUpDate');
        fuEl.min = minFollowUp;
        const existingNext = String(patientObj.next_visit_date || '').trim();
        fuEl.value = (existingNext && existingNext >= minFollowUp) ? existingNext : '';
        if (fuEl.value) hasExistingFollowUp = true;
      }
      if (document.getElementById('noteFollowUpMode')) {
        const existingMode = String(patientObj.follow_up_mode || '').trim();
        document.getElementById('noteFollowUpMode').value = existingMode === 'Teleconsultation' ? 'Teleconsultation' : 'Face-to-Face';
      }
      if (document.getElementById('noteFollowUpNotes')) {
        const existingNotes = String(patientObj.follow_up_notes || '').trim();
        document.getElementById('noteFollowUpNotes').value = existingNotes;
        if (existingNotes) hasExistingFollowUp = true;
      }
      const fuReqCb = document.getElementById('noteFollowUpRequired');
      if (fuReqCb) fuReqCb.checked = hasExistingFollowUp;
      toggleFollowUpRequired();

      let existingVitals = {};
      if (patientObj.vitals_json) {
        try { existingVitals = typeof patientObj.vitals_json === 'string' ? JSON.parse(patientObj.vitals_json) : patientObj.vitals_json; } catch (e) { }
      }
      const vMap = { vitalBp: 'bp', vitalTemp: 'temp', vitalPulse: 'pulse', vitalRr: 'rr', vitalSpo2: 'spo2', vitalWeight: 'weight' };
      Object.entries(vMap).forEach(([elId, key]) => {
        const el = document.getElementById(elId);
        if (el) el.value = existingVitals[key] || '';
      });

      activeSuggestedMedicines = [];
      renderSuggestedMedChips([]);
      populateMedicineDropdown(window.activeConcludePatientDept);
    }

    renderConsultationWorkspaceList();
  };

  window.openActiveConsultationRecord = function () {
    if (!activeConsultPatientId) return;
    openPatientDetailsModal(activeConsultPatientId);
  };

  window.openClinicalNoteModal = function (patientId) {
    openConsultationWorkspace(patientId);
  };

  window.closeClinicalNoteModal = function () {
    activeConsultPatientId = '';
    const idInput = document.getElementById('notePatientId');
    if (idInput) idInput.value = '';
    const formEl = document.getElementById('ccFormWrap');
    const emptyEl = document.getElementById('ccEmptyState');
    if (formEl) formEl.style.display = 'none';
    if (emptyEl) emptyEl.style.display = '';
    renderConsultationWorkspaceList();
  };

  window.debouncedRenderConsultationWorkspaceList = staffDebounce(() => {
    if (typeof renderConsultationWorkspaceList === 'function') renderConsultationWorkspaceList();
  }, 250);

  window.submitClinicalNote = async function () {
    if (isSavingClinicalNote) return;
    const patientId = document.getElementById('notePatientId').value;
    const diagnosis = document.getElementById('noteDiagnosis').value.trim();
    const treatment = document.getElementById('noteTreatment').value.trim();
    const prescription = document.getElementById('notePrescription').value.trim();

    const doseInput = document.getElementById('noteDosage');
    const qtyInput = document.getElementById('noteQuantity');
    const checkedMeds = getCheckedMedicines();
    const medicineName = checkedMeds.length ? checkedMeds[0].medicine_name : '';
    const dosage = doseInput ? doseInput.value.trim() : '';
    const quantity = qtyInput ? qtyInput.value.trim() : '';
    const followUpRequired = !!(document.getElementById('noteFollowUpRequired')?.checked);
    const nextVisitDate = followUpRequired && document.getElementById('noteFollowUpDate') ? document.getElementById('noteFollowUpDate').value.trim() : '';
    const followUpMode = followUpRequired && document.getElementById('noteFollowUpMode') ? document.getElementById('noteFollowUpMode').value.trim() : '';
    const followUpNotes = followUpRequired && document.getElementById('noteFollowUpNotes') ? document.getElementById('noteFollowUpNotes').value.trim() : '';
    const vitals = {
      bp: (document.getElementById('vitalBp')?.value || '').trim(),
      temp: (document.getElementById('vitalTemp')?.value || '').trim(),
      pulse: (document.getElementById('vitalPulse')?.value || '').trim(),
      rr: (document.getElementById('vitalRr')?.value || '').trim(),
      spo2: (document.getElementById('vitalSpo2')?.value || '').trim(),
      weight: (document.getElementById('vitalWeight')?.value || '').trim()
    };

    if (!diagnosis) {
      showToast('Please enter a clinical diagnosis.');
      return;
    }

    if (followUpRequired) {
      if (!nextVisitDate) {
        showToast('Please select a Next Follow-Up Date.', 3400, 'error');
        document.getElementById('noteFollowUpDate')?.focus();
        return;
      }
      if (!followUpMode) {
        showToast('Please select a Follow-Up Mode (Face-to-Face or Teleconsultation).', 3400, 'error');
        document.getElementById('noteFollowUpMode')?.focus();
        return;
      }
      if (!followUpNotes) {
        showToast('Please enter Follow-Up Instructions.', 3400, 'error');
        document.getElementById('noteFollowUpNotes')?.focus();
        return;
      }
      const nowCheck = new Date();
      const todayCheck = `${nowCheck.getFullYear()}-${String(nowCheck.getMonth() + 1).padStart(2, '0')}-${String(nowCheck.getDate()).padStart(2, '0')}`;
      if (!/^\d{4}-\d{2}-\d{2}$/.test(nextVisitDate) || nextVisitDate <= todayCheck) {
        showToast('Follow-up date must be a future date (starting tomorrow).', 3400, 'error');
        document.getElementById('noteFollowUpDate')?.focus();
        return;
      }
      const fuParsed = new Date(nextVisitDate + 'T00:00:00');
      if (!isNaN(fuParsed.getTime()) && fuParsed.getDay() === 0) {
        showToast('Clinics are closed on Sundays. Please pick a Monday to Saturday follow-up date.', 3400, 'error');
        document.getElementById('noteFollowUpDate')?.focus();
        return;
      }
    }

    const submitBtn = document.getElementById('btnSubmitClinicalNote');
    isSavingClinicalNote = true;
    setButtonLoading(submitBtn, true, 'Saving...');

    try {
      await fetch('/sdn/api/staff.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'update',
          patient_id: patientId,
          diagnosis,
          treatment,
          prescription,
          note: diagnosis + (treatment ? ' — ' + treatment : '') + (medicineName ? ` | Rx: ${medicineName} (${dosage})` : '')
        })
      });

      const completeResp = await fetch('/sdn/api/patients.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'completed',
          patient_id: patientId,
          diagnosis,
          treatment_plan: treatment,
          prescription,
          medicine_name: medicineName,
          dosage,
          quantity,
          medicines: checkedMeds,
          next_visit_date: nextVisitDate,
          follow_up_mode: followUpMode,
          follow_up_notes: followUpNotes,
          vitals
        })
      }).then(r => r.json()).catch(() => null);

      if (!completeResp || !completeResp.success) {
        showToast((completeResp && completeResp.message) || 'Could not save consultation.', 3400, 'error');
        return;
      }

      if (typeof patientDetailsCache !== 'undefined') {
        patientDetailsCache.delete(patientId);
      }

      const savedMeta = (completeResp && completeResp.data) ? completeResp.data : {};
      const nowLocal = new Date();
      const localTimestamp = `${nowLocal.getFullYear()}-${String(nowLocal.getMonth() + 1).padStart(2, '0')}-${String(nowLocal.getDate()).padStart(2, '0')} ${String(nowLocal.getHours()).padStart(2, '0')}:${String(nowLocal.getMinutes()).padStart(2, '0')}:${String(nowLocal.getSeconds()).padStart(2, '0')}`;

      showToast((nextVisitDate || followUpNotes) ? 'Consultation completed. Follow-Up Slip is ready to print.' : 'Consultation completed.');
      closeClinicalNoteModal();

      await loadData();
      const completedP = allPatients.find(x => x.patient_id === patientId);
      const exactEncodedAt = savedMeta.medical_history_date || completedP?.medical_history_date || localTimestamp;
      const exactFollowUpDate = savedMeta.next_visit_date || nextVisitDate || completedP?.next_visit_date || '';
      const exactFollowUpMode = savedMeta.follow_up_mode || followUpMode || completedP?.follow_up_mode || '';
      const exactFollowUpNotes = savedMeta.follow_up_notes || followUpNotes || completedP?.follow_up_notes || '';
      if ((exactFollowUpDate || exactFollowUpNotes) && window.PatientSlip) {
        window.PatientSlip.openModal({
          slipType: 'followUp',
          patientId: completedP?.patient_id || patientId || '',
          patientName: completedP?.full_name || '',
          patientType: completedP?.patient_type || 'Old',
          specialty: completedP?.department || window.STAFF_DEPT || '',
          consultationMode: exactFollowUpMode || completedP?.consultation_mode || 'Face-to-Face',
          attendedDate: exactEncodedAt,
          encodedDate: exactEncodedAt,
          nextVisitDate: exactFollowUpDate,
          followUpNotes: exactFollowUpNotes,
          encodedBy: savedMeta.medical_history_recorded_by || completedP?.medical_history_recorded_by || window.STAFF_FIRST_NAME || 'Medical Staff'
        });
      } else if (prescription) {
        printPrescriptionSlip(patientId, {
          diagnosis,
          treatment,
          prescription,
          next_visit_date: nextVisitDate
        });
      }
    } catch (e) {
      showToast('Error saving consultation note.', 3200, 'error');
    } finally {
      isSavingClinicalNote = false;
      setButtonLoading(submitBtn, false);
    }
  };

  // ── Dedicated Printable Medical Certificate & Prescription (Rx) Generators ──
  async function fetchFreshPatientForPrint(patientId) {
    // Reuse already-hydrated record in memory so print buttons open instantly with zero redundant DB fetch
    if (typeof currentDetailsRecord !== 'undefined' && currentDetailsRecord && currentDetailsRecord.patient_id === patientId) {
      return currentDetailsRecord;
    }
    if (typeof patientDetailsCache !== 'undefined' && patientDetailsCache.has(patientId)) {
      const cached = patientDetailsCache.get(patientId);
      if (cached && cached.data) return cached.data;
    }
    let p = allPatients.find(x => x.patient_id === patientId);
    try {
      const res = await fetch(`/sdn/api/patients.php?id=${encodeURIComponent(patientId)}&_=${Date.now()}`, {
        credentials: 'same-origin'
      }).then(r => r.json());
      if (res && res.success && res.data) {
        p = Object.assign({}, p || {}, res.data);
        if (typeof patientDetailsCache !== 'undefined') {
          patientDetailsCache.set(patientId, { data: p, ts: Date.now() });
        }
      }
    } catch (e) { }
    return p;
  }

  function resolveDoctorPrintBlock(p) {
    const rawName = (p.assigned_doctor && p.assigned_doctor !== 'None') ? p.assigned_doctor : 'Attending Physician';
    const docObj = (allDoctors || []).find(d => d.name && rawName.toLowerCase().includes(d.name.replace(/^Dr\.?\s*/i, '').toLowerCase()));
    const title = p.doctor_title || (docObj && docObj.title) || 'MD';
    const license = p.doctor_license || (docObj && docObj.license_number) || '________________';
    const displayName = rawName.startsWith('Dr.') ? rawName : (rawName === 'Attending Physician' ? rawName : 'Dr. ' + rawName);
    return { displayName: title && !displayName.includes(title) ? `${displayName}, ${title}` : displayName, license };
  }

  function openPrintWindow(html) {
    const w = window.open('', '_blank', 'width=860,height=920');
    if (!w) { showToast('Please allow pop-ups to print.', 3000, 'warning'); return; }
    w.document.open();
    w.document.write(html);
    w.document.close();
    w.focus();
    let printed = false;
    const triggerPrint = () => {
      if (printed) return;
      printed = true;
      try { w.print(); } catch (e) { }
    };
    w.onload = () => setTimeout(triggerPrint, 180);
    setTimeout(triggerPrint, 650);
  }

  function formatPrintDate(raw, fallback) {
    if (!raw) return fallback || '';
    const str = String(raw).trim();
    const dt = new Date(/^\d{4}-\d{2}-\d{2}$/.test(str) ? str + 'T00:00:00' : str.replace(' ', 'T'));
    if (isNaN(dt.getTime())) return str;
    return dt.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
  }

  function getOfficialPrintLogos() {
    const origin = window.location.origin || '';
    return {
      dohLogo: `${origin}/sdn/public/assets/logos/doh%20logo.png`,
      mmwghLogo: `${origin}/sdn/public/assets/mmwgh_logo.png`
    };
  }

  function buildOfficialPrintStyles() {
    return `
      @page { size: A4 portrait; margin: 10mm 12mm; }
      * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
      html, body {
        margin: 0;
        padding: 0;
        background: #ffffff;
        color: #111827;
        font-family: 'Segoe UI', Arial, sans-serif;
        font-size: 11px;
        line-height: 1.4;
      }
      .print-page {
        width: 100%;
        height: 273mm;
        max-height: 273mm;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
        overflow: hidden;
        page-break-after: avoid;
        page-break-inside: avoid;
        break-inside: avoid;
        box-sizing: border-box;
        font-family: 'Segoe UI', Arial, sans-serif;
        color: #111827;
        background: #ffffff;
      }
      .watermark-logo {
        position: absolute;
        top: 52%;
        left: 50%;
        transform: translate(-50%, -50%);
        width: 320px;
        height: 320px;
        object-fit: contain;
        opacity: 0.055;
        pointer-events: none;
        z-index: 0;
      }
      .doc-top, .doc-body, .doc-bottom { position: relative; z-index: 1; }
      .letterhead {
        display: grid;
        grid-template-columns: 48px 1fr 48px;
        align-items: center;
        gap: 10px;
      }
      .lh-logo { width: 44px; height: 44px; display: flex; align-items: center; justify-content: center; margin: 0 auto; }
      .lh-logo img { width: 44px; height: 44px; object-fit: contain; display: block; }
      .lh-center { text-align: center; line-height: 1.22; }
      .lh-republic { font-size: 9.5px; color: #374151; font-weight: 500; }
      .lh-doh { font-size: 10px; color: #1f2937; font-weight: 600; }
      .lh-region { font-size: 9.5px; color: #374151; font-weight: 600; }
      .lh-center h2 {
        margin: 2px 0 1px;
        font-size: 13.5px;
        font-weight: 800;
        color: #14532d;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        line-height: 1.2;
      }
      .lh-addr { font-size: 9.5px; color: #4b5563; }
      .lh-double-rule {
        border-top: 2px solid #14532d;
        border-bottom: 1px solid #14532d;
        height: 3px;
        margin: 7px 0 8px;
      }
      .doc-title-banner {
        text-align: center;
        background: #f8fafc;
        border: 1px solid #94a3b8;
        padding: 6px 10px;
        font-size: 12.5px;
        font-weight: 800;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #14532d;
        margin-bottom: 10px;
      }
      .hosp-table {
        border-collapse: collapse;
        width: 100%;
        border: 1px solid #94a3b8;
        background: rgba(255, 255, 255, 0.86);
        margin-bottom: 10px;
      }
      .hosp-table th, .hosp-table td {
        border: 1px solid #94a3b8;
        padding: 5px 8px;
        vertical-align: top;
        text-align: left;
      }
      .hosp-table .f-lbl {
        display: block;
        font-size: 8.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #475569;
        margin-bottom: 2px;
      }
      .hosp-table .f-val {
        display: block;
        font-size: 11px;
        font-weight: 600;
        color: #111827;
        word-break: break-word;
      }
      .hosp-table .f-val.is-strong { font-size: 11.5px; font-weight: 700; }
      .hosp-table .f-val.is-id { font-family: Consolas, 'Courier New', monospace; font-weight: 700; color: #14532d; }
      .sec-bar {
        background: #f1f5f9;
        border: 1px solid #94a3b8;
        border-bottom: 0;
        padding: 4px 8px;
        font-size: 9.5px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #14532d;
      }
      .doc-body {
        flex: 1 1 auto;
        display: flex;
        flex-direction: column;
        gap: 10px;
        min-height: 0;
      }
      .clinical-panel {
        border: 1px solid #94a3b8;
        background: rgba(255, 255, 255, 0.86);
        padding: 8px 10px;
        font-size: 11px;
        color: #111827;
        line-height: 1.45;
        white-space: pre-wrap;
      }
      .clinical-section { display: flex; flex-direction: column; }
      .clinical-section.is-grow { flex: 1 1 auto; }
      .clinical-section.is-grow .clinical-panel { flex: 1 1 auto; }
      .vitals-table th {
        background: #f8fafc;
        font-size: 9px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #475569;
        text-align: center;
        padding: 4px 6px;
      }
      .vitals-table td {
        font-size: 11.5px;
        font-weight: 700;
        color: #111827;
        text-align: center;
        padding: 6px;
        white-space: nowrap;
      }
      .cert-prose {
        font-size: 11.5px;
        line-height: 1.65;
        text-align: justify;
        color: #111827;
        margin: 0 0 8px;
      }
      .rx-panel {
        flex: 1 1 auto;
        border: 1px solid #94a3b8;
        background: rgba(255, 255, 255, 0.86);
        padding: 12px 14px;
        display: flex;
        flex-direction: column;
        gap: 8px;
      }
      .rx-symbol {
        font-family: Georgia, 'Times New Roman', serif;
        font-size: 26px;
        font-weight: bold;
        color: #14532d;
        line-height: 1;
      }
      .rx-list { display: flex; flex-direction: column; gap: 10px; flex: 1 1 auto; }
      .rx-item { padding-bottom: 8px; border-bottom: 1px dashed #cbd5e1; }
      .rx-item:last-child { border-bottom: 0; padding-bottom: 0; }
      .rx-item-head { font-size: 12px; font-weight: 700; color: #111827; }
      .rx-item-disp { font-size: 11px; font-weight: 600; color: #14532d; margin-top: 2px; }
      .rx-item-sig { font-size: 11px; color: #1f2937; margin-top: 2px; padding-left: 12px; }
      .rx-free-text { white-space: pre-wrap; font-size: 11.5px; line-height: 1.55; font-weight: 600; color: #111827; }
      .doc-disclaimer {
        font-size: 9.5px;
        color: #374151;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        padding: 6px 9px;
        line-height: 1.4;
      }
      .sig-wrap {
        display: flex;
        justify-content: flex-end;
        padding-top: 14px;
        margin-bottom: 10px;
        page-break-inside: avoid;
        break-inside: avoid;
      }
      .sig-box { text-align: center; min-width: 245px; }
      .sig-space { height: 26px; }
      .sig-line {
        border-top: 1.5px solid #111827;
        padding-top: 5px;
        font-weight: 700;
        font-size: 12px;
        color: #111827;
      }
      .sig-sub { font-size: 10px; color: #374151; margin-top: 2px; }
      .doc-footer {
        padding-top: 6px;
        border-top: 1px solid #94a3b8;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        font-size: 9px;
        color: #4b5563;
      }
    `;
  }

  function buildOfficialLetterheadHtml(docTitleBanner) {
    const { dohLogo, mmwghLogo } = getOfficialPrintLogos();
    return `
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
      ${docTitleBanner ? `<div class="doc-title-banner">${escapeHtml(docTitleBanner)}</div>` : ''}`;
  }

  function buildOfficialDemographicsTable(p, deptName, dateLabel, dateVal) {
    const ageSex = [p.age ? `${p.age} y/o` : '—', p.gender || '—'].join(' / ');
    const refNo = p.reference_no || p.patient_id || '—';
    return `
      <table class="hosp-table">
        <tbody>
          <tr>
            <td style="width: 44%;"><span class="f-lbl">Patient Name</span><span class="f-val is-strong">${escapeHtml(p.full_name || 'Patient')}</span></td>
            <td style="width: 28%;"><span class="f-lbl">Patient ID</span><span class="f-val is-id">${escapeHtml(p.patient_id || refNo)}</span></td>
            <td style="width: 28%;"><span class="f-lbl">Age / Sex</span><span class="f-val">${escapeHtml(ageSex)}</span></td>
          </tr>
          <tr>
            <td><span class="f-lbl">Department / Clinic</span><span class="f-val">${escapeHtml(deptName)}</span></td>
            <td><span class="f-lbl">Address</span><span class="f-val">${escapeHtml(p.address || 'Mariveles, Bataan')}</span></td>
            <td><span class="f-lbl">${escapeHtml(dateLabel || 'Date / Reference No.')}</span><span class="f-val">${escapeHtml(dateVal)}</span></td>
          </tr>
        </tbody>
      </table>`;
  }

  function buildOfficialDocShell({ title, banner, formCode, bodyHtml, signatureHtml, extraStyles = '' }) {
    const { mmwghLogo } = getOfficialPrintLogos();
    const stamp = new Date().toLocaleString('en-US', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit', hour12: true });
    return `<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>${escapeHtml(title)}</title>
  <style>
    ${buildOfficialPrintStyles()}
    ${extraStyles}
  </style>
</head>
<body>
  <div class="print-page print-sheet">
    <img src="${escapeHtml(mmwghLogo)}" class="watermark-logo" alt="" aria-hidden="true" />
    <div class="doc-top">
      ${buildOfficialLetterheadHtml(banner)}
    </div>
    <main class="doc-body">
      ${bodyHtml}
    </main>
    <div class="doc-bottom">
      ${signatureHtml}
      <footer class="doc-footer">
        <span>${escapeHtml(formCode || 'MMWGH-OPU-FORM')} &middot; Generated via MMWGH LINGKOD System</span>
        <span>Printed: ${escapeHtml(stamp)} &middot; Tel. (047) 935-4645</span>
      </footer>
    </div>
  </div>
</body>
</html>`;
  }

  function buildStructuredRxItemsHtml(p, rawPrescriptionText) {
    let meds = [];
    if (Array.isArray(p.active_medications)) {
      meds = p.active_medications;
    } else if (typeof p.active_medications === 'string' && p.active_medications.trim().startsWith('[')) {
      try {
        const parsed = JSON.parse(p.active_medications);
        if (Array.isArray(parsed)) meds = parsed;
      } catch (_) {}
    }
    const items = meds.filter(m => m && (m.name || m.medicine_name)).map((m, i) => `
      <div class="rx-item">
        <div class="rx-item-head">${i + 1}. ${escapeHtml(m.name || m.medicine_name)}</div>
        ${m.quantity ? `<div class="rx-item-disp">Dispense: #${escapeHtml(m.quantity)}</div>` : ''}
        <div class="rx-item-sig">Sig: ${escapeHtml(m.dosage || m.schedule || 'Take as directed by attending physician')}</div>
      </div>`).join('');
    const free = String(rawPrescriptionText || '').trim();
    if (items) {
      return `<div class="rx-list">${items}${free && free !== 'None prescribed.' ? `<div class="rx-item"><div class="rx-item-head" style="font-size:10.5px;color:#475569;text-transform:uppercase;">Additional Instructions</div><div class="rx-free-text" style="margin-top:3px;font-weight:500;">${escapeHtml(free)}</div></div>` : ''}</div>`;
    }
    return `<div class="rx-list"><div class="rx-free-text">${escapeHtml(free || 'None prescribed.')}</div></div>`;
  }

  window.printMedicalCertificate = async function (patientId, overrideData = {}) {
    const p = await fetchFreshPatientForPrint(patientId);
    if (!p) { showToast('Patient record not found for printing.'); return; }
    if (isInquiryRecord(p)) { showToast('Medical certificate is not available for inquiry-only records.'); return; }
    const todayDate = new Date().toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
    const examDate = formatPrintDate(p.medical_history_date || p.appointment_date, todayDate);
    const diagnosis = overrideData.diagnosis || p.medical_history_diagnosis || 'Clinical Evaluation';
    const treatment = overrideData.treatment || p.medical_history_treatment || 'Advised appropriate rest and outpatient follow-up.';
    const nextVisitRaw = overrideData.next_visit_date || p.next_visit_date || '';
    const nextVisit = nextVisitRaw ? formatPrintDate(nextVisitRaw, nextVisitRaw) : '';
    const deptName = p.department || window.STAFF_DEPT || 'General Medical';
    const doc = resolveDoctorPrintBlock(p);

    const bodyHtml = `
      ${buildOfficialDemographicsTable(p, deptName, 'Date Issued / Examined', `${todayDate} · Exam: ${examDate}`)}
      <div style="padding: 4px 2px;">
        <p class="cert-prose" style="font-weight:700;margin-bottom:10px;">TO WHOM IT MAY CONCERN:</p>
        <p class="cert-prose">
          This is to certify that <strong>${escapeHtml(p.full_name || 'Patient')}</strong>,
          ${escapeHtml(p.age ? p.age + ' years old' : '—')}${p.gender ? ', ' + escapeHtml(p.gender) : ''},
          residing at <strong>${escapeHtml(p.address || 'Mariveles, Bataan')}</strong>,
          was examined and clinically managed at the Outpatient Department (${escapeHtml(deptName)}) of
          <strong>Mariveles Mental Wellness and General Hospital</strong> on <strong>${escapeHtml(examDate)}</strong>.
        </p>
      </div>
      <div class="clinical-section is-grow">
        <div class="sec-bar">Clinical Impression &amp; Recommendations</div>
        <table class="hosp-table" style="margin-bottom:0;flex:1 1 auto;">
          <tbody>
            <tr>
              <td style="width: 28%; background: #f8fafc;"><span class="f-lbl">Clinical Impression / Diagnosis</span></td>
              <td><span class="f-val is-strong" style="white-space:pre-wrap;">${escapeHtml(diagnosis)}</span></td>
            </tr>
            <tr>
              <td style="background: #f8fafc;"><span class="f-lbl">Remarks / Recommendation</span></td>
              <td><span class="f-val" style="font-weight:500;white-space:pre-wrap;line-height:1.5;">${escapeHtml(treatment)}</span></td>
            </tr>
            <tr>
              <td style="background: #f8fafc;"><span class="f-lbl">Recommended Follow-Up</span></td>
              <td><span class="f-val">${escapeHtml(nextVisit ? nextVisit + (p.follow_up_notes ? ' — ' + p.follow_up_notes : '') : 'As clinically indicated / PRN')}</span></td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="cert-prose" style="margin-top:6px;">
        This certification is issued upon the request of the patient for whatever legal, employment, academic, or medical purpose it may serve.
      </p>
      <div class="doc-disclaimer">
        <strong>OFFICIAL NOTICE:</strong> Not valid without the original wet signature of the attending physician and the official dry seal of Mariveles Mental Wellness and General Hospital. Any erasure or alteration invalidates this certificate.
      </div>
    `;

    const signatureHtml = `
      <div class="sig-wrap">
        <div class="sig-box">
          <div class="sig-space"></div>
          <div class="sig-line">${escapeHtml(doc.displayName)}</div>
          <div class="sig-sub">Attending Physician &middot; ${escapeHtml(deptName)}</div>
          <div class="sig-sub">PRC License No.: ${escapeHtml(doc.license)}</div>
          <div class="sig-sub">PTR No.: ______________________</div>
        </div>
      </div>`;

    openPrintWindow(buildOfficialDocShell({
      title: `Medical Certificate - ${p.patient_id}`,
      banner: 'MEDICAL CERTIFICATE',
      formCode: 'MMWGH-OPU-MC-03',
      bodyHtml,
      signatureHtml
    }));
  };

  window.printPrescriptionSlip = async function (patientId, overrideData = {}) {
    const p = await fetchFreshPatientForPrint(patientId);
    if (!p) { showToast('Patient record not found for printing.'); return; }
    const todayDate = new Date().toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
    const prescription = overrideData.prescription || p.medical_history_prescription || formatMedicationsReadable(p.active_medications) || 'None prescribed.';
    const nextVisitRaw = overrideData.next_visit_date || p.next_visit_date || '';
    const nextVisit = nextVisitRaw ? formatPrintDate(nextVisitRaw, nextVisitRaw) : '';
    const deptName = p.department || window.STAFF_DEPT || 'Outpatient Clinic';
    const doc = resolveDoctorPrintBlock(p);

    const bodyHtml = `
      ${buildOfficialDemographicsTable(p, deptName, 'Date / Reference No.', `${todayDate} · ${p.reference_no || p.patient_id}`)}
      <div class="rx-panel">
        <div class="rx-symbol">&#8478;</div>
        ${buildStructuredRxItemsHtml(p, prescription)}
        ${nextVisit ? `
        <table class="hosp-table" style="margin: 8px 0 0;">
          <tbody>
            <tr>
              <td style="width:28%;background:#f8fafc;"><span class="f-lbl">Next Follow-Up Visit</span></td>
              <td><span class="f-val is-strong" style="color:#14532d;">${escapeHtml(nextVisit)}${p.follow_up_notes ? ' — ' + escapeHtml(p.follow_up_notes) : ''}</span></td>
            </tr>
          </tbody>
        </table>` : ''}
      </div>
      <div class="doc-disclaimer">
        <strong>PHARMACY &amp; VALIDITY NOTICE:</strong> Valid for thirty (30) days from date of issuance unless otherwise specified. Dangerous drugs / S2-regulated medications require a physically signed yellow prescription and valid PRC/S2 physician credentials at the dispensing pharmacy.
      </div>
    `;

    const signatureHtml = `
      <div class="sig-wrap">
        <div class="sig-box">
          <div class="sig-space"></div>
          <div class="sig-line">${escapeHtml(doc.displayName)}</div>
          <div class="sig-sub">Attending Physician &middot; ${escapeHtml(deptName)}</div>
          <div class="sig-sub">PRC License No.: ${escapeHtml(doc.license)}</div>
          <div class="sig-sub">PTR No.: ______________ &nbsp;&middot;&nbsp; S2 No.: ______________</div>
        </div>
      </div>`;

    openPrintWindow(buildOfficialDocShell({
      title: `Prescription (Rx) - ${p.patient_id}`,
      banner: 'OUTPATIENT PRESCRIPTION (Rx)',
      formCode: 'MMWGH-OPU-RX-04',
      bodyHtml,
      signatureHtml
    }));
  };

  window.printMedicalCertificateFromDetails = function () {
    if (window.currentDetailsPatientId) printMedicalCertificate(window.currentDetailsPatientId);
  };

  window.printPrescriptionFromDetails = function () {
    if (window.currentDetailsPatientId) printPrescriptionSlip(window.currentDetailsPatientId);
  };

  function getRecordPrintVisibility(p) {
    const statusNorm = String(p?.status || '').trim().toLowerCase();
    const isInquiry = isInquiryRecord(p);
    const isCompleted = statusNorm === 'completed' || statusNorm === 'done';
    const isCancelled = isCancelledStatus(statusNorm) || statusNorm === 'cancelled_by_patient' || statusNorm === 'declined';
    const isTransferred = statusNorm === 'transferred';
    const isNoShow = statusNorm === 'no-show' || statusNorm === 'no_show' || statusNorm === 'no show' || statusNorm === 'missed';
    const isInConsultation = [
      'arrived', 'checked_in', 'checked in', 'in_clinic', 'in clinic',
      'ongoing', 'in_consultation', 'in consultation'
    ].includes(statusNorm);
    const isPreCompleteActive = !isCompleted && !isCancelled && !isTransferred && !isNoShow
      && (inApprovalStatus(statusNorm) || statusNorm === 'for_processing' || isConfirmedStatus(statusNorm) || isInConsultation || statusNorm === 'rescheduled');
    const isTele = !isInquiry && String(p?.consultation_mode || '').trim().toLowerCase() === 'teleconsultation';

    // Strict visibility matrix:
    // - For Approval / Confirmed / In Clinic / In Consultation: Appointment Slip ONLY
    // - Completed: Consultation Form + Follow-Up Slip + Medical Certificate + Prescription (Rx)
    // - Inquiry / Cancelled / No Show / Transferred: hide all print buttons
    const showConsultForm = !isInquiry && isCompleted;
    const showSlip = !isInquiry && (isPreCompleteActive || isCompleted);
    const showMedCert = !isInquiry && isCompleted;
    const showRx = !isInquiry && isCompleted;
    const isResched = statusNorm === 'rescheduled' || Boolean(p?.rescheduled_by_staff);
    const slipType = isCompleted ? 'followUp' : (isResched ? 'rescheduled' : 'appointment');
    const slipLabel = isCompleted
      ? 'Follow-Up Slip'
      : (isResched
        ? (isTele ? 'Rescheduled Teleconsult' : 'Rescheduled Slip')
        : (isTele ? 'Teleconsult Slip' : 'Appointment Slip'));

    return {
      statusNorm, isInquiry, isCompleted, isCancelled, isTransferred, isNoShow,
      isInConsultation, isPreCompleteActive, isTele,
      showConsultForm, showSlip, showMedCert, showRx, slipType, slipLabel
    };
  }

  window.openPatientSlipFromDetails = async function () {
    if (!window.currentDetailsPatientId || !window.PatientSlip) return;
    const p = await fetchFreshPatientForPrint(window.currentDetailsPatientId);
    if (!p) { showToast('Patient record not found.'); return; }
    const vis = getRecordPrintVisibility(p);
    if (!vis.showSlip) {
      showToast('Slip is not available for this record.');
      return;
    }
    const doc = resolveDoctorPrintBlock(p);
    window.PatientSlip.openModal({
      slipType: vis.slipType,
      patientId: p.patient_id || p.reference_no || '',
      patientName: p.full_name || '',
      patientAge: p.age || '',
      patientGender: p.gender || '',
      patientAddress: p.address || '',
      patientType: p.patient_type || 'New',
      appointmentDate: p.appointment_date || '',
      appointmentTime: p.preferred_time_slot || p.scheduled_time || '',
      specialty: p.department || window.STAFF_DEPT || '',
      attendingDoctor: doc.displayName,
      doctorLicense: doc.license,
      consultType: p.consultation_nature || p.consultation_mode || 'Face-to-Face',
      consultationMode: p.consultation_mode || 'Face-to-Face',
      teleconsultPlatform: p.teleconsult_platform || '',
      teleconsultLink: p.teleconsult_link || '',
      teleconsultNotes: p.teleconsult_notes || '',
      remarks: p.chief_complaints || '',
      encodedBy: p.medical_history_recorded_by || p.receiver || window.STAFF_FIRST_NAME || 'Medical Staff',
      encodedDate: p.medical_history_date || p.updated_at || '',
      attendedDate: p.medical_history_date || p.appointment_date || '',
      nextVisitDate: p.next_visit_date || '',
      followUpNotes: p.follow_up_notes || ''
    });
  };

  // ── Print Slip Generator (Official DOH / MMWGH Outpatient Clinical Consultation Record) ──
  window.printConsultationSlip = async function (patientId, overrideData = {}) {
    const p = await fetchFreshPatientForPrint(patientId);

    if (!p) {
      showToast('Patient record not found for printing.');
      return;
    }

    const todayDate = new Date().toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
    const consultDate = formatPrintDate(p.medical_history_date || p.appointment_date, todayDate);
    const chiefComplaint = p.chief_complaints || 'Outpatient clinical consultation and triage evaluation.';
    const diagnosis = overrideData.diagnosis || p.medical_history_diagnosis || 'No clinical diagnosis recorded.';
    const treatment = overrideData.treatment || p.medical_history_treatment || 'No treatment regimen recorded.';
    const prescription = overrideData.prescription || p.medical_history_prescription || 'None prescribed.';
    const activeMeds = formatMedicationsReadable(p.active_medications) || 'None recorded.';
    const nextVisit = p.next_visit_date ? formatPrintDate(p.next_visit_date, p.next_visit_date) : 'None scheduled.';
    const deptName = p.department || window.STAFF_DEPT || 'General Medical';
    const refId = p.patient_id || patientId;
    const doc = resolveDoctorPrintBlock(p);

    let parsedVitals = {};
    if (p.vitals_json) {
      try {
        parsedVitals = typeof p.vitals_json === 'string' ? JSON.parse(p.vitals_json) : p.vitals_json;
      } catch (e) { parsedVitals = {}; }
    }
    const fmtVital = (raw, unit) => {
      const s = String(raw || '').trim();
      if (!s) return 'N/A';
      return unit && !s.toLowerCase().includes(unit.trim().toLowerCase()) ? `${s}${unit}` : s;
    };
    const vBp = fmtVital(parsedVitals.bp || p.blood_pressure, ' mmHg');
    const vTemp = fmtVital(parsedVitals.temp || p.temperature, ' °C');
    const vPulse = fmtVital(parsedVitals.pulse || p.heart_rate, ' bpm');
    const vRr = fmtVital(parsedVitals.rr || p.respiratory_rate, '/min');
    const vSpo2 = fmtVital(parsedVitals.spo2 || p.spo2, '%');
    const vWeight = fmtVital(parsedVitals.weight || p.weight, ' kg');

    const bodyHtml = `
      ${buildOfficialDemographicsTable(p, deptName, 'Date / Reference No.', `${consultDate} · ${p.reference_no || refId}`)}

      <div class="clinical-section">
        <div class="sec-bar">1. Triage Vital Signs</div>
        <table class="hosp-table vitals-table" style="margin-bottom:0;">
          <thead>
            <tr>
              <th>Blood Pressure (BP)</th>
              <th>Temperature</th>
              <th>Pulse Rate</th>
              <th>Resp. Rate (RR)</th>
              <th>SpO2</th>
              <th>Weight</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>${escapeHtml(vBp)}</td>
              <td>${escapeHtml(vTemp)}</td>
              <td>${escapeHtml(vPulse)}</td>
              <td>${escapeHtml(vRr)}</td>
              <td>${escapeHtml(vSpo2)}</td>
              <td>${escapeHtml(vWeight)}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="clinical-section">
        <div class="sec-bar">2. Chief Complaint / Clinical History</div>
        <div class="clinical-panel">${escapeHtml(chiefComplaint)}</div>
      </div>

      <div class="clinical-section">
        <div class="sec-bar">3. Diagnosis &amp; Clinical Assessment</div>
        <div class="clinical-panel" style="font-weight:700;">${escapeHtml(diagnosis)}</div>
      </div>

      <div class="clinical-section is-grow">
        <div class="sec-bar">4. Treatment Plan &amp; Management</div>
        <div class="clinical-panel">${escapeHtml(treatment)}</div>
      </div>

      <div class="clinical-section is-grow">
        <div class="sec-bar">5. Prescribed Medications &amp; Follow-Up</div>
        <div class="clinical-panel">
          <div style="margin-bottom:6px;"><strong>Prescription / Instructions:</strong><br>${escapeHtml(prescription)}</div>
          <div style="margin-bottom:6px;"><strong>Dispensed / Active Medications:</strong><br>${escapeHtml(activeMeds)}</div>
          <div style="padding-top:5px;border-top:1px dashed #cbd5e1;"><strong>Next Scheduled Follow-Up:</strong> <span style="color:#14532d;font-weight:700;">${escapeHtml(nextVisit)}</span>${p.follow_up_notes ? ' — ' + escapeHtml(p.follow_up_notes) : ''}</div>
        </div>
      </div>
    `;

    const signatureHtml = `
      <div class="sig-wrap">
        <div class="sig-box">
          <div class="sig-space"></div>
          <div class="sig-line">${escapeHtml(doc.displayName)}</div>
          <div class="sig-sub">Attending Physician &middot; ${escapeHtml(deptName)}</div>
          <div class="sig-sub">PRC License No.: ${escapeHtml(doc.license)}</div>
          <div class="sig-sub">PTR No.: ______________________</div>
        </div>
      </div>`;

    const slipHtml = buildOfficialDocShell({
      title: `Clinical Consultation Record - ${refId}`,
      banner: 'OUTPATIENT CLINICAL CONSULTATION RECORD',
      formCode: 'MMWGH-OPU-CON-01',
      bodyHtml,
      signatureHtml
    });

    let iframe = document.getElementById('consultPrintIframe');
    if (!iframe) {
      iframe = document.createElement('iframe');
      iframe.id = 'consultPrintIframe';
      iframe.style.position = 'fixed';
      iframe.style.right = '0';
      iframe.style.bottom = '0';
      iframe.style.width = '0';
      iframe.style.height = '0';
      iframe.style.border = '0';
      document.body.appendChild(iframe);
    }

    const iframeDoc = iframe.contentWindow.document;
    iframeDoc.open();
    iframeDoc.write(slipHtml);
    iframeDoc.close();

    setTimeout(() => {
      iframe.contentWindow.focus();
      iframe.contentWindow.print();
    }, 450);
  };

  // Details Modal Printable Action
  let currentDetailsPatientId = null;
  window.printPatientSlipFromDetails = function () {
    if (currentDetailsPatientId) {
      return printConsultationSlip(currentDetailsPatientId);
    }
  };
  window.printConsultationFormFromDetails = window.printPatientSlipFromDetails;
  window.printFollowUpSlipFromDetails = function () {
    return openPatientSlipFromDetails();
  };

  window.triggerInlinePrintAction = async function (kind, btnEl) {
    const pid = currentInlineRecordId || window.currentDetailsPatientId;
    if (!pid) return;
    if (btnEl && btnEl.dataset.printing === '1') return;

    const origHtml = btnEl ? btnEl.innerHTML : '';
    if (btnEl) {
      btnEl.dataset.printing = '1';
      btnEl.disabled = true;
      btnEl.classList.add('is-loading');
      btnEl.innerHTML = '<span class="rec-ehr-btn-spinner" aria-hidden="true"></span><span>Generating...</span>';
    }

    try {
      if (kind === 'consult') {
        await printConsultationSlip(pid);
      } else if (kind === 'medcert') {
        await printMedicalCertificate(pid);
      } else if (kind === 'rx') {
        await printPrescriptionSlip(pid);
      } else if (kind === 'slip') {
        await openPatientSlipFromDetails();
      }
    } finally {
      if (btnEl) {
        setTimeout(() => {
          btnEl.innerHTML = origHtml;
          btnEl.disabled = false;
          btnEl.classList.remove('is-loading');
          delete btnEl.dataset.printing;
        }, 260);
      }
    }
  };

  // ── 11. Patient Details Modal ──
  const detailsModal = document.getElementById('patientDetailsModal');
  const patientDetailsCache = new Map();
  let detailsReturnFocus = null;
  let detailsAbortCtrl = null;

  if (detailsModal) {
    detailsModal.addEventListener('click', (e) => {
      if (e.target === detailsModal) closePatientDetailsModal();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && detailsModal.classList.contains('open')) {
        closePatientDetailsModal();
      }
    });
  }

  let currentDetailsRecord = null;
  let currentDetailsViewMode = 'record'; // 'record' | 'face-to-face' | 'teleconsultation' | 'all'

  function getVisitHistoryEntries(p) {
    if (!p) return [];
    const list = Array.isArray(p.visit_history) && p.visit_history.length
      ? p.visit_history
      : (Array.isArray(p.previous_appointments) ? p.previous_appointments : []);
    return list.map(item => {
      const rawMode = String(item.consultation_mode || '').toLowerCase();
      return Object.assign({}, item, {
        _modeKey: rawMode.includes('tele') ? 'teleconsultation' : 'face-to-face',
        _modeLabel: rawMode.includes('tele') ? 'Teleconsultation' : 'Face-to-Face'
      });
    });
  }

  function closeStaffDetailsHistoryMenu() {
    const menu = document.getElementById('staffDetailsHistoryMenu');
    const btn = document.getElementById('staffDetailsHistoryBtn');
    if (menu) menu.classList.remove('open');
    if (btn) btn.setAttribute('aria-expanded', 'false');
  }

  window.toggleStaffDetailsHistoryMenu = function (event) {
    if (event) event.stopPropagation();
    const menu = document.getElementById('staffDetailsHistoryMenu');
    const btn = document.getElementById('staffDetailsHistoryBtn');
    if (!menu || !btn) return;
    const isOpen = menu.classList.toggle('open');
    btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  };

  window.openPatientDetailsHistory = function (mode) {
    closeStaffDetailsHistoryMenu();
    currentDetailsViewMode = mode || 'all';
    if (currentDetailsRecord) {
      renderPatientDetailsView(currentDetailsRecord, false);
    }
  };

  window.showPatientDetailsRecordView = function () {
    closeStaffDetailsHistoryMenu();
    currentDetailsViewMode = 'record';
    if (currentDetailsRecord) {
      renderPatientDetailsView(currentDetailsRecord, false);
    }
  };

  document.addEventListener('click', (e) => {
    if (!e.target.closest('#staffDetailsHistoryWrap')) {
      closeStaffDetailsHistoryMenu();
    }
  });

  function syncStaffDetailsHistoryHeader(p) {
    const entries = getVisitHistoryEntries(p);
    const f2fCount = entries.filter(e => e._modeKey === 'face-to-face').length;
    const teleCount = entries.filter(e => e._modeKey === 'teleconsultation').length;

    const totalEl = document.getElementById('staffDetailsHistoryCount');
    const f2fEl = document.getElementById('staffDetailsHistF2fCount');
    const teleEl = document.getElementById('staffDetailsHistTeleCount');
    const allEl = document.getElementById('staffDetailsHistAllCount');
    const btn = document.getElementById('staffDetailsHistoryBtn');
    const labelEl = document.getElementById('staffDetailsHistoryBtnLabel');
    if (totalEl) totalEl.textContent = String(entries.length);
    if (f2fEl) f2fEl.textContent = String(f2fCount);
    if (teleEl) teleEl.textContent = String(teleCount);
    if (allEl) allEl.textContent = String(entries.length);
    if (btn) btn.classList.toggle('is-active', currentDetailsViewMode !== 'record');
    if (labelEl) {
      labelEl.textContent = currentDetailsViewMode === 'face-to-face'
        ? 'History · Face-to-Face'
        : currentDetailsViewMode === 'teleconsultation'
          ? 'History · Teleconsult'
          : currentDetailsViewMode === 'all'
            ? 'History · All'
            : 'History';
    }
    const menuItems = document.querySelectorAll('#staffDetailsHistoryMenu .pdr-history-menu-item');
    menuItems.forEach((el, idx) => {
      const modeKey = idx === 0 ? 'face-to-face' : idx === 1 ? 'teleconsultation' : 'all';
      el.classList.toggle('is-selected', currentDetailsViewMode === modeKey);
    });
  }

  function renderStructuredPrescriptionHtml(rawRx) {
    const normalized = String(rawRx || '').replace(/\r\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
    if (!normalized) return '';

    const numberedSplit = normalized.split(/\n(?=\s*\d+[\.\)]\s+)/).map(s => s.trim()).filter(Boolean);
    const blocks = numberedSplit.length > 1
      ? numberedSplit
      : normalized.split(/\n\s*\n+/).map(s => s.trim()).filter(Boolean);

    const parseMedBlock = (block) => {
      const lines = block.split('\n').map(l => l.trim()).filter(Boolean);
      let head = (lines[0] || '').replace(/^Rx:\s*/i, '').trim();
      let restLines = lines.slice(1);
      let dispense = '';
      let sigLines = [];

      const dispInline = head.match(/(?:[-–—|•]\s*)?(Dispense\s*:\s*[^;\n]+|\(Qty:\s*[^)]+\)|#\s*\d+[^;\n]*)$/i);
      if (dispInline) {
        dispense = dispInline[1].replace(/^\(|\)$/g, '').trim();
        head = head.slice(0, dispInline.index).replace(/[-–—|•,\s]+$/, '').trim();
      }

      const sigInline = head.match(/\b(Sig\s*:.*)$/i);
      if (sigInline) {
        sigLines.push(sigInline[1].trim());
        head = head.slice(0, sigInline.index).replace(/[-–—|•,\s]+$/, '').trim();
      }

      for (const ln of restLines) {
        if (!dispense && /^(?:Dispense\s*:|Qty\s*:|#\s*\d+)/i.test(ln)) {
          dispense = ln.trim();
        } else {
          const mInlineDisp = ln.match(/(?:[-–—|•]\s*)?(Dispense\s*:\s*[^;\n]+)$/i);
          if (!dispense && mInlineDisp) {
            dispense = mInlineDisp[1].trim();
            const before = ln.slice(0, mInlineDisp.index).replace(/[-–—|•,\s]+$/, '').trim();
            if (before) sigLines.push(before);
          } else {
            sigLines.push(ln);
          }
        }
      }

      if (dispense && !/^Dispense\s*:/i.test(dispense)) {
        dispense = `Dispense: ${dispense.replace(/^Qty\s*:\s*/i, '')}`;
      }

      return {
        title: head || block,
        dispense,
        sig: sigLines.join(' ').replace(/\s+/g, ' ').trim()
      };
    };

    const cards = blocks.map(parseMedBlock).map(item => `
      <div class="pdr-rx-card">
        <div class="pdr-rx-card-top">
          <div class="pdr-rx-med-name">${escapeHtml(item.title)}</div>
          ${item.dispense ? `<span class="pdr-rx-dispense-pill">${escapeHtml(item.dispense)}</span>` : ''}
        </div>
        ${item.sig ? `<div class="pdr-rx-sig">${escapeHtml(item.sig)}</div>` : ''}
      </div>
    `).join('');

    return `<div class="pdr-rx-list">${cards}</div>`;
  }

  function parsePrescriptionRows(rawRx, activeMedsRaw) {
    const normalized = String(rawRx || '').replace(/\r\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
    const rows = [];

    if (normalized) {
      const numberedSplit = normalized.split(/\n(?=\s*\d+[\.\)]\s+)/).map(s => s.trim()).filter(Boolean);
      const blocks = numberedSplit.length > 1
        ? numberedSplit
        : normalized.split(/\n\s*\n+/).map(s => s.trim()).filter(Boolean);

      blocks.forEach(block => {
        const lines = block.split('\n').map(l => l.trim()).filter(Boolean);
        let head = (lines[0] || '').replace(/^\d+[\.\)]\s+/, '').replace(/^Rx:\s*/i, '').trim();
        const restLines = lines.slice(1);
        let qty = '';
        const sigLines = [];

        const dispInline = head.match(/(?:[-–—|•]\s*)?(Dispense\s*:\s*[^;\n]+|\((?:Qty:\s*|#\s*\d+)[^)]*\)|#\s*\d+[^;\n]*)$/i);
        if (dispInline) {
          qty = dispInline[1].replace(/^\(|\)$/g, '').trim();
          head = head.slice(0, dispInline.index).replace(/[-–—|•,\s]+$/, '').trim();
        }

        const sigInline = head.match(/\b(Sig\s*:.*)$/i);
        if (sigInline) {
          sigLines.push(sigInline[1].trim());
          head = head.slice(0, sigInline.index).replace(/[-–—|•,\s]+$/, '').trim();
        }

        for (const ln of restLines) {
          if (!qty && /^(?:Dispense\s*:|Qty\s*:|#\s*\d+)/i.test(ln)) {
            qty = ln.trim();
          } else {
            const mInlineDisp = ln.match(/(?:[-–—|•]\s*)?(Dispense\s*:\s*[^;\n]+|\((?:Qty:\s*|#\s*\d+)[^)]*\)|#\s*\d+[^;\n]*)$/i);
            if (!qty && mInlineDisp) {
              qty = mInlineDisp[1].replace(/^\(|\)$/g, '').trim();
              const before = ln.slice(0, mInlineDisp.index).replace(/[-–—|•,\s]+$/, '').trim();
              if (before) sigLines.push(before);
            } else {
              sigLines.push(ln);
            }
          }
        }

        const cleanQty = qty.replace(/^(?:Dispense|Qty)\s*:\s*/i, '').trim();
        const cleanSig = sigLines.join(' ').replace(/^Sig\s*:\s*/i, '').replace(/\s+/g, ' ').trim();
        rows.push({
          med: head || block,
          sig: cleanSig || 'As directed by physician',
          qty: cleanQty || '—'
        });
      });
    } else if (activeMedsRaw) {
      try {
        const parsed = typeof activeMedsRaw === 'string' && /^[\[{]/.test(activeMedsRaw.trim())
          ? JSON.parse(activeMedsRaw)
          : activeMedsRaw;
        const arr = Array.isArray(parsed) ? parsed : (parsed && typeof parsed === 'object' ? [parsed] : []);
        arr.forEach(m => {
          if (typeof m === 'string' && m.trim()) {
            rows.push({ med: m.trim(), sig: 'As directed by physician', qty: '—' });
          } else if (m && typeof m === 'object') {
            const medName = String(m.medicine_name || m.name || m.medicine || '').trim();
            if (medName && medName.toLowerCase() !== 'none') {
              rows.push({
                med: medName,
                sig: String(m.dosage || m.sig || '').trim() || 'As directed by physician',
                qty: String(m.quantity || m.qty || '').trim() || '—'
              });
            }
          }
        });
      } catch (e) { }
    }

    return rows;
  }

  function renderStructuredPrescriptionTableHtml(rawRx, activeMedsRaw) {
    const rows = parsePrescriptionRows(rawRx, activeMedsRaw);
    if (!rows.length) {
      return '<div class="rec-ehr-muted-note">No medications prescribed.</div>';
    }
    return `
      <div class="mobile-scroll-x rec-ehr-rx-table-wrap">
        <table class="rec-ehr-rx-table">
          <thead>
            <tr>
              <th scope="col"><span class="rec-ehr-rx-sym" aria-hidden="true">&#8478;</span> Medication &amp; Strength</th>
              <th scope="col">Sig / Dosage Instructions</th>
              <th scope="col" class="is-qty">Dispense Qty</th>
            </tr>
          </thead>
          <tbody>
            ${rows.map(r => `
              <tr>
                <td class="rec-ehr-rx-med">${escapeHtml(r.med)}</td>
                <td class="rec-ehr-rx-sig">${escapeHtml(r.sig)}</td>
                <td class="rec-ehr-rx-qty">${escapeHtml(r.qty)}</td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    `;
  }

  function renderPatientDetailsView(p, isHydrating) {
    currentDetailsRecord = p;
    const prePrimaryBtn = document.getElementById('staffDetailsPrimaryBtn');
    const preConsultFormBtn = document.getElementById('staffDetailsConsultFormBtn');
    const preSlipBtn = document.getElementById('staffDetailsSlipBtn');
    const preMedCertBtn = document.getElementById('staffDetailsMedCertBtn');
    const preRxBtn = document.getElementById('staffDetailsRxBtn');
    const statusBadgeEl = document.getElementById('staffDetailsStatusBadge');
    const bodyEl = document.getElementById('patientDetailsContent');
    if (!bodyEl) return;

    const vis = getRecordPrintVisibility(p);
    const {
      statusNorm, isInquiry, isCompleted, isCancelled, isTransferred, isNoShow,
      isInConsultation, isTele, showConsultForm, showSlip, showMedCert, showRx
    } = vis;
    const isLocked = isCompleted || isCancelled || isTransferred || isNoShow;

    if (statusBadgeEl) {
      statusBadgeEl.innerHTML = renderOverviewStatusPill(statusNorm);
    }

    const setElVisible = (el, visible) => {
      if (!el) return;
      el.hidden = !visible;
      el.style.display = visible ? '' : 'none';
    };

    const slipLabelEl = document.getElementById('staffDetailsSlipBtnLabel');
    setElVisible(preSlipBtn, showSlip);
    if (showSlip && slipLabelEl) {
      slipLabelEl.textContent = vis.slipLabel;
    }

    setElVisible(preConsultFormBtn, showConsultForm);
    setElVisible(preMedCertBtn, showMedCert);
    setElVisible(preRxBtn, showRx);
    setElVisible(document.getElementById('staffDetailsPrintRow'), showConsultForm || showSlip || showMedCert || showRx);

    if (prePrimaryBtn) {
      setElVisible(prePrimaryBtn, false);
      prePrimaryBtn.onclick = null;
      if (!isLocked) {
        if (isInquiry) {
          prePrimaryBtn.textContent = 'Resolve Inquiry';
          setElVisible(prePrimaryBtn, true);
          prePrimaryBtn.onclick = () => { closePatientDetailsModal(); openResolveInquiryModal(p.patient_id, p.full_name || ''); };
        } else if (inApprovalStatus(statusNorm)) {
          prePrimaryBtn.textContent = 'Approve';
          setElVisible(prePrimaryBtn, true);
          prePrimaryBtn.onclick = () => { closePatientDetailsModal(); handleApprove(p.patient_id); };
        } else if (isConfirmedStatus(statusNorm)) {
          prePrimaryBtn.textContent = 'Check In';
          setElVisible(prePrimaryBtn, true);
          prePrimaryBtn.onclick = () => { closePatientDetailsModal(); handleCheckIn(p.patient_id); };
        } else if (isInConsultation) {
          prePrimaryBtn.textContent = 'Open Consultation';
          setElVisible(prePrimaryBtn, true);
          prePrimaryBtn.onclick = () => { closePatientDetailsModal(); openConsultationWorkspace(p.patient_id); };
        }
      }
    }

    const dateParts = formatDateBadge(p.appointment_date || p.created_at);
    const timeLabel = p.preferred_time_slot || formatTime12(p.scheduled_time) || '8:00 AM';
    const deptDisplay = formatDeptLabel(p.department);
    const recipientLabel = p.appointment_recipient || 'Patient (Me)';
    const companionLabel = (p.with_companion == 1 || p.with_companion === true || p.with_companion === '1') ? 'Yes' : 'No';
    const consultModeDisplay = isInquiry
      ? `${p.mode_of_inquiry || 'Online Portal'} (Inquiry Only)`
      : ((!p.consultation_mode || /^in-person$/i.test(p.consultation_mode)) ? 'Face-to-Face' : p.consultation_mode);
    const docDisplay = isInquiry
      ? 'General Inquiry'
      : (p.assigned_doctor && p.assigned_doctor !== 'None'
        ? (p.assigned_doctor.startsWith('Dr.') ? p.assigned_doctor : `Dr. ${p.assigned_doctor}`)
        : 'Unassigned');

    const nameParts = String(p.full_name || 'PT').trim().split(/\s+/).filter(Boolean);
    const initials = (nameParts.slice(0, 2).map(w => w[0]).join('') || 'PT').toUpperCase();
    const demoParts = [
      p.gender || null,
      p.age != null && p.age !== '' ? `${p.age} yrs` : null,
      p.birthdate && p.birthdate !== '0000-00-00' ? p.birthdate : null,
      recipientLabel + (p.relationship_to_patient ? ` (${p.relationship_to_patient})` : '')
    ].filter(Boolean);

    const completedHistory = Array.isArray(p.previous_appointments)
      ? p.previous_appointments.filter(prev => String(prev.status || '').toLowerCase().trim() === 'completed')
      : [];
    const rawTeleLink = String(p.teleconsult_link || '').trim();
    const safeTeleLink = /^https?:\/\/\S+$/i.test(rawTeleLink) ? rawTeleLink : '';
    const telePlatform = String(p.teleconsult_platform || '').trim();
    const teleNotes = String(p.teleconsult_notes || '').trim();

    const existingCond = String(p.existing_medical_conditions || '').trim();
    const currentMeds = formatMedicationsReadable(p.current_medications) || formatMedicationsReadable(p.active_medications) || '';
    const referralSrc = String(p.referral_source || '').trim();

    let vitals = null;
    if (p.vitals_json) {
      try { vitals = typeof p.vitals_json === 'string' ? JSON.parse(p.vitals_json) : p.vitals_json; } catch (e) { }
    }
    const vitalChips = vitals ? [
      vitals.bp ? { label: 'BP', val: vitals.bp } : null,
      vitals.temp ? { label: 'Temp', val: `${vitals.temp} °C` } : null,
      vitals.pulse ? { label: 'Pulse', val: `${vitals.pulse} bpm` } : null,
      vitals.rr ? { label: 'RR', val: `${vitals.rr}/min` } : null,
      vitals.spo2 ? { label: 'SpO2', val: `${vitals.spo2}%` } : null,
      vitals.weight ? { label: 'Weight', val: `${vitals.weight} kg` } : null
    ].filter(Boolean) : [];

    const rawNote = String(p.latest_progress_note?.note || '').trim();
    const isInitialBookingLog = /^Online Appointment Booked\b/i.test(rawNote);
    const cleanedNote = (isInitialBookingLog && !inApprovalStatus(statusNorm))
      ? rawNote.replace(/\s*Status:\s*For Approval\.?\s*$/i, '')
      : rawNote;
    const noteHeading = isInitialBookingLog
      ? 'Booking Note'
      : `Progress Note · ${p.latest_progress_note?.noted_by || 'Staff'}`;

    const scheduleHtml = isInquiry
      ? '<span class="pdr-kv-val is-muted">No clinic slot (Inquiry Only)</span>'
      : `<span class="pdr-kv-val"><span>${escapeHtml(dateParts.full)}</span><span class="pdr-kv-sub">${escapeHtml(timeLabel)}</span></span>`;
    const isDocUnassigned = !isInquiry && (!p.assigned_doctor || p.assigned_doctor === 'None');
    const detailPhoto = getPatientDisplayPhoto(p);
    const avatarHtml = detailPhoto
      ? `<img src="${escapeHtml(detailPhoto)}" alt="" onerror="this.style.display='none';if(this.nextElementSibling){this.nextElementSibling.style.display='inline-flex';}"><span class="pdr-avatar-fallback" style="display:none;">${escapeHtml(initials)}</span>`
      : `<span class="pdr-avatar-fallback">${escapeHtml(initials)}</span>`;

    const hasClinical = Boolean(p.medical_history_diagnosis || p.medical_history_treatment || p.medical_history_prescription);
    const hasFollowUp = Boolean(p.next_visit_date || p.follow_up_notes);

    syncStaffDetailsHistoryHeader(p);

    const historyEntries = getVisitHistoryEntries(p);
    const f2fEntries = historyEntries.filter(e => e._modeKey === 'face-to-face');
    const teleEntries = historyEntries.filter(e => e._modeKey === 'teleconsultation');
    const activeHistoryList = currentDetailsViewMode === 'face-to-face'
      ? f2fEntries
      : currentDetailsViewMode === 'teleconsultation'
        ? teleEntries
        : historyEntries;

    const heroHtml = `
      <!-- Sticky Patient Identity Header -->
      <div class="pdr-hero">
        <div class="pdr-hero-main">
          <div class="pdr-avatar${detailPhoto ? ' has-photo' : ''}" aria-hidden="true">${avatarHtml}</div>
          <div class="pdr-hero-identity">
            <div class="pdr-hero-name">${escapeHtml(p.full_name || 'Patient')}</div>
            <div class="pdr-hero-sub">${escapeHtml(demoParts.join(' · '))}</div>
          </div>
        </div>
        <div class="pdr-hero-badges">
          <div class="pdr-hero-chip-row">
            <span class="pdr-mode-chip${isTele ? ' is-tele' : ''}">${escapeHtml(consultModeDisplay)}</span>
            <span class="pdr-ref-chip">${escapeHtml(p.reference_no || p.patient_id)}</span>
          </div>
          <span class="pdr-dept-chip">${escapeHtml(deptDisplay)}</span>
        </div>
      </div>
    `;

    if (currentDetailsViewMode !== 'record') {
      const historyCardsHtml = activeHistoryList.length
        ? activeHistoryList.map(item => `
            <div class="pdr-history-card${item.is_current ? ' is-current' : ''}">
              <div class="pdr-history-main">
                <div class="pdr-history-title">
                  ${escapeHtml(item.date_formatted || item.appointment_date || 'Scheduled Visit')}
                  &middot; <span class="pdr-history-time">${escapeHtml(item.time_formatted || '8:00 AM')}</span>
                  ${item.is_current ? '<span class="pdr-ref-chip" style="margin-left:6px;font-size:0.68rem;">Current</span>' : ''}
                </div>
                <div class="pdr-history-meta">
                  ${escapeHtml(item.department || deptDisplay)} &middot; ${escapeHtml(item.assigned_doctor || 'Attending Physician')} &middot; ${escapeHtml(item.reference_no || item.patient_id || '')}
                </div>
                ${item.chief_complaints ? `<div class="pdr-history-dx"><span>Complaint:</span> ${escapeHtml(item.chief_complaints)}</div>` : ''}
                ${item.diagnosis ? `<div class="pdr-history-dx"><span>Diagnosis:</span> ${escapeHtml(item.diagnosis)}</div>` : ''}
                ${item.treatment ? `<div class="pdr-history-dx"><span>Plan:</span> ${escapeHtml(item.treatment)}</div>` : ''}
              </div>
              <div class="pdr-history-card-side">
                <span class="pdr-mode-chip${item._modeKey === 'teleconsultation' ? ' is-tele' : ''}">${escapeHtml(item._modeLabel)}</span>
                ${renderOverviewStatusPill(item.status || 'completed')}
                ${(!item.is_current && item.patient_id) ? `<button type="button" class="btn-clean outline sm" onclick="openPatientDetailsModal('${escapeHtml(item.patient_id)}')">View Record</button>` : ''}
              </div>
            </div>
          `).join('')
        : `<div class="pdr-history-empty">No ${currentDetailsViewMode === 'face-to-face' ? 'face-to-face' : currentDetailsViewMode === 'teleconsultation' ? 'teleconsultation' : ''} consultation history recorded for this patient yet.</div>`;

      bodyEl.innerHTML = `
        ${heroHtml}
        <div class="pdr-history-panel">
          <div class="pdr-history-bar">
            <button type="button" class="btn-clean outline sm" onclick="showPatientDetailsRecordView()">&larr; Back to Record Details</button>
            <div class="pdr-history-tabs" role="tablist" aria-label="Filter consultation history by mode">
              <button type="button" role="tab" aria-selected="${currentDetailsViewMode === 'all'}" class="pdr-history-tab${currentDetailsViewMode === 'all' ? ' active' : ''}" onclick="openPatientDetailsHistory('all')">All (${historyEntries.length})</button>
              <button type="button" role="tab" aria-selected="${currentDetailsViewMode === 'face-to-face'}" class="pdr-history-tab${currentDetailsViewMode === 'face-to-face' ? ' active' : ''}" onclick="openPatientDetailsHistory('face-to-face')">Face-to-Face (${f2fEntries.length})</button>
              <button type="button" role="tab" aria-selected="${currentDetailsViewMode === 'teleconsultation'}" class="pdr-history-tab${currentDetailsViewMode === 'teleconsultation' ? ' active' : ''}" onclick="openPatientDetailsHistory('teleconsultation')">Teleconsultation (${teleEntries.length})</button>
            </div>
          </div>
          ${isHydrating ? '<div class="pdr-hydrating-hint">Loading visit history&hellip;</div>' : ''}
          <div class="pdr-history-cards">${historyCardsHtml}</div>
        </div>
      `;
      return;
    }

    bodyEl.innerHTML = `
      ${heroHtml}

      ${isInquiry ? `
      <div class="pdr-inquiry-banner">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="pdr-inquiry-icon" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
        <div>
          <strong>Inquiry Follow-up:</strong> Contact ${escapeHtml(p.full_name || 'inquirer')} via
          ${p.contact_number ? `<span>${escapeHtml(p.contact_number)}</span>` : 'phone'}
          ${p.email ? ` or <span>${escapeHtml(p.email)}</span>` : ''}.
        </div>
      </div>` : ''}

      <!-- Stacked Clinical Sheet: Highlighted Summary Row Above, Clinical Details Below -->
      <div class="pdr-sheet">
        <!-- Highlighted Details: Visit Details, Contact & Address, Medical Background -->
        <div class="pdr-highlight-band">
          <div class="pdr-highlight-card">
            <div class="pdr-section-title">Visit Details</div>
            <div class="pdr-visit-grid">
              <div class="pdr-visit-cell is-wide">
                <span class="pdr-kv-label">Schedule</span>
                ${scheduleHtml}
              </div>
              <div class="pdr-visit-cell is-wide">
                <span class="pdr-kv-label">Physician</span>
                <span class="pdr-kv-val${isDocUnassigned ? ' is-muted' : ''}">${escapeHtml(docDisplay)}</span>
              </div>
              <div class="pdr-visit-cell">
                <span class="pdr-kv-label">Mode</span>
                <span class="pdr-kv-val">${escapeHtml(consultModeDisplay)}</span>
              </div>
              ${isTele ? '' : `
              <div class="pdr-visit-cell">
                <span class="pdr-kv-label">Companion</span>
                <span class="pdr-kv-val">${companionLabel}</span>
              </div>`}
            </div>
            ${isTele ? `
            <div class="pdr-tele-inline">
              <div class="pdr-section-title" style="margin-top:0.25rem;">
                <span>Teleconsultation</span>
                ${isLocked ? '' : `<button type="button" class="pdr-inline-link" onclick="closePatientDetailsModal(); openScheduleAssistModal('${escapeHtml(p.patient_id)}')">${(telePlatform || safeTeleLink) ? 'Edit' : 'Set link'}</button>`}
              </div>
              <div class="pdr-stack-list">
                <div class="pdr-stack-item">
                  <span class="pdr-kv-label">Channel</span>
                  <span class="pdr-kv-val">${escapeHtml(telePlatform || 'Not set')}</span>
                </div>
                ${safeTeleLink ? `
                <div class="pdr-stack-item">
                  <span class="pdr-kv-label">Link</span>
                  <span class="pdr-kv-val"><a href="${escapeHtml(safeTeleLink)}" target="_blank" rel="noopener noreferrer">${escapeHtml(safeTeleLink)}</a></span>
                </div>` : ''}
                ${teleNotes ? `
                <div class="pdr-stack-item">
                  <span class="pdr-kv-label">Notes</span>
                  <span class="pdr-kv-val">${escapeHtml(teleNotes)}</span>
                </div>` : ''}
              </div>
            </div>` : ''}
          </div>

          <div class="pdr-highlight-card">
            <div class="pdr-section-title">Contact &amp; Address</div>
            <div class="pdr-stack-list">
              <div class="pdr-stack-item">
                <span class="pdr-kv-label">Phone</span>
                <span class="pdr-kv-val${p.contact_number ? '' : ' is-muted'}">${escapeHtml(p.contact_number || 'Not provided')}</span>
              </div>
              <div class="pdr-stack-item">
                <span class="pdr-kv-label">Email</span>
                <span class="pdr-kv-val${p.email ? '' : ' is-muted'}">${escapeHtml(p.email || 'Not provided')}</span>
              </div>
              <div class="pdr-stack-item">
                <span class="pdr-kv-label">Address</span>
                <span class="pdr-kv-val${p.address ? '' : ' is-muted'}">${escapeHtml(p.address || 'Not specified')}</span>
              </div>
              ${referralSrc && referralSrc.toLowerCase() !== 'none' ? `
              <div class="pdr-stack-item">
                <span class="pdr-kv-label">Referral</span>
                <span class="pdr-kv-val">${escapeHtml(referralSrc)}</span>
              </div>` : ''}
            </div>
          </div>

          <div class="pdr-highlight-card">
            <div class="pdr-section-title">Medical Background</div>
            <div class="pdr-bg-group">
              <div class="pdr-bg-label">Existing Conditions</div>
              <div class="pdr-prose${!existingCond || /^none$/i.test(existingCond) ? ' is-muted' : ''}">${escapeHtml(existingCond || 'None reported')}</div>
            </div>
            <div class="pdr-bg-group">
              <div class="pdr-bg-label">Current Medications</div>
              <div class="pdr-prose is-scrollable${!currentMeds || /^none$/i.test(currentMeds) ? ' is-muted' : ''}">${escapeHtml(currentMeds || 'None reported')}</div>
            </div>
          </div>
        </div>

        <!-- Primary Clinical Details: Chief Complaint down to Progress Notes -->
        <div class="pdr-main">
          <div class="pdr-complaint-callout">
            <div class="pdr-section-title">${isInquiry ? 'Inquiry Question / Concern' : 'Chief Complaint / Reason for Consultation'}</div>
            <div class="pdr-complaint-text">${escapeHtml(p.chief_complaints || 'General consultation')}</div>
          </div>

          ${vitalChips.length ? `
          <div class="pdr-section-block">
            <div class="pdr-section-title">Recorded Vital Signs</div>
            <div class="pdr-vitals-grid">
              ${vitalChips.map(v => `
                <div class="pdr-vital-chip">
                  <span class="pdr-vital-label">${escapeHtml(v.label)}</span>
                  <span class="pdr-vital-val">${escapeHtml(v.val)}</span>
                </div>
              `).join('')}
            </div>
          </div>` : ''}

          ${hasClinical ? `
          <div class="pdr-card is-clinical">
            <div class="pdr-section-title">
              <span class="pdr-title-with-dot"><span class="pdr-emerald-dot" aria-hidden="true"></span>Clinical Assessment &amp; Prescription (Rx)</span>
            </div>
            ${(p.medical_history_diagnosis || p.medical_history_treatment) ? `
            <div class="pdr-dx-plan-grid${(p.medical_history_diagnosis && p.medical_history_treatment) ? '' : ' is-single'}">
              ${p.medical_history_diagnosis ? `
              <div class="pdr-dx-plan-cell">
                <div class="pdr-micro-label">Diagnosis</div>
                <div class="pdr-clinical-row-val is-dx">${escapeHtml(p.medical_history_diagnosis)}</div>
              </div>` : ''}
              ${p.medical_history_treatment ? `
              <div class="pdr-dx-plan-cell">
                <div class="pdr-micro-label">Treatment Plan</div>
                <div class="pdr-clinical-row-val">${escapeHtml(p.medical_history_treatment)}</div>
              </div>` : ''}
            </div>` : ''}
            ${p.medical_history_prescription ? `
            <div class="pdr-rx-section">
              <div class="pdr-micro-label">Prescribed Medications (Rx)</div>
              ${renderStructuredPrescriptionHtml(p.medical_history_prescription)}
            </div>` : ''}
          </div>` : ''}

          ${hasFollowUp ? `
          <div class="pdr-card is-followup">
            <div class="pdr-section-title">
              <span class="pdr-title-with-dot"><span class="pdr-emerald-dot" aria-hidden="true"></span>Scheduled Follow-Up</span>
              ${p.follow_up_mode ? `<span class="pdr-ref-chip">${escapeHtml(p.follow_up_mode)}</span>` : ''}
            </div>
            <div class="pdr-prose">
              ${p.next_visit_date ? `<strong>${escapeHtml(p.next_visit_date)}</strong>` : ''}${p.next_visit_date && p.follow_up_notes ? ' — ' : ''}${p.follow_up_notes ? escapeHtml(p.follow_up_notes) : ''}
            </div>
          </div>` : ''}

          ${cleanedNote ? (isInitialBookingLog ? `
          <div class="pdr-note-audit">
            <span class="pdr-note-audit-label">${escapeHtml(noteHeading)}:</span>
            <span>${escapeHtml(cleanedNote)}</span>
          </div>` : `
          <div class="pdr-note-block">
            <div class="pdr-section-title">${escapeHtml(noteHeading)}</div>
            <div class="pdr-note-body">${escapeHtml(cleanedNote)}</div>
          </div>`) : ''}

          ${isHydrating ? `<div class="pdr-hydrating-hint">Checking prior visit history&hellip;</div>` : ''}
        </div>
      </div>
    `;
  }

  window.openPatientDetailsModal = async function (patientId) {
    detailsReturnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    currentDetailsPatientId = patientId;
    window.currentDetailsPatientId = patientId;
    currentDetailsViewMode = 'record';
    closeStaffDetailsHistoryMenu();

    if (detailsAbortCtrl) {
      try { detailsAbortCtrl.abort(); } catch (e) { }
    }
    detailsAbortCtrl = new AbortController();

    const cachedEntry = patientDetailsCache.get(patientId);
    const isCacheFresh = cachedEntry && (Date.now() - cachedEntry.ts) < 45000;
    const localRecord = (allPatients || []).find(x => x.patient_id === patientId);
    const instantRecord = cachedEntry ? cachedEntry.data : localRecord;

    if (instantRecord) {
      renderPatientDetailsView(instantRecord, !isCacheFresh);
      detailsModal.classList.add('open');
      if (isCacheFresh) return;
    } else {
      const prePrimaryBtn = document.getElementById('staffDetailsPrimaryBtn');
      const preConsultFormBtn = document.getElementById('staffDetailsConsultFormBtn');
      const preSlipBtn = document.getElementById('staffDetailsSlipBtn');
      const preMedCertBtn = document.getElementById('staffDetailsMedCertBtn');
      const preRxBtn = document.getElementById('staffDetailsRxBtn');
      const statusBadgeEl = document.getElementById('staffDetailsStatusBadge');
      const printRowEl = document.getElementById('staffDetailsPrintRow');
      if (printRowEl) { printRowEl.hidden = true; printRowEl.style.display = 'none'; }
      if (prePrimaryBtn) { prePrimaryBtn.hidden = true; prePrimaryBtn.style.display = 'none'; prePrimaryBtn.onclick = null; }
      if (preConsultFormBtn) { preConsultFormBtn.hidden = true; preConsultFormBtn.style.display = 'none'; }
      if (preSlipBtn) { preSlipBtn.hidden = true; preSlipBtn.style.display = 'none'; }
      if (preMedCertBtn) { preMedCertBtn.hidden = true; preMedCertBtn.style.display = 'none'; }
      if (preRxBtn) { preRxBtn.hidden = true; preRxBtn.style.display = 'none'; }
      if (statusBadgeEl) statusBadgeEl.innerHTML = '';
      const bodyEl = document.getElementById('patientDetailsContent');
      bodyEl.innerHTML = `
        <div class="pdr-skeleton" aria-busy="true" aria-label="Loading patient record">
          <div class="pdr-skel-bar" style="height:68px;"></div>
          <div class="pdr-highlight-band" style="padding:0;border:0;background:transparent;">
            <div class="pdr-skel-bar" style="height:140px;"></div>
            <div class="pdr-skel-bar" style="height:140px;"></div>
            <div class="pdr-skel-bar" style="height:140px;"></div>
          </div>
          <div class="pdr-skel-bar" style="height:180px;"></div>
        </div>
      `;
      detailsModal.classList.add('open');
    }

    try {
      const res = await fetch(`/sdn/api/patients.php?id=${encodeURIComponent(patientId)}&_=${Date.now()}`, {
        signal: detailsAbortCtrl.signal
      }).then(r => r.json());

      if (currentDetailsPatientId !== patientId || !detailsModal.classList.contains('open')) return;

      if (res && res.success && res.data) {
        patientDetailsCache.set(patientId, { data: res.data, ts: Date.now() });
        renderPatientDetailsView(res.data, false);
      } else if (!instantRecord) {
        document.getElementById('patientDetailsContent').innerHTML = '<div style="text-align:center; padding:2rem; color:#e11d48;">Unable to load patient details.</div>';
      }
    } catch (e) {
      if (e && e.name === 'AbortError') return;
      if (!instantRecord && currentDetailsPatientId === patientId) {
        document.getElementById('patientDetailsContent').innerHTML = '<div style="text-align:center; padding:2rem; color:#e11d48;">Network error loading record.</div>';
      }
    }
  };

  window.closePatientDetailsModal = function () {
    if (detailsAbortCtrl) {
      try { detailsAbortCtrl.abort(); } catch (e) { }
      detailsAbortCtrl = null;
    }
    detailsModal.classList.remove('open');
    if (detailsReturnFocus && detailsReturnFocus.isConnected) {
      detailsReturnFocus.focus();
    }
    detailsReturnFocus = null;
  };

  // ── 11A-2. Inline Patient Consultation Record View (Inside Patient Records Section) ──
  let inlineRecordAbortCtrl = null;
  let currentInlineRecordId = null;

  function scrollRecordsWorkspaceTop() {
    const scroller = document.querySelector('.staff-main-content');
    if (scroller && typeof scroller.scrollTo === 'function') {
      scroller.scrollTo({ top: 0, behavior: 'smooth' });
    }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function syncInlineRecordTopbar(p) {
    const crumbName = document.getElementById('inlineRecBreadcrumbName');
    const histWrap = document.getElementById('inlineRecHistoryWrap');
    const histBadge = document.getElementById('inlineRecHistoryBadge');
    const histSelect = document.getElementById('inlineRecHistorySelect');
    const consultBtn = document.getElementById('inlineRecConsultFormBtn');
    const slipBtn = document.getElementById('inlineRecSlipBtn');
    const slipLabel = document.getElementById('inlineRecSlipBtnLabel');
    const medCertBtn = document.getElementById('inlineRecMedCertBtn');
    const rxBtn = document.getElementById('inlineRecRxBtn');

    if (crumbName) crumbName.textContent = p.full_name || 'Patient Record';

    const vis = getRecordPrintVisibility(p);
    const setInlineVisible = (el, visible) => {
      if (!el) return;
      el.hidden = !visible;
      el.style.display = visible ? '' : 'none';
    };

    setInlineVisible(consultBtn, vis.showConsultForm);
    setInlineVisible(medCertBtn, vis.showMedCert);
    setInlineVisible(rxBtn, vis.showRx);
    setInlineVisible(slipBtn, vis.showSlip);
    if (vis.showSlip && slipLabel) {
      slipLabel.textContent = vis.slipLabel;
    }

    const entries = getVisitHistoryEntries(p);
    const totalCount = Math.max(1, entries.length);
    if (histBadge) histBadge.textContent = String(totalCount);

    if (histSelect && histWrap) {
      if (entries.length > 0) {
        histWrap.style.display = 'inline-flex';
        histSelect.innerHTML = entries.map(item => {
          const pid = item.patient_id || p.patient_id;
          const dt = item.date_formatted || item.appointment_date || 'Visit';
          const dept = item.department ? ` · ${item.department}` : '';
          const modeTag = item._modeKey === 'teleconsultation' ? ' (Tele)' : '';
          const sel = (pid === p.patient_id || item.is_current) ? ' selected' : '';
          return `<option value="${escapeHtml(pid)}"${sel}>${escapeHtml(dt + dept + modeTag)}</option>`;
        }).join('');
        histSelect.value = p.patient_id;
      } else {
        histWrap.style.display = 'inline-flex';
        const curDt = formatDateBadge(p.appointment_date || p.created_at).full;
        histSelect.innerHTML = `<option value="${escapeHtml(p.patient_id)}" selected>${escapeHtml(curDt)} · Current Visit</option>`;
      }
    }
  }

  function renderInlinePatientRecord(p, isHydrating) {
    currentDetailsRecord = p;
    currentDetailsPatientId = p.patient_id;
    window.currentDetailsPatientId = p.patient_id;
    syncInlineRecordTopbar(p);

    const bodyEl = document.getElementById('recordsDetailBody');
    if (!bodyEl) return;

    const statusNorm = (p.status || '').toLowerCase();
    const isInquiry = isInquiryRecord(p);
    const isTele = !isInquiry && String(p.consultation_mode || '').trim().toLowerCase() === 'teleconsultation';
    const dateParts = formatDateBadge(p.appointment_date || p.created_at);
    const timeLabel = p.preferred_time_slot || formatTime12(p.scheduled_time) || '8:00 AM';
    const deptDisplay = formatDeptLabel(p.department);
    const recipientLabel = p.appointment_recipient || 'Patient (Me)';
    const companionLabel = (p.with_companion == 1 || p.with_companion === true || p.with_companion === '1') ? 'Yes' : 'No';
    const consultModeDisplay = isInquiry
      ? `${p.mode_of_inquiry || 'Online Portal'} (Inquiry Only)`
      : ((!p.consultation_mode || /^in-person$/i.test(p.consultation_mode)) ? 'Face-to-Face' : p.consultation_mode);
    const docDisplay = isInquiry
      ? 'General Inquiry'
      : (p.assigned_doctor && p.assigned_doctor !== 'None'
        ? (p.assigned_doctor.startsWith('Dr.') ? p.assigned_doctor : `Dr. ${p.assigned_doctor}`)
        : 'Unassigned');

    const nameParts = String(p.full_name || 'PT').trim().split(/\s+/).filter(Boolean);
    const initials = (nameParts.slice(0, 2).map(w => w[0]).join('') || 'PT').toUpperCase();
    const displayPtId = p.canonical_patient_id || p.patient_id;
    const apptRef = p.reference_no || p.patient_id;
    const patientTypeLabel = p.patient_type
      ? `${String(p.patient_type).charAt(0).toUpperCase()}${String(p.patient_type).slice(1)} Patient`
      : 'Outpatient';
    const recipientSuffix = (p.relationship_to_patient && String(p.relationship_to_patient).trim())
      ? `${recipientLabel} (${p.relationship_to_patient})`
      : (recipientLabel !== 'Patient (Me)' ? recipientLabel : '');

    const ageSex = [
      p.age != null && p.age !== '' ? `${p.age} yrs` : null,
      p.gender || null
    ].filter(Boolean).join(' · ');
    const bdayClean = (p.birthdate && p.birthdate !== '0000-00-00') ? p.birthdate : null;
    const demoTokens = [
      ageSex || null,
      bdayClean ? `DOB ${bdayClean}` : null,
      patientTypeLabel,
      recipientSuffix || null
    ].filter(Boolean);

    const ehrPhoto = getPatientDisplayPhoto(p);
    const avatarHtml = ehrPhoto
      ? `<img src="${escapeHtml(ehrPhoto)}" alt="" onerror="this.style.display='none';if(this.nextElementSibling){this.nextElementSibling.style.display='inline-flex';}"><span class="pdr-avatar-fallback" style="display:none;">${escapeHtml(initials)}</span>`
      : `<span class="pdr-avatar-fallback">${escapeHtml(initials)}</span>`;

    const existingCond = String(p.existing_medical_conditions || '').trim();
    const currentMeds = formatMedicationsReadable(p.current_medications) || formatMedicationsReadable(p.active_medications) || '';
    const allergiesText = String(p.allergies || p.known_allergies || '').trim();
    const referralSrc = String(p.referral_source || '').trim();

    const rawTeleLink = String(p.teleconsult_link || '').trim();
    const safeTeleLink = /^https?:\/\/\S+$/i.test(rawTeleLink) ? rawTeleLink : '';
    const telePlatform = String(p.teleconsult_platform || '').trim();
    const teleNotes = String(p.teleconsult_notes || '').trim();

    let vitals = null;
    if (p.vitals_json) {
      try { vitals = typeof p.vitals_json === 'string' ? JSON.parse(p.vitals_json) : p.vitals_json; } catch (e) { }
    }
    const cleanVitalNum = (raw, stripRe) => {
      const s = String(raw || '').trim();
      if (!s) return { val: '—', empty: true };
      const cleaned = stripRe ? s.replace(stripRe, '').trim() : s;
      return { val: cleaned || s, empty: false };
    };
    const hasAnyVital = Boolean(vitals && (vitals.bp || vitals.temp || vitals.pulse || vitals.rr || vitals.spo2 || vitals.weight));
    const showVitalsBar = !isInquiry && (hasAnyVital || statusNorm === 'completed');
    const vitalCells = showVitalsBar ? [
      Object.assign({ label: 'BP (mmHg)' }, cleanVitalNum(vitals?.bp, /\s*mmhg$/i)),
      Object.assign({ label: 'TEMP (°C)' }, cleanVitalNum(vitals?.temp, /\s*°?\s*c$/i)),
      Object.assign({ label: 'PULSE (bpm)' }, cleanVitalNum(vitals?.pulse, /\s*bpm$/i)),
      Object.assign({ label: 'RR (/min)' }, cleanVitalNum(vitals?.rr, /\s*(?:\/min|cpm|breaths\/min)$/i)),
      Object.assign({ label: 'SPO2 (%)' }, cleanVitalNum(vitals?.spo2, /\s*%$/i)),
      Object.assign({ label: 'WEIGHT (kg)' }, cleanVitalNum(vitals?.weight, /\s*kg$/i))
    ] : [];

    const hasDiagnosis = Boolean((p.medical_history_diagnosis || '').trim());
    const hasTreatment = Boolean((p.medical_history_treatment || '').trim());
    const hasPrescription = Boolean((p.medical_history_prescription || '').trim());
    const hasClinical = hasDiagnosis || hasTreatment || hasPrescription;
    const hasFollowUp = Boolean(p.next_visit_date || p.follow_up_notes);

    const rawNote = String(p.latest_progress_note?.note || '').trim();
    const isInitialBookingLog = /^Online Appointment Booked\b/i.test(rawNote);
    const cleanedNote = (isInitialBookingLog && !inApprovalStatus(statusNorm))
      ? rawNote.replace(/\s*Status:\s*For Approval\.?\s*$/i, '')
      : rawNote;
    const noteHeading = isInitialBookingLog
      ? 'Booking Note'
      : `Progress Note · ${p.latest_progress_note?.noted_by || 'Staff'}`;

    const historyEntries = getVisitHistoryEntries(p);
    const historyTimelineHtml = historyEntries.length
      ? historyEntries.map(item => {
        const isCurrent = Boolean(item.is_current || item.patient_id === p.patient_id);
        const itemPid = escapeHtml(item.patient_id || '');
        const clickAttr = (!isCurrent && itemPid)
          ? ` role="button" tabindex="0" onclick="openInlinePatientRecord('${itemPid}')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openInlinePatientRecord('${itemPid}');}"`
          : ' aria-current="true"';
        return `
          <div class="rec-ehr-hist-item${isCurrent ? ' is-current' : ' is-clickable'}"${clickAttr}>
            <div class="rec-ehr-hist-main">
              <div class="rec-ehr-hist-head">
                <span class="rec-ehr-hist-date">${escapeHtml(item.date_formatted || item.appointment_date || 'Visit')}</span>
                <span class="rec-ehr-hist-time">${escapeHtml(item.time_formatted || '8:00 AM')}</span>
              </div>
              <div class="rec-ehr-hist-meta">
                ${escapeHtml(item.department || deptDisplay)} &middot; ${escapeHtml(item.assigned_doctor || 'Attending Physician')} &middot; <span class="rec-ehr-mono">${escapeHtml(item.reference_no || item.patient_id || '')}</span>
              </div>
              ${item.diagnosis ? `<div class="rec-ehr-hist-line"><strong>Dx:</strong> ${escapeHtml(item.diagnosis)}</div>` : (item.chief_complaints ? `<div class="rec-ehr-hist-line"><strong>Complaint:</strong> ${escapeHtml(item.chief_complaints)}</div>` : '')}
            </div>
            <div class="rec-ehr-hist-side">
              <span class="rec-ehr-mode-tag${item._modeKey === 'teleconsultation' ? ' is-tele' : ''}">${escapeHtml(item._modeLabel)}</span>
              ${renderOverviewStatusPill(item.status || 'completed')}
            </div>
          </div>
        `;
      }).join('')
      : '<div class="rec-ehr-hist-empty">No prior consultations recorded for this patient.</div>';

    bodyEl.innerHTML = `
      <!-- 1. Unified Clinical Chart Header Strip -->
      <header class="rec-ehr-banner">
        <div class="rec-ehr-banner-left">
          <div class="rec-ehr-avatar${ehrPhoto ? ' has-photo' : ''}" aria-hidden="true">${avatarHtml}</div>
          <div class="rec-ehr-identity">
            <h2 class="rec-ehr-name">${escapeHtml(p.full_name || 'Patient')}</h2>
            <div class="rec-ehr-demo">
              <span class="rec-ehr-pid-mono">${escapeHtml(displayPtId)}</span>${demoTokens.length ? `<span class="rec-ehr-demo-sep" aria-hidden="true">&middot;</span><span>${escapeHtml(demoTokens.join(' · '))}</span>` : ''}
            </div>
          </div>
        </div>
        <div class="rec-ehr-banner-right">
          <div class="rec-ehr-badge-row">
            ${renderOverviewStatusPill(statusNorm)}
            <span class="rec-ehr-dept-label">${escapeHtml(deptDisplay)}</span>
          </div>
          <div class="rec-ehr-route-meta">
            <span>${escapeHtml(consultModeDisplay)}</span>
            <span class="rec-ehr-demo-sep" aria-hidden="true">&middot;</span>
            <span class="rec-ehr-ref-mono">Ref: ${escapeHtml(apptRef)}</span>
          </div>
        </div>
      </header>

      <!-- 2. Cohesive 6-Column Triage Vitals Strip -->
      ${showVitalsBar ? `
      <section class="rec-ehr-vitals-bar" aria-label="Triage Vital Signs">
        ${vitalCells.map(v => `
          <div class="rec-ehr-vital-cell">
            <span class="rec-ehr-vital-lbl">${escapeHtml(v.label)}</span>
            <span class="rec-ehr-vital-val${v.empty ? ' is-empty' : ''}">${escapeHtml(v.val)}</span>
          </div>
        `).join('')}
      </section>` : ''}

      <!-- 3. Asymmetric 2-Column Clinical Chart Body (4 / 8) -->
      <div class="rec-ehr-grid">
        <!-- Left Column (32%): Patient & Visit Dossier -->
        <aside class="rec-ehr-col-left">
          <section class="rec-ehr-section">
            <h3 class="rec-ehr-section-title">Visit Details</h3>
            <div class="rec-ehr-kv-list">
              <div class="rec-ehr-kv">
                <span class="rec-ehr-kv-label">Schedule Date &amp; Time</span>
                <span class="rec-ehr-kv-val rec-ehr-tabular">${isInquiry ? '<span class="is-muted">No clinic slot (Inquiry Only)</span>' : `${escapeHtml(dateParts.full)} &middot; ${escapeHtml(timeLabel)}`}</span>
              </div>
              <div class="rec-ehr-kv">
                <span class="rec-ehr-kv-label">Attending Physician</span>
                <span class="rec-ehr-kv-val${docDisplay === 'Unassigned' ? ' is-muted' : ''}">${escapeHtml(docDisplay)}</span>
              </div>
              <div class="rec-ehr-kv-pair">
                <div class="rec-ehr-kv">
                  <span class="rec-ehr-kv-label">Consultation Mode</span>
                  <span class="rec-ehr-kv-val">${escapeHtml(consultModeDisplay)}</span>
                </div>
                ${isTele ? '' : `
                <div class="rec-ehr-kv">
                  <span class="rec-ehr-kv-label">Companion</span>
                  <span class="rec-ehr-kv-val">${companionLabel}</span>
                </div>`}
              </div>
              ${isTele && (telePlatform || safeTeleLink || teleNotes) ? `
              <div class="rec-ehr-tele-block">
                ${telePlatform ? `<div class="rec-ehr-kv"><span class="rec-ehr-kv-label">Teleconsult Channel</span><span class="rec-ehr-kv-val">${escapeHtml(telePlatform)}</span></div>` : ''}
                ${safeTeleLink ? `<div class="rec-ehr-kv"><span class="rec-ehr-kv-label">Meeting Link</span><span class="rec-ehr-kv-val"><a href="${escapeHtml(safeTeleLink)}" target="_blank" rel="noopener noreferrer">${escapeHtml(safeTeleLink)}</a></span></div>` : ''}
                ${teleNotes ? `<div class="rec-ehr-kv"><span class="rec-ehr-kv-label">Teleconsult Notes</span><span class="rec-ehr-kv-val">${escapeHtml(teleNotes)}</span></div>` : ''}
              </div>` : ''}
            </div>
          </section>

          <section class="rec-ehr-section">
            <h3 class="rec-ehr-section-title">Contact &amp; Residence</h3>
            <div class="rec-ehr-kv-list">
              <div class="rec-ehr-kv">
                <span class="rec-ehr-kv-label">Mobile Number</span>
                <span class="rec-ehr-kv-val rec-ehr-tabular${p.contact_number ? '' : ' is-muted'}">${escapeHtml(p.contact_number || 'Not provided')}</span>
              </div>
              <div class="rec-ehr-kv">
                <span class="rec-ehr-kv-label">Email Address</span>
                <span class="rec-ehr-kv-val${p.email ? '' : ' is-muted'}">${escapeHtml(p.email || 'Not provided')}</span>
              </div>
              <div class="rec-ehr-kv">
                <span class="rec-ehr-kv-label">Home Address</span>
                <span class="rec-ehr-kv-val${p.address ? '' : ' is-muted'}">${escapeHtml(p.address || 'Not specified')}</span>
              </div>
              ${referralSrc && referralSrc.toLowerCase() !== 'none' ? `
              <div class="rec-ehr-kv">
                <span class="rec-ehr-kv-label">Referral Source</span>
                <span class="rec-ehr-kv-val">${escapeHtml(referralSrc)}</span>
              </div>` : ''}
            </div>
          </section>

          <section class="rec-ehr-section">
            <h3 class="rec-ehr-section-title">Medical Background</h3>
            <div class="rec-ehr-kv-list">
              <div class="rec-ehr-kv">
                <span class="rec-ehr-kv-label">Existing Conditions</span>
                <span class="rec-ehr-kv-val${!existingCond || /^none$/i.test(existingCond) ? ' is-muted' : ''}">${escapeHtml(!existingCond || /^none$/i.test(existingCond) ? 'None reported' : existingCond)}</span>
              </div>
              <div class="rec-ehr-kv">
                <span class="rec-ehr-kv-label">Current Medications</span>
                <span class="rec-ehr-kv-val${!currentMeds || /^none$/i.test(currentMeds) ? ' is-muted' : ''}">${escapeHtml(!currentMeds || /^none$/i.test(currentMeds) ? 'None reported' : currentMeds)}</span>
              </div>
              <div class="rec-ehr-kv">
                <span class="rec-ehr-kv-label">Allergies</span>
                <span class="rec-ehr-kv-val${!allergiesText || /^none$/i.test(allergiesText) ? ' is-muted' : ''}">${escapeHtml(!allergiesText || /^none$/i.test(allergiesText) ? 'None reported' : allergiesText)}</span>
              </div>
            </div>
          </section>
        </aside>

        <!-- Right Column (68%): Clinical Encounter & Prescription Record -->
        <div class="rec-ehr-col-right">
          <div class="rec-ehr-encounter-sheet">
            <section class="rec-ehr-section">
              <h3 class="rec-ehr-section-title">${isInquiry ? 'Inquiry Question / Concern' : 'Chief Complaint / Reason for Consultation'}</h3>
              <div class="rec-ehr-complaint-val">${escapeHtml(p.chief_complaints || 'General consultation')}</div>
            </section>

            ${(hasClinical || statusNorm === 'completed') ? `
            <section class="rec-ehr-section">
              <h3 class="rec-ehr-section-title">Clinical Assessment &amp; Management</h3>
              <div class="rec-ehr-assess-grid${(hasDiagnosis && hasTreatment) ? '' : ' is-single'}">
                <div class="rec-ehr-assess-col">
                  <div class="rec-ehr-micro-lbl">Diagnosis / Impression</div>
                  <div class="rec-ehr-dx-val${hasDiagnosis ? ' is-dx' : ' is-muted'}">${escapeHtml(hasDiagnosis ? p.medical_history_diagnosis : 'No diagnosis recorded.')}</div>
                </div>
                <div class="rec-ehr-assess-col">
                  <div class="rec-ehr-micro-lbl">Treatment Plan / Clinical Management</div>
                  <div class="rec-ehr-dx-val${hasTreatment ? '' : ' is-muted'}">${escapeHtml(hasTreatment ? p.medical_history_treatment : 'No treatment plan recorded.')}</div>
                </div>
              </div>
            </section>` : ''}

            ${(hasPrescription || statusNorm === 'completed') ? `
            <section class="rec-ehr-section">
              <h3 class="rec-ehr-section-title">Prescribed Medications (Rx)</h3>
              ${renderStructuredPrescriptionTableHtml(p.medical_history_prescription, p.active_medications)}
            </section>` : ''}

            ${!isInquiry ? `
            <footer class="rec-ehr-followup-strip">
              <span class="rec-ehr-followup-lbl">Follow-Up Disposition</span>
              <div class="rec-ehr-followup-body">
                ${hasFollowUp
                  ? `${p.next_visit_date ? `<strong class="rec-ehr-followup-date rec-ehr-tabular">${escapeHtml(formatDateBadge(p.next_visit_date).full)}</strong>` : ''}${p.follow_up_mode ? `<span class="rec-ehr-mode-tag">${escapeHtml(p.follow_up_mode)}</span>` : ''}${p.follow_up_notes ? `<span class="rec-ehr-followup-note">${escapeHtml(p.follow_up_notes)}</span>` : ''}`
                  : '<span class="rec-ehr-muted-note">No follow-up scheduled</span>'}
              </div>
            </footer>` : ''}
          </div>

          ${cleanedNote ? `
          <section class="rec-ehr-aux-sheet">
            <div class="rec-ehr-section">
              <h3 class="rec-ehr-section-title">${escapeHtml(noteHeading)}</h3>
              <div class="rec-ehr-prose">${escapeHtml(cleanedNote)}</div>
            </div>
          </section>` : ''}

          <section class="rec-ehr-aux-sheet rec-ehr-history-section">
            <div class="rec-ehr-history-header">
              <h3 class="rec-ehr-section-title" style="margin:0;">Prior Visit History</h3>
              <span class="rec-ehr-hist-count-pill">${historyEntries.length} visit${historyEntries.length === 1 ? '' : 's'}</span>
            </div>
            <div class="rec-ehr-hist-list">
              ${isHydrating ? '<div class="pdr-hydrating-hint">Loading full visit history&hellip;</div>' : historyTimelineHtml}
            </div>
          </section>
        </div>
      </div>
    `;
  }

  window.openInlinePatientRecord = async function (patientId) {
    if (!patientId) return;
    const listView = document.getElementById('recordsListView');
    const detailView = document.getElementById('recordsDetailView');
    const bodyEl = document.getElementById('recordsDetailBody');
    if (!listView || !detailView || !bodyEl) {
      openPatientDetailsModal(patientId);
      return;
    }

    currentInlineRecordId = patientId;
    currentDetailsPatientId = patientId;
    window.currentDetailsPatientId = patientId;

    if (inlineRecordAbortCtrl) {
      try { inlineRecordAbortCtrl.abort(); } catch (e) { }
    }
    inlineRecordAbortCtrl = new AbortController();

    listView.hidden = true;
    detailView.hidden = false;
    scrollRecordsWorkspaceTop();

    const cachedEntry = patientDetailsCache.get(patientId);
    const isCacheFresh = cachedEntry && (Date.now() - cachedEntry.ts) < 45000;
    const localRecord = (allPatients || []).find(x => x.patient_id === patientId);
    const instantRecord = cachedEntry ? cachedEntry.data : localRecord;

    if (instantRecord) {
      renderInlinePatientRecord(instantRecord, !isCacheFresh);
      if (isCacheFresh) return;
    } else {
      bodyEl.innerHTML = `
        <div class="pdr-skeleton" aria-busy="true" aria-label="Loading patient consultation record">
          <div class="pdr-skel-bar" style="height:82px;"></div>
          <div class="rec-ehr-grid" style="margin-top:14px;">
            <div class="pdr-skel-bar" style="height:240px;"></div>
            <div class="pdr-skel-bar" style="height:240px;"></div>
          </div>
        </div>
      `;
    }

    try {
      const res = await fetch(`/sdn/api/patients.php?id=${encodeURIComponent(patientId)}&_=${Date.now()}`, {
        credentials: 'same-origin',
        signal: inlineRecordAbortCtrl.signal
      }).then(r => r.json());

      if (currentInlineRecordId !== patientId || detailView.hidden) return;

      if (res && res.success && res.data) {
        patientDetailsCache.set(patientId, { data: res.data, ts: Date.now() });
        renderInlinePatientRecord(res.data, false);
      } else if (!instantRecord) {
        bodyEl.innerHTML = '<div class="rec-ehr-error">Unable to load patient consultation record.</div>';
      }
    } catch (e) {
      if (e && e.name === 'AbortError') return;
      if (!instantRecord && currentInlineRecordId === patientId) {
        bodyEl.innerHTML = '<div class="rec-ehr-error">Network error loading patient consultation record.</div>';
      }
    }
  };

  window.switchInlinePatientRecordVisit = function (patientId) {
    if (patientId && patientId !== currentInlineRecordId) {
      openInlinePatientRecord(patientId);
    }
  };

  window.closeInlinePatientRecord = function (silent = false) {
    if (inlineRecordAbortCtrl) {
      try { inlineRecordAbortCtrl.abort(); } catch (e) { }
      inlineRecordAbortCtrl = null;
    }
    currentInlineRecordId = null;
    const listView = document.getElementById('recordsListView');
    const detailView = document.getElementById('recordsDetailView');
    if (detailView) detailView.hidden = true;
    if (listView) listView.hidden = false;
    if (!silent) scrollRecordsWorkspaceTop();
  };

  // ── 11B. Review Pending Request Modal (Dedicated Triage Dialog — No Print Forms) ──
  const reviewModal = document.getElementById('appointmentReviewModal');
  let reviewReturnFocus = null;
  let reviewAbortCtrl = null;
  let currentReviewPatientId = null;

  if (reviewModal) {
    reviewModal.addEventListener('click', (e) => {
      if (e.target === reviewModal) closeAppointmentReviewModal();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && reviewModal.classList.contains('open')) {
        closeAppointmentReviewModal();
      }
    });
  }

  function renderAppointmentReviewView(p, isHydrating) {
    const bodyEl = document.getElementById('appointmentReviewContent');
    const titleEl = document.getElementById('reviewModalTitle');
    const statusEl = document.getElementById('reviewModalStatus');
    const primaryBtn = document.getElementById('reviewPrimaryBtn');
    const declineBtn = document.getElementById('reviewDeclineBtn');
    const reschedBtn = document.getElementById('reviewReschedBtn');
    const transferBtn = document.getElementById('reviewTransferBtn');
    if (!bodyEl || !p) return;

    const statusNorm = (p.status || 'pending').toLowerCase();
    const isInquiry = isInquiryRecord(p);
    const isPending = inApprovalStatus(statusNorm);
    const isTele = !isInquiry && String(p.consultation_mode || '').trim().toLowerCase() === 'teleconsultation';
    const dateParts = formatDateBadge(p.appointment_date || p.created_at);
    const timeLabel = p.preferred_time_slot || formatTime12(p.scheduled_time) || '8:00 AM';
    const deptDisplay = formatDeptLabel(p.department);
    const consultModeDisplay = isInquiry
      ? 'Inquiry Only'
      : ((!p.consultation_mode || /^in-person$/i.test(p.consultation_mode)) ? 'Face-to-Face' : p.consultation_mode);
    const hasDoc = !isInquiry && Boolean(p.assigned_doctor && p.assigned_doctor !== 'None');
    const docDisplay = isInquiry
      ? 'General Inquiry'
      : (hasDoc ? (p.assigned_doctor.startsWith('Dr.') ? p.assigned_doctor : `Dr. ${p.assigned_doctor}`) : 'Not assigned yet');
    const companionLabel = (p.with_companion == 1 || p.with_companion === true || p.with_companion === '1') ? 'Yes' : 'No';
    const recipientLabel = p.appointment_recipient || 'Patient (Me)';

    const nameParts = String(p.full_name || 'PT').trim().split(/\s+/).filter(Boolean);
    const initials = (nameParts.slice(0, 2).map(w => w[0]).join('') || 'PT').toUpperCase();
    const revPhoto = getPatientDisplayPhoto(p);
    const avatarHtml = revPhoto
      ? `<img src="${escapeHtml(revPhoto)}" alt="" onerror="this.style.display='none';if(this.nextElementSibling){this.nextElementSibling.style.display='inline-flex';}"><span class="pdr-avatar-fallback" style="display:none;">${escapeHtml(initials)}</span>`
      : `<span class="pdr-avatar-fallback">${escapeHtml(initials)}</span>`;

    const demoParts = [
      p.gender || null,
      p.age != null && p.age !== '' ? `${p.age} yrs` : null,
      p.birthdate && p.birthdate !== '0000-00-00' ? p.birthdate : null,
      recipientLabel + (p.relationship_to_patient ? ` (${p.relationship_to_patient})` : '')
    ].filter(Boolean);

    const existingCond = String(p.existing_medical_conditions || '').trim();
    const currentMeds = formatMedicationsReadable(p.current_medications) || formatMedicationsReadable(p.active_medications) || '';
    const hasConditions = Boolean(existingCond && !/^none$/i.test(existingCond));
    const hasMeds = Boolean(currentMeds && !/^none$/i.test(currentMeds));
    const priorCount = Array.isArray(p.previous_appointments) ? p.previous_appointments.length : 0;

    if (titleEl) titleEl.textContent = isInquiry ? 'Review Patient Inquiry' : 'Review Appointment Request';
    if (statusEl) statusEl.innerHTML = renderOverviewStatusPill(statusNorm);

    if (primaryBtn) {
      primaryBtn.onclick = null;
      if (isInquiry) {
        primaryBtn.textContent = 'Resolve Inquiry';
        primaryBtn.style.display = '';
        primaryBtn.onclick = () => { closeAppointmentReviewModal(); openResolveInquiryModal(p.patient_id, p.full_name || ''); };
      } else if (isPending) {
        primaryBtn.textContent = 'Approve Request';
        primaryBtn.style.display = '';
        primaryBtn.onclick = () => { closeAppointmentReviewModal(); handleApprove(p.patient_id); };
      } else {
        primaryBtn.style.display = 'none';
      }
    }
    if (declineBtn) {
      declineBtn.style.display = isPending ? '' : 'none';
      declineBtn.onclick = isPending ? () => { closeAppointmentReviewModal(); handleReject(p.patient_id); } : null;
    }
    if (reschedBtn) {
      reschedBtn.style.display = (!isInquiry && isPending) ? '' : 'none';
      reschedBtn.onclick = (!isInquiry && isPending) ? () => { closeAppointmentReviewModal(); openScheduleAssistModal(p.patient_id); } : null;
    }
    if (transferBtn) {
      transferBtn.style.display = isPending ? '' : 'none';
      transferBtn.onclick = isPending ? () => { closeAppointmentReviewModal(); openTransferModal(p.patient_id); } : null;
    }

    bodyEl.innerHTML = `
      <div class="rev-patient-strip">
        <div class="rev-patient-left">
          <div class="pdr-avatar rev-avatar${revPhoto ? ' has-photo' : ''}" aria-hidden="true">${avatarHtml}</div>
          <div class="rev-patient-meta">
            <div class="rev-patient-name">${escapeHtml(p.full_name || 'Patient')}</div>
            <div class="rev-patient-sub">${escapeHtml(demoParts.join(' · '))}</div>
          </div>
        </div>
        <div class="rev-patient-right">
          <span class="pdr-ref-chip">${escapeHtml(p.reference_no || p.patient_id)}</span>
          <div class="rev-tags-row">
            <span class="aq-tag ${isInquiry ? 'is-inquiry' : (isTele ? 'is-tele' : 'is-online')}">${escapeHtml(consultModeDisplay)}</span>
            <span class="rev-dept-text">${escapeHtml(deptDisplay)}</span>
          </div>
        </div>
      </div>

      <div class="rev-body-content">
        ${isInquiry ? `
        <div class="rev-notice-bar">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
          <span>Inquiry only &mdash; no clinic slot reserved. Contact via ${p.contact_number ? escapeHtml(p.contact_number) : 'phone'}${p.email ? ` or ${escapeHtml(p.email)}` : ''}.</span>
        </div>` : ''}

        <div class="rev-details-grid">
          <div class="rev-section-col">
            <div class="rev-section-label">${isInquiry ? 'Inquiry Details' : 'Requested Schedule'}</div>
            <dl class="rev-dl">
              ${isInquiry ? `
              <div class="rev-dl-row">
                <dt>Channel</dt>
                <dd>${escapeHtml(p.mode_of_inquiry || 'Online Portal')}</dd>
              </div>
              <div class="rev-dl-row">
                <dt>Target Department</dt>
                <dd>${escapeHtml(deptDisplay)}</dd>
              </div>
              <div class="rev-dl-row">
                <dt>Prior Visits</dt>
                <dd class="${priorCount > 0 ? '' : 'is-muted'}">${priorCount > 0 ? `${priorCount} on file` : 'No prior visits'}</dd>
              </div>` : `
              <div class="rev-dl-row">
                <dt>Date &amp; Time</dt>
                <dd><strong>${escapeHtml(dateParts.full)}</strong> &middot; ${escapeHtml(timeLabel)}</dd>
              </div>
              <div class="rev-dl-row">
                <dt>Attending Physician</dt>
                <dd class="${hasDoc ? '' : 'is-muted'}">${escapeHtml(docDisplay)}</dd>
              </div>
              ${isTele ? '' : `
              <div class="rev-dl-row">
                <dt>Companion</dt>
                <dd>${companionLabel}</dd>
              </div>`}
              ${priorCount > 0 ? `
              <div class="rev-dl-row">
                <dt>Prior Visits</dt>
                <dd>${priorCount} on file</dd>
              </div>` : ''}`}
            </dl>
          </div>

          <div class="rev-section-col">
            <div class="rev-section-label">Contact Information</div>
            <dl class="rev-dl">
              <div class="rev-dl-row">
                <dt>Phone</dt>
                <dd class="${p.contact_number ? '' : 'is-muted'}">${escapeHtml(p.contact_number || 'Not provided')}</dd>
              </div>
              <div class="rev-dl-row">
                <dt>Email</dt>
                <dd class="${p.email ? '' : 'is-muted'}">${escapeHtml(p.email || 'Not provided')}</dd>
              </div>
              <div class="rev-dl-row">
                <dt>Address</dt>
                <dd class="${p.address ? '' : 'is-muted'}">${escapeHtml(p.address || 'Not specified')}</dd>
              </div>
            </dl>
          </div>
        </div>

        <div class="rev-complaint-section">
          <div class="rev-section-label">${isInquiry ? 'Inquiry Question' : 'Chief Complaint / Reason for Visit'}</div>
          <div class="rev-complaint-box">${escapeHtml(p.chief_complaints || (isInquiry ? 'General clinic inquiry' : 'General consultation'))}</div>
        </div>

        ${(hasConditions || hasMeds) ? `
        <div class="rev-medical-strip">
          ${hasConditions ? `
          <div class="rev-medical-item">
            <span class="rev-section-label">Existing Conditions</span>
            <span class="rev-medical-val">${escapeHtml(existingCond)}</span>
          </div>` : ''}
          ${hasMeds ? `
          <div class="rev-medical-item">
            <span class="rev-section-label">Current Medications</span>
            <span class="rev-medical-val">${escapeHtml(currentMeds)}</span>
          </div>` : ''}
        </div>` : ''}

        ${isHydrating ? '<div class="rev-hydrating">Syncing latest details&hellip;</div>' : ''}
      </div>
    `;
  }

  window.openAppointmentReviewModal = async function (patientId) {
    if (!reviewModal) { openPatientDetailsModal(patientId); return; }
    reviewReturnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    currentReviewPatientId = patientId;

    if (reviewAbortCtrl) {
      try { reviewAbortCtrl.abort(); } catch (e) { }
    }
    reviewAbortCtrl = new AbortController();

    const cachedEntry = patientDetailsCache.get(patientId);
    const isCacheFresh = cachedEntry && (Date.now() - cachedEntry.ts) < 45000;
    const localRecord = (allPatients || []).find(x => x.patient_id === patientId);
    const instantRecord = cachedEntry ? cachedEntry.data : localRecord;

    if (instantRecord) {
      renderAppointmentReviewView(instantRecord, !isCacheFresh);
      reviewModal.classList.add('open');
      if (isCacheFresh) return;
    } else {
      const bodyEl = document.getElementById('appointmentReviewContent');
      if (bodyEl) {
        bodyEl.innerHTML = `
          <div class="pdr-skeleton" aria-busy="true" aria-label="Loading request details">
            <div class="pdr-skel-bar" style="height:56px;"></div>
            <div class="pdr-skel-bar" style="height:110px;"></div>
            <div class="pdr-skel-bar" style="height:72px;"></div>
          </div>
        `;
      }
      reviewModal.classList.add('open');
    }

    try {
      const res = await fetch(`/sdn/api/patients.php?id=${encodeURIComponent(patientId)}&_=${Date.now()}`, {
        signal: reviewAbortCtrl.signal
      }).then(r => r.json());

      if (currentReviewPatientId !== patientId || !reviewModal.classList.contains('open')) return;

      if (res && res.success && res.data) {
        patientDetailsCache.set(patientId, { data: res.data, ts: Date.now() });
        renderAppointmentReviewView(res.data, false);
      } else if (!instantRecord) {
        const bodyEl = document.getElementById('appointmentReviewContent');
        if (bodyEl) bodyEl.innerHTML = '<div style="text-align:center; padding:2rem; color:#dc2626;">Unable to load request details.</div>';
      }
    } catch (e) {
      if (e && e.name === 'AbortError') return;
      if (!instantRecord && currentReviewPatientId === patientId) {
        const bodyEl = document.getElementById('appointmentReviewContent');
        if (bodyEl) bodyEl.innerHTML = '<div style="text-align:center; padding:2rem; color:#dc2626;">Network error loading request.</div>';
      }
    }
  };

  window.closeAppointmentReviewModal = function () {
    if (reviewAbortCtrl) {
      try { reviewAbortCtrl.abort(); } catch (e) { }
      reviewAbortCtrl = null;
    }
    if (reviewModal) reviewModal.classList.remove('open');
    if (reviewReturnFocus && reviewReturnFocus.isConnected) {
      reviewReturnFocus.focus();
    }
    reviewReturnFocus = null;
  };

  // ── 11C. Staff Online Inquiry Two-Pane Split Inbox Controller ──
  const inqSplitShell = document.getElementById('inqSplitShell');
  const inqSplitEmpty = document.getElementById('inqSplitEmpty');
  const inqSplitActive = document.getElementById('inqSplitActive');
  let activeStaffInqId = null;
  let activeStaffInqData = null;
  let activeStaffInqSnapshot = null;

  function setInquirySplitMode(mode) {
    // mode: 'empty' | 'ticket' | 'legacy'
    if (inqSplitEmpty) inqSplitEmpty.hidden = (mode !== 'empty');
    if (inqSplitActive) inqSplitActive.hidden = (mode === 'empty');
    if (inqSplitShell) inqSplitShell.classList.toggle('is-thread-open', mode !== 'empty');
    const ticketActions = document.getElementById('stqTicketActionsBar');
    const rerouteWrap = document.getElementById('stqRerouteWrap');
    const replyFooter = document.getElementById('stqReplyFooter');
    if (ticketActions) ticketActions.style.display = (mode === 'ticket') ? '' : 'none';
    if (rerouteWrap) rerouteWrap.style.display = (mode === 'ticket') ? '' : 'none';
    if (replyFooter) replyFooter.style.display = (mode === 'ticket') ? '' : 'none';
  }

  function paintStaffInquiryModal(inq, messages, snapshot) {
    activeStaffInqData = inq;
    activeStaffInqSnapshot = snapshot || null;
    setInquirySplitMode('ticket');

    const subjEl = document.getElementById('stqModalSubject');
    const metaEl = document.getElementById('stqModalMeta');
    const briefEl = document.getElementById('stqPatientBrief');
    const msgEl = document.getElementById('stqThreadMessages');
    const transferSel = document.getElementById('stqTransferDept');
    const recSel = document.getElementById('stqRecDeptSelect');

    if (subjEl) subjEl.textContent = inq.subject || 'Patient Inquiry';
    if (metaEl) {
      const isResolved = inq.status_key === 'closed' || inq.status_key === 'resolved';
      const stCls = inq.status_key === 'answered' ? 'completed' : (isResolved ? 'cancelled' : 'pending');
      const stLabel = isResolved ? 'Resolved' : (inq.status || 'Open');
      const sla = getInquirySlaInfo(inq);
      const slaHtml = sla.overdue
        ? '<span class="inq-sla-badge" title="Unanswered patient inquiry older than 24 hours">Needs Reply &middot; &gt;24h</span>'
        : (sla.isOpen && sla.relativeTime ? `<span class="inq-sla-wait">${escapeHtml(sla.relativeTime)}</span>` : '');
      metaEl.innerHTML = `
        <span class="inq-meta-ref">${escapeHtml(inq.reference_no)}</span>
        <span class="inq-meta-sep" aria-hidden="true">&middot;</span>
        <span class="inq-meta-dept">${escapeHtml(inq.department)}</span>
        <span class="status-pill ${stCls}">${escapeHtml(stLabel)}</span>
        ${slaHtml}
      `;
    }
    const resolveBtn = document.getElementById('stqMarkClosedBtn');
    if (resolveBtn) {
      resolveBtn.disabled = (inq.status_key === 'closed' || inq.status_key === 'resolved');
    }
    if (briefEl) {
      briefEl.innerHTML = `
        <strong>${escapeHtml(inq.patient_name || 'Patient')}</strong>
        ${inq.patient_id ? `<span class="inq-brief-muted">${escapeHtml(inq.patient_id)}</span>` : ''}
        ${inq.patient_contact ? `<span class="inq-brief-sep">&middot;</span><span>${escapeHtml(inq.patient_contact)}</span>` : ''}
        ${inq.patient_email ? `<span class="inq-brief-sep">&middot;</span><span>${escapeHtml(inq.patient_email)}</span>` : ''}
        <span class="inq-brief-sep">&middot;</span>
        <span class="inq-brief-muted">${escapeHtml(inq.submitted_date)} ${escapeHtml(inq.submitted_time)}</span>
      `;
    }
    const clinicalDept = ['General Medical', 'Psychiatry', 'Neurology'].includes(inq.department)
      ? inq.department
      : (['General Medical', 'Psychiatry', 'Neurology'].includes(inq.recommended_department) ? inq.recommended_department : 'General Medical');
    if (transferSel) transferSel.value = clinicalDept;
    if (recSel) recSel.value = inq.recommended_department || clinicalDept;

    if (msgEl) {
      msgEl.innerHTML = (messages || []).map(m => {
        const cls = m.sender_role === 'staff' ? 'is-staff' : (m.sender_role === 'system' ? 'is-system' : 'is-patient');
        const metaLine = m.sender_role === 'system'
          ? ''
          : `<div class="inq-msg-meta">${escapeHtml(m.sender_name)} &middot; ${escapeHtml(m.date_label)}</div>`;
        return `<div class="inq-msg ${cls}">
          <div class="inq-msg-bubble">${escapeHtml(m.message)}</div>
          ${metaLine}
        </div>`;
      }).join('');
      msgEl.scrollTop = msgEl.scrollHeight;
    }
  }

  window.openStaffInquiryThreadModal = async function (inquiryId) {
    const idNum = Number(inquiryId);
    if (!idNum) return;
    activeStaffInqId = idNum;
    activeStaffInqKey = `ticket:${idNum}`;
    setInquirySplitMode('ticket');
    renderInquiries();

    const msgEl = document.getElementById('stqThreadMessages');
    const txt = document.getElementById('stqReplyText');
    if (txt) txt.value = '';

    const cachedInq = staffInquiryThreadCache.get(idNum);
    const isFreshInq = Boolean(cachedInq && (Date.now() - cachedInq.ts) < 30000);
    if (cachedInq) {
      paintStaffInquiryModal(cachedInq.inquiry, cachedInq.messages || [], cachedInq.patient_snapshot || null);
      if (isFreshInq && !cachedInq.inquiry?.staff_unread) return;
    } else if (msgEl) {
      msgEl.innerHTML = '<div class="inq-list-empty">Loading inquiry thread...</div>';
    }

    try {
      const res = await fetch(`/sdn/api/inquiries.php?scope=staff&id=${activeStaffInqId}&_=${Date.now()}`, {
        credentials: 'same-origin'
      }).then(r => r.json());
      if (activeStaffInqKey !== `ticket:${idNum}`) return;
      if (!res || !res.success || !res.inquiry) {
        if (!cachedInq && msgEl) msgEl.innerHTML = `<div class="inq-list-empty" style="color:#dc2626;">${escapeHtml((res && res.message) || 'Could not load inquiry.')}</div>`;
        return;
      }
      staffInquiryThreadCache.set(idNum, {
        ts: Date.now(),
        inquiry: res.inquiry,
        messages: res.messages || [],
        patient_snapshot: res.patient_snapshot || null
      });
      paintStaffInquiryModal(res.inquiry, res.messages || [], res.patient_snapshot || null);
      const idx = staffOnlineInquiries.findIndex(x => Number(x.id) === Number(res.inquiry.id));
      if (idx >= 0) {
        staffOnlineInquiries[idx] = res.inquiry;
        renderInquiries();
      }
    } catch (e) {
      if (!cachedInq && msgEl) msgEl.innerHTML = '<div class="inq-list-empty" style="color:#dc2626;">Network error loading inquiry.</div>';
    }
  };

  window.openLegacyInquiryInSplitPane = function (patientId) {
    const p = (allPatients || []).find(item => item.patient_id === patientId);
    if (!p) return;
    activeStaffInqId = null;
    activeStaffInqData = null;
    activeStaffInqKey = `legacy:${p.patient_id}`;
    setInquirySplitMode('legacy');
    renderInquiries();

    const subjEl = document.getElementById('stqModalSubject');
    const metaEl = document.getElementById('stqModalMeta');
    const briefEl = document.getElementById('stqPatientBrief');
    const msgEl = document.getElementById('stqThreadMessages');
    const statusNorm = (p.status || 'pending').toLowerCase();
    const isLocked = statusNorm === 'completed' || statusNorm === 'transferred' || isCancelledStatus(statusNorm);
    const dateParts = formatDateBadge(p.created_at || p.appointment_date);
    const safePid = escapeHtml(p.patient_id);

    if (subjEl) subjEl.textContent = p.chief_complaints || 'Portal Inquiry';
    if (metaEl) {
      const sla = getInquirySlaInfo({ status_key: isLocked ? 'closed' : 'open', created_at: p.created_at || p.appointment_date });
      const slaHtml = sla.overdue
        ? '<span class="inq-sla-badge" title="Unanswered patient inquiry older than 24 hours">Needs Reply &middot; &gt;24h</span>'
        : (!isLocked && sla.relativeTime ? `<span class="inq-sla-wait">${escapeHtml(sla.relativeTime)}</span>` : '');
      metaEl.innerHTML = `
        <span class="inq-meta-ref">${escapeHtml(p.reference_no || p.patient_id)}</span>
        <span class="inq-meta-sep" aria-hidden="true">&middot;</span>
        <span class="inq-meta-dept">${escapeHtml(formatDeptLabel(p.department))}</span>
        ${renderStatusPill(statusNorm)}
        ${slaHtml}
      `;
    }
    if (briefEl) {
      briefEl.innerHTML = `
        <strong>${escapeHtml(p.full_name || 'Patient')}</strong>
        ${p.contact_number ? `<span class="inq-brief-sep">&middot;</span><span>${escapeHtml(p.contact_number)}</span>` : ''}
        ${p.email ? `<span class="inq-brief-sep">&middot;</span><span>${escapeHtml(p.email)}</span>` : ''}
        <span class="inq-brief-sep">&middot;</span>
        <span class="inq-brief-muted">${escapeHtml(dateParts.full || 'Online Portal')}</span>
      `;
    }
    if (msgEl) {
      msgEl.innerHTML = `
        <div class="inq-msg is-patient">
          <div class="inq-msg-bubble">${escapeHtml(p.chief_complaints || 'General clinic inquiry')}</div>
          <div class="inq-msg-meta">${escapeHtml(p.full_name || 'Patient')} &middot; ${escapeHtml(dateParts.full || 'Online Portal')}</div>
        </div>
        <div class="inq-legacy-actions">
          ${!isLocked ? `<button type="button" class="btn-clean primary sm" onclick="openResolveInquiryModal('${safePid}', '${escapeHtml(p.full_name || '')}')">Resolve Inquiry</button>` : ''}
          <button type="button" class="btn-clean outline sm" onclick="openAppointmentReviewModal('${safePid}')">Open Details Drawer</button>
        </div>
      `;
    }
  };

  window.closeStaffInquiryThreadModal = function () {
    activeStaffInqId = null;
    activeStaffInqKey = null;
    setInquirySplitMode('empty');
    renderInquiries();
  };

  async function confirmResolveInquiry(actionLabel = 'Resolve Inquiry') {
    return showConfirm({
      title: actionLabel,
      message: 'End and resolve this inquiry conversation? Once resolved, the patient can no longer reply to this thread.',
      confirmText: actionLabel,
      cancelText: 'Cancel',
      danger: true
    });
  }

  window.submitStaffInquiryReply = async function (targetStatus = 'answered') {
    if (!activeStaffInqId) return;
    const txt = document.getElementById('stqReplyText');
    const recDept = document.getElementById('stqRecDeptSelect')?.value || '';
    const message = (txt?.value || '').trim();
    const isResolving = targetStatus === 'closed' || targetStatus === 'resolved';
    if (!message) {
      if (isResolving) {
        await window.updateStaffInquiryStatus('closed');
        return;
      }
      showToast('Please enter a response message before sending.', 3000, 'error');
      txt?.focus();
      return;
    }
    if (isResolving) {
      const ok = await confirmResolveInquiry('Send & Resolve');
      if (!ok) return;
    }
    const sendBtn = document.getElementById('stqSendReplyBtn');
    const closeBtn = document.getElementById('stqSendCloseBtn');
    if (isResolving) {
      if (sendBtn) sendBtn.disabled = true;
      setButtonLoading(closeBtn, true, 'Resolving...');
    } else {
      setButtonLoading(sendBtn, true, 'Sending...');
      if (closeBtn) closeBtn.disabled = true;
    }

    try {
      const res = await fetch('/sdn/api/inquiries.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'staff_reply',
          inquiry_id: activeStaffInqId,
          message,
          status: targetStatus,
          recommended_department: recDept
        })
      }).then(r => r.json());
      if (!res || !res.success) {
        showToast((res && res.message) || 'Could not send reply.', 3200, 'error');
        return;
      }
      if (txt) txt.value = '';
      staffInquiryThreadCache.set(Number(activeStaffInqId), {
        ts: Date.now(),
        inquiry: res.inquiry,
        messages: res.messages || [],
        patient_snapshot: activeStaffInqSnapshot
      });
      paintStaffInquiryModal(res.inquiry, res.messages || [], activeStaffInqSnapshot);
      showToast(res.message || 'Reply sent to patient.');
      await loadData();
    } catch (e) {
      showToast('Network error sending reply.', 3200, 'error');
    } finally {
      setButtonLoading(sendBtn, false);
      setButtonLoading(closeBtn, false);
    }
  };

  window.transferStaffInquiry = async function () {
    if (!activeStaffInqId) return;
    const dept = document.getElementById('stqTransferDept')?.value || '';
    const btn = document.getElementById('stqTransferBtn');
    if (!dept) return;
    setButtonLoading(btn, true, 'Rerouting...');
    try {
      const res = await fetch('/sdn/api/inquiries.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'transfer', inquiry_id: activeStaffInqId, department: dept })
      }).then(r => r.json());
      if (!res || !res.success) {
        showToast((res && res.message) || 'Could not reroute inquiry.', 3200, 'error');
        return;
      }
      showToast(res.message || `Inquiry rerouted to ${dept}.`);
      closeStaffInquiryThreadModal();
      await loadData();
    } catch (e) {
      showToast('Network error rerouting inquiry.', 3200, 'error');
    } finally {
      setButtonLoading(btn, false);
    }
  };

  window.updateStaffInquiryStatus = async function (nextStatus) {
    if (!activeStaffInqId) return;
    const normalizedNext = nextStatus === 'resolved' ? 'closed' : nextStatus;
    if (normalizedNext === 'closed') {
      const ok = await confirmResolveInquiry('Resolve Inquiry');
      if (!ok) return;
    }
    try {
      const res = await fetch('/sdn/api/inquiries.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'update_status', inquiry_id: activeStaffInqId, status: normalizedNext })
      }).then(r => r.json());
      if (!res || !res.success) {
        showToast((res && res.message) || 'Could not update inquiry status.', 3200, 'error');
        return;
      }
      paintStaffInquiryModal(res.inquiry, res.messages || [], activeStaffInqSnapshot);
      showToast(res.message || 'Inquiry status updated.');
      await loadData();
    } catch (e) {
      showToast('Network error updating status.', 3200, 'error');
    }
  };

  window.quickUpdateStaffInquiryStatus = async function (inquiryId, nextStatus) {
    const normalizedNext = nextStatus === 'resolved' ? 'closed' : nextStatus;
    if (normalizedNext === 'closed') {
      const ok = await confirmResolveInquiry('Resolve Inquiry');
      if (!ok) return;
    }
    try {
      const res = await fetch('/sdn/api/inquiries.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'update_status', inquiry_id: Number(inquiryId), status: normalizedNext })
      }).then(r => r.json());
      if (!res || !res.success) {
        showToast((res && res.message) || 'Could not update status.', 3200, 'error');
        return;
      }
      showToast(res.message || 'Inquiry status updated.');
      await loadData();
    } catch (e) {
      showToast('Network error updating status.', 3200, 'error');
    }
  };

  // ── 12. OPD Walk-in 3-Step Workflow & Digital Queue Slip ──
  const walkinModal = document.getElementById('walkinModal');
  const walkinSlipModal = document.getElementById('walkinSlipModal');
  let walkinReturnFocus = null;
  let walkinSubmitting = false;
  let walkinStep = 1;
  let walkinPatientMode = 'existing'; // 'existing' | 'new'
  let walkinSelectedPatient = null;
  let walkinSearchTimer = null;
  let walkinSearchCache = [];
  let walkinTimeBlock = 'morning'; // 'morning' | 'afternoon'
  let walkinPriority = 'Regular';
  let walkinTargetStatus = 'confirmed'; // 'confirmed' | 'arrived'
  let walkinQuotaState = null;
  let walkinDuplicateState = null;
  let walkinQuotaLoading = false;
  let activeWalkinSlip = null;

  const walkinErrorFields = [
    'walkinLastName', 'walkinFirstName', 'walkinBirthdate', 'walkinGender',
    'walkinGuardianName', 'walkinGuardianRelationship',
    'walkinContact', 'walkinAddress', 'walkinDoctor', 'walkinComplaint'
  ];

  function getWalkinExactAge(dateStr) {
    if (!dateStr || !/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return null;
    const [y, m, d] = dateStr.split('-').map(Number);
    const b = new Date(y, m - 1, d);
    if (b.getFullYear() !== y || b.getMonth() !== m - 1 || b.getDate() !== d) return null;
    const todayStr = getManilaTodayStr();
    const [ty, tm, td] = todayStr.split('-').map(Number);
    const today = new Date(ty, tm - 1, td);
    if (b > today) return null;
    let age = ty - y;
    const md = tm - m;
    if (md < 0 || (md === 0 && td < d)) age--;
    return age;
  }

  function updateWalkinGuardianVisibility() {
    const section = document.getElementById('walkinGuardianSection');
    const ageLabel = document.getElementById('walkinMinorAgeLabel');
    const gName = document.getElementById('walkinGuardianName');
    const gRel = document.getElementById('walkinGuardianRelationship');
    if (!section) return;
    const dob = (document.getElementById('walkinBirthdate')?.value || '').trim();
    const age = getWalkinExactAge(dob);
    const isMinor = age !== null && age < 18;
    section.hidden = !isMinor;
    if (gName) gName.required = isMinor;
    if (gRel) gRel.required = isMinor;
    if (isMinor) {
      if (ageLabel) ageLabel.textContent = age === 0 ? 'under 1 yr old' : `${age} yrs old`;
    } else {
      setWalkinFieldError('walkinGuardianName', '');
      setWalkinFieldError('walkinGuardianRelationship', '');
    }
  }

  function walkinDigits(raw) {
    let digits = String(raw || '').replace(/\D/g, '');
    if (digits.startsWith('63')) digits = digits.slice(2);
    if (digits.startsWith('0')) digits = digits.slice(1);
    return digits.slice(0, 10);
  }

  function formatWalkinPhone(digits) {
    if (digits.length <= 3) return digits;
    if (digits.length <= 6) return `${digits.slice(0, 3)} ${digits.slice(3)}`;
    return `${digits.slice(0, 3)} ${digits.slice(3, 6)} ${digits.slice(6)}`;
  }

  function setWalkinFieldError(id, message) {
    const input = document.getElementById(id);
    const error = document.getElementById(id + 'Error');
    const phoneWrap = id === 'walkinContact' ? document.getElementById('walkinPhoneWrap') : null;
    if (error) error.textContent = message || '';
    if (input) {
      input.classList.toggle('is-invalid', Boolean(message) && id !== 'walkinContact');
      input.setAttribute('aria-invalid', message ? 'true' : 'false');
    }
    if (phoneWrap) phoneWrap.classList.toggle('is-invalid', Boolean(message));
  }

  function setWalkinFormBanner(message) {
    const summary = document.getElementById('walkinFormError');
    if (!summary) return;
    if (!message) {
      summary.textContent = '';
      summary.hidden = true;
    } else {
      summary.textContent = message;
      summary.hidden = false;
    }
  }

  function clearWalkinErrors() {
    walkinErrorFields.forEach((id) => setWalkinFieldError(id, ''));
    setWalkinFormBanner('');
  }

  function refreshWalkinNamePreview() {
    const preview = document.getElementById('walkinNamePreview');
    if (!preview) return;
    const last = (document.getElementById('walkinLastName')?.value || '').replace(/\s+/g, ' ').trim();
    const first = (document.getElementById('walkinFirstName')?.value || '').replace(/\s+/g, ' ').trim();
    const mi = (document.getElementById('walkinMiddleInitial')?.value || '').replace(/[^A-Za-z]/g, '').slice(0, 2).toUpperCase();
    if (!last && !first) {
      preview.textContent = '';
      return;
    }
    const miPart = mi ? `${mi}.` : '';
    const recorded = [first, miPart, last].filter(Boolean).join(' ').replace(/\s+/g, ' ');
    preview.textContent = recorded ? `Recorded as ${recorded}` : '';
  }

  function getWalkinCurrentPatientSummary() {
    if (walkinPatientMode === 'existing' && walkinSelectedPatient) {
      return {
        full_name: walkinSelectedPatient.full_name || 'Existing Patient',
        birthdate: walkinSelectedPatient.birthdate || '',
        gender: walkinSelectedPatient.gender || '',
        username: walkinSelectedPatient.username || '',
        hrn: walkinSelectedPatient.hrn || '',
        user_id: walkinSelectedPatient.user_id || '',
        patient_id: walkinSelectedPatient.patient_id || '',
        tag: 'Existing Record'
      };
    }
    const last = (document.getElementById('walkinLastName')?.value || '').replace(/\s+/g, ' ').trim();
    const first = (document.getElementById('walkinFirstName')?.value || '').replace(/\s+/g, ' ').trim();
    const mi = (document.getElementById('walkinMiddleInitial')?.value || '').replace(/[^A-Za-z]/g, '').slice(0, 2).toUpperCase();
    const fullName = [first, mi ? `${mi}.` : '', last].filter(Boolean).join(' ').trim();
    const dob = document.getElementById('walkinBirthdate')?.value || '';
    const age = getWalkinExactAge(dob);
    const isMinor = age !== null && age < 18;
    return {
      full_name: fullName || 'New Walk-in Patient',
      birthdate: dob,
      gender: document.getElementById('walkinGender')?.value || '',
      guardian_name: isMinor ? (document.getElementById('walkinGuardianName')?.value || '').trim() : '',
      guardian_relationship: isMinor ? (document.getElementById('walkinGuardianRelationship')?.value || '').trim() : '',
      username: '',
      hrn: '',
      user_id: '',
      patient_id: '',
      tag: 'New Patient'
    };
  }

  function canonicalWalkinDept(raw) {
    const s = String(raw || '').toLowerCase();
    if (s.includes('psych')) return 'Psychiatry';
    if (s.includes('neuro')) return 'Neurology';
    return 'General Medical';
  }

  function renderWalkinStepUI() {
    [1, 2, 3].forEach((n) => {
      const pane = document.getElementById(`walkinStep${n}`);
      if (pane) pane.hidden = (n !== walkinStep);
      const ind = document.getElementById(`wkStepInd${n}`);
      if (ind) {
        ind.classList.toggle('is-active', n === walkinStep);
        ind.classList.toggle('is-done', n < walkinStep);
      }
    });

    const backBtn = document.getElementById('walkinBackBtn');
    const nextBtn = document.getElementById('walkinSubmitBtn');
    if (backBtn) backBtn.textContent = walkinStep === 1 ? 'Cancel' : 'Back';

    if (nextBtn) {
      if (walkinStep === 1) {
        nextBtn.textContent = 'Continue to Slot & Quota';
        nextBtn.disabled = false;
      } else if (walkinStep === 2) {
        nextBtn.textContent = 'Continue to Triage';
        const blocked = walkinQuotaLoading || Boolean(walkinDuplicateState) || Boolean(walkinQuotaState && walkinQuotaState.is_full);
        nextBtn.disabled = blocked;
      } else {
        if (walkinSubmitting) {
          setButtonLoading(nextBtn, true, 'Confirming...');
        } else {
          setButtonLoading(nextBtn, false);
          nextBtn.textContent = 'Confirm & Issue Queue Slip';
          nextBtn.disabled = false;
        }
      }
    }
  }

  window.setWalkinPatientMode = function (mode) {
    walkinPatientMode = (mode === 'new') ? 'new' : 'existing';
    document.getElementById('wkModeExistingBtn')?.classList.toggle('is-active', walkinPatientMode === 'existing');
    document.getElementById('wkModeNewBtn')?.classList.toggle('is-active', walkinPatientMode === 'new');
    const exPane = document.getElementById('wkExistingPane');
    const newPane = document.getElementById('wkNewPane');
    if (exPane) exPane.hidden = (walkinPatientMode !== 'existing');
    if (newPane) newPane.hidden = (walkinPatientMode !== 'new');
    clearWalkinErrors();
    if (walkinPatientMode === 'new') {
      window.setTimeout(() => document.getElementById('walkinLastName')?.focus(), 20);
    } else {
      window.setTimeout(() => document.getElementById('wkSearchInput')?.focus(), 20);
    }
  };

  function renderWalkinSelectedPatientCard() {
    const card = document.getElementById('wkSelectedCard');
    const list = document.getElementById('wkSearchResults');
    if (!card) return;
    if (!walkinSelectedPatient) {
      card.hidden = true;
      card.innerHTML = '';
      if (list) list.hidden = false;
      return;
    }
    const p = walkinSelectedPatient;
    const meta = [
      p.username ? `@${p.username}` : null,
      p.hrn || p.patient_id,
      p.birthdate ? `DOB: ${p.birthdate}` : null,
      p.gender || null,
      p.visit_count ? `${p.visit_count} prior visit${p.visit_count > 1 ? 's' : ''}` : 'Registered profile'
    ].filter(Boolean).join(' · ');

    card.innerHTML = `
      <div>
        <div class="wk-selected-title">${escapeHtml(p.full_name || 'Patient')}</div>
        <div class="wk-selected-sub">${escapeHtml(meta)}</div>
      </div>
      <button type="button" class="btn-clean outline sm" onclick="clearSelectedWalkinPatient()">Change</button>
    `;
    card.hidden = false;
    if (list) list.hidden = true;
  }

  window.clearSelectedWalkinPatient = function () {
    walkinSelectedPatient = null;
    renderWalkinSelectedPatientCard();
    document.getElementById('wkSearchInput')?.focus();
  };

  window.selectWalkinExistingPatient = function (index) {
    const p = walkinSearchCache[index];
    if (!p) return;
    walkinSelectedPatient = p;
    setWalkinFormBanner('');
    renderWalkinSelectedPatientCard();
  };

  async function runWalkinPatientSearch(query) {
    const resultsEl = document.getElementById('wkSearchResults');
    if (!resultsEl) return;
    const q = String(query || '').trim();
    if (q.length < 2) {
      walkinSearchCache = [];
      resultsEl.innerHTML = '<div class="wk-search-empty">Type at least 2 characters to search existing patient profiles.</div>';
      return;
    }
    resultsEl.innerHTML = '<div class="wk-search-empty">Searching patient records...</div>';
    try {
      const res = await fetch(`/sdn/api/staff_walkin.php?action=search&q=${encodeURIComponent(q)}&_=${Date.now()}`).then(r => r.json());
      const rows = (res && res.success && Array.isArray(res.patients)) ? res.patients : [];
      walkinSearchCache = rows;
      if (!rows.length) {
        resultsEl.innerHTML = `
          <div class="wk-search-empty">
            <div>No existing patient matched "<strong>${escapeHtml(q)}</strong>".</div>
            <button type="button" class="btn-clean outline sm" style="margin-top:8px;" onclick="setWalkinPatientMode('new')">+ Register as New Patient</button>
          </div>
        `;
        return;
      }
      resultsEl.innerHTML = rows.map((p, idx) => {
        const meta = [
          p.username ? `@${p.username}` : null,
          p.birthdate ? `DOB: ${p.birthdate}` : null,
          p.gender || null,
          p.contact_number || null,
          p.visit_count ? `${p.visit_count} visit${p.visit_count > 1 ? 's' : ''}` : null
        ].filter(Boolean).join(' · ');
        return `
          <div class="wk-search-row">
            <div class="wk-search-info">
              <div class="wk-search-name">${escapeHtml(p.full_name || 'Patient')}</div>
              <div class="wk-search-meta">${escapeHtml(meta || p.patient_id)}</div>
            </div>
            <button type="button" class="btn-clean outline sm" onclick="selectWalkinExistingPatient(${idx})">Select</button>
          </div>
        `;
      }).join('');
    } catch (e) {
      resultsEl.innerHTML = '<div class="wk-search-empty" style="color:#b91c1c;">Could not search records. Check connection.</div>';
    }
  }

  function renderWalkinQuotaAndDuplicate() {
    const qCard = document.getElementById('wkQuotaCard');
    const qHead = document.getElementById('wkQuotaHeadline');
    const qDetail = document.getElementById('wkQuotaDetail');
    const amEl = document.getElementById('wkAmSlotsMeta');
    const pmEl = document.getElementById('wkPmSlotsMeta');
    const amBtn = document.getElementById('wkBlockMorning');
    const pmBtn = document.getElementById('wkBlockAfternoon');
    const dupEl = document.getElementById('wkDuplicateAlert');

    if (amBtn) amBtn.classList.toggle('is-selected', walkinTimeBlock === 'morning');
    if (pmBtn) pmBtn.classList.toggle('is-selected', walkinTimeBlock === 'afternoon');

    if (walkinQuotaLoading) {
      if (qHead) qHead.textContent = 'Checking slot allocation...';
      if (qDetail) qDetail.textContent = '';
      if (qCard) qCard.className = 'wk-quota-card';
      if (dupEl) dupEl.hidden = true;
      renderWalkinStepUI();
      return;
    }

    if (walkinQuotaState) {
      const q = walkinQuotaState;
      if (amEl) amEl.textContent = q.am_remaining > 0 ? `${q.am_remaining} of ${q.am_cap} slots left` : `Full (${q.am_used}/${q.am_cap})`;
      if (pmEl) pmEl.textContent = q.pm_remaining > 0 ? `${q.pm_remaining} of ${q.pm_cap} slots left` : `Full (${q.pm_used}/${q.pm_cap})`;
      if (amBtn) amBtn.classList.toggle('is-full', q.am_remaining <= 0);
      if (pmBtn) pmBtn.classList.toggle('is-full', q.pm_remaining <= 0);

      if (qCard) {
        qCard.className = 'wk-quota-card' + (q.is_full ? ' is-full' : (q.block_remaining <= 3 ? ' is-low' : ''));
      }
      if (qHead) {
        qHead.textContent = q.is_full
          ? `Walk-in / Daily Allocation Full (${q.block_used}/${q.block_cap} used)`
          : `${q.block_remaining} of ${q.block_cap} slots remaining for selected block`;
      }
      if (qDetail) {
        qDetail.textContent = `Daily total: ${q.daily_used}/${q.daily_cap} (${q.online_used} online, ${q.walkin_used} walk-in)`;
      }
    } else {
      if (amEl) amEl.textContent = 'Slot count unavailable';
      if (pmEl) pmEl.textContent = 'Slot count unavailable';
      if (qHead) qHead.textContent = 'Unable to load slot allocation';
      if (qDetail) qDetail.textContent = 'Check your connection or change department to retry.';
    }

    if (dupEl) {
      if (walkinDuplicateState) {
        const d = walkinDuplicateState;
        const ref = d.reference_no || d.patient_id || '';
        const slot = d.preferred_time_slot || formatTime12(d.scheduled_time) || 'Today';
        const statusLbl = String(d.status || '').replace(/_/g, ' ');
        dupEl.innerHTML = `
          <div class="wk-dup-alert-head">
            <span>Duplicate Same-Day Booking Blocked</span>
            <span>${escapeHtml(ref)}</span>
          </div>
          <div>This patient already has an active <strong>${escapeHtml(d.department || '')}</strong> appointment today (${escapeHtml(slot)}, status: <strong>${escapeHtml(statusLbl)}</strong>). Locate the existing entry in the queue instead of creating a duplicate.</div>
          <div>
            <button type="button" class="btn-clean outline sm" onclick="locateDuplicateInQueue('${escapeHtml(ref)}')">Locate Existing Booking in Queue</button>
          </div>
        `;
        dupEl.hidden = false;
      } else {
        dupEl.hidden = true;
        dupEl.innerHTML = '';
      }
    }
    renderWalkinStepUI();
  }

  window.locateDuplicateInQueue = function (refCode) {
    const isWalkinDup = Boolean(walkinDuplicateState && (walkinDuplicateState.unscheduled_walkin == 1 || String(walkinDuplicateState.appointment_type || '').toLowerCase() === 'walk-in'));
    closeWalkinModal();
    if (isWalkinDup) {
      if (typeof switchView === 'function') switchView('walkins');
      const searchInput = document.getElementById('walkinsSearchInput');
      if (searchInput) searchInput.value = refCode || '';
      walkinSearch = refCode || '';
      walkinStatus = 'all';
      renderWalkins();
    } else {
      if (typeof switchView === 'function') switchView('consultation');
      const searchInput = document.getElementById('consultSearchInput');
      if (searchInput) searchInput.value = refCode || '';
      consultSearch = refCode || '';
      consultStatus = 'all';
      renderConsultations();
    }
    showToast(`Filtered queue to ${refCode}.`);
  };

  const walkinQuotaCache = new Map();
  const WALKIN_QUOTA_CACHE_TTL_MS = 20000;
  let walkinQuotaAbortCtrl = null;

  function applyWalkinBlockToQuota(baseQuota, blockKey) {
    if (!baseQuota) return null;
    const isAm = blockKey !== 'afternoon';
    const blockCap = isAm ? baseQuota.am_cap : baseQuota.pm_cap;
    const blockUsed = isAm ? baseQuota.am_used : baseQuota.pm_used;
    const blockRem = isAm ? baseQuota.am_remaining : baseQuota.pm_remaining;
    return {
      ...baseQuota,
      block_key: isAm ? 'morning' : 'afternoon',
      block_cap: blockCap,
      block_used: blockUsed,
      block_remaining: blockRem,
      is_full: baseQuota.daily_remaining <= 0 || blockRem <= 0
    };
  }

  async function prefetchWalkinQuota(deptOverride) {
    const dept = deptOverride || document.getElementById('walkinDepartment')?.value || canonicalWalkinDept(window.STAFF_DEPT);
    try {
      const params = new URLSearchParams({ action: 'quota', department: dept, time_block: walkinTimeBlock });
      const res = await fetch(`/sdn/api/staff_walkin.php?${params.toString()}`, { credentials: 'same-origin' }).then(r => r.json());
      if (res && res.success && res.quota) {
        walkinQuotaCache.set(dept, { ts: Date.now(), quota: res.quota, today: res.today || '' });
        if (walkinModal && walkinModal.classList.contains('open') && walkinStep === 2 && !walkinQuotaState) {
          const curDept = document.getElementById('walkinDepartment')?.value || canonicalWalkinDept(window.STAFF_DEPT);
          if (curDept === dept) {
            walkinQuotaState = applyWalkinBlockToQuota(res.quota, walkinTimeBlock);
            walkinQuotaLoading = false;
            setWalkinFormBanner('');
            renderWalkinQuotaAndDuplicate();
          }
        }
      }
    } catch (_) { /* silent background prefetch */ }
  }

  async function refreshWalkinQuotaCheck() {
    const dept = document.getElementById('walkinDepartment')?.value || canonicalWalkinDept(window.STAFF_DEPT);
    const summary = getWalkinCurrentPatientSummary();
    setWalkinFormBanner('');

    // Paint cached quota instantly while verifying duplicate/live count in background
    const cached = walkinQuotaCache.get(dept);
    const hasFreshCache = Boolean(cached && (Date.now() - cached.ts) < WALKIN_QUOTA_CACHE_TTL_MS);
    if (cached && cached.quota) {
      walkinQuotaState = applyWalkinBlockToQuota(cached.quota, walkinTimeBlock);
      const lockEl = document.getElementById('wkLockedDateText');
      if (lockEl && cached.today) {
        lockEl.textContent = `Today · ${formatPrintDate(cached.today, cached.today)}`;
      }
      walkinQuotaLoading = false;
      renderWalkinQuotaAndDuplicate();
    } else {
      walkinQuotaLoading = true;
      renderWalkinQuotaAndDuplicate();
    }

    const hasIdentity = Boolean(summary.user_id || summary.username || summary.hrn || (summary.full_name && summary.birthdate));
    if (hasFreshCache && !hasIdentity) {
      walkinDuplicateState = null;
      renderWalkinQuotaAndDuplicate();
      return;
    }

    if (walkinQuotaAbortCtrl) {
      try { walkinQuotaAbortCtrl.abort(); } catch (_) { }
    }
    walkinQuotaAbortCtrl = new AbortController();
    const myCtrl = walkinQuotaAbortCtrl;

    const params = new URLSearchParams({
      action: 'quota',
      department: dept,
      time_block: walkinTimeBlock,
      _: String(Date.now())
    });
    if (summary.user_id) params.set('user_id', String(summary.user_id));
    if (summary.username) params.set('username', summary.username);
    if (summary.hrn) params.set('hrn', summary.hrn);
    if (summary.full_name) params.set('full_name', summary.full_name);
    if (summary.birthdate) params.set('birthdate', summary.birthdate);

    try {
      const resp = await fetch(`/sdn/api/staff_walkin.php?${params.toString()}`, {
        credentials: 'same-origin',
        signal: myCtrl.signal
      });
      const res = await resp.json().catch(() => null);
      if (walkinQuotaAbortCtrl !== myCtrl) return;
      if (resp.ok && res && res.success) {
        if (res.quota) {
          walkinQuotaCache.set(dept, { ts: Date.now(), quota: res.quota, today: res.today || '' });
        }
        walkinQuotaState = applyWalkinBlockToQuota(res.quota || null, walkinTimeBlock);
        walkinDuplicateState = res.duplicate || null;
        setWalkinFormBanner('');
        const lockEl = document.getElementById('wkLockedDateText');
        if (lockEl && res.today) {
          lockEl.textContent = `Today · ${formatPrintDate(res.today, res.today)}`;
        }
      } else {
        setWalkinFormBanner((res && res.message) || 'Could not check department slot quota.');
      }
    } catch (e) {
      if (e && e.name === 'AbortError') return;
      setWalkinFormBanner('Network error checking same-day slot availability.');
    } finally {
      if (walkinQuotaAbortCtrl === myCtrl) {
        walkinQuotaLoading = false;
        renderWalkinQuotaAndDuplicate();
      }
    }
  }

  window.selectWalkinTimeBlock = function (blockKey) {
    walkinTimeBlock = (blockKey === 'afternoon') ? 'afternoon' : 'morning';
    if (walkinQuotaState) {
      walkinQuotaState = applyWalkinBlockToQuota(walkinQuotaState, walkinTimeBlock);
      renderWalkinQuotaAndDuplicate();
      return;
    }
    refreshWalkinQuotaCheck();
  };

  window.selectWalkinPriority = function (prio) {
    walkinPriority = prio || 'Regular';
    document.querySelectorAll('#wkPriorityGroup .wk-pill-btn').forEach(btn => {
      btn.classList.toggle('is-selected', btn.dataset.priority === walkinPriority);
    });
  };

  window.selectWalkinStatus = function (st) {
    walkinTargetStatus = (st === 'arrived') ? 'arrived' : 'confirmed';
    document.querySelectorAll('#wkStatusGroup .wk-pill-btn').forEach(btn => {
      btn.classList.toggle('is-selected', btn.dataset.status === walkinTargetStatus);
    });
  };

  function populateWalkinDoctorsDropdown() {
    const sel = document.getElementById('walkinDoctor');
    if (!sel) return;
    const dept = document.getElementById('walkinDepartment')?.value || canonicalWalkinDept(window.STAFF_DEPT);
    const deptKey = normalizeSchedDept(dept);
    const matched = (allDoctors || []).filter(d => normalizeSchedDept(d.department) === deptKey);
    const pool = matched.length ? matched : (allDoctors || []);
    const prev = sel.value;

    const sorted = [...pool].sort((a, b) => {
      const aIn = isDocAvailable(a.status) ? 0 : 1;
      const bIn = isDocAvailable(b.status) ? 0 : 1;
      return aIn - bIn || String(a.name || '').localeCompare(String(b.name || ''));
    });

    sel.innerHTML = '<option value="">Select attending physician</option>' + sorted.map(d => {
      const cleanName = String(d.name || '').trim();
      const displayName = cleanName.startsWith('Dr.') ? cleanName : `Dr. ${cleanName}`;
      const avail = isDocAvailable(d.status) ? 'Available' : 'Out';
      const load = getDoctorTodayLoad(cleanName);
      return `<option value="${escapeHtml(displayName)}">${escapeHtml(displayName)} (${avail} · ${load} today)</option>`;
    }).join('');

    if (prev && Array.from(sel.options).some(o => o.value === prev)) {
      sel.value = prev;
    } else if (sorted.length) {
      const firstAvail = sorted.find(d => isDocAvailable(d.status)) || sorted[0];
      if (firstAvail) {
        const cleanName = String(firstAvail.name || '').trim();
        sel.value = cleanName.startsWith('Dr.') ? cleanName : `Dr. ${cleanName}`;
      }
    }
  }

  function validateWalkinStep1() {
    clearWalkinErrors();
    if (walkinPatientMode === 'existing') {
      if (!walkinSelectedPatient) {
        setWalkinFormBanner('Search and select an existing patient profile, or switch to "+ Register New Patient".');
        document.getElementById('wkSearchInput')?.focus();
        return false;
      }
      return true;
    }
    const lastName = (document.getElementById('walkinLastName')?.value || '').trim();
    const firstName = (document.getElementById('walkinFirstName')?.value || '').trim();
    const birthdate = (document.getElementById('walkinBirthdate')?.value || '').trim();
    const gender = document.getElementById('walkinGender')?.value || '';
    const phoneDigits = walkinDigits(document.getElementById('walkinContact')?.value || '');
    const address = (document.getElementById('walkinAddress')?.value || '').trim();
    const todayStr = getManilaTodayStr();

    const problems = [];
    if (!lastName) { setWalkinFieldError('walkinLastName', 'Enter surname.'); problems.push('walkinLastName'); }
    if (!firstName) { setWalkinFieldError('walkinFirstName', 'Enter first name.'); problems.push('walkinFirstName'); }
    const exactAge = getWalkinExactAge(birthdate);
    if (!birthdate || birthdate > todayStr || exactAge === null) { setWalkinFieldError('walkinBirthdate', 'Enter a valid birth date.'); problems.push('walkinBirthdate'); }
    if (!gender) { setWalkinFieldError('walkinGender', 'Select sex.'); problems.push('walkinGender'); }
    if (exactAge !== null && exactAge < 18) {
      updateWalkinGuardianVisibility();
      const guardianName = (document.getElementById('walkinGuardianName')?.value || '').trim();
      const guardianRel = (document.getElementById('walkinGuardianRelationship')?.value || '').trim();
      if (!guardianName) { setWalkinFieldError('walkinGuardianName', 'Enter parent or legal guardian full name.'); problems.push('walkinGuardianName'); }
      if (!guardianRel) { setWalkinFieldError('walkinGuardianRelationship', 'Select relationship to patient.'); problems.push('walkinGuardianRelationship'); }
    }
    if (phoneDigits.length !== 10) { setWalkinFieldError('walkinContact', 'Enter all 10 digits after +63.'); problems.push('walkinContact'); }
    if (!address) { setWalkinFieldError('walkinAddress', 'Enter home address.'); problems.push('walkinAddress'); }

    if (problems.length) {
      setWalkinFormBanner('Complete all required demographics before continuing.');
      document.getElementById(problems[0])?.focus();
      return false;
    }
    return true;
  }

  function enterWalkinStep2() {
    const summary = getWalkinCurrentPatientSummary();
    const strip = document.getElementById('wkStep2PatientSummary');
    if (strip) {
      const guardianNote = summary.guardian_name
        ? ` · Guardian: ${escapeHtml(summary.guardian_name)}${summary.guardian_relationship ? ` (${escapeHtml(summary.guardian_relationship)})` : ''}`
        : '';
      strip.innerHTML = `
        <span><strong>${escapeHtml(summary.full_name)}</strong>${summary.birthdate ? ` · DOB ${escapeHtml(summary.birthdate)}` : ''}${summary.gender ? ` · ${escapeHtml(summary.gender)}` : ''}${guardianNote}</span>
        <span class="aq-tag is-walkin">${escapeHtml(summary.tag)}</span>
      `;
    }
    const lockEl = document.getElementById('wkLockedDateText');
    const todayStr = getManilaTodayStr();
    if (lockEl) lockEl.textContent = `Today · ${formatPrintDate(todayStr, todayStr)}`;
    walkinStep = 2;
    renderWalkinStepUI();
    refreshWalkinQuotaCheck();
  }

  function enterWalkinStep3() {
    const summary = getWalkinCurrentPatientSummary();
    const dept = document.getElementById('walkinDepartment')?.value || 'General Medical';
    const blockLbl = walkinTimeBlock === 'afternoon' ? 'Afternoon (1:00 PM - 5:00 PM)' : 'Morning (8:00 AM - 12:00 PM)';
    const strip = document.getElementById('wkStep3Summary');
    if (strip) {
      strip.innerHTML = `
        <span><strong>${escapeHtml(summary.full_name)}</strong> · ${escapeHtml(dept)} · Today (${escapeHtml(blockLbl)})</span>
        <span class="aq-tag is-walkin">Walk-in</span>
      `;
    }
    populateWalkinDoctorsDropdown();
    walkinStep = 3;
    renderWalkinStepUI();
    window.setTimeout(() => document.getElementById('walkinComplaint')?.focus(), 20);
  }

  window.handleWalkinBackAction = function () {
    if (walkinSubmitting) return;
    clearWalkinErrors();
    if (walkinStep === 1) {
      closeWalkinModal();
      return;
    }
    walkinStep -= 1;
    renderWalkinStepUI();
  };

  window.handleWalkinPrimaryAction = function () {
    if (walkinSubmitting) return;
    if (walkinStep === 1) {
      if (!validateWalkinStep1()) return;
      enterWalkinStep2();
      return;
    }
    if (walkinStep === 2) {
      if (walkinQuotaLoading) return;
      if (walkinDuplicateState) {
        setWalkinFormBanner('Cannot proceed: patient already has an active appointment in this department today.');
        return;
      }
      if (walkinQuotaState && walkinQuotaState.is_full) {
        setWalkinFormBanner('Cannot proceed: selected department time block is already full for today.');
        return;
      }
      clearWalkinErrors();
      enterWalkinStep3();
      return;
    }
    submitWalkinPatient();
  };

  function bindWalkinInputs() {
    const searchInput = document.getElementById('wkSearchInput');
    if (searchInput) {
      searchInput.addEventListener('input', () => {
        clearTimeout(walkinSearchTimer);
        walkinSearchTimer = setTimeout(() => runWalkinPatientSearch(searchInput.value), 220);
      });
    }

    const deptSel = document.getElementById('walkinDepartment');
    if (deptSel) {
      deptSel.addEventListener('change', () => {
        if (walkinStep === 2) refreshWalkinQuotaCheck();
      });
    }

    const last = document.getElementById('walkinLastName');
    const first = document.getElementById('walkinFirstName');
    const mi = document.getElementById('walkinMiddleInitial');
    const phone = document.getElementById('walkinContact');
    [last, first].forEach((el) => {
      if (!el) return;
      el.addEventListener('input', () => {
        if (el.getAttribute('aria-invalid') === 'true' && el.value.trim()) setWalkinFieldError(el.id, '');
        refreshWalkinNamePreview();
      });
    });
    if (mi) {
      mi.addEventListener('input', () => {
        mi.value = mi.value.replace(/[^A-Za-z]/g, '').slice(0, 2).toUpperCase();
        refreshWalkinNamePreview();
      });
    }
    if (phone) {
      phone.addEventListener('input', () => {
        const digits = walkinDigits(phone.value);
        phone.value = formatWalkinPhone(digits);
        if (phone.getAttribute('aria-invalid') === 'true' && digits.length === 10) setWalkinFieldError('walkinContact', '');
      });
    }
    ['walkinBirthdate', 'walkinGender', 'walkinGuardianName', 'walkinGuardianRelationship', 'walkinAddress', 'walkinDoctor', 'walkinComplaint'].forEach((id) => {
      const el = document.getElementById(id);
      if (!el) return;
      el.addEventListener('input', () => {
        if (el.getAttribute('aria-invalid') === 'true' && String(el.value || '').trim()) setWalkinFieldError(id, '');
        if (id === 'walkinBirthdate') updateWalkinGuardianVisibility();
      });
      el.addEventListener('change', () => {
        if (el.getAttribute('aria-invalid') === 'true' && String(el.value || '').trim()) setWalkinFieldError(id, '');
        if (id === 'walkinBirthdate') updateWalkinGuardianVisibility();
      });
    });
  }
  bindWalkinInputs();

  window.openWalkinModal = function (prefill) {
    if (!walkinModal) return;
    walkinReturnFocus = document.activeElement;
    document.getElementById('walkinForm')?.reset();
    clearWalkinErrors();

    walkinStep = 1;
    walkinSelectedPatient = null;
    walkinSearchCache = [];
    walkinQuotaState = null;
    walkinDuplicateState = null;
    walkinQuotaLoading = false;

    const nowHr = new Date().getHours();
    walkinTimeBlock = nowHr >= 12 ? 'afternoon' : 'morning';
    selectWalkinPriority('Regular');
    selectWalkinStatus('confirmed');

    const deptSel = document.getElementById('walkinDepartment');
    const initialDept = canonicalWalkinDept((prefill && prefill.department) || window.STAFF_DEPT);
    if (deptSel) deptSel.value = initialDept;
    prefetchWalkinQuota(initialDept);

    const searchInput = document.getElementById('wkSearchInput');
    if (searchInput) searchInput.value = '';
    const resultsEl = document.getElementById('wkSearchResults');
    if (resultsEl) resultsEl.innerHTML = '<div class="wk-search-empty">Type at least 2 characters to search existing patient profiles.</div>';
    renderWalkinSelectedPatientCard();

    if (prefill && typeof prefill === 'object') {
      const setVal = (id, val) => {
        const el = document.getElementById(id);
        if (el && val != null && String(val).trim() !== '') el.value = String(val).trim();
      };
      setVal('walkinLastName', prefill.last_name);
      setVal('walkinFirstName', prefill.first_name);
      setVal('walkinMiddleInitial', prefill.middle_initial);
      setVal('walkinGender', prefill.gender);
      setVal('walkinBirthdate', prefill.birthdate);
      if (prefill.contact_number) {
        const digits = walkinDigits(prefill.contact_number);
        setVal('walkinContact', formatWalkinPhone(digits));
      }
      setVal('walkinAddress', prefill.address);
      setVal('walkinComplaint', prefill.chief_complaints);
      refreshWalkinNamePreview();
      updateWalkinGuardianVisibility();

      const fullQuery = [prefill.first_name, prefill.last_name].filter(Boolean).join(' ').trim();
      if (fullQuery.length >= 2) {
        setWalkinPatientMode('existing');
        if (searchInput) searchInput.value = fullQuery;
        runWalkinPatientSearch(fullQuery);
      } else {
        setWalkinPatientMode('new');
      }
    } else {
      refreshWalkinNamePreview();
      updateWalkinGuardianVisibility();
      setWalkinPatientMode('existing');
    }

    renderWalkinStepUI();
    walkinModal.classList.add('open');
  };

  window.closeWalkinModal = function () {
    if (walkinSubmitting) return;
    walkinModal?.classList.remove('open');
    if (walkinReturnFocus && typeof walkinReturnFocus.focus === 'function') {
      walkinReturnFocus.focus();
    }
  };

  window.openWalkinSlipModal = function (slip) {
    if (!walkinSlipModal || !slip) return;
    activeWalkinSlip = slip;
    const body = document.getElementById('wkSlipContent');
    if (body) {
      const prio = slip.priority_category || 'Regular';
      const isPrio = prio.toLowerCase() !== 'regular';
      const statusLabel = (slip.status === 'arrived' || slip.status === 'in_clinic') ? 'In Clinic' : 'Confirmed';
      const dateDisp = formatPrintDate(slip.appointment_date, slip.appointment_date || getManilaTodayStr());

      body.innerHTML = `
        <div class="wk-slip-card">
          <div class="wk-slip-banner">
            <div>
              <div class="wk-slip-qlabel">OPD Queue Tag</div>
              <div class="wk-slip-qnum">${escapeHtml(slip.queue_number || slip.reference_no || 'WALK-IN')}</div>
            </div>
            <div class="wk-slip-ref">${escapeHtml(slip.reference_no || slip.patient_id)}</div>
          </div>
          <div class="wk-slip-badges">
            <span class="aq-tag is-walkin">Walk-in</span>
            ${isPrio ? `<span class="aq-tag is-priority">Priority: ${escapeHtml(prio)}</span>` : '<span class="aq-tag is-online">Regular Lane</span>'}
            <span class="aq-tag is-online">${escapeHtml(statusLabel)}</span>
          </div>
          <div class="wk-slip-grid">
            <div class="wk-slip-field is-full">
              <span class="wk-slip-k">Patient Name</span>
              <span class="wk-slip-v">${escapeHtml(slip.patient_name || 'Patient')}</span>
            </div>
            <div class="wk-slip-field">
              <span class="wk-slip-k">Department</span>
              <span class="wk-slip-v">${escapeHtml(slip.department || 'General Medical')}</span>
            </div>
            <div class="wk-slip-field">
              <span class="wk-slip-k">Visit Date</span>
              <span class="wk-slip-v">${escapeHtml(dateDisp)}</span>
            </div>
            <div class="wk-slip-field">
              <span class="wk-slip-k">Time Block</span>
              <span class="wk-slip-v">${escapeHtml(slip.time_block_label || 'Morning (8:00 AM - 12:00 PM)')}</span>
            </div>
            <div class="wk-slip-field">
              <span class="wk-slip-k">Assigned Physician</span>
              <span class="wk-slip-v">${escapeHtml(slip.assigned_doctor || 'Assigned at Clinic')}</span>
            </div>
            <div class="wk-slip-field">
              <span class="wk-slip-k">Patient / HRN ID</span>
              <span class="wk-slip-v">${escapeHtml(slip.hrn || slip.patient_id || '—')}</span>
            </div>
            <div class="wk-slip-field">
              <span class="wk-slip-k">Encoded At</span>
              <span class="wk-slip-v">${escapeHtml(slip.admitted_at || 'Today')}</span>
            </div>
          </div>
          ${slip.generated_username ? `
            <div class="wk-slip-account-box">
              <strong>Online Portal Account Created:</strong> System username <code>${escapeHtml(slip.generated_username)}</code> has been assigned so the patient can book online appointments in the future.
            </div>
          ` : ''}
        </div>
      `;
    }
    walkinSlipModal.classList.add('open');
  };

  window.closeWalkinSlipModal = function () {
    walkinSlipModal?.classList.remove('open');
  };

  window.openWalkinSlipForRecord = function (patientId) {
    const p = allPatients.find(x => x.patient_id === patientId);
    if (!p) return;
    const dept = formatDeptLabel(p.department);
    const slot = p.preferred_time_slot || formatTime12(p.scheduled_time) || 'Morning (8:00 AM - 12:00 PM)';
    const deptPref = dept === 'Psychiatry' ? 'PSY' : (dept === 'Neurology' ? 'NEU' : 'GM');
    const blkPref = slot.toLowerCase().includes('afternoon') ? 'PM' : 'AM';
    openWalkinSlipModal({
      patient_id: p.patient_id,
      reference_no: p.reference_no || p.patient_id,
      queue_number: `${deptPref}-${blkPref}-${String(p.id || '001').padStart(3, '0')}`,
      hrn: p.hrn || p.patient_id,
      patient_name: p.full_name,
      department: dept,
      appointment_date: p.appointment_date || getManilaTodayStr(),
      time_block_label: slot,
      assigned_doctor: p.assigned_doctor || 'Unassigned',
      priority_category: p.priority_category || 'Regular',
      status: (p.status || 'confirmed').toLowerCase(),
      admitted_at: p.created_at || 'Today'
    });
  };

  window.printWalkinQueueSlip = function () {
    if (!activeWalkinSlip) return;
    const s = activeWalkinSlip;
    const dateDisp = formatPrintDate(s.appointment_date, s.appointment_date || getManilaTodayStr());
    const prio = s.priority_category || 'Regular';
    const statusLabel = (s.status === 'arrived' || s.status === 'in_clinic') ? 'In Clinic' : 'Confirmed';
    const html = buildOfficialDocShell({
      title: `Queue Slip - ${s.reference_no || s.patient_id}`,
      banner: 'OUTPATIENT WALK-IN QUEUE CLAIM SLIP',
      formCode: 'MMWGH-OPU-WQ-05',
      bodyHtml: `
        <table class="hosp-table">
          <tbody>
            <tr>
              <td style="width:50%;"><span class="f-lbl">Queue Number</span><span class="f-val is-id" style="font-size:18px;">${escapeHtml(s.queue_number || 'WALK-IN')}</span></td>
              <td style="width:50%;"><span class="f-lbl">Reference Number</span><span class="f-val is-id" style="font-size:14px;">${escapeHtml(s.reference_no || s.patient_id)}</span></td>
            </tr>
            <tr>
              <td><span class="f-lbl">Patient Name</span><span class="f-val is-strong">${escapeHtml(s.patient_name || '')}</span></td>
              <td><span class="f-lbl">Department / Clinic</span><span class="f-val">${escapeHtml(s.department || '')}</span></td>
            </tr>
            <tr>
              <td><span class="f-lbl">Visit Date &amp; Time Block</span><span class="f-val">${escapeHtml(dateDisp)} · ${escapeHtml(s.time_block_label || '')}</span></td>
              <td><span class="f-lbl">Priority / Queue Status</span><span class="f-val">Walk-in · ${escapeHtml(prio)} (${escapeHtml(statusLabel)})</span></td>
            </tr>
            <tr>
              <td><span class="f-lbl">Attending Physician</span><span class="f-val">${escapeHtml(s.assigned_doctor || '')}</span></td>
              <td><span class="f-lbl">Issued Timestamp</span><span class="f-val">${escapeHtml(s.admitted_at || dateDisp)}</span></td>
            </tr>
            ${s.generated_username ? `<tr><td colspan="2"><span class="f-lbl">Online Booking Username</span><span class="f-val is-id">${escapeHtml(s.generated_username)}</span></td></tr>` : ''}
          </tbody>
        </table>
        <div class="doc-disclaimer">
          <strong>INSTRUCTIONS:</strong> Please present this slip at the MMWGH Outpatient Clinic Nurse Station and wait for your queue number to be called.
        </div>
      `,
      signatureHtml: `
        <div class="sig-wrap">
          <div class="sig-box">
            <div class="sig-space"></div>
            <div class="sig-line">${escapeHtml(s.assigned_doctor || 'Attending Physician')}</div>
            <div class="sig-sub">Outpatient Triage &middot; ${escapeHtml(s.department || 'MMWGH')}</div>
          </div>
        </div>`
    });
    openPrintWindow(html);
  };

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      if (walkinSlipModal && walkinSlipModal.classList.contains('open')) {
        closeWalkinSlipModal();
      } else if (walkinModal && walkinModal.classList.contains('open')) {
        closeWalkinModal();
      }
    }
  });

  window.submitWalkinPatient = async function () {
    if (walkinSubmitting) return;
    clearWalkinErrors();

    const assignedDoctor = (document.getElementById('walkinDoctor')?.value || '').trim();
    const complaint = (document.getElementById('walkinComplaint')?.value || '').trim();
    const problems = [];
    if (!assignedDoctor) {
      setWalkinFieldError('walkinDoctor', 'Select an attending physician.');
      problems.push('walkinDoctor');
    }
    if (!complaint) {
      setWalkinFieldError('walkinComplaint', 'Enter the chief complaint.');
      problems.push('walkinComplaint');
    }
    if (problems.length) {
      setWalkinFormBanner('Assign an attending physician and enter the chief complaint to confirm.');
      document.getElementById(problems[0])?.focus();
      return;
    }

    const dept = document.getElementById('walkinDepartment')?.value || canonicalWalkinDept(window.STAFF_DEPT);
    const payload = {
      action: 'admit',
      mode: walkinPatientMode,
      department: dept,
      time_block: walkinTimeBlock,
      priority_category: walkinPriority,
      assigned_doctor: assignedDoctor,
      status: walkinTargetStatus,
      chief_complaints: complaint
    };

    if (walkinPatientMode === 'existing' && walkinSelectedPatient) {
      payload.existing_patient_id = walkinSelectedPatient.patient_id;
    } else {
      const phoneDigits = walkinDigits(document.getElementById('walkinContact')?.value || '');
      payload.first_name = (document.getElementById('walkinFirstName')?.value || '').replace(/\s+/g, ' ').trim();
      payload.last_name = (document.getElementById('walkinLastName')?.value || '').replace(/\s+/g, ' ').trim();
      payload.middle_initial = (document.getElementById('walkinMiddleInitial')?.value || '').replace(/[^A-Za-z]/g, '').slice(0, 2).toUpperCase();
      payload.gender = document.getElementById('walkinGender')?.value || '';
      payload.birthdate = document.getElementById('walkinBirthdate')?.value || '';
      payload.contact_number = phoneDigits ? `+63${phoneDigits}` : '';
      payload.address = (document.getElementById('walkinAddress')?.value || '').trim();
      const newAge = getWalkinExactAge(payload.birthdate);
      if (newAge !== null && newAge < 18) {
        payload.guardian_name = (document.getElementById('walkinGuardianName')?.value || '').trim();
        payload.guardian_relationship = (document.getElementById('walkinGuardianRelationship')?.value || '').trim();
        payload.relationship_to_patient = payload.guardian_relationship;
      }
    }

    walkinSubmitting = true;
    renderWalkinStepUI();

    try {
      const res = await fetch('/sdn/api/staff_walkin.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      }).then(r => r.json());

      if (res && res.success) {
        showToast(res.message || 'Walk-in appointment confirmed.');
        walkinSubmitting = false;
        walkinQuotaCache.clear();
        closeWalkinModal();
        if (res.slip) openWalkinSlipModal(res.slip);
        loadData();
      } else {
        if (res && res.code === 'DUPLICATE_BOOKING' && res.duplicate) {
          walkinDuplicateState = res.duplicate;
          walkinStep = 2;
          renderWalkinQuotaAndDuplicate();
        } else if (res && res.code === 'QUOTA_FULL' && res.quota) {
          walkinQuotaState = res.quota;
          walkinStep = 2;
          renderWalkinQuotaAndDuplicate();
        }
        setWalkinFormBanner((res && res.message) || 'Could not confirm walk-in appointment.');
        showToast((res && res.message) || 'Walk-in admission blocked.', 3400, 'error');
      }
    } catch (e) {
      setWalkinFormBanner('Network error. Check your connection and try again.');
      showToast('Network error confirming walk-in.', 3200, 'error');
    } finally {
      walkinSubmitting = false;
      renderWalkinStepUI();
    }
  };

  // ── 13. Doctor Availability Modal ──
  const doctorModal = document.getElementById('doctorStatusModal');
  window.openDoctorStatusModal = async function () {
    const bodyEl = document.getElementById('doctorStatusList');
    bodyEl.innerHTML = '<div style="text-align:center; padding:1.5rem; color:#64748b;">Loading physicians...</div>';
    doctorModal.classList.add('open');

    try {
      const res = await fetch('/sdn/api/schedule.php?_=' + Date.now()).then(r => r.json());
      if (res.success && Array.isArray(res.data)) {
        const userDept = (window.STAFF_DEPT || '').toLowerCase();
        const docs = res.data.filter(d => {
          const dDept = (d.department || '').toLowerCase();
          return !userDept || dDept.includes(userDept) || userDept.includes(dDept);
        });

        if (!docs.length) {
          bodyEl.innerHTML = '<div style="text-align:center; color:#64748b;">No physicians assigned to this department.</div>';
          return;
        }

        bodyEl.innerHTML = docs.map(d => {
          const rawSt = (d.status || '').toLowerCase();
          const isIn = rawSt === 'in' || rawSt === 'in_clinic' || rawSt === 'available' || rawSt === 'on duty';
          return `
            <div style="display:flex; align-items:center; justify-content:space-between; padding:0.75rem 0; border-bottom:1px solid #f1f5f9;">
              <div>
                <div style="font-weight:650; color:#0f172a; font-size:0.9rem;">${escapeHtml(d.name)}</div>
                <div style="font-size:0.76rem; color:#64748b; margin-top:2px;">${escapeHtml(d.department || '')}</div>
              </div>
              <select class="select-filter doc-status-select ${isIn ? 'status-in' : 'status-out'}" onchange="updateDocStatus(${d.id}, this.value, this)">
                <option value="in" ${isIn ? 'selected' : ''}>IN</option>
                <option value="out" ${!isIn ? 'selected' : ''}>OUT</option>
              </select>
            </div>
          `;
        }).join('');
      }
    } catch (e) {
      bodyEl.innerHTML = '<div style="text-align:center; color:#e11d48;">Failed to load doctors.</div>';
    }
  };

  window.closeDoctorStatusModal = function () {
    doctorModal.classList.remove('open');
  };

  window.updateDocStatus = async function (docId, newStatus, selectEl) {
    const doc = (allDoctors || []).find(d => Number(d.id) === Number(docId));
    const prevStatus = doc ? String(doc.status || 'in').toLowerCase() : (newStatus === 'in' ? 'out' : 'in');
    const docLabel = doc && doc.name ? doc.name : 'Doctor';
    const statusLabel = newStatus === 'in' ? 'On Duty' : 'Off Duty';

    const applyVisual = (st) => {
      if (doc) doc.status = st;
      if (selectEl) {
        selectEl.value = st;
        selectEl.classList.toggle('status-in', st === 'in');
        selectEl.classList.toggle('status-out', st !== 'in');
      }
    };

    // Apply immediately so status pill and notification never lag behind clicks
    applyVisual(newStatus);
    showToast(`${docLabel} marked as ${statusLabel}.`, 2200, 'success');

    try {
      const res = await fetch('/sdn/api/schedule.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'set_status', doctor_id: docId, status: newStatus })
      }).then(r => r.json());

      if (res && res.success) {
        loadData();
      } else {
        applyVisual(prevStatus);
        showToast((res && res.message) || 'Could not update doctor status.', 2800, 'error');
      }
    } catch (e) {
      applyVisual(prevStatus);
      showToast('Network error updating doctor status.', 2800, 'error');
    }
  };

  // ── 14. Account Settings (Profile Photo & Password) ──
  const staffAvatarInput = document.getElementById('staffSettingsAvatarInput');
  const staffAvatarUploadBtn = document.getElementById('staffSettingsAvatarUploadBtn');
  const staffAvatarPreview = document.getElementById('staffSettingsAvatarPreview');
  const staffAvatarViewBtn = document.getElementById('staffSettingsAvatarViewBtn');
  const staffAvatarRemoveBtn = document.getElementById('staffSettingsAvatarRemoveBtn');
  const staffHeaderAvatarCircle = document.getElementById('staffHeaderAvatarCircle');
  const staffAvatarLightbox = document.getElementById('staffAvatarLightbox');
  const staffAvatarLbImg = document.getElementById('staffAvatarLbImg');
  const staffAvatarLbClose = document.getElementById('staffAvatarLbClose');
  let currentStaffPhotoUrl = staffAvatarPreview?.dataset?.photoUrl || '';
  let staffAvatarBusy = false;
  let avatarLbReturnFocus = null;

  function getStaffInitials() {
    const nameVal = (document.getElementById('settingsFullName')?.value || 'ST').trim();
    return nameVal.split(/\s+/).slice(0, 2).map(p => p[0]?.toUpperCase() || '').join('') || 'ST';
  }

  function syncStaffAvatarUI(photoUrl) {
    currentStaffPhotoUrl = photoUrl || '';
    const nameVal = (document.getElementById('settingsFullName')?.value || 'Staff').trim();
    const initials = getStaffInitials();

    if (staffAvatarPreview) {
      staffAvatarPreview.dataset.photoUrl = currentStaffPhotoUrl;
      staffAvatarPreview.classList.toggle('has-photo', Boolean(currentStaffPhotoUrl));
      staffAvatarPreview.setAttribute('aria-label', currentStaffPhotoUrl ? 'View profile photo' : 'Profile avatar');
      staffAvatarPreview.title = currentStaffPhotoUrl ? 'Click to view photo' : '';
      const overlayHtml = '<span class="staff-avatar-zoom-overlay" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></span>';
      if (currentStaffPhotoUrl) {
        staffAvatarPreview.innerHTML = `<img src="${escapeHtml(currentStaffPhotoUrl)}" alt="${escapeHtml(nameVal)}" />${overlayHtml}`;
      } else {
        staffAvatarPreview.innerHTML = `<span class="staff-avatar-initials-text">${escapeHtml(initials)}</span>${overlayHtml}`;
      }
    }
    if (staffHeaderAvatarCircle) {
      if (currentStaffPhotoUrl) {
        staffHeaderAvatarCircle.innerHTML = `<img src="${escapeHtml(currentStaffPhotoUrl)}" alt="${escapeHtml(nameVal)}" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;" />`;
      } else {
        staffHeaderAvatarCircle.textContent = initials;
      }
    }
    if (staffAvatarViewBtn) staffAvatarViewBtn.style.display = currentStaffPhotoUrl ? 'inline-flex' : 'none';
    if (staffAvatarRemoveBtn) staffAvatarRemoveBtn.style.display = currentStaffPhotoUrl ? 'inline-flex' : 'none';
    if (!currentStaffPhotoUrl) closeStaffAvatarLightbox();
  }

  function setStaffAvatarBusy(busy) {
    staffAvatarBusy = busy;
    if (staffAvatarUploadBtn) staffAvatarUploadBtn.disabled = busy;
    if (staffAvatarRemoveBtn) staffAvatarRemoveBtn.disabled = busy;
  }

  async function compressStaffAvatar(file) {
    const MAX_BYTES = 500 * 1024;
    if (file.size <= MAX_BYTES) return file;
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

    let quality = 0.84;
    let blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
    while (blob && blob.size > MAX_BYTES && quality > 0.45) {
      quality = Math.round((quality - 0.08) * 100) / 100;
      blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
    }
    return blob || file;
  }

  function openStaffAvatarLightbox() {
    if (!currentStaffPhotoUrl || !staffAvatarLightbox || !staffAvatarLbImg) return;
    avatarLbReturnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    staffAvatarLbImg.src = currentStaffPhotoUrl;
    staffAvatarLightbox.classList.add('open');
    staffAvatarLbClose?.focus();
  }

  function closeStaffAvatarLightbox() {
    if (!staffAvatarLightbox || !staffAvatarLightbox.classList.contains('open')) return;
    staffAvatarLightbox.classList.remove('open');
    if (avatarLbReturnFocus && avatarLbReturnFocus.isConnected) {
      avatarLbReturnFocus.focus();
    }
    avatarLbReturnFocus = null;
  }

  if (staffAvatarPreview) {
    staffAvatarPreview.addEventListener('click', () => {
      if (currentStaffPhotoUrl) openStaffAvatarLightbox();
    });
  }
  if (staffAvatarViewBtn) {
    staffAvatarViewBtn.addEventListener('click', openStaffAvatarLightbox);
  }
  if (staffAvatarLbClose) {
    staffAvatarLbClose.addEventListener('click', closeStaffAvatarLightbox);
  }
  if (staffAvatarLightbox) {
    staffAvatarLightbox.addEventListener('click', (e) => {
      if (e.target === staffAvatarLightbox) closeStaffAvatarLightbox();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && staffAvatarLightbox.classList.contains('open')) {
        closeStaffAvatarLightbox();
      }
    });
  }

  if (staffAvatarInput && staffAvatarPreview) {
    staffAvatarInput.addEventListener('change', async (e) => {
      const file = e.target.files && e.target.files[0];
      if (!file || staffAvatarBusy) return;
      if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
        showToast('Please select a PNG, JPG, or WEBP image.', 2800, 'error');
        staffAvatarInput.value = '';
        return;
      }
      if (file.size > 5 * 1024 * 1024) {
        showToast('Image must be 5MB or less.', 2800, 'error');
        staffAvatarInput.value = '';
        return;
      }

      let sourceBlob = file;
      if (typeof window.openAvatarCropModal === 'function') {
        try {
          sourceBlob = await window.openAvatarCropModal(file, {
            outputSize: 512,
            maxBytes: 500 * 1024,
            title: 'Crop Profile Photo'
          });
        } catch (_) {
          showToast('Could not open this photo for cropping.', 2800, 'error');
          staffAvatarInput.value = '';
          return;
        }
        if (!sourceBlob) {
          staffAvatarInput.value = '';
          return;
        }
      }

      const prevUrl = currentStaffPhotoUrl;
      setStaffAvatarBusy(true);
      try {
        const prepared = await compressStaffAvatar(sourceBlob);
        const dataUrl = await new Promise((resolve, reject) => {
          const reader = new FileReader();
          reader.onload = () => resolve(String(reader.result || ''));
          reader.onerror = () => reject(reader.error || new Error('read failed'));
          reader.readAsDataURL(prepared);
        });
        syncStaffAvatarUI(dataUrl);

        const resp = await fetch('/sdn/api/staff.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            action: 'update_profile',
            user_id: window.STAFF_USER_ID,
            image_data: dataUrl
          })
        });
        const res = await resp.json().catch(() => ({}));
        if (resp.status === 401) {
          syncStaffAvatarUI(prevUrl);
          showToast('Your staff session has expired. Redirecting to sign in...', 2600, 'error');
          setTimeout(() => { window.location.href = '/sdn/pages/portal@admin$staff_2026.php'; }, 1400);
          return;
        }
        if (resp.ok && res.success) {
          const imgUrl = res.profile_image || res.data?.profile_image || dataUrl;
          syncStaffAvatarUI(imgUrl);
          showToast('Profile photo updated.');
        } else {
          syncStaffAvatarUI(prevUrl);
          showToast(res.message || 'Error updating profile photo.', 2800, 'error');
        }
      } catch (err) {
        syncStaffAvatarUI(prevUrl);
        showToast('Could not upload profile photo. Please try again.', 2800, 'error');
      } finally {
        staffAvatarInput.value = '';
        setStaffAvatarBusy(false);
      }
    });
  }

  if (staffAvatarRemoveBtn && staffAvatarPreview) {
    staffAvatarRemoveBtn.addEventListener('click', async () => {
      if (staffAvatarBusy) return;
      const prevUrl = currentStaffPhotoUrl;
      setStaffAvatarBusy(true);
      syncStaffAvatarUI('');
      try {
        const resp = await fetch('/sdn/api/staff.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            action: 'update_profile',
            user_id: window.STAFF_USER_ID,
            remove_image: true
          })
        });
        const res = await resp.json().catch(() => ({}));
        if (resp.status === 401) {
          syncStaffAvatarUI(prevUrl);
          showToast('Your staff session has expired. Redirecting to sign in...', 2600, 'error');
          setTimeout(() => { window.location.href = '/sdn/pages/portal@admin$staff_2026.php'; }, 1400);
          return;
        }
        if (resp.ok && res.success) {
          if (staffAvatarInput) staffAvatarInput.value = '';
          syncStaffAvatarUI('');
          showToast('Profile photo removed.');
        } else {
          syncStaffAvatarUI(prevUrl);
          showToast(res.message || 'Could not remove profile photo.', 2800, 'error');
        }
      } catch (err) {
        syncStaffAvatarUI(prevUrl);
        showToast('Network error removing profile photo.', 2800, 'error');
      } finally {
        setStaffAvatarBusy(false);
      }
    });
  }

  function evaluateStaffPasswordStrength(pw) {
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

  function isStrongStaffPassword(pw) {
    return evaluateStaffPasswordStrength(String(pw || '')).isStrong;
  }

  window.updateStaffPassPolicy = function (val) {
    const pw = String(val || '');
    const { checks, level, label } = evaluateStaffPasswordStrength(pw);
    const list = document.getElementById('staffPwPolicyList');
    if (list) {
      list.querySelectorAll('.pw-rule').forEach(el => {
        el.classList.toggle('is-met', Boolean(checks[el.dataset.rule]));
      });
    }
    const wrap = document.getElementById('staffPwStrength');
    const textEl = document.getElementById('staffPwStrengthText');
    if (wrap) wrap.dataset.level = String(level);
    if (textEl) textEl.textContent = label;
  };

  window.toggleStaffPwVisibility = function (inputId) {
    const inp = document.getElementById(inputId);
    if (!inp) return;
    inp.type = inp.type === 'password' ? 'text' : 'password';
  };

  window.openStaffChangePasswordModal = function () {
    document.getElementById('staffProfileDropdown')?.classList.remove('show');
    document.getElementById('staffProfileBtn')?.setAttribute('aria-expanded', 'false');

    const form = document.getElementById('staffChangePasswordForm');
    if (form) form.reset();
    updateStaffPassPolicy('');
    ['staffCurrentPass', 'staffNewPass', 'staffConfirmPass'].forEach(id => {
      const inp = document.getElementById(id);
      if (inp) inp.type = 'password';
    });
    const modal = document.getElementById('staffChangePasswordModal');
    if (modal) {
      modal.classList.add('open');
      document.getElementById('staffCurrentPass')?.focus();
    }
  };

  window.closeStaffChangePasswordModal = function () {
    document.getElementById('staffChangePasswordModal')?.classList.remove('open');
  };

  window.submitStaffChangePassword = async function () {
    const curEl = document.getElementById('staffCurrentPass');
    const newEl = document.getElementById('staffNewPass');
    const confEl = document.getElementById('staffConfirmPass');
    const btn = document.getElementById('btnSubmitStaffPass');
    if (!curEl || !newEl || !confEl) return;

    const current_password = curEl.value;
    const new_password = newEl.value;
    const confirm_password = confEl.value;

    if (!current_password || !new_password || !confirm_password) {
      showToast('Please fill in all password fields.', 2800, 'error');
      return;
    }
    if (!isStrongStaffPassword(new_password)) {
      showToast('Password must be 8+ chars with uppercase, lowercase, number, and symbol.', 3400, 'error');
      return;
    }
    if (new_password !== confirm_password) {
      showToast('New password and confirmation do not match.', 2800, 'error');
      return;
    }

    setButtonLoading(btn, true, 'Updating...');
    try {
      const resp = await fetch('/sdn/api/auth.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'change_password',
          current_password,
          new_password,
          confirm_password
        })
      });
      const res = await resp.json().catch(() => ({}));
      if (resp.ok && res.success) {
        closeStaffChangePasswordModal();
        showToast(res.message || 'Password updated successfully.');
      } else {
        showToast(res.message || 'Could not update password.', 3200, 'error');
      }
    } catch (e) {
      showToast('Network error updating password.', 2800, 'error');
    } finally {
      setButtonLoading(btn, false);
    }
  };

  document.getElementById('staffChangePasswordModal')?.addEventListener('click', (e) => {
    if (e.target && e.target.id === 'staffChangePasswordModal') closeStaffChangePasswordModal();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && document.getElementById('staffChangePasswordModal')?.classList.contains('open')) {
      closeStaffChangePasswordModal();
    }
  });

  // ── 14b. Patient QR ID Scanner ──
  let staffQrInstance = null;
  let staffQrScanning = false;

  const btnStartQrScan = document.getElementById('btnStartQrScan');
  const btnStopQrScan = document.getElementById('btnStopQrScan');
  const manualQrInput = document.getElementById('manualQrPatientId');
  const btnManualQrLookup = document.getElementById('btnManualQrLookup');
  const staffQrReaderEl = document.getElementById('staffQrReader');
  const staffQrStatusEl = document.getElementById('staffQrStatus');
  const staffQrResultEl = document.getElementById('staffQrResultCard');

  function setQrStatus(msg, isError) {
    if (!staffQrStatusEl) return;
    staffQrStatusEl.textContent = msg || '';
    staffQrStatusEl.style.display = msg ? 'block' : 'none';
    staffQrStatusEl.style.color = isError ? '#dc2626' : '#64748b';
  }

  let lastQrSearchMatches = [];

  function renderScannedPatientCard(p, allowBackToList = false) {
    if (!staffQrResultEl) return;
    const name = p.full_name || 'Unknown Patient';
    const pid = p.patient_id || p.id || 'N/A';
    const parts = name.trim().split(/\s+/);
    const initials = parts.length >= 2
      ? (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
      : name.slice(0, 2).toUpperCase();

    const qrPhoto = getPatientDisplayPhoto(p);
    const avatarHtml = qrPhoto
      ? `<img src="${escapeHtml(qrPhoto)}" alt="${escapeHtml(name)}" style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:2px solid #d1fae5;flex-shrink:0;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"><div style="display:none;width:72px;height:72px;border-radius:50%;background:#10b981;color:#fff;font-weight:700;font-size:22px;align-items:center;justify-content:center;flex-shrink:0;">${escapeHtml(initials)}</div>`
      : `<div style="display:flex;width:72px;height:72px;border-radius:50%;background:#10b981;color:#fff;font-weight:700;font-size:22px;align-items:center;justify-content:center;flex-shrink:0;">${escapeHtml(initials)}</div>`;

    const genderAge = [p.gender, p.age ? `${p.age} yrs old` : ''].filter(Boolean).join(', ') || '—';
    const backBtnHtml = allowBackToList && lastQrSearchMatches.length > 1
      ? `<div style="margin-bottom:12px;"><button type="button" class="btn-clean outline" id="btnQrBackToResults" style="padding:5px 10px;font-size:12px;">&larr; Back to ${lastQrSearchMatches.length} matches</button></div>`
      : '';

    staffQrResultEl.innerHTML = `
      ${backBtnHtml}
      <div style="display:flex;align-items:center;gap:16px;padding-bottom:16px;border-bottom:1px solid #e2e8f0;margin-bottom:16px;flex-wrap:wrap;">
        ${avatarHtml}
        <div style="min-width:0;flex:1;">
          <div style="font-size:18px;font-weight:700;color:#0f172a;">${escapeHtml(name)}</div>
          <div style="display:inline-block;margin-top:4px;padding:3px 10px;border-radius:999px;background:#f1f5f9;color:#334155;font-size:12px;font-weight:600;border:1px solid #e2e8f0;">Patient ID: ${escapeHtml(String(pid))}</div>
        </div>
        <div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;">
          <span style="font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:0.04em;">Latest Status</span>
          <div>${renderOverviewStatusPill(p.status || 'pending')}</div>
          ${p.department ? `<div style="font-size:12px;color:#475569;font-weight:500;">${escapeHtml(p.department)}</div>` : ''}
        </div>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px 20px;font-size:13px;">
        <div><div style="color:#64748b;font-size:11px;text-transform:uppercase;letter-spacing:0.04em;">Gender &amp; Age</div><div style="color:#0f172a;font-weight:500;margin-top:2px;">${escapeHtml(genderAge)}</div></div>
        <div><div style="color:#64748b;font-size:11px;text-transform:uppercase;letter-spacing:0.04em;">Birthdate</div><div style="color:#0f172a;font-weight:500;margin-top:2px;">${escapeHtml(p.birthdate || '—')}</div></div>
        <div><div style="color:#64748b;font-size:11px;text-transform:uppercase;letter-spacing:0.04em;">Contact Number</div><div style="color:#0f172a;font-weight:500;margin-top:2px;">${escapeHtml(p.contact_number || '—')}</div></div>
        <div><div style="color:#64748b;font-size:11px;text-transform:uppercase;letter-spacing:0.04em;">Email Address</div><div style="color:#0f172a;font-weight:500;margin-top:2px;">${escapeHtml(p.email || '—')}</div></div>
        <div style="grid-column:1 / -1;"><div style="color:#64748b;font-size:11px;text-transform:uppercase;letter-spacing:0.04em;">Home Address</div><div style="color:#0f172a;font-weight:500;margin-top:2px;">${escapeHtml(p.address || '—')}</div></div>
      </div>
      ${p.patient_id ? `<div style="margin-top:16px;padding-top:12px;border-top:1px solid #e2e8f0;display:flex;justify-content:flex-end;"><button type="button" class="btn-clean primary sm" onclick="openPatientDetailsModal('${escapeHtml(String(p.patient_id))}')">Open Patient Record</button></div>` : ''}
    `;
    staffQrResultEl.style.display = 'block';

    const backBtn = document.getElementById('btnQrBackToResults');
    if (backBtn) {
      backBtn.addEventListener('click', () => renderPatientSearchList(lastQrSearchMatches));
    }
  }

  function renderPatientSearchList(matches) {
    if (!staffQrResultEl) return;
    const rowsHtml = matches.map((p, idx) => {
      const name = p.full_name || 'Unknown Patient';
      const pid = p.patient_id || p.id || 'N/A';
      const parts = name.trim().split(/\s+/);
      const initials = parts.length >= 2
        ? (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
        : name.slice(0, 2).toUpperCase();
      const matchPhoto = getPatientDisplayPhoto(p);
      const avatarHtml = matchPhoto
        ? `<img src="${escapeHtml(matchPhoto)}" alt="${escapeHtml(name)}" style="width:40px;height:40px;border-radius:50%;object-fit:cover;border:1px solid #d1fae5;flex-shrink:0;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"><div style="display:none;width:40px;height:40px;border-radius:50%;background:#15803d;color:#fff;font-weight:700;font-size:13px;align-items:center;justify-content:center;flex-shrink:0;">${escapeHtml(initials)}</div>`
        : `<div style="display:flex;width:40px;height:40px;border-radius:50%;background:#15803d;color:#fff;font-weight:700;font-size:13px;align-items:center;justify-content:center;flex-shrink:0;">${escapeHtml(initials)}</div>`;
      const meta = [pid, p.birthdate || '', p.department || ''].filter(Boolean).join(' · ');

      return `
        <button type="button" class="qr-match-row" data-match-idx="${idx}" style="width:100%;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;background:#ffffff;text-align:left;cursor:pointer;transition:border-color 0.14s ease,background-color 0.14s ease;">
          <div style="display:flex;align-items:center;gap:12px;min-width:0;">
            ${avatarHtml}
            <div style="min-width:0;">
              <div style="font-size:14px;font-weight:600;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(name)}</div>
              <div style="font-size:12px;color:#64748b;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(meta)}</div>
            </div>
          </div>
          <div style="flex-shrink:0;">${renderOverviewStatusPill(p.status || 'pending')}</div>
        </button>
      `;
    }).join('');

    staffQrResultEl.innerHTML = `
      <div style="font-size:12px;font-weight:600;color:#475569;margin-bottom:10px;">Select a patient (${matches.length} found)</div>
      <div style="display:flex;flex-direction:column;gap:8px;max-height:320px;overflow-y:auto;">${rowsHtml}</div>
    `;
    staffQrResultEl.style.display = 'block';

    staffQrResultEl.querySelectorAll('.qr-match-row').forEach(btn => {
      btn.addEventListener('click', () => {
        const idx = parseInt(btn.getAttribute('data-match-idx'), 10);
        const chosen = matches[idx];
        if (chosen) {
          renderScannedPatientCard(chosen, true);
          setQrStatus(`Selected: ${chosen.full_name || chosen.patient_id}`, false);
        }
      });
    });
  }

  async function lookupScannedPatient(rawId) {
    const pid = String(rawId || '').trim();
    if (!pid) {
      setQrStatus('Scan a valid Patient QR code.', true);
      return;
    }
    setQrStatus(`Looking up ${pid}...`, false);
    try {
      const qRes = await fetch(`/sdn/api/patients.php?q=${encodeURIComponent(pid)}`).then(r => r.json());
      const qMatches = (qRes && qRes.success && Array.isArray(qRes.data)) ? qRes.data : [];
      if (qMatches.length > 1) {
        lastQrSearchMatches = qMatches;
        renderPatientSearchList(qMatches);
        setQrStatus(`Found ${qMatches.length} matching patients. Select one first.`, false);
        return;
      }

      const res = await fetch(`/sdn/api/patients.php?id=${encodeURIComponent(pid)}`).then(r => r.json());
      if (res && res.success && res.data) {
        lastQrSearchMatches = [res.data];
        renderScannedPatientCard(res.data, false);
        setQrStatus(`Verified: ${res.data.full_name || pid}`, false);
        showToast('Patient record loaded.');
      } else if (qMatches.length === 1) {
        lastQrSearchMatches = qMatches;
        renderScannedPatientCard(qMatches[0], false);
        setQrStatus(`Verified: ${qMatches[0].full_name || pid}`, false);
        showToast('Patient record loaded.');
      } else {
        if (staffQrResultEl) staffQrResultEl.style.display = 'none';
        setQrStatus((res && res.message) || `No patient found for ID "${pid}".`, true);
        showToast('Patient ID not found.');
      }
    } catch (e) {
      setQrStatus('Network error while looking up patient.', true);
    }
  }

  async function searchPatientsByName(rawQuery) {
    const q = String(rawQuery || '').trim();
    if (!q) {
      lastQrSearchMatches = [];
      if (staffQrResultEl) staffQrResultEl.style.display = 'none';
      setQrStatus('Enter a patient name to search.', true);
      return;
    }
    setQrStatus(`Searching for "${q}"...`, false);
    try {
      const res = await fetch(`/sdn/api/patients.php?q=${encodeURIComponent(q)}`).then(r => r.json());
      const matches = (res && res.success && Array.isArray(res.data)) ? res.data : [];
      lastQrSearchMatches = matches;

      if (matches.length === 0) {
        if (staffQrResultEl) staffQrResultEl.style.display = 'none';
        setQrStatus(`No patients found matching "${q}".`, true);
      } else if (matches.length === 1) {
        renderScannedPatientCard(matches[0], false);
        setQrStatus(`Found: ${matches[0].full_name || q}`, false);
      } else {
        renderPatientSearchList(matches);
        setQrStatus(`Found ${matches.length} patients matching "${q}".`, false);
      }
    } catch (e) {
      setQrStatus('Network error while searching patients.', true);
    }
  }

  async function stopStaffQrScanner() {
    if (!staffQrInstance || !staffQrScanning) {
      if (staffQrReaderEl) staffQrReaderEl.style.display = 'none';
      if (btnStartQrScan) btnStartQrScan.style.display = '';
      if (btnStopQrScan) btnStopQrScan.style.display = 'none';
      return;
    }
    staffQrScanning = false;
    try {
      await staffQrInstance.stop();
      staffQrInstance.clear();
    } catch (_) {
      // ignore stop errors when camera already released
    }
    if (staffQrReaderEl) staffQrReaderEl.style.display = 'none';
    if (btnStartQrScan) btnStartQrScan.style.display = '';
    if (btnStopQrScan) btnStopQrScan.style.display = 'none';
  }

  async function startStaffQrScanner() {
    if (typeof Html5Qrcode === 'undefined') {
      setQrStatus('QR scanner library failed to load. Use manual lookup.', true);
      return;
    }
    if (staffQrScanning) return;
    if (staffQrReaderEl) staffQrReaderEl.style.display = 'block';
    if (btnStartQrScan) btnStartQrScan.style.display = 'none';
    if (btnStopQrScan) btnStopQrScan.style.display = '';
    setQrStatus('Starting camera...', false);

    try {
      staffQrInstance = staffQrInstance || new Html5Qrcode('staffQrReader');
      staffQrScanning = true;
      await staffQrInstance.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 220, height: 220 } },
        async (decodedText) => {
          const scanned = String(decodedText || '').trim();
          if (!scanned) return;
          await stopStaffQrScanner();
          if (manualQrInput) manualQrInput.value = scanned;
          lookupScannedPatient(scanned);
        },
        () => { }
      );
      setQrStatus('Camera active. Point at patient QR code.', false);
    } catch (err) {
      staffQrScanning = false;
      if (staffQrReaderEl) staffQrReaderEl.style.display = 'none';
      if (btnStartQrScan) btnStartQrScan.style.display = '';
      if (btnStopQrScan) btnStopQrScan.style.display = 'none';
      setQrStatus('Unable to access camera. Check permissions or use manual lookup.', true);
    }
  }

  if (btnStartQrScan) btnStartQrScan.addEventListener('click', startStaffQrScanner);
  if (btnStopQrScan) btnStopQrScan.addEventListener('click', () => {
    stopStaffQrScanner();
    setQrStatus('Camera stopped.', false);
  });
  if (btnManualQrLookup) btnManualQrLookup.addEventListener('click', () => {
    searchPatientsByName(manualQrInput ? manualQrInput.value : '');
  });
  if (manualQrInput) {
    let qrSearchTimer = null;
    manualQrInput.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        clearTimeout(qrSearchTimer);
        searchPatientsByName(manualQrInput.value);
      }
    });
    manualQrInput.addEventListener('input', () => {
      clearTimeout(qrSearchTimer);
      const val = manualQrInput.value.trim();
      if (!val) {
        lastQrSearchMatches = [];
        if (staffQrResultEl) staffQrResultEl.style.display = 'none';
        setQrStatus('', false);
        return;
      }
      if (val.length >= 2) {
        qrSearchTimer = setTimeout(() => searchPatientsByName(val), 250);
      }
    });
  }

  // ── 15. Formatted Spreadsheet Export (Bold Headers & Proper Column Alignment) ──
  window.exportRecordsCSV = function () {
    if (!allPatients.length) {
      showToast('No records to export.');
      return;
    }

    const formatExportStatus = (raw) => {
      const s = String(raw || '').toLowerCase().trim();
      if (inApprovalStatus(s)) return 'For Approval';
      if (isConfirmedStatus(s)) return 'Confirmed';
      if (s === 'arrived') return 'Checked In';
      if (s === 'ongoing') return 'In Consultation';
      if (s === 'completed') return 'Completed';
      if (s === 'transferred') return 'Transferred';
      if (s === 'no-show') return 'No-Show';
      if (s === 'rejected') return 'Declined';
      if (s === 'cancelled' || s === 'cancelled_by_patient') return 'Cancelled';
      return s ? s.replace(/[_-]+/g, ' ').replace(/\b\w/g, c => c.toUpperCase()) : 'Pending';
    };

    const todayStr = getManilaTodayStr();
    const deptLabel = formatDeptLabel(window.STAFF_DEPT || 'General Medical');
    const generatedAt = new Date().toLocaleString('en-US', {
      month: 'short', day: '2-digit', year: 'numeric', hour: 'numeric', minute: '2-digit'
    });

    const columns = [
      { label: 'Patient ID', align: 'Center', minWidth: 105, maxWidth: 140 },
      { label: 'Reference No.', align: 'Center', minWidth: 112, maxWidth: 145 },
      { label: 'Full Name', align: 'Left', minWidth: 150, maxWidth: 230 },
      { label: 'Gender', align: 'Center', minWidth: 74, maxWidth: 96 },
      { label: 'Contact Number', align: 'Center', minWidth: 122, maxWidth: 155 },
      { label: 'Department', align: 'Left', minWidth: 124, maxWidth: 175 },
      { label: 'Visit Date', align: 'Center', minWidth: 108, maxWidth: 140 },
      { label: 'Time / Slot', align: 'Center', minWidth: 145, maxWidth: 210 },
      { label: 'Attending Physician', align: 'Left', minWidth: 155, maxWidth: 230 },
      { label: 'Status', align: 'Center', minWidth: 108, maxWidth: 140 }
    ];

    const rowsToExport = allPatients.filter(p => {
      if (recordsDateFrom || recordsDateTo) {
        const dStr = String(p.appointment_date || p.created_at || '').split(' ')[0];
        if (!/^\d{4}-\d{2}-\d{2}$/.test(dStr)) return false;
        if (recordsDateFrom && dStr < recordsDateFrom) return false;
        if (recordsDateTo && dStr > recordsDateTo) return false;
      }
      return true;
    });

    if (!rowsToExport.length) {
      showToast('No records match the selected date filter.');
      return;
    }

    const rows = rowsToExport.map(p => {
      const isInq = isInquiryRecord(p);
      const rawDate = p.appointment_date || String(p.created_at || '').split(' ')[0];
      const dateFmt = rawDate ? formatPrintDate(rawDate, rawDate) : '—';
      const timeFmt = isInq
        ? 'Inquiry Only'
        : (p.preferred_time_slot || (p.scheduled_time ? formatTime12(p.scheduled_time) : '8:00 AM'));
      const rawDoc = String(p.assigned_doctor || '').trim();
      const docFmt = isInq
        ? 'General Inquiry'
        : (rawDoc && rawDoc !== 'None' ? (rawDoc.startsWith('Dr.') ? rawDoc : `Dr. ${rawDoc}`) : 'Unassigned');

      return [
        p.patient_id || '—',
        p.reference_no || p.patient_id || '—',
        p.full_name || 'Patient',
        p.gender || '—',
        p.contact_number || '—',
        formatDeptLabel(p.department),
        dateFmt,
        timeFmt,
        docFmt,
        formatExportStatus(p.status)
      ];
    });

    const dateRangeMeta = (recordsDateFrom || recordsDateTo)
      ? `   |   Date Filter: ${recordsDateFrom || 'Any'} to ${recordsDateTo || 'Any'}`
      : '';

    if (window.MMWGHSpreadsheetExport) {
      window.MMWGHSpreadsheetExport.download(`mmwgh_records_${todayStr}.xls`, {
        sheetName: 'Patient Records',
        title: 'OUTPATIENT DEPARTMENT — PATIENT RECORDS',
        metaLines: [`Department: ${deptLabel}${dateRangeMeta}   |   Total Records: ${rows.length}   |   Generated: ${generatedAt}`],
        columns,
        rows
      });
      showToast('Exported formatted patient records.');
      return;
    }

    // Fallback UTF-8 CSV if helper script is unavailable
    const csvSafe = v => `"${String(v == null ? '' : v).replace(/"/g, '""')}"`;
    const csv = '\uFEFF' + [columns.map(c => csvSafe(c.label)).join(','), ...rows.map(r => r.map(csvSafe).join(','))].join('\r\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `mmwgh_records_${todayStr}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
  };

  // ── 16. Filter Event Bindings ──
  document.querySelectorAll('.consult-pill-filter').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.consult-pill-filter').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      consultStatus = btn.dataset.status || 'all';
      renderConsultations();
    });
  });

  document.querySelectorAll('.walkin-pill-filter').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.walkin-pill-filter').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      walkinStatus = btn.dataset.walkinStatus || 'all';
      renderWalkins();
    });
  });

  document.querySelectorAll('.inquiry-pill-filter').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.inquiry-pill-filter').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      inquiryStatus = btn.dataset.inquiryStatus || 'all';
      renderInquiries();
    });
  });

  const inputWalkinsSearch = document.getElementById('walkinsSearchInput');
  if (inputWalkinsSearch) {
    inputWalkinsSearch.addEventListener('input', staffDebounce((e) => {
      walkinSearch = e.target.value.trim();
      renderWalkins();
    }, 250));
  }

  const inputInquiriesSearch = document.getElementById('inquiriesSearchInput');
  if (inputInquiriesSearch) {
    inputInquiriesSearch.addEventListener('input', staffDebounce((e) => {
      inquirySearch = e.target.value.trim();
      renderInquiries();
    }, 250));
  }

  const inputConsultSearch = document.getElementById('consultSearchInput');
  if (inputConsultSearch) {
    inputConsultSearch.addEventListener('input', staffDebounce((e) => {
      consultSearch = e.target.value.trim();
      renderConsultations();
    }, 250));
  }

  const selectConsultSort = document.getElementById('consultSortSelect');
  if (selectConsultSort) {
    selectConsultSort.addEventListener('change', (e) => {
      consultSort = e.target.value || 'schedule_asc';
      renderConsultations();
    });
  }

  document.querySelectorAll('.consult-th-sort').forEach(btn => {
    btn.addEventListener('click', () => {
      const col = btn.dataset.sortCol;
      if (col === 'schedule') {
        consultSort = consultSort === 'schedule_asc' ? 'schedule_desc' : 'schedule_asc';
      } else if (col === 'name') {
        consultSort = consultSort === 'name_asc' ? 'name_desc' : 'name_asc';
      } else if (col === 'doctor') {
        consultSort = 'doctor_asc';
      } else if (col === 'status') {
        consultSort = 'status_priority';
      }
      if (selectConsultSort) selectConsultSort.value = consultSort;
      renderConsultations();
    });
  });

  const inputRecordsSearch = document.getElementById('recordsSearchInput');
  if (inputRecordsSearch) {
    inputRecordsSearch.addEventListener('input', staffDebounce((e) => {
      recordsSearch = e.target.value.trim();
      renderRecords();
    }, 250));
  }

  const selectRecordsSort = document.getElementById('recordsSortSelect');
  if (selectRecordsSort) {
    selectRecordsSort.addEventListener('change', (e) => {
      recordsSort = e.target.value;
      renderRecords();
    });
  }

  const selectRecordsStatus = document.getElementById('recordsStatusSelect');
  if (selectRecordsStatus) {
    selectRecordsStatus.addEventListener('change', (e) => {
      recordsStatus = e.target.value;
      renderRecords();
    });
  }

  const syncRecordsDateClearBtn = () => {
    const btn = document.getElementById('recordsDateClearBtn');
    if (btn) btn.hidden = !(recordsDateFrom || recordsDateTo);
  };

  window.clearRecordsDateFilter = function () {
    recordsDateFrom = '';
    recordsDateTo = '';
    const fEl = document.getElementById('recordsDateFrom');
    const tEl = document.getElementById('recordsDateTo');
    if (fEl) fEl.value = '';
    if (tEl) tEl.value = '';
    syncRecordsDateClearBtn();
    renderRecords();
  };

  const inputRecordsDateFrom = document.getElementById('recordsDateFrom');
  if (inputRecordsDateFrom) {
    inputRecordsDateFrom.addEventListener('change', (e) => {
      recordsDateFrom = (e.target.value || '').trim();
      const tEl = document.getElementById('recordsDateTo');
      if (recordsDateFrom && recordsDateTo && recordsDateTo < recordsDateFrom) {
        recordsDateTo = recordsDateFrom;
        if (tEl) tEl.value = recordsDateTo;
      }
      syncRecordsDateClearBtn();
      renderRecords();
    });
  }

  const inputRecordsDateTo = document.getElementById('recordsDateTo');
  if (inputRecordsDateTo) {
    inputRecordsDateTo.addEventListener('change', (e) => {
      recordsDateTo = (e.target.value || '').trim();
      const fEl = document.getElementById('recordsDateFrom');
      if (recordsDateFrom && recordsDateTo && recordsDateFrom > recordsDateTo) {
        recordsDateFrom = recordsDateTo;
        if (fEl) fEl.value = recordsDateFrom;
      }
      syncRecordsDateClearBtn();
      renderRecords();
    });
  }

  window.refreshWalkinsView = function () {
    walkinSearch = '';
    walkinStatus = 'all';
    const wInput = document.getElementById('walkinsSearchInput');
    if (wInput) wInput.value = '';
    document.querySelectorAll('.walkin-pill-filter').forEach(p => {
      p.classList.toggle('active', p.dataset.walkinStatus === 'all');
    });
    renderWalkins();
    loadData();
    showToast('Walk-in queue refreshed.');
  };

  const btnRefresh = document.getElementById('btnRefreshConsult');
  if (btnRefresh) {
    btnRefresh.addEventListener('click', () => {
      consultSearch = '';
      consultStatus = 'all';
      consultSort = 'schedule_asc';
      const cInput = document.getElementById('consultSearchInput');
      if (cInput) cInput.value = '';
      const cSort = document.getElementById('consultSortSelect');
      if (cSort) cSort.value = 'schedule_asc';
      document.querySelectorAll('.consult-pill-filter').forEach(p => {
        p.classList.toggle('active', p.dataset.status === 'all');
      });
      renderConsultations();
      loadData();
      showToast('Queue refreshed.');
    });
  }

  const inputGlobalSearch = document.getElementById('globalStaffSearchInput');
  if (inputGlobalSearch) {
    inputGlobalSearch.addEventListener('input', (e) => {
      const val = e.target.value.trim();
      if (currentView === 'records') {
        recordsSearch = val;
        if (inputRecordsSearch) inputRecordsSearch.value = val;
        renderRecords();
      } else if (currentView === 'schedules') {
        schedSearch = val;
        const schedInp = document.getElementById('schedSearchInput');
        if (schedInp) schedInp.value = val;
        renderDoctorSchedules();
      } else {
        consultSearch = val;
        if (inputConsultSearch) inputConsultSearch.value = val;
        if (currentView !== 'consultation' && val.length > 0) {
          switchView('consultation');
        } else {
          renderConsultations();
        }
      }
    });
    inputGlobalSearch.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && currentView === 'overview') {
        e.preventDefault();
        const val = e.target.value.trim();
        consultSearch = val;
        if (inputConsultSearch) inputConsultSearch.value = val;
        switchView('consultation');
      }
    });
  }

  const inputSchedSearch = document.getElementById('schedSearchInput');
  if (inputSchedSearch) {
    inputSchedSearch.addEventListener('input', staffDebounce((e) => {
      schedSearch = e.target.value.trim();
      renderDoctorSchedules();
    }, 250));
  }

  const selectSchedSpec = document.getElementById('schedSpecFilter');
  if (selectSchedSpec) {
    selectSchedSpec.addEventListener('change', (e) => {
      schedSpec = e.target.value;
      renderDoctorSchedules();
    });
  }

  const selectSchedStatus = document.getElementById('schedStatusFilter');
  if (selectSchedStatus) {
    selectSchedStatus.addEventListener('change', (e) => {
      schedStatus = e.target.value;
      renderDoctorSchedules();
    });
  }

  const selectSchedSort = document.getElementById('schedSortSelect');
  if (selectSchedSort) {
    selectSchedSort.addEventListener('change', (e) => {
      schedSort = e.target.value;
      renderDoctorSchedules();
    });
  }

  // ── 7B. Follow-up Appointments View & Modal Controller ──
  function parseCleanIsoDate(raw) {
    const s = String(raw || '').trim().split(' ')[0];
    return /^\d{4}-\d{2}-\d{2}$/.test(s) && s !== '0000-00-00' ? s : '';
  }

  function diffDaysFromToday(isoDate, todayStr) {
    if (!isoDate || !todayStr) return null;
    const a = Date.parse(isoDate + 'T00:00:00Z');
    const b = Date.parse(todayStr + 'T00:00:00Z');
    if (isNaN(a) || isNaN(b)) return null;
    return Math.round((a - b) / 86400000);
  }

  function formatFollowUpAgeSex(p) {
    let age = p.age ? Number(p.age) : null;
    if (!age && p.birthdate && p.birthdate !== '0000-00-00') {
      const dob = new Date(String(p.birthdate).split(' ')[0] + 'T00:00:00');
      if (!isNaN(dob.getTime())) {
        const now = new Date();
        let yrs = now.getFullYear() - dob.getFullYear();
        const m = now.getMonth() - dob.getMonth();
        if (m < 0 || (m === 0 && now.getDate() < dob.getDate())) yrs--;
        if (yrs >= 0 && yrs <= 125) age = yrs;
      }
    }
    const sexRaw = String(p.gender || '').trim();
    const sexShort = sexRaw ? (sexRaw[0].toUpperCase() === 'M' ? 'M' : (sexRaw[0].toUpperCase() === 'F' ? 'F' : sexRaw)) : '';
    const bits = [];
    if (age !== null && !isNaN(age)) bits.push(`${age}y`);
    if (sexShort) bits.push(sexShort);
    return bits.join('/');
  }

  function normalizeFollowUpMode(raw) {
    return String(raw || '').toLowerCase().includes('tele') ? 'Teleconsultation' : 'Face-to-Face';
  }

  function formatFollowUpDoctor(raw) {
    const d = String(raw || '').trim();
    if (!d || d.toLowerCase() === 'none') return 'Unassigned';
    return /^dr\.?\s/i.test(d) ? d : `Dr. ${d}`;
  }

  function collectFollowUpItems() {
    const todayStr = getManilaTodayStr();
    const validRows = (allPatients || []).filter(p => {
      if (!p || isInquiryRecord(p)) return false;
      const st = String(p.status || '').toLowerCase().trim();
      return st !== 'registered' && st !== 'transferred' && !isCancelledStatus(st);
    });

    // Group encounters per person in chronological order to link post-consult follow-ups with return visits
    const byPerson = new Map();
    for (const row of validRows) {
      const key = buildLookupPersonKey(row);
      if (!byPerson.has(key)) byPerson.set(key, []);
      byPerson.get(key).push(row);
    }
    byPerson.forEach(list => list.sort((a, b) => (Number(a.id) || 0) - (Number(b.id) || 0)));

    const items = [];
    const claimedSourceIds = new Set();

    // Pass 1: Explicit follow-up bookings (consultation_nature or appointment_type mentions "follow")
    for (const [, list] of byPerson) {
      for (let i = 0; i < list.length; i++) {
        const row = list[i];
        const nature = String(row.consultation_nature || '').toLowerCase();
        const apptType = String(row.appointment_type || '').toLowerCase();
        if (!nature.includes('follow') && !apptType.includes('follow')) continue;

        let prior = null;
        for (let j = i - 1; j >= 0; j--) {
          if (String(list[j].status || '').toLowerCase() === 'completed') {
            prior = list[j];
            break;
          }
        }
        if (prior && (parseCleanIsoDate(prior.next_visit_date) || String(prior.follow_up_notes || '').trim())) {
          claimedSourceIds.add(prior.patient_id);
        }

        const targetDate = parseCleanIsoDate(row.appointment_date) || parseCleanIsoDate(row.created_at);
        const delta = diffDaysFromToday(targetDate, todayStr);
        const st = String(row.status || '').toLowerCase().trim();
        let statusKey = 'upcoming';
        if (st === 'completed') statusKey = 'completed';
        else if (isInClinicStatus(st)) statusKey = 'in_clinic';
        else if (delta !== null && delta < 0) statusKey = 'overdue';
        else if (delta === 0) statusKey = 'due_today';

        const rawReason = String(row.chief_complaints || '').replace(/^follow-?up\s*:\s*/i, '').trim();
        const priorDiag = prior ? String(prior.medical_history_diagnosis || '').trim() : '';
        const priorNotes = prior ? String(prior.follow_up_notes || '').trim() : '';
        const reason = rawReason || priorNotes || priorDiag || 'Scheduled Follow-up Consultation';

        items.push({
          key: `booked:${row.patient_id}`,
          kind: 'booked',
          patient: row,
          actionPatientId: row.patient_id,
          recordPatientId: prior ? prior.patient_id : row.patient_id,
          displayId: row.canonical_patient_id || row.reference_no || row.patient_id,
          targetDate,
          diffDays: delta,
          timeSlot: row.preferred_time_slot || formatTime12(row.scheduled_time) || 'Clinic Hours',
          prevVisitDate: prior ? (parseCleanIsoDate(prior.appointment_date) || parseCleanIsoDate(prior.medical_history_date) || parseCleanIsoDate(prior.created_at)) : (row.previous_appointment_raw || ''),
          prevVisitLabel: prior ? formatDateBadge(prior.appointment_date || prior.medical_history_date || prior.created_at).full : (row.previous_appointment_date || ''),
          diagnosis: priorDiag || String(row.medical_history_diagnosis || '').trim(),
          reason,
          doctor: formatFollowUpDoctor(row.assigned_doctor || (prior && prior.assigned_doctor) || ''),
          mode: normalizeFollowUpMode(row.consultation_mode || (prior && prior.follow_up_mode)),
          statusKey,
          rawStatus: st
        });
      }
    }

    // Pass 2: Post-consultation follow-ups recorded via next_visit_date / follow_up_notes
    for (const [, list] of byPerson) {
      for (let i = 0; i < list.length; i++) {
        const row = list[i];
        const st = String(row.status || '').toLowerCase().trim();
        if (isCancelledStatus(st) || st === 'transferred') continue;
        if (claimedSourceIds.has(row.patient_id)) continue;

        const targetDate = parseCleanIsoDate(row.next_visit_date);
        const fuNotes = String(row.follow_up_notes || '').trim();
        if (st === 'completed') {
          if (!targetDate && !fuNotes) continue;
        } else {
          if (!targetDate) continue;
        }

        // Check if this patient already had a subsequent non-follow-up-tagged visit after this completed consult
        let laterVisit = null;
        for (let j = i + 1; j < list.length; j++) {
          laterVisit = list[j];
          break;
        }

        const delta = diffDaysFromToday(targetDate, todayStr);
        let statusKey = 'upcoming';
        let kind = 'scheduled';
        let actionPid = row.patient_id;
        let rawSt = st;
        let effectiveDate = targetDate;
        let effectiveDelta = delta;
        let timeSlot = 'Clinic Hours (AM / PM)';

        if (laterVisit) {
          const lSt = String(laterVisit.status || '').toLowerCase().trim();
          const lDate = parseCleanIsoDate(laterVisit.appointment_date) || parseCleanIsoDate(laterVisit.created_at);
          if (lSt === 'completed') {
            statusKey = 'completed';
            actionPid = laterVisit.patient_id;
            rawSt = lSt;
            if (lDate) {
              effectiveDate = lDate;
              effectiveDelta = diffDaysFromToday(lDate, todayStr);
            }
            timeSlot = laterVisit.preferred_time_slot || formatTime12(laterVisit.scheduled_time) || 'Completed';
          } else if (isInClinicStatus(lSt)) {
            statusKey = 'in_clinic';
            kind = 'booked';
            actionPid = laterVisit.patient_id;
            rawSt = lSt;
            effectiveDate = lDate || targetDate;
            effectiveDelta = diffDaysFromToday(effectiveDate, todayStr);
            timeSlot = laterVisit.preferred_time_slot || formatTime12(laterVisit.scheduled_time) || 'In Clinic';
          } else {
            kind = 'booked';
            actionPid = laterVisit.patient_id;
            rawSt = lSt;
            effectiveDate = lDate || targetDate;
            effectiveDelta = diffDaysFromToday(effectiveDate, todayStr);
            timeSlot = laterVisit.preferred_time_slot || formatTime12(laterVisit.scheduled_time) || 'Clinic Hours';
            if (effectiveDelta !== null && effectiveDelta < 0) statusKey = 'overdue';
            else if (effectiveDelta === 0) statusKey = 'due_today';
            else statusKey = 'upcoming';
          }
        } else {
          if (delta !== null && delta < 0) statusKey = 'overdue';
          else if (delta === 0) statusKey = 'due_today';
          else statusKey = 'upcoming';
        }

        const diag = String(row.medical_history_diagnosis || '').trim();
        const reason = fuNotes || diag || String(row.chief_complaints || '').trim() || 'Post-consultation follow-up';

        items.push({
          key: `sched:${row.patient_id}`,
          kind,
          patient: row,
          actionPatientId: actionPid,
          recordPatientId: row.patient_id,
          displayId: row.canonical_patient_id || row.reference_no || row.patient_id,
          targetDate: effectiveDate,
          diffDays: effectiveDelta,
          timeSlot,
          prevVisitDate: parseCleanIsoDate(row.appointment_date) || parseCleanIsoDate(row.medical_history_date) || parseCleanIsoDate(row.created_at),
          prevVisitLabel: formatDateBadge(row.appointment_date || row.medical_history_date || row.created_at).full,
          diagnosis: diag,
          reason,
          doctor: formatFollowUpDoctor(row.assigned_doctor || ''),
          mode: normalizeFollowUpMode(row.follow_up_mode || row.consultation_mode),
          statusKey,
          rawStatus: rawSt
        });
      }
    }

    const orderRank = { due_today: 0, overdue: 1, in_clinic: 2, upcoming: 3, completed: 4 };
    items.sort((a, b) => {
      const ra = orderRank[a.statusKey] ?? 9;
      const rb = orderRank[b.statusKey] ?? 9;
      if (ra !== rb) return ra - rb;
      if (a.statusKey === 'completed') {
        return String(b.targetDate || '').localeCompare(String(a.targetDate || ''));
      }
      return String(a.targetDate || '9999-12-31').localeCompare(String(b.targetDate || '9999-12-31'));
    });

    return items;
  }

  function computeFollowUpSummary(items) {
    const list = Array.isArray(items) ? items : collectFollowUpItems();
    let dueToday = 0;
    let upcomingWeek = 0;
    let overdue = 0;
    let activeCount = 0;
    for (const it of list) {
      if (it.statusKey === 'due_today') {
        dueToday++;
        activeCount++;
      } else if (it.statusKey === 'overdue') {
        overdue++;
        activeCount++;
      } else if (it.statusKey === 'upcoming') {
        activeCount++;
        if (it.diffDays !== null && it.diffDays >= 1 && it.diffDays <= 7) {
          upcomingWeek++;
        }
      }
    }
    return { dueToday, upcomingWeek, overdue, activeCount };
  }

  function formatFollowUpRelative(item) {
    if (item.statusKey === 'completed') return { text: 'Visit completed', cls: 'is-done' };
    if (item.statusKey === 'in_clinic') return { text: 'Checked in today', cls: 'is-upcoming' };
    const d = item.diffDays;
    if (d === null) return { text: 'Date TBD', cls: 'is-done' };
    if (d === 0) return { text: 'Due Today', cls: 'is-due' };
    if (d === 1) return { text: 'Tomorrow', cls: 'is-upcoming' };
    if (d > 1) return { text: `In ${d} days`, cls: 'is-upcoming' };
    const abs = Math.abs(d);
    return { text: abs === 1 ? '1 day overdue' : `${abs} days overdue`, cls: 'is-overdue' };
  }

  function renderFollowUpStatusBadge(statusKey) {
    const map = {
      upcoming: ['Upcoming', 'is-upcoming'],
      due_today: ['Due Today', 'is-due_today'],
      overdue: ['Overdue', 'is-overdue'],
      in_clinic: ['In Clinic', 'is-in_clinic'],
      completed: ['Completed', 'is-completed']
    };
    const [label, cls] = map[statusKey] || ['Upcoming', 'is-upcoming'];
    return `<span class="fu-status-pill ${cls}">${label}</span>`;
  }

  function syncFollowUpDoctorOptions(items) {
    const sel = document.getElementById('fuDoctorFilter');
    if (!sel) return;
    const prev = fuDoctor || 'all';
    const docMap = new Map();
    getStaffDeptDoctors().forEach(d => {
      const label = formatFollowUpDoctor(d.name);
      const norm = normalizeDoctorName(label);
      if (norm) docMap.set(norm, label);
    });
    items.forEach(it => {
      if (it.doctor && it.doctor !== 'Unassigned') {
        const norm = normalizeDoctorName(it.doctor);
        if (norm && !docMap.has(norm)) docMap.set(norm, it.doctor);
      }
    });
    const sorted = Array.from(docMap.entries()).sort((a, b) => a[1].localeCompare(b[1]));
    sel.innerHTML = '<option value="all">All Physicians</option>'
      + sorted.map(([val, lbl]) => `<option value="${escapeHtml(val)}">${escapeHtml(lbl)}</option>`).join('');
    sel.value = sorted.some(([v]) => v === prev) ? prev : 'all';
    fuDoctor = sel.value;
  }

  function updateFollowUpKpiCardHighlight() {
    const cDue = document.getElementById('fuKpiCardDueToday');
    const cUp = document.getElementById('fuKpiCardUpcoming');
    const cOver = document.getElementById('fuKpiCardOverdue');
    if (cDue) cDue.classList.toggle('is-active-filter', fuStatus === 'due_today' && fuDateRange === 'all');
    if (cUp) cUp.classList.toggle('is-active-filter', fuStatus === 'upcoming' && fuDateRange === 'next_7');
    if (cOver) cOver.classList.toggle('is-active-filter', fuStatus === 'overdue' && fuDateRange === 'all');
  }

  window.quickFilterFollowUps = function (preset) {
    const stSel = document.getElementById('fuStatusFilter');
    const drSel = document.getElementById('fuDateRangeFilter');
    if (preset === 'due_today') {
      const toggleOff = fuStatus === 'due_today' && fuDateRange === 'all';
      fuStatus = toggleOff ? 'all' : 'due_today';
      fuDateRange = 'all';
    } else if (preset === 'upcoming_7d') {
      const toggleOff = fuStatus === 'upcoming' && fuDateRange === 'next_7';
      fuStatus = toggleOff ? 'all' : 'upcoming';
      fuDateRange = toggleOff ? 'all' : 'next_7';
    } else if (preset === 'overdue') {
      const toggleOff = fuStatus === 'overdue' && fuDateRange === 'all';
      fuStatus = toggleOff ? 'all' : 'overdue';
      fuDateRange = 'all';
    }
    if (stSel) stSel.value = fuStatus;
    if (drSel) drSel.value = fuDateRange;
    renderFollowUps();
  };

  window.resetFollowUpFilters = function () {
    fuSearch = '';
    fuStatus = 'all';
    fuMode = 'all';
    fuDateRange = 'all';
    fuDoctor = 'all';
    const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
    setVal('fuSearchInput', '');
    setVal('fuStatusFilter', 'all');
    setVal('fuModeFilter', 'all');
    setVal('fuDateRangeFilter', 'all');
    setVal('fuDoctorFilter', 'all');
    renderFollowUps();
  };

  function renderFollowUps() {
    const tbody = document.getElementById('followupsTableBody');
    const allItems = collectFollowUpItems();
    const summary = computeFollowUpSummary(allItems);

    const setTxt = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
    setTxt('fuKpiDueToday', summary.dueToday);
    setTxt('fuKpiUpcomingWeek', summary.upcomingWeek);
    setTxt('fuKpiOverdue', summary.overdue);
    syncFollowUpDoctorOptions(allItems);
    updateFollowUpKpiCardHighlight();

    if (!tbody) return;

    const q = fuSearch.toLowerCase();
    const filtered = allItems.filter(it => {
      if (q) {
        const hay = [
          it.patient.full_name,
          it.displayId,
          it.patient.patient_id,
          it.patient.reference_no,
          it.patient.hrn,
          it.diagnosis,
          it.reason,
          it.doctor
        ].filter(Boolean).join(' ').toLowerCase();
        if (!hay.includes(q)) return false;
      }
      if (fuStatus !== 'all' && it.statusKey !== fuStatus) return false;
      if (fuMode !== 'all' && it.mode !== fuMode) return false;
      if (fuDoctor !== 'all' && normalizeDoctorName(it.doctor) !== fuDoctor) return false;
      if (fuDateRange !== 'all') {
        const d = it.diffDays;
        if (fuDateRange === 'today' && d !== 0) return false;
        if (fuDateRange === 'next_7' && (d === null || d < 0 || d > 7)) return false;
        if (fuDateRange === 'next_30' && (d === null || d < 0 || d > 30)) return false;
        if (fuDateRange === 'overdue' && (d === null || d >= 0 || it.statusKey === 'completed')) return false;
      }
      return true;
    });

    if (!filtered.length) {
      const hasFilters = Boolean(fuSearch || fuStatus !== 'all' || fuMode !== 'all' || fuDateRange !== 'all' || fuDoctor !== 'all');
      tbody.innerHTML = `
        <tr>
          <td colspan="6" class="modern-table-empty">
            ${hasFilters
          ? 'No follow-up appointments match the active filters right now. <button type="button" class="link-action-btn" style="margin-left:6px;" onclick="resetFollowUpFilters()">Reset filters</button>'
          : 'No scheduled follow-up appointments right now.'}
          </td>
        </tr>
      `;
      return;
    }

    tbody.innerHTML = filtered.map(it => {
      const p = it.patient;
      const ageSex = formatFollowUpAgeSex(p);
      const subMeta = [it.displayId, ageSex].filter(Boolean).join(' · ');
      const dateStr = it.targetDate ? formatDateBadge(it.targetDate).full : 'Date not set';
      const rel = formatFollowUpRelative(it);
      const prevMetaBits = [];
      if (it.prevVisitLabel) prevMetaBits.push(`Prev: ${it.prevVisitLabel}`);
      if (it.doctor) prevMetaBits.push(it.doctor);
      const diagTitle = it.diagnosis && it.reason && it.diagnosis.toLowerCase() !== it.reason.toLowerCase()
        ? `${it.diagnosis} — ${it.reason}`
        : (it.reason || it.diagnosis || 'Follow-up consultation');

      const modeCls = it.mode === 'Teleconsultation' ? 'is-tele' : 'is-f2f';
      const recPid = escapeHtml(it.recordPatientId);
      const actPid = escapeHtml(it.actionPatientId);

      let primaryActions = `<button type="button" class="fu-action-btn" onclick="openPatientDetailsModal('${recPid}')">View Record</button>`;
      if (it.statusKey === 'in_clinic') {
        primaryActions += `<button type="button" class="fu-action-btn is-primary" onclick="openConsultationWorkspace('${actPid}')">Open Consult</button>`;
      } else if (it.statusKey !== 'completed') {
        const checkLabel = it.kind === 'booked' && inApprovalStatus(it.rawStatus) ? 'Review &amp; Queue' : 'Check-in';
        primaryActions += `<button type="button" class="fu-action-btn is-primary" onclick="handleFollowUpCheckIn('${actPid}', '${it.kind}', this)">${checkLabel}</button>`;
        primaryActions += `<button type="button" class="fu-action-btn" onclick="handleFollowUpReschedule('${actPid}', '${it.kind}')">Reschedule</button>`;
      }

      return `
        <tr class="queue-row-clickable" onclick="if(!event.target.closest('button,select,input,a')){openPatientDetailsModal('${recPid}')}">
          <td>
            <div class="staff-patient-cell">
              ${renderPatientMiniAvatar(p, 36)}
              <div class="staff-patient-cell-text">
                <div class="fu-patient-name">${escapeHtml(p.full_name || 'Patient')}</div>
                <div class="fu-patient-meta">${escapeHtml(subMeta)}</div>
              </div>
            </div>
          </td>
          <td>
            <div class="fu-sched-date">${escapeHtml(dateStr)}</div>
            <div class="fu-sched-slot">${escapeHtml(it.timeSlot)}</div>
            <span class="fu-rel-tag ${rel.cls}">${escapeHtml(rel.text)}</span>
          </td>
          <td>
            <div class="fu-reason-title" title="${escapeHtml(diagTitle)}">${escapeHtml(diagTitle)}</div>
            <div class="fu-reason-meta">${escapeHtml(prevMetaBits.join(' · ') || 'Post-consultation follow-up')}</div>
          </td>
          <td>
            <span class="fu-mode-pill ${modeCls}">${escapeHtml(it.mode)}</span>
          </td>
          <td>
            ${renderFollowUpStatusBadge(it.statusKey)}
          </td>
          <td class="fu-actions-cell">
            <div class="fu-actions-row">${primaryActions}</div>
          </td>
        </tr>
      `;
    }).join('');
  }

  window.handleFollowUpCheckIn = async function (patientId, kind, btnEl) {
    if (!patientId) return;
    if (kind === 'booked') {
      const existing = (allPatients || []).find(p => p.patient_id === patientId);
      if (existing && inApprovalStatus(existing.status)) {
        openScheduleAssistModal(patientId);
        return;
      }
      await handleCheckIn(patientId, btnEl);
      return;
    }

    if (inFlightPatientActions.has(patientId)) return;
    inFlightPatientActions.add(patientId);
    const origText = btnEl ? btnEl.textContent : '';
    if (btnEl) {
      btnEl.disabled = true;
      btnEl.textContent = 'Checking in...';
    }

    try {
      const resp = await fetch('/sdn/api/patients.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'check_in_followup', patient_id: patientId, mode: 'checkin' })
      });
      const res = await resp.json().catch(() => null);

      if (resp.status === 401) {
        showToast('Your staff session expired. Please sign in again.', 3600, 'error');
        return;
      }

      if (res && res.success) {
        showToast(res.message || 'Follow-up patient checked in.');
        await loadData();
        if (res.new_patient_id) {
          openConsultationWorkspace(res.new_patient_id);
        }
      } else {
        showToast((res && res.message) || 'Could not check in follow-up patient.', 3200, 'error');
      }
    } catch (err) {
      showToast('Network error while checking in follow-up patient.', 3000, 'error');
    } finally {
      inFlightPatientActions.delete(patientId);
      if (btnEl && btnEl.isConnected) {
        btnEl.disabled = false;
        btnEl.textContent = origText;
      }
    }
  };

  window.handleFollowUpReschedule = function (patientId) {
    if (!patientId) return;
    openFollowUpScheduleModal(patientId);
  };

  const followUpScheduleModal = document.getElementById('followUpScheduleModal');

  function syncFollowUpModalFieldsFromPatient(target) {
    const dateInput = document.getElementById('fuModalDate');
    const modeSelect = document.getElementById('fuModalMode');
    const docSelect = document.getElementById('fuModalDoctor');
    const notesInput = document.getElementById('fuModalNotes');
    const todayStr = getManilaTodayStr();
    if (!target) return;

    const isBookedFu = String(target.consultation_nature || '').toLowerCase().includes('follow');
    const existingNext = parseCleanIsoDate(isBookedFu ? (target.appointment_date || target.next_visit_date) : target.next_visit_date);
    if (dateInput) {
      dateInput.value = (existingNext && existingNext >= todayStr) ? existingNext : getNextClinicDateStr('');
    }
    if (modeSelect) {
      modeSelect.value = normalizeFollowUpMode(target.follow_up_mode || target.consultation_mode);
    }
    if (notesInput) {
      const cleanNote = String(target.follow_up_notes || '').trim()
        || String(target.chief_complaints || '').replace(/^follow-?up\s*:\s*/i, '').trim()
        || String(target.medical_history_diagnosis || '').trim();
      notesInput.value = cleanNote;
    }
    if (docSelect) {
      if (target.assigned_doctor) {
        const matchOpt = Array.from(docSelect.options).find(o => normalizeDoctorName(o.value) === normalizeDoctorName(target.assigned_doctor));
        docSelect.value = matchOpt ? matchOpt.value : '';
      } else {
        docSelect.value = '';
      }
    }
  }

  // ── Batch Date-Range Doctor Schedule Modal (Staff Portal) ──
  function stAddDaysYmd(baseYmd, days) {
    const dt = baseYmd ? new Date(baseYmd + 'T00:00:00') : new Date();
    if (isNaN(dt.getTime())) return '';
    dt.setDate(dt.getDate() + days);
    return toLocalYmd(dt);
  }

  function stFormatIsoNice(ymd) {
    if (!ymd) return '';
    const dt = new Date(ymd + 'T00:00:00');
    if (isNaN(dt.getTime())) return ymd;
    return dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  }

  function stGetCheckedDays() {
    return Array.from(document.querySelectorAll('#stDowGrid input[type="checkbox"]:checked')).map(cb => cb.value);
  }

  function stCountMatchingDates(fromYmd, toYmd, days) {
    if (!fromYmd || !toYmd || toYmd < fromYmd) return 0;
    const map = { sun: 0, mon: 1, tue: 2, wed: 3, thu: 4, fri: 5, sat: 6 };
    const set = new Set(days.map(d => map[d]).filter(v => v !== undefined));
    if (!set.size) return 0;
    const cur = new Date(fromYmd + 'T00:00:00');
    const end = new Date(toYmd + 'T00:00:00');
    if (isNaN(cur.getTime()) || isNaN(end.getTime())) return 0;
    let cnt = 0;
    let guard = 0;
    while (cur <= end && guard < 95) {
      if (set.has(cur.getDay())) cnt++;
      cur.setDate(cur.getDate() + 1);
      guard++;
    }
    return cnt;
  }

  window.setStaffBatchMode = function (mode) {
    const isRange = mode !== 'single';
    const inp = document.getElementById('stSchedMode');
    if (inp) inp.value = isRange ? 'range' : 'single';
    document.getElementById('stModeRangeBtn')?.classList.toggle('is-active', isRange);
    document.getElementById('stModeSingleBtn')?.classList.toggle('is-active', !isRange);
    const rw = document.getElementById('stRangeFieldsWrap');
    const sw = document.getElementById('stSingleFieldWrap');
    if (rw) rw.style.display = isRange ? '' : 'none';
    if (sw) sw.style.display = isRange ? 'none' : '';
    window.updateStaffBatchPreview();
  };

  window.applyStaffBatchDuration = function (days) {
    const fromEl = document.getElementById('stDateFrom');
    const toEl = document.getElementById('stDateTo');
    if (!fromEl || !toEl) return;
    if (!fromEl.value) fromEl.value = toLocalYmd(new Date());
    toEl.value = stAddDaysYmd(fromEl.value, Math.max(0, days - 1));
    window.updateStaffBatchPreview();
  };

  window.updateStaffBatchPreview = function () {
    const el = document.getElementById('stSchedPreview');
    if (!el) return;
    const sel = document.getElementById('stSchedDoctorSelect');
    const docName = (sel && sel.selectedIndex > 0) ? sel.options[sel.selectedIndex].text : 'the selected physician';
    const mode = document.getElementById('stSchedMode')?.value || 'range';
    if (mode === 'single') {
      const d = (document.getElementById('stSingleDate')?.value || '').trim();
      if (!d) {
        el.className = 'sched-preview-strip is-muted';
        el.textContent = 'Select a clinic date to schedule.';
        return;
      }
      el.className = 'sched-preview-strip';
      el.textContent = `This will schedule ${docName} for 1 clinic day on ${stFormatIsoNice(d)}.`;
      return;
    }
    const from = (document.getElementById('stDateFrom')?.value || '').trim();
    const to = (document.getElementById('stDateTo')?.value || '').trim();
    const days = stGetCheckedDays();
    if (!from || !to) {
      el.className = 'sched-preview-strip is-muted';
      el.textContent = 'Select Start and End dates to preview scheduled clinic days.';
      return;
    }
    if (to < from) {
      el.className = 'sched-preview-strip is-muted';
      el.textContent = 'End date must be on or after Start date.';
      return;
    }
    const cnt = stCountMatchingDates(from, to, days);
    el.className = cnt > 0 ? 'sched-preview-strip' : 'sched-preview-strip is-muted';
    el.textContent = cnt > 0
      ? `This will schedule ${docName} for ${cnt} clinic day${cnt === 1 ? '' : 's'} between ${stFormatIsoNice(from)} and ${stFormatIsoNice(to)}.`
      : 'No matching weekdays in this date range.';
  };

  window.openStaffBatchScheduleModal = function (preselectDocId = null) {
    const modal = document.getElementById('staffBatchScheduleModal');
    const sel = document.getElementById('stSchedDoctorSelect');
    if (!modal || !sel) return;
    const docs = getStaffDeptDoctors();
    sel.innerHTML = '<option value="">Select department physician...</option>'
      + docs.map(d => `<option value="${Number(d.id)}">${escapeHtml(d.name)}</option>`).join('');

    const targetId = preselectDocId || (docs[0] ? docs[0].id : '');
    if (targetId) sel.value = String(targetId);

    const todayIso = toLocalYmd(new Date());
    const fromEl = document.getElementById('stDateFrom');
    const toEl = document.getElementById('stDateTo');
    const singleEl = document.getElementById('stSingleDate');
    if (fromEl) fromEl.value = todayIso;
    if (toEl) toEl.value = stAddDaysYmd(todayIso, 13);
    if (singleEl) singleEl.value = todayIso;

    const defaults = new Set(['mon', 'tue', 'wed', 'thu', 'fri']);
    document.querySelectorAll('#stDowGrid input[type="checkbox"]').forEach(cb => { cb.checked = defaults.has(cb.value); });
    window.setStaffBatchMode('range');
    modal.classList.add('open');
    window.onStaffBatchDoctorChange();
  };

  window.closeStaffBatchScheduleModal = function () {
    document.getElementById('staffBatchScheduleModal')?.classList.remove('open');
  };

  window.onStaffBatchDoctorChange = async function () {
    const sel = document.getElementById('stSchedDoctorSelect');
    const docId = Number(sel?.value || 0);
    const docs = getStaffDeptDoctors();
    const doc = docs.find(d => Number(d.id) === docId);
    if (doc) {
      const slotEl = document.getElementById('stSlotLimit');
      if (slotEl) slotEl.value = Math.min(100, Math.max(1, parseInt(doc.total_slots, 10) || 20));
    }
    window.updateStaffBatchPreview();
    await loadStaffBatchDates(docId);
  };

  async function loadStaffBatchDates(docId) {
    const tbody = document.getElementById('stSchedDatesTbody');
    const lbl = document.getElementById('stDatesCountLabel');
    if (!tbody) return;
    if (!docId) {
      if (lbl) lbl.textContent = 'Active Upcoming Schedules';
      tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:#64748b;padding:18px;">Select a physician to view scheduled dates.</td></tr>';
      return;
    }
    tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:#64748b;padding:18px;">Loading scheduled dates...</td></tr>';
    try {
      const res = await fetch(`/sdn/api/schedule.php?action=list_dates&doctor_id=${encodeURIComponent(docId)}`, { credentials: 'same-origin' }).then(r => r.json());
      const rows = (res && res.success && Array.isArray(res.data)) ? res.data : [];
      if (lbl) lbl.textContent = `Active Upcoming Schedules (${rows.length})`;
      if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:#64748b;padding:18px;">No explicit date-range schedules yet (using default recurring hours).</td></tr>';
        return;
      }
      tbody.innerHTML = rows.map(r => `
        <tr>
          <td style="font-weight:600;">${escapeHtml(r.date_label)}</td>
          <td><span class="sched-day-badge">${escapeHtml(r.day_short)}</span></td>
          <td>
            <span class="sched-shift-badge">${escapeHtml(r.shift_label)}</span>
            <div style="font-size:11px;color:#64748b;margin-top:2px;">${escapeHtml(r.time_label)}</div>
          </td>
          <td style="font-weight:600;color:#0f172a;">${r.remaining_slots} <span style="font-weight:400;color:#64748b;">/ ${r.total_slots}</span></td>
          <td style="text-align:right;">
            <button type="button" class="sched-del-btn" onclick="deleteStaffBatchDate(${Number(r.id)})">Delete</button>
          </td>
        </tr>
      `).join('');
    } catch (err) {
      tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:#dc2626;padding:18px;">Failed to load scheduled dates.</td></tr>';
    }
  }

  window.submitStaffBatchSchedule = async function () {
    const doctor_id = Number(document.getElementById('stSchedDoctorSelect')?.value || 0);
    const mode = document.getElementById('stSchedMode')?.value || 'range';
    const date_from = mode === 'single'
      ? (document.getElementById('stSingleDate')?.value || '').trim()
      : (document.getElementById('stDateFrom')?.value || '').trim();
    const date_to = mode === 'single' ? date_from : (document.getElementById('stDateTo')?.value || '').trim();
    const days = mode === 'single' ? ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] : stGetCheckedDays();
    const shift = document.getElementById('stShiftPreset')?.value || 'whole_day';
    const total_slots = parseInt(document.getElementById('stSlotLimit')?.value || '20', 10) || 20;
    const btn = document.getElementById('btnSubmitStaffBatch');

    if (!doctor_id) {
      showToast('Please select a physician.', 3000, 'error');
      return;
    }
    if (!date_from || (mode === 'range' && !date_to)) {
      showToast('Please select valid schedule dates.', 3000, 'error');
      return;
    }
    setButtonLoading(btn, true, 'Saving...');
    try {
      const resp = await fetch('/sdn/api/schedule.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'batch_create', doctor_id, mode, date_from, date_to, days, shift, total_slots })
      });
      const data = await resp.json().catch(() => ({}));
      if (resp.ok && data.success) {
        showToast(data.message || 'Schedule batch saved.');
        await loadStaffBatchDates(doctor_id);
        await loadData();
      } else {
        showToast(data.message || 'Could not save schedule batch.', 3200, 'error');
      }
    } catch (err) {
      showToast('Network error saving schedule batch.', 3200, 'error');
    } finally {
      setButtonLoading(btn, false);
    }
  };

  window.deleteStaffBatchDate = async function (scheduleId) {
    const docId = Number(document.getElementById('stSchedDoctorSelect')?.value || 0);
    try {
      const resp = await fetch('/sdn/api/schedule.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'delete_date', schedule_id: Number(scheduleId) })
      });
      const data = await resp.json().catch(() => ({}));
      if (resp.ok && data.success) {
        showToast(data.message || 'Schedule date removed.');
        await loadStaffBatchDates(docId);
        await loadData();
      } else {
        showToast(data.message || 'Could not remove date.', 3200, 'error');
      }
    } catch (err) {
      showToast('Network error removing date.', 3200, 'error');
    }
  };

  window.clearStaffBatchUpcoming = async function () {
    const sel = document.getElementById('stSchedDoctorSelect');
    const docId = Number(sel?.value || 0);
    if (!docId) return;
    const docName = (sel && sel.selectedIndex > 0) ? sel.options[sel.selectedIndex].text : 'this physician';
    const confirmed = await window.showConfirmDialog({
      title: 'Clear Upcoming Schedules',
      message: `Remove all upcoming scheduled dates for ${docName}?`,
      confirmText: 'Clear All',
      variant: 'danger'
    });
    if (!confirmed) return;
    try {
      const resp = await fetch('/sdn/api/schedule.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'clear_range', doctor_id: docId })
      });
      const data = await resp.json().catch(() => ({}));
      if (resp.ok && data.success) {
        showToast(data.message || 'Upcoming schedules cleared.');
        await loadStaffBatchDates(docId);
        await loadData();
      } else {
        showToast(data.message || 'Could not clear schedules.', 3200, 'error');
      }
    } catch (err) {
      showToast('Network error clearing schedules.', 3200, 'error');
    }
  };

  window.openFollowUpScheduleModal = function (patientId) {
    if (!followUpScheduleModal) return;
    const titleEl = document.getElementById('fuModalTitle');
    const subEl = document.getElementById('fuModalSubtitle');
    const hiddenPid = document.getElementById('fuModalPatientId');
    const selectWrap = document.getElementById('fuModalPatientSelectWrap');
    const patSelect = document.getElementById('fuModalPatientSelect');
    const summaryEl = document.getElementById('fuModalPatientSummary');
    const dateInput = document.getElementById('fuModalDate');
    const modeSelect = document.getElementById('fuModalMode');
    const docSelect = document.getElementById('fuModalDoctor');
    const notesInput = document.getElementById('fuModalNotes');

    const todayStr = getManilaTodayStr();
    if (dateInput) dateInput.min = todayStr;

    // Populate department doctors
    if (docSelect) {
      const docs = getStaffDeptDoctors();
      docSelect.innerHTML = '<option value="">Keep current physician</option>'
        + docs.map(d => `<option value="${escapeHtml(d.name)}">${escapeHtml(formatFollowUpDoctor(d.name))}</option>`).join('');
    }

    const target = patientId ? (allPatients || []).find(p => p.patient_id === patientId) : null;
    if (target) {
      if (titleEl) titleEl.textContent = 'Reschedule Follow-up';
      if (subEl) subEl.textContent = 'Update the return visit date, consultation mode, physician, or instructions.';
      if (hiddenPid) hiddenPid.value = target.patient_id;
      if (selectWrap) selectWrap.style.display = 'none';
      if (summaryEl) {
        summaryEl.style.display = 'block';
        const prevDate = target.appointment_date ? formatDateBadge(target.appointment_date).full : '';
        summaryEl.innerHTML = `<strong>${escapeHtml(target.full_name || 'Patient')}</strong><span>${escapeHtml(target.canonical_patient_id || target.patient_id)}${prevDate ? ' · Visit ' + escapeHtml(prevDate) : ''}</span>`;
      }
      syncFollowUpModalFieldsFromPatient(target);
    } else {
      if (titleEl) titleEl.textContent = 'Schedule Follow-up';
      if (subEl) subEl.textContent = 'Connect a patient appointment to a scheduled follow-up visit (updates Follow-up tab, Queue, Calendar & Patient Portal).';
      if (hiddenPid) hiddenPid.value = '';
      if (selectWrap) selectWrap.style.display = '';
      if (summaryEl) summaryEl.style.display = 'none';
      if (patSelect) {
        // Group latest eligible department appointment per unique patient by follow-up need
        const latestByPerson = new Map();
        (allPatients || []).forEach(p => {
          if (isInquiryRecord(p)) return;
          const st = String(p.status || '').toLowerCase().trim();
          if (isCancelledStatus(st) || st === 'transferred') return;
          if (!['completed', 'ongoing', 'arrived', 'approved', 'confirmed'].includes(st)) return;
          const k = buildLookupPersonKey(p);
          const cur = latestByPerson.get(k);
          if (!cur || (Number(p.id) || 0) > (Number(cur.id) || 0)) {
            latestByPerson.set(k, p);
          }
        });

        const needsFollowUp = [];
        const completedReady = [];
        const alreadyScheduled = [];

        Array.from(latestByPerson.values()).forEach(p => {
          const st = String(p.status || '').toLowerCase().trim();
          const isBookedFu = String(p.consultation_nature || '').toLowerCase().includes('follow') && st !== 'completed';
          const nextDt = parseCleanIsoDate(isBookedFu ? p.appointment_date : p.next_visit_date);
          const isOverdue = nextDt && nextDt < todayStr;
          const hasFutureFu = nextDt && nextDt >= todayStr;
          const hasFuHint = Boolean(String(p.follow_up_notes || '').trim() || String(p.medical_history_diagnosis || '').trim());

          if (isOverdue || st === 'ongoing' || st === 'arrived' || (st === 'completed' && hasFuHint && !hasFutureFu)) {
            needsFollowUp.push({ p, tag: isOverdue ? 'Overdue Follow-up' : (st === 'completed' ? 'Needs Follow-up' : 'In Consultation') });
          } else if (hasFutureFu) {
            alreadyScheduled.push({ p, tag: `Scheduled ${formatDateBadge(nextDt).full}` });
          } else {
            completedReady.push({ p, tag: st === 'completed' ? 'Completed' : 'Confirmed' });
          }
        });

        const sortByName = (a, b) => String(a.p.full_name || '').localeCompare(String(b.p.full_name || ''));
        needsFollowUp.sort(sortByName);
        completedReady.sort(sortByName);
        alreadyScheduled.sort(sortByName);

        const renderOpt = ({ p, tag }) => {
          const dt = formatDateBadge(p.appointment_date || p.created_at).full;
          const diag = String(p.medical_history_diagnosis || '').trim();
          const meta = [p.canonical_patient_id || p.patient_id, dt, diag ? diag.slice(0, 28) : '', tag].filter(Boolean).join(' · ');
          return `<option value="${escapeHtml(p.patient_id)}">${escapeHtml(p.full_name || 'Patient')} (${escapeHtml(meta)})</option>`;
        };

        const groups = [];
        if (needsFollowUp.length) {
          groups.push(`<optgroup label="Needs Follow-up / Active Consultations (${needsFollowUp.length})">${needsFollowUp.map(renderOpt).join('')}</optgroup>`);
        }
        if (completedReady.length) {
          groups.push(`<optgroup label="Other Department Appointments (${completedReady.length})">${completedReady.map(renderOpt).join('')}</optgroup>`);
        }
        if (alreadyScheduled.length) {
          groups.push(`<optgroup label="Already Scheduled — Update / Reschedule (${alreadyScheduled.length})">${alreadyScheduled.map(renderOpt).join('')}</optgroup>`);
        }

        patSelect.innerHTML = groups.length
          ? '<option value="">Select patient appointment...</option>' + groups.join('')
          : '<option value="">No department appointments available yet</option>';
      }
      if (dateInput) dateInput.value = getNextClinicDateStr('');
      if (modeSelect) modeSelect.value = 'Face-to-Face';
      if (notesInput) notesInput.value = '';
    }

    followUpScheduleModal.classList.add('open');
  };

  document.getElementById('fuModalPatientSelect')?.addEventListener('change', (e) => {
    const pid = (e.target.value || '').trim();
    if (!pid) return;
    const matched = (allPatients || []).find(p => p.patient_id === pid);
    if (matched) syncFollowUpModalFieldsFromPatient(matched);
  });

  window.closeFollowUpScheduleModal = function () {
    followUpScheduleModal?.classList.remove('open');
  };

  followUpScheduleModal?.addEventListener('click', (e) => {
    if (e.target === followUpScheduleModal) closeFollowUpScheduleModal();
  });

  window.submitFollowUpSchedule = async function () {
    const pid = (document.getElementById('fuModalPatientId')?.value || '').trim()
      || (document.getElementById('fuModalPatientSelect')?.value || '').trim();
    const nextDate = (document.getElementById('fuModalDate')?.value || '').trim();
    const mode = (document.getElementById('fuModalMode')?.value || 'Face-to-Face').trim();
    const doctor = (document.getElementById('fuModalDoctor')?.value || '').trim();
    const notes = (document.getElementById('fuModalNotes')?.value || '').trim();

    if (!pid) {
      showToast('Please select a patient record.', 2800, 'error');
      return;
    }
    if (!nextDate) {
      showToast('Please select a follow-up date.', 2800, 'error');
      return;
    }
    const parsed = new Date(nextDate + 'T00:00:00');
    if (!isNaN(parsed.getTime()) && parsed.getDay() === 0) {
      showToast('Clinics are closed on Sundays. Please pick a Monday to Saturday date.', 3200, 'error');
      return;
    }

    const btn = document.getElementById('btnSubmitFollowUpModal');
    setButtonLoading(btn, true, 'Saving...');

    try {
      const resp = await fetch('/sdn/api/patients.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'schedule_followup',
          patient_id: pid,
          next_visit_date: nextDate,
          follow_up_mode: mode,
          assigned_doctor: doctor,
          follow_up_notes: notes
        })
      });
      const res = await resp.json().catch(() => null);

      if (resp.status === 401) {
        showToast('Your staff session expired. Please sign in again.', 3600, 'error');
        return;
      }

      if (res && res.success) {
        showToast(res.message || 'Follow-up schedule saved.');
        closeFollowUpScheduleModal();
        await loadData();
      } else {
        showToast((res && res.message) || 'Could not save follow-up schedule.', 3200, 'error');
      }
    } catch (err) {
      showToast('Network error while saving follow-up.', 3000, 'error');
    } finally {
      setButtonLoading(btn, false);
    }
  };

  document.getElementById('fuSearchInput')?.addEventListener('input', staffDebounce((e) => {
    fuSearch = e.target.value.trim();
    renderFollowUps();
  }, 250));
  document.getElementById('fuStatusFilter')?.addEventListener('change', (e) => {
    fuStatus = e.target.value;
    renderFollowUps();
  });
  document.getElementById('fuModeFilter')?.addEventListener('change', (e) => {
    fuMode = e.target.value;
    renderFollowUps();
  });
  document.getElementById('fuDateRangeFilter')?.addEventListener('change', (e) => {
    fuDateRange = e.target.value;
    renderFollowUps();
  });
  document.getElementById('fuDoctorFilter')?.addEventListener('change', (e) => {
    fuDoctor = e.target.value;
    renderFollowUps();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && followUpScheduleModal?.classList.contains('open')) {
      closeFollowUpScheduleModal();
    }
  });

  function escapeHtml(str) {
    if (!str) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function ucFirst(str) {
    if (!str) return '';
    return str.charAt(0).toUpperCase() + str.slice(1);
  }

  loadData().finally(() => {
    startStaffLiveSync();
  });

  window.openResolveInquiryModal = function (patientId, patientName) {
    const existing = document.getElementById('staffResolveInquiryModal');
    if (existing) existing.remove();

    const modal = document.createElement('div');
    modal.id = 'staffResolveInquiryModal';
    modal.className = 'clean-modal-backdrop open';
    modal.style.zIndex = '99999';
    modal.innerHTML = `
      <div class="clean-modal-box" style="max-width:480px;">
        <div class="clean-modal-header">
          <div>
            <h3>Resolve Patient Inquiry</h3>
            <p style="font-size:0.78rem; color:#64748b; margin-top:2px;">Mark inquiry for ${escapeHtml(patientName || patientId)} as resolved</p>
          </div>
          <button type="button" class="clean-modal-close" id="staffResolveClose">&times;</button>
        </div>
        <div class="clean-modal-body" style="display:flex; flex-direction:column; gap:0.75rem;">
          <div class="form-group-clean">
            <label for="staffInquiryResolutionNote">Resolution Remarks (Optional)</label>
            <textarea id="staffInquiryResolutionNote" class="form-control-clean" rows="3" placeholder="e.g. Inquirer contacted; consultation schedule and clinic requirements explained."></textarea>
          </div>
        </div>
        <div class="clean-modal-footer">
          <button type="button" class="btn-clean outline" id="staffResolveCancel">Cancel</button>
          <button type="button" class="btn-clean primary" id="staffResolveConfirm">Resolve Inquiry</button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);

    const cleanup = () => modal.remove();
    modal.querySelector('#staffResolveClose')?.addEventListener('click', cleanup);
    modal.querySelector('#staffResolveCancel')?.addEventListener('click', cleanup);

    const btnConfirm = modal.querySelector('#staffResolveConfirm');
    btnConfirm?.addEventListener('click', async () => {
      const note = (modal.querySelector('#staffInquiryResolutionNote')?.value || '').trim();
      setButtonLoading(btnConfirm, true, 'Resolving...');
      try {
        const res = await fetch('/sdn/api/patients.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'completed', patient_id: patientId, note })
        }).then(r => r.json());
        if (res && res.success) {
          cleanup();
          showToast('Inquiry resolved and completed.');
          loadData();
        } else {
          showToast(res?.message || 'Could not resolve inquiry.', 2800, 'error');
        }
      } catch (e) {
        showToast('Server error resolving inquiry.', 2800, 'error');
      } finally {
        if (btnConfirm.isConnected) setButtonLoading(btnConfirm, false);
      }
    });
  };

  // ── 16. Hardware-Ready SMS Appointment Reminder Module (Gmail-Style Inbox) ──
  let smsReminderData = {
    gateway: { mode: 'SIMULATION', label: 'Ready (Simulation / Outbox Mode)', tooltip: '' },
    counts: { total_confirmed: 0, tomorrow_unreminded: 0, pending_count: 0, reminded_count: 0, sent_today: 0 },
    appointments: [],
    logs: []
  };
  let smsActiveFolder = 'pending'; // 'pending' | 'tomorrow' | 'sent' | 'all'
  const smsSelectedIds = new Set();
  let smsDetailState = null; // null | { mode: 'appointment'|'compose'|'log', appointmentId?, logId?, item?, log?, dirty: boolean }
  let activeSmsPreviewItem = null;

  const SMS_FOLDER_TITLES = {
    pending: 'Inbox · Pending',
    tomorrow: "Tomorrow's Visits",
    sent: 'Sent & Outbox',
    all: 'All Confirmed'
  };

  function updateSmsNavBadgeFromPatients() {
    const badge = document.getElementById('navSmsBadge');
    if (!badge) return;
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    const tomorrowYmd = `${tomorrow.getFullYear()}-${String(tomorrow.getMonth() + 1).padStart(2, '0')}-${String(tomorrow.getDate()).padStart(2, '0')}`;
    const count = (allPatients || []).filter(p => {
      if (isInquiryRecord(p)) return false;
      const st = String(p.status || '').toLowerCase().trim();
      if (!['approved', 'confirmed', 'scheduled', 'rescheduled'].includes(st)) return false;
      const dt = String(p.appointment_date || '').slice(0, 10);
      if (dt !== tomorrowYmd) return false;
      return String(p.reminder_status || '').toLowerCase() !== 'sent';
    }).length;
    badge.textContent = String(count);
    badge.style.display = count > 0 ? '' : 'none';
  }

  function syncSmsHeaderAndKpis() {
    const gw = smsReminderData.gateway || {};
    const counts = smsReminderData.counts || {};
    const appts = smsReminderData.appointments || [];
    const logs = smsReminderData.logs || [];

    const gwLabel = document.getElementById('staffSmsGatewayLabel');
    const gwPill = document.getElementById('staffSmsGatewayPill');
    const gwHint = document.getElementById('smsPreviewGatewayHint');
    const detailGwHint = document.getElementById('smsDetailGatewayHint');
    const detailGwText = document.getElementById('smsDetailGatewayText');
    const gwShort = gw.label || 'Ready (Simulation / Outbox Mode)';
    const text = `Gateway Status: ${gwShort}`;
    if (gwLabel) gwLabel.textContent = text;
    if (gwPill && gw.tooltip) gwPill.setAttribute('title', gw.tooltip);
    if (gwHint) gwHint.textContent = text;
    if (detailGwHint) detailGwHint.textContent = text;
    if (detailGwText) detailGwText.textContent = gwShort.replace(/^Ready\s*\((.+)\)$/i, '$1');

    const pendingCount = appts.filter(a => !a.is_reminded).length;
    const tomorrowCount = appts.filter(a => Boolean(a.is_tomorrow)).length;
    setElText('smsFolderCountPending', pendingCount);
    setElText('smsFolderCountTomorrow', tomorrowCount);
    setElText('smsFolderCountSent', logs.length);
    setElText('smsFolderCountAll', appts.length);
    setElText('smsRailSentToday', Number(counts.sent_today || 0));

    const navBadge = document.getElementById('navSmsBadge');
    if (navBadge) {
      const tom = Number(counts.tomorrow_unreminded || 0);
      navBadge.textContent = String(tom);
      navBadge.style.display = tom > 0 ? '' : 'none';
    }

    const bulkLbl = document.getElementById('btnSendBulkTomorrowLabel');
    const bulkBtn = document.getElementById('btnSendBulkTomorrowSms');
    const tomCount = Number(counts.tomorrow_unreminded || 0);
    if (bulkLbl) {
      bulkLbl.textContent = tomCount > 0
        ? `Send Tomorrow's Reminders (${tomCount})`
        : "Send Tomorrow's Reminders";
    }
    if (bulkBtn) {
      bulkBtn.disabled = tomCount === 0;
    }
  }

  function buildSmsUri(mobile, body) {
    if (!mobile) return '#';
    return `sms:${mobile}?body=${encodeURIComponent(body || '')}`;
  }

  function getSmsVisibleItems() {
    const q = (document.getElementById('smsMailSearchInput')?.value || '').toLowerCase().trim();
    if (smsActiveFolder === 'sent') {
      return (smsReminderData.logs || []).filter(lg => {
        if (!q) return true;
        const hay = `${lg.recipient_name || ''} ${lg.mobile_number || ''} ${lg.reference_no || ''} ${lg.department || ''} ${lg.sent_by_name || ''} ${lg.message_body || ''} ${lg.status || ''}`.toLowerCase();
        return hay.includes(q);
      });
    }
    return (smsReminderData.appointments || []).filter(item => {
      if (smsActiveFolder === 'pending' && item.is_reminded) return false;
      if (smsActiveFolder === 'tomorrow' && !item.is_tomorrow) return false;
      if (q) {
        const hay = `${item.patient_name || ''} ${item.reference_no || ''} ${item.patient_id || ''} ${item.mobile_number || ''} ${item.guardian_name || ''} ${item.department || ''} ${item.appointment_date_formatted || ''} ${item.default_message || ''}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
  }

  function syncSmsSelectionToolbar(visibleItems) {
    const isSentFolder = smsActiveFolder === 'sent';
    const selectAllWrap = document.getElementById('smsSelectAllWrap');
    const selectAllCb = document.getElementById('smsSelectAllCheckbox');
    const sendSelBtn = document.getElementById('btnSendSelectedSms');
    const sendSelLbl = document.getElementById('btnSendSelectedSmsLabel');
    const clearBtn = document.getElementById('btnClearSmsSelection');
    const folderHeading = document.getElementById('smsActiveFolderTitle');

    if (folderHeading) {
      folderHeading.textContent = SMS_FOLDER_TITLES[smsActiveFolder] || 'Inbox · Pending';
    }
    if (selectAllWrap) {
      selectAllWrap.style.display = isSentFolder ? 'none' : 'inline-flex';
    }

    if (isSentFolder) {
      if (sendSelBtn) sendSelBtn.style.display = 'none';
      if (clearBtn) clearBtn.style.display = 'none';
      return;
    }

    // Prune stale selections not in current confirmed appointments
    const validPhoneIds = new Set(
      (smsReminderData.appointments || []).filter(a => Boolean(a.mobile_number)).map(a => Number(a.appointment_id))
    );
    Array.from(smsSelectedIds).forEach(id => {
      if (!validPhoneIds.has(id)) smsSelectedIds.delete(id);
    });

    const selectableVisible = (visibleItems || []).filter(a => Boolean(a.mobile_number)).map(a => Number(a.appointment_id));
    const checkedVisibleCount = selectableVisible.filter(id => smsSelectedIds.has(id)).length;

    if (selectAllCb) {
      selectAllCb.disabled = selectableVisible.length === 0;
      selectAllCb.checked = selectableVisible.length > 0 && checkedVisibleCount === selectableVisible.length;
      selectAllCb.indeterminate = checkedVisibleCount > 0 && checkedVisibleCount < selectableVisible.length;
    }

    const totalSel = smsSelectedIds.size;
    if (sendSelBtn) {
      sendSelBtn.style.display = totalSel > 0 ? 'inline-flex' : 'none';
      sendSelBtn.disabled = totalSel === 0;
    }
    if (sendSelLbl) {
      sendSelLbl.textContent = totalSel > 0 ? `Send Selected (${totalSel})` : 'Send Selected';
    }
    if (clearBtn) {
      clearBtn.style.display = totalSel > 0 ? 'inline-block' : 'none';
    }
    if (folderHeading) {
      folderHeading.style.display = totalSel > 0 ? 'none' : 'inline';
    }
  }

  function renderSmsMailbox() {
    const listPane = document.getElementById('smsMailListPane');
    const detailPane = document.getElementById('smsMailDetailPane');
    const toolbar = document.getElementById('smsMailToolbar');
    const rangeLbl = document.getElementById('smsMailRangeLabel');
    if (!listPane) return;

    const isDetailOpen = Boolean(smsDetailState);
    if (detailPane) detailPane.style.display = isDetailOpen ? 'flex' : 'none';
    listPane.style.display = isDetailOpen ? 'none' : 'flex';
    if (toolbar) toolbar.style.display = isDetailOpen ? 'none' : 'flex';

    const items = getSmsVisibleItems();
    syncSmsSelectionToolbar(items);

    const total = items.length;
    if (rangeLbl) {
      rangeLbl.textContent = total > 0 ? `1–${total} of ${total}` : '0 of 0';
    }

    if (!total) {
      const emptyMsg = smsActiveFolder === 'sent'
        ? 'No SMS reminders have been logged yet.'
        : (smsActiveFolder === 'tomorrow'
          ? 'No confirmed appointments scheduled for tomorrow.'
          : (smsActiveFolder === 'pending'
            ? 'Inbox clear — all upcoming confirmed appointments have been reminded.'
            : 'No upcoming confirmed appointments match your search.'));
      listPane.innerHTML = `<div class="sms-mail-empty">${escapeHtml(emptyMsg)}</div>`;
      return;
    }

    if (smsActiveFolder === 'sent') {
      listPane.innerHTML = items.map(lg => {
        const stLower = String(lg.status || '').toLowerCase();
        const isFailed = stLower.includes('fail');
        const isQueued = stLower.includes('queue');
        const stCls = isFailed ? 'is-failed' : (isQueued ? 'is-pending' : 'is-sent');
        const iconCls = isFailed ? 'is-failed-icon' : 'is-sent-icon';
        const iconSvg = isFailed
          ? '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>'
          : '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';
        const subject = `${lg.department || 'Outpatient'} · ${lg.reference_no || lg.patient_id || 'SMS'}`;
        return `
          <div class="sms-mail-row is-read" role="listitem" tabindex="0" onclick="openSmsDetailLog(${Number(lg.id)})" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openSmsDetailLog(${Number(lg.id)});}">
            <div class="sms-row-leading">
              <span class="sms-row-star ${iconCls}" title="${escapeHtml(lg.status || 'Sent')}">${iconSvg}</span>
            </div>
            <div class="sms-row-sender">
              <span class="sms-row-sender-name">${escapeHtml(lg.recipient_name || 'Patient')}</span>
              <span class="sms-row-sender-sub">${escapeHtml(lg.mobile_number || '—')}</span>
            </div>
            <div class="sms-row-subject">
              <span class="sms-row-subject-bold">${escapeHtml(subject)}</span>
              <span class="sms-row-snippet"> — ${escapeHtml(lg.message_body || '')}</span>
            </div>
            <div class="sms-row-meta">
              <span class="sms-status-pill ${stCls}">${escapeHtml(lg.status || 'Sent')}</span>
              <span class="sms-row-date">${escapeHtml(lg.sent_at_label || lg.sent_at || '—')}</span>
            </div>
          </div>
        `;
      }).join('');
      return;
    }

    listPane.innerHTML = items.map(item => {
      const apptId = Number(item.appointment_id);
      const hasPhone = Boolean(item.mobile_number);
      const isChecked = hasPhone && smsSelectedIds.has(apptId);
      const rowStateCls = `${item.is_reminded ? 'is-read' : 'is-unread'}${isChecked ? ' is-selected' : ''}`;
      const guardianPill = item.contact_source === 'guardian'
        ? '<span class="sms-tag is-guardian" title="Resolved from primary account holder">Guardian</span>'
        : '';
      const subLine = hasPhone
        ? `${escapeHtml(item.mobile_number)}${guardianPill}`
        : '<span class="sms-mobile-missing">No +639 mobile</span>';
      const starSvg = item.is_tomorrow
        ? '<svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>'
        : '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>';
      const subject = `${item.department || 'Outpatient'} · ${item.reference_no || item.patient_id || ''}`;
      const statusPill = item.is_reminded
        ? '<span class="sms-status-pill is-sent">Sent</span>'
        : '<span class="sms-status-pill is-pending">Pending</span>';

      return `
        <div class="sms-mail-row ${rowStateCls}" role="listitem" tabindex="0" onclick="openSmsDetailAppointment(${apptId})" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openSmsDetailAppointment(${apptId});}">
          <div class="sms-row-leading">
            <label class="sms-row-check" onclick="event.stopPropagation()">
              <input type="checkbox" ${isChecked ? 'checked' : ''} ${hasPhone ? '' : 'disabled'} aria-label="Select ${escapeHtml(item.patient_name || 'patient')}" onchange="toggleSmsRowSelect(${apptId}, this.checked)">
            </label>
            <span class="sms-row-star ${item.is_tomorrow ? 'is-tomorrow' : ''}" title="${item.is_tomorrow ? "Tomorrow's visit" : 'Upcoming visit'}">${starSvg}</span>
          </div>
          <div class="sms-row-sender">
            <span class="sms-row-sender-name">${escapeHtml(item.patient_name || 'Patient')}</span>
            <span class="sms-row-sender-sub">${subLine}</span>
          </div>
          <div class="sms-row-subject">
            <span class="sms-row-subject-bold">${escapeHtml(subject)}</span>
            <span class="sms-row-snippet"> — ${escapeHtml(item.default_message || '')}</span>
          </div>
          <div class="sms-row-meta">
            ${statusPill}
            <span class="sms-row-date">${escapeHtml(item.appointment_date_formatted || item.appointment_date || '—')}</span>
          </div>
        </div>
      `;
    }).join('');
  }
  window.renderSmsMailbox = renderSmsMailbox;
  window.renderSmsRemindersTables = renderSmsMailbox;

  window.setSmsFolder = function (folder) {
    smsActiveFolder = SMS_FOLDER_TITLES[folder] ? folder : 'pending';
    smsSelectedIds.clear();
    smsDetailState = null;
    document.querySelectorAll('#view-sms-reminders .sms-folder-item').forEach(btn => {
      const isAct = btn.getAttribute('data-sms-folder') === smsActiveFolder;
      btn.classList.toggle('active', isAct);
      btn.setAttribute('aria-selected', isAct ? 'true' : 'false');
    });
    renderSmsMailbox();
  };

  window.toggleSmsRowSelect = function (appointmentId, checked) {
    const id = Number(appointmentId);
    if (!id) return;
    if (checked) smsSelectedIds.add(id);
    else smsSelectedIds.delete(id);
    renderSmsMailbox();
  };

  window.toggleSmsSelectAll = function (checked) {
    const visible = getSmsVisibleItems().filter(a => Boolean(a.mobile_number));
    visible.forEach(a => {
      const id = Number(a.appointment_id);
      if (checked) smsSelectedIds.add(id);
      else smsSelectedIds.delete(id);
    });
    renderSmsMailbox();
  };

  window.clearSmsSelection = function () {
    smsSelectedIds.clear();
    renderSmsMailbox();
  };

  function syncSmsDetailCharCount() {
    const ta = document.getElementById('smsDetailMessageBody');
    const counter = document.getElementById('smsDetailCharCount');
    const nativeLink = document.getElementById('smsDetailNativeLink');
    const text = ta ? ta.value : '';
    const len = text.length;
    const segments = Math.max(1, Math.ceil(len / 160));
    if (counter) counter.textContent = `${len} / 160 chars (${segments} SMS)`;
    const mobile = smsDetailState && smsDetailState.item
      ? smsDetailState.item.mobile_number
      : (smsDetailState && smsDetailState.log ? smsDetailState.log.mobile_number : '');
    if (nativeLink) {
      if (mobile) {
        nativeLink.href = buildSmsUri(mobile, text);
        nativeLink.style.display = 'inline-flex';
      } else {
        nativeLink.href = '#';
        nativeLink.style.display = 'none';
      }
    }
  }

  window.onSmsDetailMessageInput = function () {
    if (smsDetailState) smsDetailState.dirty = true;
    syncSmsDetailCharCount();
  };

  function populateSmsDetailForAppointment(item, isComposeMode) {
    const statusPill = document.getElementById('smsDetailStatusPill');
    const recipientWrap = document.getElementById('smsComposeRecipientWrap');
    const auditRow = document.getElementById('smsDetailAuditRow');
    const guardianNote = document.getElementById('smsDetailGuardianNote');
    const missingBanner = document.getElementById('smsDetailMissingPhone');
    const composerWrap = document.getElementById('smsDetailComposerWrap');
    const auditBox = document.getElementById('smsDetailAuditBox');
    const ta = document.getElementById('smsDetailMessageBody');
    const sendBtn = document.getElementById('btnSmsDetailSend');
    const followUpBtn = document.getElementById('btnSmsDetailFollowUp');
    const cancelBtn = document.getElementById('btnSmsDetailCancel');

    if (recipientWrap) recipientWrap.style.display = isComposeMode ? 'flex' : 'none';
    if (auditRow) auditRow.style.display = 'none';
    if (auditBox) auditBox.style.display = 'none';
    if (composerWrap) composerWrap.style.display = 'flex';
    if (followUpBtn) followUpBtn.style.display = 'none';
    if (cancelBtn) cancelBtn.textContent = 'Cancel';

    if (!item) {
      setElText('smsDetailTo', 'No confirmed appointments available');
      setElText('smsDetailDeptSched', '—');
      setElText('smsDetailRef', '—');
      if (statusPill) {
        statusPill.className = 'sms-status-pill is-pending';
        statusPill.textContent = 'Draft';
      }
      if (guardianNote) guardianNote.style.display = 'none';
      if (missingBanner) missingBanner.style.display = 'none';
      if (ta) ta.value = '';
      if (sendBtn) {
        sendBtn.style.display = 'inline-flex';
        sendBtn.disabled = true;
      }
      syncSmsDetailCharCount();
      return;
    }

    const hasPhone = Boolean(item.mobile_number);
    setElText('smsDetailTo', `${item.patient_name || 'Patient'}${hasPhone ? ' (' + item.mobile_number + ')' : ''}`);
    setElText('smsDetailDeptSched', `${item.department || ''} · ${item.appointment_date_formatted || item.appointment_date || ''} · ${item.time_slot || ''}`);
    setElText('smsDetailRef', item.reference_no || item.patient_id || '—');

    if (statusPill) {
      if (item.is_reminded) {
        statusPill.className = 'sms-status-pill is-sent';
        statusPill.textContent = item.last_reminded_label ? `Sent · ${item.last_reminded_label}` : 'Sent';
      } else {
        statusPill.className = 'sms-status-pill is-pending';
        statusPill.textContent = item.is_tomorrow ? 'Pending · Tomorrow' : 'Pending';
      }
    }

    if (guardianNote) {
      if (item.contact_source === 'guardian' && hasPhone) {
        guardianNote.style.display = 'block';
        guardianNote.textContent = `Dependent appointment: automatically sending to primary account holder (${item.guardian_name || 'Guardian'}) at ${item.mobile_number}.`;
      } else {
        guardianNote.style.display = 'none';
      }
    }
    if (missingBanner) {
      missingBanner.style.display = hasPhone ? 'none' : 'block';
    }
    if (ta) {
      ta.value = item.default_message || '';
      ta.disabled = !hasPhone;
    }
    if (sendBtn) {
      sendBtn.style.display = 'inline-flex';
      sendBtn.disabled = !hasPhone;
    }
    syncSmsDetailCharCount();
  }

  window.openSmsDetailAppointment = function (appointmentId) {
    const item = (smsReminderData.appointments || []).find(a => Number(a.appointment_id) === Number(appointmentId));
    if (!item) return;
    smsDetailState = { mode: 'appointment', appointmentId: Number(item.appointment_id), item, dirty: false };
    populateSmsDetailForAppointment(item, false);
    renderSmsMailbox();
  };

  window.openSmsComposePane = function () {
    const appts = (smsReminderData.appointments || []).slice().sort((a, b) => {
      if (a.is_reminded !== b.is_reminded) return a.is_reminded ? 1 : -1;
      if (a.is_tomorrow !== b.is_tomorrow) return a.is_tomorrow ? -1 : 1;
      return String(a.appointment_date || '').localeCompare(String(b.appointment_date || ''));
    });

    const selectEl = document.getElementById('smsComposeRecipientSelect');
    if (selectEl) {
      if (!appts.length) {
        selectEl.innerHTML = '<option value="">No upcoming confirmed appointments available</option>';
      } else {
        selectEl.innerHTML = appts.map(a => {
          const phoneLbl = a.mobile_number || 'No mobile';
          const tag = a.is_reminded ? 'Sent' : (a.is_tomorrow ? 'Tomorrow' : 'Pending');
          return `<option value="${Number(a.appointment_id)}">${escapeHtml(a.patient_name || 'Patient')} (${escapeHtml(phoneLbl)}) · ${escapeHtml(a.department || '')} · ${escapeHtml(a.appointment_date_formatted || '')} · ${escapeHtml(a.reference_no || '')} [${tag}]</option>`;
        }).join('');
      }
    }

    const first = appts[0] || null;
    smsDetailState = { mode: 'compose', appointmentId: first ? Number(first.appointment_id) : 0, item: first, dirty: false };
    populateSmsDetailForAppointment(first, true);
    renderSmsMailbox();
  };

  window.onSmsComposeRecipientChange = function (apptIdStr) {
    const item = (smsReminderData.appointments || []).find(a => Number(a.appointment_id) === Number(apptIdStr)) || null;
    smsDetailState = { mode: 'compose', appointmentId: item ? Number(item.appointment_id) : 0, item, dirty: false };
    populateSmsDetailForAppointment(item, true);
  };

  window.openSmsDetailLog = function (logId) {
    const lg = (smsReminderData.logs || []).find(x => Number(x.id) === Number(logId));
    if (!lg) return;
    const matchingAppt = (smsReminderData.appointments || []).find(a =>
      (lg.appointment_id && Number(a.appointment_id) === Number(lg.appointment_id))
      || (lg.patient_id && String(a.patient_id) === String(lg.patient_id))
    ) || null;

    smsDetailState = { mode: 'log', logId: Number(lg.id), log: lg, item: matchingAppt, dirty: false };

    const statusPill = document.getElementById('smsDetailStatusPill');
    const recipientWrap = document.getElementById('smsComposeRecipientWrap');
    const auditRow = document.getElementById('smsDetailAuditRow');
    const guardianNote = document.getElementById('smsDetailGuardianNote');
    const missingBanner = document.getElementById('smsDetailMissingPhone');
    const composerWrap = document.getElementById('smsDetailComposerWrap');
    const auditBox = document.getElementById('smsDetailAuditBox');
    const auditBody = document.getElementById('smsDetailAuditMessage');
    const sendBtn = document.getElementById('btnSmsDetailSend');
    const followUpBtn = document.getElementById('btnSmsDetailFollowUp');
    const cancelBtn = document.getElementById('btnSmsDetailCancel');
    const nativeLink = document.getElementById('smsDetailNativeLink');

    if (recipientWrap) recipientWrap.style.display = 'none';
    if (guardianNote) guardianNote.style.display = 'none';
    if (missingBanner) missingBanner.style.display = 'none';
    if (composerWrap) composerWrap.style.display = 'none';
    if (auditBox) auditBox.style.display = 'flex';
    if (auditRow) auditRow.style.display = 'flex';
    if (sendBtn) sendBtn.style.display = 'none';
    if (cancelBtn) cancelBtn.textContent = 'Close';
    if (followUpBtn) {
      followUpBtn.style.display = (matchingAppt && matchingAppt.mobile_number) ? 'inline-flex' : 'none';
    }

    setElText('smsDetailTo', `${lg.recipient_name || 'Patient'} (${lg.mobile_number || '—'})`);
    setElText('smsDetailDeptSched', `${lg.department || 'Outpatient'} · ${lg.appointment_date_formatted || '—'}${lg.time_slot ? ' · ' + lg.time_slot : ''}`);
    setElText('smsDetailRef', lg.reference_no || lg.patient_id || '—');
    setElText('smsDetailAudit', `${lg.sent_at_label || lg.sent_at || '—'} · By ${lg.sent_by_name || 'Staff'} · ${lg.gateway_mode || 'SIMULATION'}${lg.gateway_response ? ' (' + lg.gateway_response + ')' : ''}`);
    if (auditBody) auditBody.textContent = lg.message_body || '';

    if (statusPill) {
      const stLower = String(lg.status || '').toLowerCase();
      statusPill.className = 'sms-status-pill ' + (stLower.includes('fail') ? 'is-failed' : (stLower.includes('queue') ? 'is-pending' : 'is-sent'));
      statusPill.textContent = lg.status || 'Sent';
    }
    if (nativeLink) {
      if (lg.mobile_number) {
        nativeLink.href = buildSmsUri(lg.mobile_number, lg.message_body || '');
        nativeLink.style.display = 'inline-flex';
      } else {
        nativeLink.style.display = 'none';
      }
    }
    renderSmsMailbox();
  };

  window.switchSentLogToFollowUpComposer = function () {
    if (!smsDetailState || !smsDetailState.item) return;
    const item = smsDetailState.item;
    smsDetailState = { mode: 'appointment', appointmentId: Number(item.appointment_id), item, dirty: false };
    populateSmsDetailForAppointment(item, false);
    renderSmsMailbox();
  };

  window.resetSmsDetailTemplate = function () {
    if (!smsDetailState || !smsDetailState.item) return;
    const ta = document.getElementById('smsDetailMessageBody');
    if (ta) ta.value = smsDetailState.item.default_message || '';
    smsDetailState.dirty = false;
    syncSmsDetailCharCount();
  };

  window.closeSmsDetailPane = function () {
    smsDetailState = null;
    renderSmsMailbox();
  };

  window.sendSmsFromDetailPane = async function () {
    if (!smsDetailState || !smsDetailState.item) return;
    const apptId = Number(smsDetailState.item.appointment_id || 0);
    const msg = (document.getElementById('smsDetailMessageBody')?.value || '').trim();
    if (!apptId) return;
    if (!msg) {
      showToast('Please enter a reminder message before sending.', 3000, 'error');
      return;
    }
    const btn = document.getElementById('btnSmsDetailSend');
    const ok = await window.sendSingleSmsReminder(apptId, msg, btn);
    if (ok) {
      smsSelectedIds.delete(apptId);
      smsDetailState = null;
      renderSmsMailbox();
    }
  };

  window.sendSelectedSmsReminders = async function () {
    const ids = Array.from(smsSelectedIds);
    if (!ids.length) {
      showToast('Select at least one confirmed appointment first.', 2800, 'error');
      return;
    }
    const accepted = await showConfirm({
      title: 'Send Selected SMS Reminders',
      message: `Dispatch standardized MMWGH SMS reminders to ${ids.length} selected confirmed patient${ids.length === 1 ? '' : 's'}?`,
      confirmText: `Send ${ids.length} Reminder${ids.length === 1 ? '' : 's'}`,
      cancelText: 'Cancel',
      danger: false
    });
    if (!accepted) return;

    const btn = document.getElementById('btnSendSelectedSms');
    setButtonLoading(btn, true, 'Sending...');
    try {
      const res = await fetch('/sdn/api/sms-reminder.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'send_selected', appointment_ids: ids })
      }).then(r => r.json());
      if (!res || !res.success) {
        showToast((res && res.message) || 'Could not dispatch selected SMS reminders.', 3400, 'error');
        return;
      }
      smsSelectedIds.clear();
      showToast(res.message || 'Selected SMS reminders dispatched.');
      await loadSmsRemindersView(false);
      schedulePatientsSync();
    } catch (e) {
      showToast('Network error dispatching selected reminders.', 3200, 'error');
    } finally {
      setButtonLoading(btn, false);
    }
  };

  async function loadSmsRemindersView(showFeedback = false) {
    try {
      const res = await fetch('/sdn/api/sms-reminder.php?scope=upcoming&_=' + Date.now(), {
        credentials: 'same-origin',
        cache: 'no-store'
      }).then(r => r.json());
      if (!res || !res.success) {
        if (showFeedback) showToast((res && res.message) || 'Could not load SMS reminders.', 3000, 'error');
        return null;
      }
      smsReminderData = {
        gateway: res.gateway || smsReminderData.gateway,
        counts: res.counts || smsReminderData.counts,
        appointments: Array.isArray(res.appointments) ? res.appointments : [],
        logs: Array.isArray(res.logs) ? res.logs : []
      };
      syncSmsHeaderAndKpis();
      // Preserve in-progress inline compose/reading view during 5s background polling
      if (smsDetailState && smsDetailState.appointmentId) {
        const refreshed = smsReminderData.appointments.find(a => Number(a.appointment_id) === Number(smsDetailState.appointmentId));
        if (refreshed) smsDetailState.item = refreshed;
      }
      renderSmsMailbox();
      if (showFeedback) showToast('SMS reminders refreshed.');
      return smsReminderData;
    } catch (e) {
      if (showFeedback) showToast('Network error loading SMS reminders.', 3000, 'error');
      return null;
    }
  }
  window.loadSmsRemindersView = loadSmsRemindersView;

  function syncSmsPreviewCharCount() {
    const ta = document.getElementById('smsPreviewMessageBody');
    const counter = document.getElementById('smsPreviewCharCount');
    const nativeLink = document.getElementById('smsPreviewNativeLink');
    const text = ta ? ta.value : '';
    const len = text.length;
    const segments = Math.max(1, Math.ceil(len / 160));
    if (counter) counter.textContent = `${len} / 160 chars (${segments} SMS)`;
    if (nativeLink && activeSmsPreviewItem && activeSmsPreviewItem.mobile_number) {
      nativeLink.href = buildSmsUri(activeSmsPreviewItem.mobile_number, text);
    }
  }
  window.syncSmsPreviewCharCount = syncSmsPreviewCharCount;

  function openSmsModalWithItem(item) {
    if (!item) return;
    if (!item.mobile_number) {
      showToast('No valid Philippine mobile number (+639XXXXXXXXX) on file for this patient or guardian.', 3400, 'error');
      return;
    }
    activeSmsPreviewItem = item;
    const modal = document.getElementById('smsReminderPreviewModal');
    const idInp = document.getElementById('smsPreviewApptId');
    const ta = document.getElementById('smsPreviewMessageBody');
    const guardianNote = document.getElementById('smsPreviewGuardianNote');
    const nativeLink = document.getElementById('smsPreviewNativeLink');

    if (idInp) idInp.value = String(item.appointment_id || '');
    setElText('smsPreviewPatient', item.patient_name || 'Patient');
    setElText('smsPreviewMobile', item.mobile_number || '—');
    setElText('smsPreviewDeptRef', `${item.department || ''} · ${item.reference_no || item.patient_id || ''}`);
    setElText('smsPreviewSchedule', `${item.appointment_date_formatted || item.appointment_date || ''} · ${item.time_slot || ''}`);
    if (guardianNote) {
      if (item.contact_source === 'guardian') {
        guardianNote.style.display = 'block';
        guardianNote.textContent = `Dependent appointment: sending to primary account holder (${item.guardian_name || 'Guardian'}) at ${item.mobile_number}.`;
      } else {
        guardianNote.style.display = 'none';
      }
    }
    if (ta) ta.value = item.default_message || '';
    if (nativeLink) nativeLink.href = buildSmsUri(item.mobile_number, item.default_message || '');
    syncSmsPreviewCharCount();
    modal?.classList.add('open');
  }

  window.openSmsReminderModal = function (appointmentId) {
    const item = (smsReminderData.appointments || []).find(a => Number(a.appointment_id) === Number(appointmentId));
    if (item) {
      openSmsModalWithItem(item);
    }
  };

  window.openSmsPreviewForPatient = async function (patientId, appointmentId) {
    const data = await loadSmsRemindersView(false);
    const list = (data && data.appointments) ? data.appointments : (smsReminderData.appointments || []);
    const item = list.find(a =>
      (appointmentId && Number(a.appointment_id) === Number(appointmentId))
      || (patientId && String(a.patient_id) === String(patientId))
    );
    if (!item) {
      showToast('No upcoming confirmed appointment found for SMS reminder.', 3200, 'error');
      return;
    }
    openSmsModalWithItem(item);
  };

  window.closeSmsReminderModal = function () {
    document.getElementById('smsReminderPreviewModal')?.classList.remove('open');
    activeSmsPreviewItem = null;
  };

  window.resetSmsPreviewTemplate = function () {
    if (!activeSmsPreviewItem) return;
    const ta = document.getElementById('smsPreviewMessageBody');
    if (ta) ta.value = activeSmsPreviewItem.default_message || '';
    syncSmsPreviewCharCount();
  };

  window.sendSingleSmsReminder = async function (appointmentId, customMessage = null, triggerBtn = null) {
    if (!appointmentId) return false;
    if (triggerBtn) setButtonLoading(triggerBtn, true, 'Sending...');
    try {
      const payload = { action: 'send_single', appointment_id: Number(appointmentId) };
      if (customMessage !== null && String(customMessage).trim() !== '') {
        payload.message_body = String(customMessage).trim();
      }
      const res = await fetch('/sdn/api/sms-reminder.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      }).then(r => r.json());
      if (!res || !res.success) {
        showToast((res && res.message) || 'Failed to send SMS reminder.', 3400, 'error');
        return false;
      }
      showToast(res.message || 'SMS reminder sent.');
      await loadSmsRemindersView(false);
      schedulePatientsSync();
      return true;
    } catch (e) {
      showToast('Network error sending SMS reminder.', 3200, 'error');
      return false;
    } finally {
      if (triggerBtn) setButtonLoading(triggerBtn, false);
    }
  };

  window.confirmSendSmsFromModal = async function () {
    const apptId = Number(document.getElementById('smsPreviewApptId')?.value || 0);
    const msg = (document.getElementById('smsPreviewMessageBody')?.value || '').trim();
    if (!apptId) return;
    if (!msg) {
      showToast('Please enter a reminder message before sending.', 3000, 'error');
      return;
    }
    const btn = document.getElementById('btnConfirmSendSmsModal');
    const ok = await window.sendSingleSmsReminder(apptId, msg, btn);
    if (ok) closeSmsReminderModal();
  };

  window.sendBulkTomorrowSmsReminders = async function () {
    const count = Number(smsReminderData.counts?.tomorrow_unreminded || 0);
    if (count <= 0) {
      showToast('All confirmed appointments for tomorrow have already been reminded.', 3000);
      return;
    }
    const accepted = await showConfirm({
      title: "Send Tomorrow's SMS Reminders",
      message: `Dispatch standardized MMWGH SMS reminders to ${count} unreminded confirmed patient${count === 1 ? '' : 's'} scheduled tomorrow? Already-reminded patients will be skipped automatically.`,
      confirmText: `Send ${count} Reminder${count === 1 ? '' : 's'}`,
      cancelText: 'Cancel',
      danger: false
    });
    if (!accepted) return;

    const btn = document.getElementById('btnSendBulkTomorrowSms');
    setButtonLoading(btn, true, 'Sending...');
    try {
      const res = await fetch('/sdn/api/sms-reminder.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'send_bulk_tomorrow' })
      }).then(r => r.json());
      if (!res || !res.success) {
        showToast((res && res.message) || 'Could not dispatch bulk SMS reminders.', 3400, 'error');
        return;
      }
      showToast(res.message || 'Bulk SMS reminders dispatched.');
      await loadSmsRemindersView(false);
      schedulePatientsSync();
    } catch (e) {
      showToast('Network error dispatching bulk reminders.', 3200, 'error');
    } finally {
      setButtonLoading(btn, false);
    }
  };
});

window.closeAllDocPickers = function () {
  document.querySelectorAll('.doc-picker-pop.open').forEach(el => el.classList.remove('open'));
  document.querySelectorAll('.doc-picker-trigger[aria-expanded="true"]').forEach(el => el.setAttribute('aria-expanded', 'false'));
};

window.toggleDocPicker = function (event, btn, forceOpen) {
  if (event) {
    event.preventDefault();
    event.stopPropagation();
  }
  if (!btn || !btn.parentElement) return;
  const pop = btn.parentElement.querySelector('.doc-picker-pop');
  if (!pop) return;
  const willOpen = forceOpen ? true : !pop.classList.contains('open');

  document.querySelectorAll('.row-menu-pop.open').forEach(el => el.classList.remove('open'));
  document.querySelectorAll('.row-menu-btn[aria-expanded="true"]').forEach(el => el.setAttribute('aria-expanded', 'false'));
  window.closeAllDocPickers();
  if (!willOpen) return;

  const rect = btn.getBoundingClientRect();
  const popWidth = 310;
  pop.style.position = 'fixed';
  pop.style.width = popWidth + 'px';
  pop.style.left = Math.min(Math.max(8, rect.left), window.innerWidth - popWidth - 8) + 'px';

  pop.classList.add('open');
  const popHeight = Math.min(pop.scrollHeight || 280, 340);
  if (rect.bottom + 6 + popHeight > window.innerHeight - 12 && rect.top - 6 - popHeight > 12) {
    pop.style.top = (rect.top - popHeight - 6) + 'px';
  } else {
    pop.style.top = (rect.bottom + 6) + 'px';
  }
  btn.setAttribute('aria-expanded', 'true');
};

window.toggleRowMenu = function (event, btn) {
  event.preventDefault();
  event.stopPropagation();
  const pop = btn.parentElement.querySelector('.row-menu-pop');
  if (!pop) return;
  const willOpen = !pop.classList.contains('open');
  window.closeAllDocPickers();
  document.querySelectorAll('.row-menu-pop.open').forEach(el => el.classList.remove('open'));
  document.querySelectorAll('.row-menu-btn[aria-expanded="true"]').forEach(el => el.setAttribute('aria-expanded', 'false'));
  if (!willOpen) return;
  const rect = btn.getBoundingClientRect();
  pop.style.position = 'fixed';
  pop.style.top = (rect.bottom + 6) + 'px';
  pop.style.left = Math.max(8, rect.right - 176) + 'px';
  pop.classList.add('open');
  btn.setAttribute('aria-expanded', 'true');
};

document.addEventListener('click', () => {
  window.closeAllDocPickers();
  document.querySelectorAll('.row-menu-pop.open').forEach(el => el.classList.remove('open'));
  document.querySelectorAll('.row-menu-btn[aria-expanded="true"]').forEach(el => el.setAttribute('aria-expanded', 'false'));
});
