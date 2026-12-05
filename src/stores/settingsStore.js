import { writable, derived } from 'svelte/store';

function clone(obj) {
  return JSON.parse(JSON.stringify(obj));
}

const DEFAULT_STATE = {
  general: {
    hospital_name: 'Mariveles Mental Wellness and General Hospital',
    contact_phone: '',
    emergency_hotline: '',
    contact_email: '',
    hospital_address: '',
    clinic_hours: {
      monday: { is_open: true, open: '08:00', close: '17:00' },
      tuesday: { is_open: true, open: '08:00', close: '17:00' },
      wednesday: { is_open: true, open: '08:00', close: '17:00' },
      thursday: { is_open: true, open: '08:00', close: '17:00' },
      friday: { is_open: true, open: '08:00', close: '17:00' },
      saturday: { is_open: true, open: '08:00', close: '17:00' },
      sunday: { is_open: false, open: '08:00', close: '12:00' },
    },
    hospital_holidays: [],
  },
  scheduling: {
    qr_code_expiry_hours: 48,
    booking_status: 1,
    departments: [],
  },
  email_reminders: {
    email_confirm_enabled: true,
    email_reminder_enabled: true,
    email_inquiry_reply_enabled: true,
    email_sender_name: 'MMWGH LINGKOD Outpatient Services',
    email_reminder_lead_time: '24h',
    email_template_subject: 'Appointment Reminder ({appointment_id}) — MMWGH LINGKOD',
    email_template_body:
      'Hello {patient_name},\n\nThis is a reminder for your outpatient appointment ({appointment_id}) scheduled on {schedule_date}.\n\nDepartment: {department}\nAttending Physician: {doctor_name}\n\nPlease arrive 15 minutes early at Mariveles Mental Wellness and General Hospital with your QR slip and a valid ID.\n\nMMWGH LINGKOD Outpatient Services',
  },
  meta: {
    updated_at: null,
  },
};

export function createSettingsStore() {
  const serverState = writable(clone(DEFAULT_STATE));
  const draft = writable(clone(DEFAULT_STATE));
  const fieldErrors = writable({});
  const loading = writable(false);
  const saving = writable(false);

  const dirtySections = derived([serverState, draft], ([$server, $draft]) => ({
    general: JSON.stringify($server.general) !== JSON.stringify($draft.general),
    scheduling: JSON.stringify($server.scheduling) !== JSON.stringify($draft.scheduling),
    email_reminders: JSON.stringify($server.email_reminders) !== JSON.stringify($draft.email_reminders),
  }));

  function hydrate(data) {
    const merged = {
      general: {
        ...clone(DEFAULT_STATE.general),
        ...(data.general || {}),
        hospital_holidays: Array.isArray(data.general?.hospital_holidays)
          ? clone(data.general.hospital_holidays)
          : [],
      },
      scheduling: { ...clone(DEFAULT_STATE.scheduling), ...(data.scheduling || {}) },
      email_reminders: { ...clone(DEFAULT_STATE.email_reminders), ...(data.email_reminders || {}) },
      meta: { ...(data.meta || {}) },
    };
    serverState.set(clone(merged));
    draft.set(clone(merged));
    fieldErrors.set({});
  }

  function commitSection(section, freshSectionData) {
    serverState.update((s) => ({
      ...s,
      [section]: clone(freshSectionData),
      meta: { ...s.meta, updated_at: new Date().toISOString() },
    }));
    draft.update((d) => ({
      ...d,
      [section]: clone(freshSectionData),
    }));
    fieldErrors.set({});
  }

  function patchScheduling(partial) {
    const apply = (state) => ({
      ...state,
      scheduling: { ...state.scheduling, ...partial },
    });
    serverState.update(apply);
    draft.update(apply);
  }

  function discardSection(section) {
    let snapshot;
    const unsub = serverState.subscribe((s) => {
      snapshot = clone(s[section]);
    });
    unsub();
    draft.update((d) => ({ ...d, [section]: snapshot }));
    fieldErrors.set({});
  }

  return {
    serverState,
    draft,
    fieldErrors,
    loading,
    saving,
    dirtySections,
    hydrate,
    commitSection,
    patchScheduling,
    discardSection,
  };
}
