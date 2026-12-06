/* assets/js/book-appointment-v2.js
 * 4-Step Appointment Booking Controller
 */
document.addEventListener('DOMContentLoaded', () => {
  if (!document.getElementById('bookingFormWrapper')) return;

  const profile = window.BA_V2_PROFILE || { isLoggedIn: false };

  let currentStep = 1;
  const totalSteps = 4;
  let isSubmitting = false;

  const alertBox = document.getElementById('bookingAlert');
  const alertText = document.getElementById('bookingAlertText');
  const btnNext = document.getElementById('btnNextStep');
  const btnNextLabel = document.getElementById('btnNextLabel');
  const btnNextSpinner = document.getElementById('btnNextSpinner');
  const btnBack = document.getElementById('btnBackStep');
  const actionButtonBar = document.getElementById('actionButtonBar');
  const formWrapper = document.getElementById('bookingFormWrapper');
  const successModal = document.getElementById('bookingSuccessModal');
  const step2SidebarLabel = document.getElementById('step2SidebarLabel');
  const contentPane = document.querySelector('.ba-content');

  let scrollHideTimer = null;
  function showScrollIndicator() {
    if (!contentPane) return;
    contentPane.classList.add('is-scrolling');
    if (scrollHideTimer) clearTimeout(scrollHideTimer);
    scrollHideTimer = setTimeout(() => {
      contentPane.classList.remove('is-scrolling');
    }, 750);
  }

  if (contentPane) {
    contentPane.addEventListener('scroll', showScrollIndicator, { passive: true });
  }
  window.addEventListener('scroll', showScrollIndicator, { passive: true });

  function scrollFormToTop() {
    if (contentPane && typeof contentPane.scrollTo === 'function') {
      contentPane.scrollTo({ top: 0, behavior: 'smooth' });
    }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  const inquiryOnlyCheckbox = document.getElementById('inquiryOnlyCheckbox');
  const bookingForRadios = document.querySelectorAll('input[name="booking_for"]');
  const pillBookingMyself = document.getElementById('pillBookingMyself');
  const pillBookingDependent = document.getElementById('pillBookingDependent');
  const boxRelationshipToPatient = document.getElementById('boxRelationshipToPatient');
  const selectRelationshipToPatient = document.getElementById('selectRelationshipToPatient');
  const inputRelationshipOther = document.getElementById('inputRelationshipOther');
  const boxRelationshipOther = document.getElementById('boxRelationshipOther');

  const inputFirstName = document.getElementById('inputFirstName');
  const inputLastName = document.getElementById('inputLastName');
  const inputMiddleInitial = document.getElementById('inputMiddleInitial');
  const selectSuffix = document.getElementById('selectSuffix');
  const selectGender = document.getElementById('selectGender');
  const inputBirthdate = document.getElementById('inputBirthdate');
  const inputAge = document.getElementById('inputAge');
  const inputContactNumber = document.getElementById('inputContactNumber');
  const inputEmail = document.getElementById('inputEmail');
  const inputAddress = document.getElementById('inputAddress');
  const radioCompanionYes = document.getElementById('radioCompanionYes');
  const radioCompanionNo = document.getElementById('radioCompanionNo');
  const departmentSelect = document.getElementById('departmentSelect');

  const inputChiefComplaints = document.getElementById('inputChiefComplaints');
  const inputExistingConditions = document.getElementById('inputExistingConditions');
  const inputCurrentMedications = document.getElementById('inputCurrentMedications');
  const inputReferralSource = document.getElementById('inputReferralSource');

  const modeRadios = document.querySelectorAll('input[name="consultation_mode"]');
  const cardModeF2F = document.getElementById('cardModeF2F');
  const cardModeTele = document.getElementById('cardModeTele');
  const radioModeF2F = document.getElementById('radioModeF2F');
  const radioModeTele = document.getElementById('radioModeTele');
  const teleModeLockTag = document.getElementById('teleModeLockTag');
  const firstTimeModeNotice = document.getElementById('firstTimeModeNotice');
  let isFirstTimePatient = profile.isFirstTime !== undefined ? Boolean(profile.isFirstTime) : true;
  let completedDepartments = Array.isArray(profile.completedDepartments) ? profile.completedDepartments : [];
  let bookedSelfDates = (profile.bookedSelfDates && typeof profile.bookedSelfDates === 'object') ? { ...profile.bookedSelfDates } : {};

  function getNextEligibleOpenDateLabel(isoDate) {
    if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) return 'the next open day';
    const parts = isoDate.split('-').map((n) => parseInt(n, 10));
    const dt = new Date(parts[0], parts[1] - 1, parts[2]);
    dt.setDate(dt.getDate() + 1);
    if (dt.getDay() === 0) dt.setDate(dt.getDate() + 1);
    return dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  }

  function getSelfDateConflictMessage(isoDate) {
    if (isInquiryMode()) return '';
    const recipient = document.querySelector('input[name="booking_for"]:checked')?.value || 'Patient (Me)';
    if (recipient === 'Other Patient') return '';
    if (!isoDate || !bookedSelfDates || !bookedSelfDates[isoDate]) return '';
    const b = bookedSelfDates[isoDate];
    const dept = b.department || 'clinic';
    const period = b.period || 'scheduled';
    const status = b.status || 'For Approval';
    const nextLabel = getNextEligibleOpenDateLabel(isoDate);
    return `You already have a ${dept} appointment on ${formatReadableDate(isoDate)} (${period} — ${status}). You cannot book another appointment for yourself on the same date, including a different time block. You can book again starting ${nextLabel} (at least 1 day after), or select Other Patient to book for someone else.`;
  }

  function syncAppointmentDateConflictUI() {
    if (!inputAppointmentDate) return '';
    const dt = inputAppointmentDate.value;
    if (!dt) {
      setFieldError(inputAppointmentDate, '');
      return '';
    }
    const conflictMsg = getSelfDateConflictMessage(dt);
    setFieldError(inputAppointmentDate, conflictMsg);
    return conflictMsg;
  }

  function normalizeDeptBucket(dept) {
    const d = String(dept || '').toLowerCase().trim();
    if (!d) return '';
    if (d.includes('general') || d.includes('medical')) return 'general';
    if (d.includes('neuro')) return 'neurology';
    if (d.includes('psych') || d.includes('opu')) return 'psychiatry';
    return d;
  }

  function isTeleconsultLocked() {
    const deptBucket = normalizeDeptBucket(departmentSelect?.value || '');
    if (!deptBucket) return true;
    return !completedDepartments.includes(deptBucket);
  }

  function getTeleconsultLockMessage() {
    const deptText = departmentSelect?.value ? departmentSelect.options[departmentSelect.selectedIndex]?.text || departmentSelect.value : 'this department';
    return `Face-to-Face consultation is required for ${deptText} because there is no prior completed record in this department. Teleconsultation is only available for returning patients of the same department.`;
  }
  const inputAppointmentDate = document.getElementById('inputAppointmentDate');
  const timeSlotRadios = document.querySelectorAll('input[name="preferred_time_slot"]');
  const slotMorningCard = document.getElementById('slotMorningCard');
  const slotAfternoonCard = document.getElementById('slotAfternoonCard');

  function showAlert(msg, isError = true) {
    if (!alertBox) return;
    if (alertText) alertText.textContent = msg;
    alertBox.className = isError ? 'ba-alert error' : 'ba-alert success';
    alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function clearAlert() {
    if (!alertBox) return;
    if (alertText) alertText.textContent = '';
    alertBox.className = 'ba-alert';
  }

  function setFieldError(el, message) {
    if (!el) return false;
    const fieldWrap = el.closest('.ba-field');
    if (!fieldWrap) return false;
    const errEl = fieldWrap.querySelector('.ba-error-msg');
    if (message) {
      fieldWrap.classList.add('has-error');
      el.setAttribute('aria-invalid', 'true');
      if (errEl) {
        const textNode = errEl.querySelector('.ba-error-text');
        if (textNode) textNode.textContent = message;
      }
      return false;
    }
    fieldWrap.classList.remove('has-error');
    el.removeAttribute('aria-invalid');
    return true;
  }

  function clearAllFieldErrors(container) {
    const scope = container || document;
    scope.querySelectorAll('.ba-field.has-error').forEach((f) => {
      f.classList.remove('has-error');
      const ctrl = f.querySelector('input, select, textarea');
      if (ctrl) ctrl.removeAttribute('aria-invalid');
    });
  }

  function syncSelectPlaceholder(selectEl) {
    if (!selectEl) return;
    selectEl.classList.toggle('is-placeholder', !selectEl.value);
  }

  function resolvedRelationship() {
    const rel = (selectRelationshipToPatient?.value || '').trim();
    if (rel !== 'Other') return rel;
    return (inputRelationshipOther?.value || '').replace(/\s+/g, ' ').trim();
  }

  function syncRelationshipOther(shouldFocus) {
    const show = selectRelationshipToPatient?.value === 'Other';
    if (boxRelationshipOther) boxRelationshipOther.hidden = !show;
    if (inputRelationshipOther) inputRelationshipOther.required = Boolean(show);
    if (!show && inputRelationshipOther) {
      inputRelationshipOther.value = '';
      setFieldError(inputRelationshipOther, '');
      return;
    }
    if (show && shouldFocus) inputRelationshipOther?.focus();
  }

  [selectGender, selectSuffix, departmentSelect, selectRelationshipToPatient].forEach((sel) => {
    if (!sel) return;
    syncSelectPlaceholder(sel);
    sel.addEventListener('change', () => {
      syncSelectPlaceholder(sel);
      if (sel === selectRelationshipToPatient) syncRelationshipOther(true);
    });
  });

  if (inputRelationshipOther) {
    inputRelationshipOther.addEventListener('input', () => {
      if (inputRelationshipOther.value.replace(/\s+/g, ' ').trim().length >= 2) {
        setFieldError(inputRelationshipOther, '');
      }
    });
  }

  function computeAgeFromBirthdate() {
    if (!inputBirthdate || !inputAge) return;
    if (!inputBirthdate.value) {
      inputAge.value = '';
      return;
    }
    const birth = new Date(inputBirthdate.value + 'T00:00:00');
    const today = new Date();
    if (Number.isNaN(birth.getTime()) || birth > today) {
      inputAge.value = '';
      return;
    }
    let age = today.getFullYear() - birth.getFullYear();
    const m = today.getMonth() - birth.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) {
      age--;
    }
    inputAge.value = age >= 0 ? String(age) : '';
  }

  if (inputBirthdate) {
    inputBirthdate.addEventListener('input', computeAgeFromBirthdate);
    inputBirthdate.addEventListener('change', computeAgeFromBirthdate);
    computeAgeFromBirthdate();
  }

  if (inputContactNumber) {
    inputContactNumber.addEventListener('input', () => {
      let digits = inputContactNumber.value.replace(/\D/g, '');
      if (digits.startsWith('63') && digits.length > 10) {
        digits = digits.slice(2);
      } else if (digits.startsWith('09') && digits.length === 11) {
        digits = digits.slice(1);
      }
      if (digits.length > 10) digits = digits.slice(0, 10);
      inputContactNumber.value = digits;
    });
  }

  const signedInIdentityCard = document.getElementById('signedInIdentityCard');
  const identityInputsWrap = document.getElementById('baIdentityInputsWrap');
  const emailFieldWrap = document.getElementById('baEmailFieldWrap');
  const contactRow = document.getElementById('baContactRow');

  function updateRecipientState() {
    const selected = document.querySelector('input[name="booking_for"]:checked')?.value || 'Patient (Me)';
    const isOther = selected === 'Other Patient';
    const useSummaryCard = Boolean(profile.isLoggedIn && profile.hasCompleteIdentity && !isOther);

    if (pillBookingMyself) pillBookingMyself.classList.toggle('is-selected', !isOther);
    if (pillBookingDependent) pillBookingDependent.classList.toggle('is-selected', isOther);
    if (boxRelationshipToPatient) boxRelationshipToPatient.classList.toggle('is-open', isOther);

    if (signedInIdentityCard) signedInIdentityCard.hidden = !useSummaryCard;
    if (identityInputsWrap) identityInputsWrap.hidden = useSummaryCard;
    if (emailFieldWrap) emailFieldWrap.hidden = useSummaryCard;
    if (contactRow) contactRow.classList.toggle('is-contact-only', useSummaryCard);

    clearAllFieldErrors(document.getElementById('phaseStep1'));

    if (profile.isLoggedIn) {
      const signedInBannerText = document.getElementById('signedInBannerText');
      if (signedInBannerText) {
        signedInBannerText.innerHTML = isOther
          ? '<strong>Booking for another patient:</strong> Enter the patient&#39;s personal details below. This appointment will appear in your dashboard labeled as Other Patient.'
          : '<strong>Signed-in booking:</strong> Your verified profile identity is locked to your hospital record. Confirm your active mobile number below so clinic staff can call to verify your slot.';
      }
      if (isOther) {
        inputFirstName.value = '';
        inputLastName.value = '';
        inputMiddleInitial.value = '';
        if (selectSuffix) { selectSuffix.value = ''; syncSelectPlaceholder(selectSuffix); }
        selectGender.value = '';
        inputBirthdate.value = '';
        inputAge.value = '';
        inputAddress.value = '';
        if (radioCompanionYes) radioCompanionYes.checked = true;
      } else {
        inputFirstName.value = profile.firstName || '';
        inputLastName.value = profile.lastName || '';
        inputMiddleInitial.value = (profile.middleInitial || '').replace(/[^a-zA-Z]/g, '').toUpperCase().slice(0, 2);
        if (selectSuffix) { selectSuffix.value = profile.suffix || ''; syncSelectPlaceholder(selectSuffix); }
        selectGender.value = profile.gender || '';
        inputBirthdate.value = profile.birthdate || '';
        computeAgeFromBirthdate();
        if (!inputContactNumber.value.trim()) {
          inputContactNumber.value = profile.contactNumber || '';
        }
        inputEmail.value = profile.email || '';
        if (!inputAddress.value.trim()) {
          inputAddress.value = profile.address || '';
        }
        if (selectRelationshipToPatient) {
          selectRelationshipToPatient.value = '';
          syncSelectPlaceholder(selectRelationshipToPatient);
          syncRelationshipOther(false);
        }
      }
      syncSelectPlaceholder(selectGender);
    }
  }

  bookingForRadios.forEach((r) => r.addEventListener('change', () => {
    updateRecipientState();
    syncAppointmentDateConflictUI();
    refreshPatientFirstTimeStatus();
  }));

  function updateModeCards() {
    const val = document.querySelector('input[name="consultation_mode"]:checked')?.value || '';
    if (cardModeF2F) cardModeF2F.classList.toggle('is-selected', val === 'Face-to-Face');
    if (cardModeTele) cardModeTele.classList.toggle('is-selected', val === 'Teleconsultation');
    const teleInfoEl = document.getElementById('teleconsultModeInfo');
    if (teleInfoEl) teleInfoEl.style.display = (!isTeleconsultLocked() && val === 'Teleconsultation') ? 'block' : 'none';
    const errEl = document.getElementById('errConsultationMode');
    if (errEl && val) {
      errEl.closest('.ba-field')?.classList.remove('has-error');
    }
  }

  function applyPatientTypeModeLock() {
    const locked = isTeleconsultLocked();
    if (locked) {
      if (radioModeF2F) radioModeF2F.checked = true;
      if (radioModeTele) radioModeTele.checked = false;
      if (cardModeTele) {
        cardModeTele.classList.add('is-disabled');
        cardModeTele.setAttribute('aria-disabled', 'true');
      }
      if (teleModeLockTag) teleModeLockTag.style.display = 'inline';
      if (firstTimeModeNotice) {
        firstTimeModeNotice.textContent = '* Hospital Policy: ' + getTeleconsultLockMessage();
        firstTimeModeNotice.style.display = 'block';
      }
    } else {
      if (cardModeTele) {
        cardModeTele.classList.remove('is-disabled');
        cardModeTele.removeAttribute('aria-disabled');
      }
      if (teleModeLockTag) teleModeLockTag.style.display = 'none';
      if (firstTimeModeNotice) firstTimeModeNotice.style.display = 'none';
    }
    updateModeCards();
  }

  if (departmentSelect) {
    departmentSelect.addEventListener('change', applyPatientTypeModeLock);
  }

  let lastPatientStatusKey = '';
  let pendingPatientStatusPromise = null;

  async function refreshPatientFirstTimeStatus() {
    const recipient = document.querySelector('input[name="booking_for"]:checked')?.value || 'Patient (Me)';
    const first = inputFirstName?.value.trim() || '';
    const last = inputLastName?.value.trim() || '';
    const birth = inputBirthdate?.value || '';
    const emailVal = inputEmail?.value.trim() || '';

    if (recipient === 'Other Patient' && (!first || !last)) {
      isFirstTimePatient = true;
      completedDepartments = [];
      lastPatientStatusKey = '';
      applyPatientTypeModeLock();
      return;
    }

    const statusKey = `${recipient}|${first.toLowerCase()}|${last.toLowerCase()}|${birth}|${emailVal.toLowerCase()}`;
    if (statusKey === lastPatientStatusKey) {
      applyPatientTypeModeLock();
      return;
    }
    if (pendingPatientStatusPromise && pendingPatientStatusPromise.key === statusKey) {
      await pendingPatientStatusPromise.promise;
      return;
    }

    const reqPromise = (async () => {
      try {
        const qs = new URLSearchParams({
          action: 'check_patient_status',
          recipient,
          first_name: first,
          last_name: last,
          birthdate: birth,
          email: emailVal,
          department: departmentSelect?.value || ''
        });
        const res = await fetch(`/sdn/api/patient_book_appointment.php?${qs.toString()}&_=${Date.now()}`);
        const data = await res.json();
        if (res.ok && data && data.success && typeof data.is_first_time === 'boolean') {
          isFirstTimePatient = data.is_first_time;
          completedDepartments = Array.isArray(data.completed_departments) ? data.completed_departments : [];
          if (recipient !== 'Other Patient' && data.booked_self_dates && typeof data.booked_self_dates === 'object') {
            bookedSelfDates = { ...data.booked_self_dates };
          }
          lastPatientStatusKey = statusKey;
        }
      } catch (err) {
        console.warn('Could not check patient visit history:', err);
      } finally {
        if (pendingPatientStatusPromise && pendingPatientStatusPromise.key === statusKey) {
          pendingPatientStatusPromise = null;
        }
        applyPatientTypeModeLock();
        syncAppointmentDateConflictUI();
      }
    })();

    pendingPatientStatusPromise = { key: statusKey, promise: reqPromise };
    await reqPromise;
  }

  if (cardModeTele) {
    cardModeTele.addEventListener('click', (e) => {
      if (!isTeleconsultLocked()) return;
      e.preventDefault();
      if (radioModeF2F) radioModeF2F.checked = true;
      if (radioModeTele) radioModeTele.checked = false;
      updateModeCards();
      showAlert(getTeleconsultLockMessage());
    });
  }

  modeRadios.forEach((r) => r.addEventListener('change', () => {
    if (isTeleconsultLocked() && r.value === 'Teleconsultation' && r.checked) {
      if (radioModeF2F) radioModeF2F.checked = true;
      r.checked = false;
      updateModeCards();
      showAlert(getTeleconsultLockMessage());
      return;
    }
    updateModeCards();
  }));

  function updateSlotCards() {
    const val = document.querySelector('input[name="preferred_time_slot"]:checked')?.value || '';
    if (slotMorningCard) slotMorningCard.classList.toggle('is-selected', val.startsWith('Morning'));
    if (slotAfternoonCard) slotAfternoonCard.classList.toggle('is-selected', val.startsWith('Afternoon'));
    const errEl = document.getElementById('errTimeSlot');
    if (errEl && val) {
      errEl.closest('.ba-field')?.classList.remove('has-error');
    }
  }

  timeSlotRadios.forEach((r) => r.addEventListener('change', updateSlotCards));

  if (inputAppointmentDate) {
    inputAppointmentDate.addEventListener('change', () => {
      const msg = syncAppointmentDateConflictUI();
      if (msg) {
        showAlert(msg);
      } else {
        clearAlert();
      }
    });
  }

  function isInquiryMode() {
    if (profile.inquiryLimitReached) return false;
    return Boolean(inquiryOnlyCheckbox && !inquiryOnlyCheckbox.disabled && inquiryOnlyCheckbox.checked);
  }

  function syncBookingProgress() {
    const inquiry = isInquiryMode();
    const totalDisplaySteps = inquiry ? 3 : 4;
    const stepIndex = inquiry && currentStep >= 4 ? 3 : currentStep;
    const pct = Math.round((stepIndex / totalDisplaySteps) * 100);
    const stepTitles = {
      1: 'Personal Information',
      2: inquiry ? 'Inquiry Details' : 'Medical Information',
      3: 'Appointment Details',
      4: 'Confirmation'
    };
    const deskProgress = document.getElementById('baStepperProgress');
    if (deskProgress) deskProgress.textContent = `Step ${stepIndex} of ${totalDisplaySteps}`;

    const stepperList = document.querySelector('.ba-stepper-list');
    if (stepperList) {
      const ratio = (currentStep - 1) / (totalSteps - 1);
      stepperList.style.setProperty('--ba-progress', String(Math.max(0, Math.min(1, ratio))));
    }

    const mobProg = document.getElementById('baMobileProgress');
    const mobLabel = document.getElementById('baMobileProgressLabel');
    const mobPct = document.getElementById('baMobileProgressPct');
    if (mobProg && mobLabel && mobPct) {
      mobProg.setAttribute('aria-valuenow', String(pct));
      mobProg.setAttribute('aria-valuetext', `Step ${stepIndex} of ${totalDisplaySteps}, ${stepTitles[currentStep] || ''}`);
      mobLabel.textContent = `Step ${stepIndex} of ${totalDisplaySteps} \u00B7 ${stepTitles[currentStep] || ''}`;
      mobPct.textContent = `${stepIndex} / ${totalDisplaySteps}`;
    }

    document.querySelectorAll('.ba-mobile-seg').forEach((seg) => {
      const n = Number(seg.dataset.seg);
      const skipped = inquiry && n === 3;
      seg.classList.toggle('is-skipped', skipped);
      seg.classList.toggle('is-complete', !skipped && n < currentStep);
      seg.classList.toggle('is-current', !skipped && n === currentStep);
    });
  }

  function applyInquiryModeUI() {
    const inquiry = isInquiryMode();
    const inquiryBox = document.getElementById('inquiryBadgeBtn');
    const recipientSecLbl = document.getElementById('recipientSectionLabel');
    const recipientMyselfSub = document.getElementById('recipientMyselfSub');
    const recipientOtherSub = document.getElementById('recipientOtherSub');
    const step2Heading = document.getElementById('step2Heading');
    const step2Subtitle = document.getElementById('step2Subtitle');
    const lblComplaint = document.getElementById('lblChiefComplaints');
    const stepInd3 = document.getElementById('stepIndicator3');
    const step3Lbl = document.getElementById('step3SidebarLabel');
    const step3Notice = document.getElementById('inquiryStep3Notice');
    const step3Schedule = document.getElementById('step3ScheduleSection');

    if (inquiryBox) inquiryBox.classList.toggle('is-checked', inquiry);
    if (recipientSecLbl) {
      recipientSecLbl.innerHTML = inquiry
        ? 'INQUIRY RECIPIENT <span class="req-mark">*</span>'
        : 'APPOINTMENT RECIPIENT <span class="req-mark">*</span>';
    }
    if (recipientMyselfSub) {
      recipientMyselfSub.textContent = inquiry ? 'I am inquiring for myself' : 'I am booking for myself';
    }
    if (recipientOtherSub) {
      recipientOtherSub.textContent = inquiry ? 'Inquiring for someone else' : 'Booking for someone else';
    }
    if (step2SidebarLabel) {
      step2SidebarLabel.textContent = inquiry ? 'Inquiry Details' : 'Medical Information';
    }
    if (stepInd3) {
      stepInd3.classList.toggle('is-skipped', inquiry);
      const step3Meta = stepInd3.querySelector('.ba-step-meta');
      if (inquiry) {
        stepInd3.classList.remove('is-active', 'is-completed');
        stepInd3.tabIndex = -1;
        stepInd3.setAttribute('aria-disabled', 'true');
        stepInd3.removeAttribute('aria-current');
        if (step3Meta) step3Meta.textContent = 'Skipped';
      } else if (step3Meta) {
        if (currentStep > 3) {
          stepInd3.classList.add('is-completed');
          stepInd3.classList.remove('is-active');
          stepInd3.tabIndex = 0;
          stepInd3.removeAttribute('aria-disabled');
          stepInd3.removeAttribute('aria-current');
          step3Meta.textContent = 'Completed';
        } else if (currentStep === 3) {
          stepInd3.classList.add('is-active');
          stepInd3.classList.remove('is-completed');
          stepInd3.tabIndex = -1;
          stepInd3.removeAttribute('aria-disabled');
          stepInd3.setAttribute('aria-current', 'step');
          step3Meta.textContent = 'Current';
        } else {
          stepInd3.classList.remove('is-active', 'is-completed');
          stepInd3.tabIndex = -1;
          stepInd3.setAttribute('aria-disabled', 'true');
          stepInd3.removeAttribute('aria-current');
          step3Meta.textContent = 'Not started';
        }
      }
    }
    if (step3Lbl) step3Lbl.textContent = 'Appointment Details';
    if (step2Heading) {
      step2Heading.textContent = inquiry ? 'INQUIRY DETAILS' : 'MEDICAL INFORMATION';
    }
    if (step2Subtitle) {
      step2Subtitle.textContent = inquiry
        ? 'Please write your question or concern for the selected department.'
        : 'Help our assessment team identify the services you need.';
    }
    if (lblComplaint) {
      lblComplaint.innerHTML = inquiry
        ? 'INQUIRY QUESTION / CONCERN <span class="req-mark">*</span>'
        : 'CHIEF COMPLAINT / REASON FOR CONSULTATION <span class="req-mark">*</span>';
    }
    if (inputChiefComplaints) {
      inputChiefComplaints.required = true;
      inputChiefComplaints.placeholder = inquiry
        ? 'Describe your inquiry or question for the department...'
        : 'Describe your symptoms or reason for visit...';
    }
    if (step3Notice) step3Notice.style.display = inquiry ? 'block' : 'none';
    if (step3Schedule) step3Schedule.style.display = inquiry ? 'none' : 'block';
    if (inputAppointmentDate) inputAppointmentDate.required = !inquiry;
    if (btnNextLabel && !isSubmitting) {
      btnNextLabel.textContent = currentStep === 4 ? (inquiry ? 'Submit Inquiry' : 'Confirm') : 'Next';
    }

    syncBookingProgress();
  }

  if (inquiryOnlyCheckbox) {
    if (profile.inquiryLimitReached) {
      inquiryOnlyCheckbox.checked = false;
      inquiryOnlyCheckbox.disabled = true;
    }
    inquiryOnlyCheckbox.addEventListener('change', () => {
      if (profile.inquiryLimitReached) {
        inquiryOnlyCheckbox.checked = false;
        inquiryOnlyCheckbox.disabled = true;
        applyInquiryModeUI();
        return;
      }
      applyInquiryModeUI();
      if (isInquiryMode()) {
        showAlert('Inquiry Only mode enabled: You can submit a general inquiry without reserving a date or time slot.', false);
      } else {
        clearAlert();
      }
    });
  }

  const validators = {
    inputFirstName: () => (inputFirstName.value.trim() ? '' : 'First name is required.'),
    inputLastName: () => (inputLastName.value.trim() ? '' : 'Last name is required.'),
    selectGender: () => (selectGender.value ? '' : 'Please select gender.'),
    inputBirthdate: () => {
      const val = inputBirthdate.value;
      if (!val) return 'Birthdate is required.';
      const b = new Date(val + 'T00:00:00');
      const today = new Date();
      today.setHours(23, 59, 59, 999);
      if (Number.isNaN(b.getTime()) || b > today) return 'Enter a valid birthdate not in the future.';
      return '';
    },
    inputContactNumber: () => {
      const digits = inputContactNumber.value.replace(/\D/g, '');
      if (!digits) return 'Contact number is required.';
      if (!/^9\d{9}$/.test(digits)) return 'Enter a valid 10-digit mobile number starting with 9.';
      return '';
    },
    inputEmail: () => {
      const val = inputEmail.value.trim();
      if (!val || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
        return 'Enter a valid email address.';
      }
      return '';
    },
    inputAddress: () => (inputAddress.value.trim() ? '' : 'Home address is required.'),
    departmentSelect: () => (departmentSelect.value ? '' : 'Please select a department.'),
    inputChiefComplaints: () => {
      if (inputChiefComplaints.value.trim()) return '';
      return isInquiryMode()
        ? 'Please enter your inquiry question or concern.'
        : 'Please describe your chief complaint or reason for visit.';
    }
  };

  Object.keys(validators).forEach((id) => {
    const el = document.getElementById(id);
    if (!el) return;
    const evt = el.tagName === 'SELECT' ? 'change' : 'blur';
    el.addEventListener(evt, () => setFieldError(el, validators[id]()));
    el.addEventListener('input', () => {
      if (el.closest('.ba-field')?.classList.contains('has-error')) {
        setFieldError(el, validators[id]());
      }
    });
  });

  function validateStep1() {
    const checks = [
      { el: inputFirstName, fn: validators.inputFirstName },
      { el: inputLastName, fn: validators.inputLastName },
      { el: selectGender, fn: validators.selectGender },
      { el: inputBirthdate, fn: validators.inputBirthdate },
      { el: inputContactNumber, fn: validators.inputContactNumber },
      { el: inputEmail, fn: validators.inputEmail },
      { el: inputAddress, fn: validators.inputAddress },
      { el: departmentSelect, fn: validators.departmentSelect }
    ];

    let firstInvalid = null;
    checks.forEach(({ el, fn }) => {
      const msg = fn();
      setFieldError(el, msg);
      if (msg && !firstInvalid) firstInvalid = el;
    });

    const bookingForOther = document.querySelector('input[name="booking_for"]:checked')?.value === 'Other Patient';
    if (bookingForOther && selectRelationshipToPatient?.value === 'Other') {
      const specified = (inputRelationshipOther?.value || '').replace(/\s+/g, ' ').trim();
      const relMsg = specified.length < 2
        ? 'Type the relationship, for example cousin or caregiver.'
        : '';
      setFieldError(inputRelationshipOther, relMsg);
      if (relMsg && !firstInvalid) firstInvalid = inputRelationshipOther;
    } else if (inputRelationshipOther) {
      setFieldError(inputRelationshipOther, '');
    }

    if (firstInvalid) {
      firstInvalid.focus();
      showAlert('Please complete all required fields highlighted below.');
      return false;
    }
    return true;
  }

  function validateStep2() {
    const msg = validators.inputChiefComplaints();
    setFieldError(inputChiefComplaints, msg);
    if (msg) {
      inputChiefComplaints.focus();
      showAlert(msg);
      return false;
    }
    return true;
  }

  function validateStep3() {
    if (isInquiryMode()) {
      return true;
    }

    const modeVal = document.querySelector('input[name="consultation_mode"]:checked')?.value || '';
    const modeErrEl = document.getElementById('errConsultationMode');
    if (!modeVal) {
      if (modeErrEl) {
        const t = modeErrEl.querySelector('.ba-error-text');
        if (t) t.textContent = 'Select a consultation mode.';
        modeErrEl.closest('.ba-field')?.classList.add('has-error');
      }
      showAlert('Please select a consultation mode.');
      return false;
    }
    if (isTeleconsultLocked() && modeVal === 'Teleconsultation') {
      applyPatientTypeModeLock();
      showAlert(getTeleconsultLockMessage());
      return false;
    }
    if (modeErrEl) modeErrEl.closest('.ba-field')?.classList.remove('has-error');

    const dt = inputAppointmentDate.value;
    if (!dt || !/^\d{4}-\d{2}-\d{2}$/.test(dt)) {
      setFieldError(inputAppointmentDate, 'Select a preferred appointment date.');
      inputAppointmentDate.focus();
      showAlert('Please select your preferred date.');
      return false;
    }

    const minStr = inputAppointmentDate.min;
    const maxStr = inputAppointmentDate.max;
    if (minStr && dt < minStr) {
      setFieldError(inputAppointmentDate, 'Appointments must be booked at least 1 day ahead.');
      inputAppointmentDate.focus();
      showAlert('Selected date must be at least 1 day in advance.');
      return false;
    }
    if (maxStr && dt > maxStr) {
      setFieldError(inputAppointmentDate, 'Appointments cannot be scheduled more than 1 year ahead.');
      inputAppointmentDate.focus();
      showAlert('Selected date is beyond the 1-year booking limit.');
      return false;
    }

    const parts = dt.split('-');
    const chosenDate = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
    if (chosenDate.getDay() === 0) {
      setFieldError(inputAppointmentDate, 'The clinic is closed on Sundays. Please choose Monday to Saturday.');
      inputAppointmentDate.focus();
      showAlert('Outpatient clinic is closed on Sundays. Please pick Monday to Saturday.');
      return false;
    }

    const selfConflictMsg = getSelfDateConflictMessage(dt);
    if (selfConflictMsg) {
      setFieldError(inputAppointmentDate, selfConflictMsg);
      inputAppointmentDate.focus();
      showAlert(selfConflictMsg);
      return false;
    }
    setFieldError(inputAppointmentDate, '');

    const slotVal = document.querySelector('input[name="preferred_time_slot"]:checked')?.value || '';
    const slotErrEl = document.getElementById('errTimeSlot');
    if (!slotVal) {
      if (slotErrEl) {
        const t = slotErrEl.querySelector('.ba-error-text');
        if (t) t.textContent = 'Select a preferred time slot (Morning or Afternoon).';
        slotErrEl.closest('.ba-field')?.classList.add('has-error');
      }
      showAlert('Please select a preferred time slot.');
      return false;
    }
    if (slotErrEl) slotErrEl.closest('.ba-field')?.classList.remove('has-error');

    return true;
  }

  function formatReadableDate(isoDate) {
    if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) return isoDate || '-';
    const parts = isoDate.split('-');
    const dt = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
    return dt.toLocaleDateString('en-US', {
      weekday: 'short',
      month: 'short',
      day: 'numeric',
      year: 'numeric'
    });
  }

  function populateReviewStep() {
    const recipient = document.querySelector('input[name="booking_for"]:checked')?.value || 'Patient (Me)';
    const miRaw = inputMiddleInitial.value.replace(/[^a-zA-Z]/g, '').toUpperCase().slice(0, 2);
    const miFmt = miRaw ? `${miRaw}.` : '';
    const suf = (selectSuffix?.value || '').trim();
    const fullName = [inputFirstName.value.trim(), miFmt, inputLastName.value.trim(), suf].filter(Boolean).join(' ');
    const companion = document.querySelector('input[name="with_companion"]:checked')?.value === 'no' ? 'No' : 'Yes';
    const rel = resolvedRelationship();

    document.getElementById('revRecipient').textContent = recipient;
    document.getElementById('revName').textContent = fullName || '-';
    document.getElementById('revGender').textContent = selectGender.value || '-';
    document.getElementById('revBirthAge').textContent = `${inputBirthdate.value || '-'} (${inputAge.value !== '' ? inputAge.value + ' yrs' : '-'})`;
    document.getElementById('revPhone').textContent = `+63 ${inputContactNumber.value.trim()}`;
    document.getElementById('revEmail').textContent = inputEmail.value.trim() || '-';
    document.getElementById('revAddress').textContent = inputAddress.value.trim() || '-';
    document.getElementById('revCompanion').textContent = companion;
    const deptOption = departmentSelect.options[departmentSelect.selectedIndex];
    document.getElementById('revDept').textContent = (deptOption && deptOption.value) ? deptOption.text : '-';

    const revRelRow = document.getElementById('revRelationshipRow');
    const revRelVal = document.getElementById('revRelationship');
    if (recipient === 'Other Patient' && rel) {
      if (revRelRow) revRelRow.style.display = 'flex';
      if (revRelVal) revRelVal.textContent = rel;
    } else if (revRelRow) {
      revRelRow.style.display = 'none';
    }

    const revMedicalSecTitle = document.getElementById('revMedicalSecTitle');
    const revComplaintLabel = document.getElementById('revComplaintLabel');
    const inquiry = isInquiryMode();

    if (revMedicalSecTitle) {
      revMedicalSecTitle.textContent = inquiry ? 'Inquiry Details' : 'Medical Details';
    }
    if (revComplaintLabel) {
      revComplaintLabel.textContent = inquiry ? 'Inquiry Question / Concern' : 'Chief Complaint / Reason for Consultation';
    }

    document.getElementById('revComplaint').textContent = inputChiefComplaints.value.trim() || '-';
    document.getElementById('revConditions').textContent = inputExistingConditions.value.trim() || 'None';
    document.getElementById('revMedications').textContent = inputCurrentMedications.value.trim() || 'None';
    document.getElementById('revReferral').textContent = inputReferralSource.value.trim() || 'None';

    const modeVal = document.querySelector('input[name="consultation_mode"]:checked')?.value || 'Face-to-Face';
    const slotVal = document.querySelector('input[name="preferred_time_slot"]:checked')?.value || '';

    if (inquiry) {
      document.getElementById('revMode').textContent = 'General Inquiry (Online Portal)';
      document.getElementById('revDate').textContent = 'Not Required (Inquiry Only)';
      document.getElementById('revTimeSlot').textContent = 'No Clinic Slot Reserved — Staff will contact you';
    } else {
      document.getElementById('revMode').textContent = modeVal;
      document.getElementById('revDate').textContent = formatReadableDate(inputAppointmentDate.value);
      document.getElementById('revTimeSlot').textContent = slotVal || '-';
    }
  }

  function updateStepUI() {
    clearAlert();

    for (let i = 1; i <= totalSteps; i++) {
      const stepEl = document.getElementById(`phaseStep${i}`);
      const indEl = document.getElementById(`stepIndicator${i}`);

      if (stepEl) {
        stepEl.classList.toggle('active', i === currentStep);
      }

      if (indEl) {
        const skipped = isInquiryMode() && i === 3;
        const meta = indEl.querySelector('.ba-step-meta');
        indEl.classList.toggle('is-skipped', skipped);
        indEl.classList.remove('is-active', 'is-completed');

        if (skipped) {
          if (meta) meta.textContent = 'Skipped';
        } else if (i < currentStep) {
          indEl.classList.add('is-completed');
          if (meta) meta.textContent = 'Completed';
        } else if (i === currentStep) {
          indEl.classList.add('is-active');
          if (meta) meta.textContent = 'Current';
        } else if (meta) {
          meta.textContent = 'Not started';
        }

        if (indEl.classList.contains('is-completed')) {
          indEl.tabIndex = 0;
          indEl.removeAttribute('aria-disabled');
          indEl.removeAttribute('aria-current');
        } else if (indEl.classList.contains('is-active')) {
          indEl.tabIndex = -1;
          indEl.removeAttribute('aria-disabled');
          indEl.setAttribute('aria-current', 'step');
        } else {
          indEl.tabIndex = -1;
          indEl.setAttribute('aria-disabled', 'true');
          indEl.removeAttribute('aria-current');
        }
      }
    }

    if (btnBack) {
      btnBack.style.display = currentStep > 1 ? 'inline-flex' : 'none';
    }

    if (actionButtonBar) {
      actionButtonBar.classList.toggle('step1-only', currentStep === 1);
    }

    if (btnNextLabel) {
      btnNextLabel.textContent = currentStep === 4 ? (isInquiryMode() ? 'Submit Inquiry' : 'Confirm') : 'Next';
    }

    if (btnNext) {
      btnNext.disabled = isSubmitting;
    }

    applyInquiryModeUI();
  }

  function setSubmitLoading(loading) {
    isSubmitting = loading;
    if (btnNext && typeof window.setButtonLoading === 'function') {
      window.setButtonLoading(btnNext, loading, isInquiryMode() ? 'Submitting...' : 'Booking...');
      if (!loading) {
        const lbl = document.getElementById('btnNextLabel');
        if (lbl) lbl.textContent = currentStep === 4 ? (isInquiryMode() ? 'Submit Inquiry' : 'Confirm') : 'Next';
      }
      return;
    }
    if (btnNextSpinner) btnNextSpinner.style.display = loading ? 'inline-block' : 'none';
    if (btnNextLabel) {
      btnNextLabel.textContent = loading ? 'Submitting...' : (currentStep === 4 ? (isInquiryMode() ? 'Submit Inquiry' : 'Confirm') : 'Next');
    }
    if (btnNext) btnNext.disabled = loading;
  }

  btnNext.addEventListener('click', async () => {
    if (isSubmitting) return;
    clearAlert();

    if (currentStep === 1) {
      if (!validateStep1()) return;
      // Prefetch first-time status in the background while user completes Step 2
      if (!isInquiryMode()) refreshPatientFirstTimeStatus();
      currentStep = 2;
      updateStepUI();
      scrollFormToTop();
      return;
    }

    if (currentStep === 2) {
      if (!validateStep2()) return;
      if (isInquiryMode()) {
        populateReviewStep();
        currentStep = 4;
      } else {
        // Transition to Step 3 immediately; background check updates mode lock if not already cached
        applyPatientTypeModeLock();
        syncAppointmentDateConflictUI();
        refreshPatientFirstTimeStatus();
        currentStep = 3;
      }
      updateStepUI();
      scrollFormToTop();
      return;
    }

    if (currentStep === 3) {
      if (!validateStep3()) return;
      populateReviewStep();
      currentStep = 4;
      updateStepUI();
      scrollFormToTop();
      return;
    }

    if (currentStep === 4) {
      setSubmitLoading(true);

      const recipient = document.querySelector('input[name="booking_for"]:checked')?.value || 'Patient (Me)';
      const modeVal = document.querySelector('input[name="consultation_mode"]:checked')?.value || 'Face-to-Face';
      const slotVal = document.querySelector('input[name="preferred_time_slot"]:checked')?.value || '';
      const scheduledTime = slotVal.startsWith('Afternoon') ? '13:00:00' : '08:00:00';

      const payload = {
        appointment_recipient: recipient,
        booking_for: recipient,
        relationship_to_patient: resolvedRelationship(),
        department: departmentSelect.value,
        inquiry_only: isInquiryMode() ? 1 : 0,
        first_name: inputFirstName.value.trim(),
        last_name: inputLastName.value.trim(),
        middle_initial: inputMiddleInitial.value.replace(/[^a-zA-Z]/g, '').toUpperCase().slice(0, 2),
        suffix: (selectSuffix?.value || '').trim(),
        gender: selectGender.value,
        birthdate: inputBirthdate.value,
        age: inputAge.value,
        contact_number: '+63' + inputContactNumber.value.trim().replace(/^\+63/, ''),
        email: inputEmail.value.trim(),
        address: inputAddress.value.trim(),
        with_companion: document.querySelector('input[name="with_companion"]:checked')?.value || 'yes',
        chief_complaints: inputChiefComplaints.value.trim(),
        existing_medical_conditions: inputExistingConditions.value.trim(),
        current_medications: inputCurrentMedications.value.trim(),
        referral_source: inputReferralSource.value.trim(),
        consultation_mode: modeVal,
        appointment_date: isInquiryMode() ? '' : inputAppointmentDate.value,
        preferred_time_slot: isInquiryMode() ? '' : slotVal,
        scheduled_time: isInquiryMode() ? '08:00:00' : scheduledTime,
        originating_inquiry_id: profile.originatingInquiryId || ''
      };

      try {
        const res = await fetch('/sdn/api/patient_book_appointment.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        const result = await res.json();

        if (!res.ok || !result.success) {
          showAlert(result.message || 'Could not submit appointment. Please review your entries.');
          setSubmitLoading(false);
          return;
        }

        const isInqResult = isInquiryMode() || Boolean(result.inquiry_only);
        bookingSubmitted = true;
        resetBookingWizardState();
        const successTitle = document.getElementById('successTitle');
        const successRefBadge = document.getElementById('successRefBadge');
        const successMessage = document.getElementById('successMessage');
        const successActionLink = document.getElementById('successActionLink');

        if (successTitle) successTitle.textContent = isInqResult ? 'Inquiry Submitted' : 'Appointment Submitted';
        if (successRefBadge) {
          if (result.reference_no) {
            successRefBadge.textContent = result.reference_no;
            successRefBadge.style.display = 'inline-flex';
          } else {
            successRefBadge.style.display = 'none';
          }
        }
        if (successMessage) {
          if (isInqResult) {
            successMessage.textContent = profile.isLoggedIn
              ? 'Your inquiry is now in My Inquiries. Redirecting you there now...'
              : (result.message || 'Your inquiry has been submitted. Clinic staff will review it within 24–48 business hours.');
            successMessage.style.display = 'block';
          } else {
            successMessage.style.display = 'none';
          }
        }
        if (successActionLink) {
          if (isInqResult) {
            const targetHref = result.redirect || (profile.isLoggedIn ? '/sdn/pages/patient-dashboard.php?tab=inquiry' : '/sdn/index.php');
            successActionLink.href = targetHref;
            successActionLink.textContent = profile.isLoggedIn ? 'Go to My Inquiries' : 'Back to Home';
          } else {
            successActionLink.href = profile.isLoggedIn ? '/sdn/pages/patient-dashboard.php' : '/sdn/index.php';
            successActionLink.textContent = profile.isLoggedIn ? 'Go to Dashboard' : 'Back to Home';
          }
        }
        if (btnNextSpinner) btnNextSpinner.style.display = 'none';
        if (btnNextLabel) btnNextLabel.textContent = 'Submitted';
        if (successModal) successModal.classList.remove('hidden-overlay');
        if (isInqResult && profile.isLoggedIn && result.redirect) {
          setTimeout(() => {
            clearBookingDraft();
            if (typeof window.markInternalNavigation === 'function') {
              window.markInternalNavigation(15000);
            }
            window.location.href = result.redirect;
          }, 1600);
        }

        for (let i = 1; i <= totalSteps; i++) {
          const indEl = document.getElementById(`stepIndicator${i}`);
          if (!indEl) continue;
          const skipped = i === 3 && isInqResult;
          const meta = indEl.querySelector('.ba-step-meta');
          indEl.classList.remove('is-active');
          indEl.classList.toggle('is-skipped', skipped);
          indEl.classList.toggle('is-completed', !skipped);
          indEl.removeAttribute('aria-current');
          if (skipped) {
            indEl.tabIndex = -1;
            indEl.setAttribute('aria-disabled', 'true');
            if (meta) meta.textContent = 'Skipped';
          } else {
            indEl.tabIndex = 0;
            indEl.removeAttribute('aria-disabled');
            if (meta) meta.textContent = 'Completed';
          }
        }
        const stepperList = document.querySelector('.ba-stepper-list');
        if (stepperList) stepperList.style.setProperty('--ba-progress', '1');
        const deskProgress = document.getElementById('baStepperProgress');
        if (deskProgress) deskProgress.textContent = 'Completed';
        const mobProg = document.getElementById('baMobileProgress');
        const mobLabel = document.getElementById('baMobileProgressLabel');
        const mobPct = document.getElementById('baMobileProgressPct');
        if (mobProg && mobLabel && mobPct) {
          mobProg.setAttribute('aria-valuenow', '100');
          mobLabel.textContent = 'Completed';
          mobPct.textContent = isInqResult ? '3 / 3' : '4 / 4';
        }
        document.querySelectorAll('.ba-mobile-seg').forEach((seg) => {
          const n = Number(seg.dataset.seg);
          const skipped = n === 3 && isInqResult;
          seg.classList.toggle('is-skipped', skipped);
          seg.classList.toggle('is-current', false);
          seg.classList.toggle('is-complete', !skipped);
        });
      } catch (err) {
        console.error('Booking submission error:', err);
        showAlert('Unable to reach the server. Please check your connection and try again.');
        setSubmitLoading(false);
      }
    }
  });

  if (btnBack) {
    btnBack.addEventListener('click', () => {
      if (currentStep > 1) {
        currentStep = (currentStep === 4 && isInquiryMode()) ? 2 : currentStep - 1;
        updateStepUI();
        scrollFormToTop();
      }
    });
  }

  function jumpToStep(step) {
    if (step >= 1 && step < currentStep && !isSubmitting) {
      if (step === 3 && isInquiryMode()) return;
      currentStep = step;
      updateStepUI();
      scrollFormToTop();
    }
  }

  document.querySelectorAll('.ba-step-item').forEach((item) => {
    const step = Number(item.dataset.step);
    item.addEventListener('click', () => jumpToStep(step));
  });

  const privacyOverlay = document.getElementById('baDpaGate');
  const modalPrivacyScrollBox = document.getElementById('baDpaScrollBox');
  const modalPrivacyConsentCheck = document.getElementById('baDpaAckCheck');
  const modalPrivacyLabel = document.getElementById('baDpaCheckLabel');
  const btnProceedBooking = document.getElementById('btnProceedBooking');
  const privacyReadProgress = document.getElementById('baDpaReadProgress');

  function updatePrivacyScrollState() {
    if (!modalPrivacyScrollBox || !privacyReadProgress) return;
    const maxScroll = modalPrivacyScrollBox.scrollHeight - modalPrivacyScrollBox.clientHeight;
    const pct = maxScroll <= 0 ? 100 : Math.min(100, Math.round((modalPrivacyScrollBox.scrollTop / maxScroll) * 100));
    privacyReadProgress.style.width = `${pct}%`;
  }

  // Always enforce the Data Privacy Consent modal on every visit (never bypassed via localStorage)
  if (privacyOverlay) {
    privacyOverlay.classList.remove('hidden-overlay');
    document.body.classList.add('ba-dpa-locked');
  }
  if (modalPrivacyLabel) modalPrivacyLabel.classList.add('unlocked');
  if (modalPrivacyConsentCheck) {
    modalPrivacyConsentCheck.disabled = false;
    modalPrivacyConsentCheck.checked = false;
  }
  if (btnProceedBooking) btnProceedBooking.disabled = true;

  if (modalPrivacyScrollBox) {
    modalPrivacyScrollBox.addEventListener('scroll', updatePrivacyScrollState);
    window.addEventListener('resize', updatePrivacyScrollState);
    updatePrivacyScrollState();
  }

  if (modalPrivacyConsentCheck) {
    modalPrivacyConsentCheck.addEventListener('change', () => {
      if (btnProceedBooking) {
        btnProceedBooking.disabled = !modalPrivacyConsentCheck.checked;
      }
    });
  }

  const BOOKING_DRAFT_PREFIX = 'sdn_booking_draft_';
  const BOOKING_DRAFT_KEY = `${BOOKING_DRAFT_PREFIX}v1_${String(profile.patientId || profile.email || 'guest').toLowerCase()}`;
  let bookingSubmitted = false;

  function purgeStorageKeys(store) {
    if (!store) return;
    try {
      store.removeItem(BOOKING_DRAFT_KEY);
      for (let i = store.length - 1; i >= 0; i--) {
        const k = store.key(i);
        if (k && k.startsWith(BOOKING_DRAFT_PREFIX)) {
          store.removeItem(k);
        }
      }
    } catch (_) { }
  }

  function saveBookingDraft() {
    if (bookingSubmitted || isSubmitting) return;
    try {
      const recipient = document.querySelector('input[name="booking_for"]:checked')?.value || 'Patient (Me)';
      const companionVal = document.querySelector('input[name="with_companion"]:checked')?.value || 'yes';
      const modeVal = document.querySelector('input[name="consultation_mode"]:checked')?.value || 'Face-to-Face';
      const slotVal = document.querySelector('input[name="preferred_time_slot"]:checked')?.value || '';
      const draft = {
        booking_for: recipient,
        inquiry_only: Boolean(inquiryOnlyCheckbox && inquiryOnlyCheckbox.checked),
        relationship: selectRelationshipToPatient?.value || '',
        relationship_other: inputRelationshipOther?.value || '',
        first_name: inputFirstName?.value || '',
        last_name: inputLastName?.value || '',
        middle_initial: inputMiddleInitial?.value || '',
        suffix: selectSuffix?.value || '',
        gender: selectGender?.value || '',
        birthdate: inputBirthdate?.value || '',
        contact_number: inputContactNumber?.value || '',
        email: inputEmail?.value || '',
        address: inputAddress?.value || '',
        with_companion: companionVal,
        department: departmentSelect?.value || '',
        chief_complaints: inputChiefComplaints?.value || '',
        existing_medical_conditions: inputExistingConditions?.value || '',
        current_medications: inputCurrentMedications?.value || '',
        referral_source: inputReferralSource?.value || '',
        consultation_mode: modeVal,
        appointment_date: inputAppointmentDate?.value || '',
        preferred_time_slot: slotVal,
        currentStep,
        savedAt: Date.now()
      };
      sessionStorage.setItem(BOOKING_DRAFT_KEY, JSON.stringify(draft));
    } catch (_) { }
  }

  function clearBookingDraft() {
    purgeStorageKeys(window.sessionStorage);
    purgeStorageKeys(window.localStorage);
  }

  function resetBookingWizardState() {
    clearBookingDraft();
    currentStep = 1;

    if (inquiryOnlyCheckbox) {
      inquiryOnlyCheckbox.checked = false;
    }
    bookingForRadios.forEach((r) => {
      r.checked = (r.value === 'Patient (Me)');
    });
    if (selectRelationshipToPatient) {
      selectRelationshipToPatient.value = '';
      syncSelectPlaceholder(selectRelationshipToPatient);
    }
    if (inputRelationshipOther) inputRelationshipOther.value = '';
    syncRelationshipOther(false);

    if (radioCompanionYes) radioCompanionYes.checked = true;
    if (radioCompanionNo) radioCompanionNo.checked = false;

    if (departmentSelect) {
      departmentSelect.value = '';
      syncSelectPlaceholder(departmentSelect);
    }
    if (inputChiefComplaints) inputChiefComplaints.value = '';
    if (inputExistingConditions) inputExistingConditions.value = '';
    if (inputCurrentMedications) inputCurrentMedications.value = '';
    if (inputReferralSource) inputReferralSource.value = '';

    modeRadios.forEach((r) => {
      r.checked = (r.value === 'Face-to-Face');
    });
    if (inputAppointmentDate) inputAppointmentDate.value = '';
    timeSlotRadios.forEach((r) => {
      r.checked = false;
    });

    if (inputContactNumber) inputContactNumber.value = '';
    if (inputAddress) inputAddress.value = '';
    if (modalPrivacyConsentCheck) modalPrivacyConsentCheck.checked = false;
    if (btnProceedBooking) btnProceedBooking.disabled = true;

    // Restores locked verified profile values for Patient (Me) and clears guest/dependent fields
    updateRecipientState();
    applyInquiryModeUI();
    applyPatientTypeModeLock();
    updateSlotCards();
  }

  function restoreBookingDraft() {
    // Always purge legacy localStorage drafts so post-submission state never resurrects across sessions
    purgeStorageKeys(window.localStorage);
    try {
      const raw = sessionStorage.getItem(BOOKING_DRAFT_KEY);
      if (!raw) return false;
      const d = JSON.parse(raw);
      if (!d || typeof d !== 'object') return false;
      if (d.savedAt && (Date.now() - d.savedAt) > 12 * 60 * 60 * 1000) {
        clearBookingDraft();
        return false;
      }

      if (d.booking_for) {
        bookingForRadios.forEach((r) => { r.checked = (r.value === d.booking_for); });
      }
      updateRecipientState();

      if (inquiryOnlyCheckbox && typeof d.inquiry_only === 'boolean' && !profile.inquiryLimitReached) {
        inquiryOnlyCheckbox.checked = d.inquiry_only;
      }

      const isOther = (document.querySelector('input[name="booking_for"]:checked')?.value || 'Patient (Me)') === 'Other Patient';
      const canRestoreIdentity = !profile.isLoggedIn || !profile.hasCompleteIdentity || isOther;
      if (canRestoreIdentity) {
        if (inputFirstName && d.first_name) inputFirstName.value = d.first_name;
        if (inputLastName && d.last_name) inputLastName.value = d.last_name;
        if (inputMiddleInitial && d.middle_initial) inputMiddleInitial.value = d.middle_initial;
        if (selectSuffix && d.suffix) { selectSuffix.value = d.suffix; syncSelectPlaceholder(selectSuffix); }
        if (selectGender && d.gender) { selectGender.value = d.gender; syncSelectPlaceholder(selectGender); }
        if (inputBirthdate && d.birthdate) { inputBirthdate.value = d.birthdate; computeAgeFromBirthdate(); }
        if (inputEmail && d.email) inputEmail.value = d.email;
      }
      if (selectRelationshipToPatient && d.relationship) {
        selectRelationshipToPatient.value = d.relationship;
        syncSelectPlaceholder(selectRelationshipToPatient);
        syncRelationshipOther(false);
        if (inputRelationshipOther && d.relationship_other) inputRelationshipOther.value = d.relationship_other;
      }
      if (inputContactNumber && d.contact_number) inputContactNumber.value = d.contact_number;
      if (inputAddress && d.address) inputAddress.value = d.address;
      if (d.with_companion === 'no' && radioCompanionNo) radioCompanionNo.checked = true;
      else if (d.with_companion === 'yes' && radioCompanionYes) radioCompanionYes.checked = true;
      const hasUrlDept = Boolean(new URLSearchParams(window.location.search).get('dept') || profile.originatingInquiryId);
      if (departmentSelect && d.department && !hasUrlDept) { departmentSelect.value = d.department; syncSelectPlaceholder(departmentSelect); }
      if (inputChiefComplaints && d.chief_complaints) inputChiefComplaints.value = d.chief_complaints;
      if (inputExistingConditions && d.existing_medical_conditions) inputExistingConditions.value = d.existing_medical_conditions;
      if (inputCurrentMedications && d.current_medications) inputCurrentMedications.value = d.current_medications;
      if (inputReferralSource && d.referral_source) inputReferralSource.value = d.referral_source;
      if (d.consultation_mode) {
        modeRadios.forEach((r) => { r.checked = (r.value === d.consultation_mode); });
      }
      if (inputAppointmentDate && d.appointment_date) inputAppointmentDate.value = d.appointment_date;
      if (d.preferred_time_slot) {
        timeSlotRadios.forEach((r) => { r.checked = (r.value === d.preferred_time_slot); });
      }
      const restoredStep = Number(d.currentStep);
      if (restoredStep >= 1 && restoredStep <= totalSteps) {
        currentStep = (restoredStep === 3 && isInquiryMode()) ? 2 : restoredStep;
      }
      if (currentStep === 4) populateReviewStep();
      return true;
    } catch (_) {
      return false;
    }
  }

  const successActionLinkEl = document.getElementById('successActionLink');
  if (successActionLinkEl) {
    const prepareReturnToPortal = () => {
      clearBookingDraft();
      if (typeof window.markInternalNavigation === 'function') {
        window.markInternalNavigation(15000);
      }
    };
    successActionLinkEl.addEventListener('click', prepareReturnToPortal);
    successActionLinkEl.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') prepareReturnToPortal();
    });
  }

  // If browser restores this page from BFCache after a completed booking, force fresh Step 1 + Privacy modal
  window.addEventListener('pageshow', (e) => {
    if (e && e.persisted && bookingSubmitted) {
      if (successModal) successModal.classList.add('hidden-overlay');
      bookingSubmitted = false;
      isSubmitting = false;
      setSubmitLoading(false);
      resetBookingWizardState();
      updateStepUI();
      if (privacyOverlay) {
        privacyOverlay.classList.remove('hidden-overlay');
        document.body.classList.add('ba-dpa-locked');
      }
    }
  });

  if (btnProceedBooking) {
    btnProceedBooking.addEventListener('click', () => {
      if (!modalPrivacyConsentCheck?.checked) return;
      if (privacyOverlay) privacyOverlay.classList.add('hidden-overlay');
      document.body.classList.remove('ba-dpa-locked');
      if (identityInputsWrap && !identityInputsWrap.hidden && inputFirstName) {
        inputFirstName.focus();
      } else if (inputContactNumber) {
        inputContactNumber.focus();
      }
    });
  }

  if (formWrapper) {
    formWrapper.addEventListener('input', saveBookingDraft);
    formWrapper.addEventListener('change', saveBookingDraft);
  }
  btnNext?.addEventListener('click', () => {
    if (!bookingSubmitted && !isSubmitting && currentStep < totalSteps) {
      setTimeout(saveBookingDraft, 0);
    }
  });
  btnBack?.addEventListener('click', () => setTimeout(saveBookingDraft, 0));
  window.addEventListener('beforeunload', saveBookingDraft);

  updateRecipientState();
  const hadDraft = restoreBookingDraft();
  // Explicitly default Inquiry-only to UNCHECKED unless ?mode=inquiry or an active unfinished draft restored it
  const initialModeParam = new URLSearchParams(window.location.search).get('mode');
  if (inquiryOnlyCheckbox && (!hadDraft || initialModeParam === 'inquiry')) {
    inquiryOnlyCheckbox.checked = (initialModeParam === 'inquiry') && !profile.inquiryLimitReached;
    if (inquiryOnlyCheckbox.checked && currentStep === 3) currentStep = 2;
  }
  applyInquiryModeUI();
  applyPatientTypeModeLock();
  updateSlotCards();
  updateStepUI();

  // Never trap the user on a blurred page if an external blocker still hides the notice dialog
  if (privacyOverlay && !privacyOverlay.classList.contains('hidden-overlay')) {
    requestAnimationFrame(() => {
      const st = window.getComputedStyle(privacyOverlay);
      if (st.display === 'none' || st.visibility === 'hidden' || privacyOverlay.offsetHeight === 0) {
        document.body.classList.remove('ba-dpa-locked');
      }
    });
  }
});
