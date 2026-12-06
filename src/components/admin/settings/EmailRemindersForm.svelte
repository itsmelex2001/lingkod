<script>
  import SettingsModal from './SettingsModal.svelte';

  export let data;
  export let errors = {};
  export let saving = false;
  export let onSave = async () => {};
  export let onSendTest = async () => {};

  const placeholders = [
    '{patient_name}',
    '{appointment_id}',
    '{department}',
    '{schedule_date}',
    '{doctor_name}',
  ];

  const triggers = [
    {
      key: 'email_confirm_enabled',
      title: 'Appointment Confirmation & QR Slip',
      desc: 'Triggered when staff approves or confirms a patient booking.',
    },
    {
      key: 'email_reminder_enabled',
      title: 'Upcoming Appointment & Follow-up Reminder',
      desc: 'Scheduled reminder dispatched prior to the patient’s visit.',
    },
    {
      key: 'email_inquiry_reply_enabled',
      title: 'Inquiry Reply Alert',
      desc: 'Triggered when clinic staff replies to a patient inquiry.',
    },
  ];

  let subjectEl = null;
  let bodyEl = null;
  let lastFocused = 'body';

  let testModalOpen = false;
  let testRecipient = '';
  let testError = '';
  let sendingTest = false;

  function err(key) {
    const list = errors?.[key];
    return Array.isArray(list) ? list[0] : list || '';
  }

  function insertPlaceholder(token) {
    const isSubj = lastFocused === 'subject' && subjectEl;
    const el = isSubj ? subjectEl : bodyEl;
    const field = isSubj ? 'email_template_subject' : 'email_template_body';
    const cur = String(data[field] || '');

    if (el && typeof el.selectionStart === 'number') {
      const start = el.selectionStart;
      const end = el.selectionEnd;
      data[field] = cur.slice(0, start) + token + cur.slice(end);
      requestAnimationFrame(() => {
        el.focus();
        const pos = start + token.length;
        el.setSelectionRange(pos, pos);
      });
    } else {
      data[field] = cur + (cur && !cur.endsWith(' ') ? ' ' : '') + token;
    }
  }

  function openTestModal() {
    testError = '';
    testModalOpen = true;
  }

  async function submitTestEmail() {
    testError = '';
    const email = testRecipient.trim();
    if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      testError = 'Enter a valid recipient email address.';
      return;
    }
    sendingTest = true;
    try {
      await onSendTest({
        recipient_email: email,
        email_sender_name: data.email_sender_name,
        email_template_subject: data.email_template_subject,
        email_template_body: data.email_template_body,
      });
      testModalOpen = false;
      testRecipient = '';
    } catch (e) {
      testError = e?.message || 'Unable to send test email.';
    } finally {
      sendingTest = false;
    }
  }
</script>

<div class="space-y-4 text-[13px] text-slate-900">
  <!-- Header & Trigger Toggles -->
  <section class="rounded-[10px] border border-[#E2E8F0] bg-white">
    <div class="flex flex-col gap-3 border-b border-[#E2E8F0] px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h2 class="text-[15px] font-semibold tracking-normal text-slate-900">Automated Email Reminders</h2>
        <p class="mt-0.5 text-xs font-normal text-slate-500">
          Configure automated patient email notifications powered by PHPMailer.
        </p>
      </div>
      <button
        type="button"
        on:click={openTestModal}
        class="inline-flex h-9 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-[#E2E8F0] bg-white px-3.5 text-[13px] font-semibold text-slate-700 transition hover:border-[#15803D] hover:text-[#15803D]"
      >
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="m22 2-7 20-4-9-9-4Z" /><path d="M22 2 11 13" />
        </svg>
        <span>Send Test Email</span>
      </button>
    </div>

    <div class="divide-y divide-[#E2E8F0] px-5">
      {#each triggers as item (item.key)}
        <div class="flex items-center justify-between gap-4 py-3.5">
          <div class="min-w-0">
            <div class="font-semibold text-slate-900">{item.title}</div>
            <div class="mt-0.5 text-[12.5px] text-slate-500">{item.desc}</div>
          </div>
          <label class="relative inline-flex shrink-0 cursor-pointer items-center">
            <input
              type="checkbox"
              bind:checked={data[item.key]}
              class="peer sr-only"
              aria-label={item.title}
            />
            <span class="h-5 w-9 rounded-full bg-slate-200 transition peer-checked:bg-[#15803D] peer-focus-visible:ring-2 peer-focus-visible:ring-[#15803D]/30"></span>
            <span class="pointer-events-none absolute left-0.5 top-0.5 h-4 w-4 rounded-full bg-white transition peer-checked:translate-x-4"></span>
          </label>
        </div>
      {/each}
    </div>
  </section>

  <!-- Sender & Template Configuration -->
  <section class="rounded-[10px] border border-[#E2E8F0] bg-white p-5">
    <div class="mb-4 border-b border-[#E2E8F0] pb-3">
      <h3 class="text-[15px] font-semibold tracking-normal text-slate-900">Sender &amp; Reminder Template</h3>
      <p class="mt-0.5 text-xs font-normal text-slate-500">
        Uses existing hospital SMTP credentials via PHPMailer. Click a chip to insert a dynamic placeholder.
      </p>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <div>
        <label for="cfg-email-sender" class="mb-1.5 block text-xs font-medium text-slate-700">
          Sender Display Name
        </label>
        <input
          id="cfg-email-sender"
          type="text"
          maxlength="120"
          bind:value={data.email_sender_name}
          placeholder="MMWGH LINGKOD Outpatient Services"
          class="mt-1.5 h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-slate-900 focus:border-[#15803D] focus:outline-none"
        />
        {#if err('email_sender_name')}
          <p class="mt-1 text-xs text-red-600">{err('email_sender_name')}</p>
        {/if}
      </div>

      <div>
        <label for="cfg-email-lead" class="mb-1.5 block text-xs font-medium text-slate-700">
          Reminder Lead Time
        </label>
        <select
          id="cfg-email-lead"
          bind:value={data.email_reminder_lead_time}
          class="mt-1.5 h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-slate-900 focus:border-[#15803D] focus:outline-none"
        >
          <option value="24h">24 hours before visit</option>
          <option value="12h">12 hours before visit</option>
          <option value="same_morning_6am">Same morning at 6:00 AM</option>
        </select>
        {#if err('email_reminder_lead_time')}
          <p class="mt-1 text-xs text-red-600">{err('email_reminder_lead_time')}</p>
        {/if}
      </div>

      <div class="sm:col-span-2">
        <label for="cfg-email-subject" class="mb-1.5 block text-xs font-medium text-slate-700">
          Email Subject
        </label>
        <input
          id="cfg-email-subject"
          type="text"
          maxlength="180"
          bind:this={subjectEl}
          on:focus={() => (lastFocused = 'subject')}
          bind:value={data.email_template_subject}
          class="mt-1.5 h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-slate-900 focus:border-[#15803D] focus:outline-none"
        />
        {#if err('email_template_subject')}
          <p class="mt-1 text-xs text-red-600">{err('email_template_subject')}</p>
        {/if}
      </div>

      <div class="sm:col-span-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <label for="cfg-email-body" class="mb-1.5 block text-xs font-medium text-slate-700">
            Email Body Template
          </label>
          <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Insert template placeholder">
            {#each placeholders as chip (chip)}
              <button
                type="button"
                on:click={() => insertPlaceholder(chip)}
                class="cursor-pointer rounded-md border border-[#E2E8F0] bg-[#F8FAFC] px-2 py-0.5 font-mono text-[11.5px] font-medium text-[#0F766E] transition hover:border-[#0F766E] hover:bg-teal-50"
              >
                {chip}
              </button>
            {/each}
          </div>
        </div>
        <textarea
          id="cfg-email-body"
          rows="7"
          bind:this={bodyEl}
          on:focus={() => (lastFocused = 'body')}
          bind:value={data.email_template_body}
          class="mt-1.5 w-full rounded-lg border border-[#E2E8F0] bg-white p-3 text-[13px] leading-relaxed text-slate-900 focus:border-[#15803D] focus:outline-none"
        ></textarea>
        {#if err('email_template_body')}
          <p class="mt-1 text-xs text-red-600">{err('email_template_body')}</p>
        {/if}
      </div>
    </div>

    <div class="mt-4 flex items-center justify-end border-t border-[#E2E8F0] pt-4">
      <button
        type="button"
        disabled={saving}
        on:click={onSave}
        class="inline-flex h-9 cursor-pointer items-center justify-center gap-2 rounded-lg bg-[#15803D] px-4 text-[13px] font-semibold text-white transition hover:bg-[#166534] disabled:cursor-not-allowed disabled:opacity-80"
      >
        {#if saving}
          <svg class="h-3.5 w-3.5 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity="0.25"></circle><path fill="currentColor" opacity="0.9" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path></svg>
          <span>Saving...</span>
        {:else}
          Save Email Settings
        {/if}
      </button>
    </div>
  </section>
</div>

<SettingsModal
  open={testModalOpen}
  size="sm"
  title="Send Test Reminder Email"
  description="Dispatches a live sample reminder via the hospital's configured PHPMailer SMTP helper."
  busy={sendingTest}
  on:close={() => (testModalOpen = false)}
>
  <div class="space-y-3 text-[13px]">
    <div>
      <label for="cfg-test-recipient" class="mb-1.5 block text-xs font-medium text-slate-700">
        Recipient Email Address
      </label>
      <input
        id="cfg-test-recipient"
        type="email"
        bind:value={testRecipient}
        placeholder="admin@mmwgh.gov.ph"
        on:keydown={(e) => { if (e.key === 'Enter') { e.preventDefault(); submitTestEmail(); } }}
        class="mt-1.5 h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-slate-900 focus:border-[#15803D] focus:outline-none"
      />
      {#if testError}
        <p class="mt-1.5 text-xs text-red-600" role="alert">{testError}</p>
      {/if}
    </div>
  </div>
  <svelte:fragment slot="footer">
    <button
      type="button"
      disabled={sendingTest}
      on:click={() => (testModalOpen = false)}
      class="h-9 cursor-pointer rounded-lg border border-[#E2E8F0] bg-white px-3.5 text-[13px] font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"
    >
      Cancel
    </button>
    <button
      type="button"
      disabled={sendingTest}
      on:click={submitTestEmail}
      class="inline-flex h-9 cursor-pointer items-center justify-center gap-2 rounded-lg bg-[#15803D] px-4 text-[13px] font-semibold text-white hover:bg-[#166534] disabled:cursor-not-allowed disabled:opacity-80"
    >
      {#if sendingTest}
        <svg class="h-3.5 w-3.5 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity="0.25"></circle><path fill="currentColor" opacity="0.9" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path></svg>
        <span>Sending...</span>
      {:else}
        Send Test
      {/if}
    </button>
  </svelte:fragment>
</SettingsModal>
