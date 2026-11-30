---
name: plan
description: >-
  Writes a sequential implementation plan for LINGKOD's global Enable/Disable
  Booking toggle stored as system_settings.booking_status (1 enabled, 0
  disabled). Use when the user invokes /plan, or asks to plan the booking
  toggle, booking_status setting, admin switch, or server check that blocks
  new appointments while leaving existing ones viewable.
disable-model-invocation: true
---

# Plan: Enable/Disable Booking

When this skill is invoked, write the implementation plan below. Do not edit code unless the user asks to implement a numbered task.

## Constraints

- Solo developer. Straightforward, simple, readable code. No extra abstraction layers.
- Clean, minimalist UI.
- This repo is the stack: PHP pages, Svelte admin settings, PDO `api/`, Laravel `backend/`. Do not introduce a new framework.

## Requirements

Cover every item below, in order, as tasks the author can implement one by one.

**Database.** Store a `booking_status` key on `system_settings` (`1` enabled, `0` disabled). The table already exists. Do not create a second table. Task 1 must include the exact SQL in [schema.md](schema.md): the live `CREATE TABLE` and the `INSERT` for `booking_status`.

**Admin UI (Settings page).** A minimalist toggle: green when on, gray when off, no heavy shadows. On load, the settings page fetches the current status. Toggling sends an update request to the back-end.

**Patient UI (Booking page).** After a patient logs in with their username, check `booking_status`. If it is `0`, hide the booking form and show a clean, centered message directing them to the FAQs.

**Back-end security.** Before any new appointment insert, read `booking_status` on the server. If it is `0`, return an error and do not insert. The patient UI check is not enough; this blocks API bypasses.

**Scope rule.** Admins and patients can still view and manage existing appointments. Only creation of new records is blocked. Cancel, reschedule, dashboards, and detail views stay available.

## Code map

Read these files before writing the plan, and name the ones each task touches.

| Area | Path |
|------|------|
| Schema | `database/migrations/2026_11_26_admin_settings_tables.sql` |
| Seed | `backend/database/seeders/SystemSettingsSeeder.php` |
| PHP reader | `api/config/settings_helper.php` (`getSettingValue`) |
| Admin API | `api/admin-settings-router.php` |
| Laravel settings | `backend/app/Services/SettingsService.php` |
| Admin page | `src/components/admin/settings/AdminSettingsPage.svelte` |
| Scheduling form | `src/components/admin/settings/SchedulingRulesForm.svelte` |
| Settings client | `src/services/settingsService.js`, `src/stores/settingsStore.js` |
| Patient booking page | `pages/patient-book-appointment.php` |
| Patient booking script | `assets/js/book-appointment-v2.js` |
| Insert: patient | `api/patient_book_appointment.php` |
| Insert: legacy | `api/appointments/create.php` |
| Insert: Laravel | `backend/app/Http/Controllers/AppointmentBookingController.php` method `store` |
| Public FAQs | `GET /public/chatbot-faqs` in `api/admin-settings-router.php` |

Leave view, cancel, and reschedule endpoints unchanged (`api/patient_cancel_appointment.php`, `api/patient_reschedule_appointment.php`, patient and admin dashboards).

## How to write the plan

1. Confirm `system_settings` and the three insert endpoints still match the code map. If a path moved, use the live path.
2. Output one ordered task list. Each task is one sitting of work.
3. For each task include: files to touch, what to add, and how to check it by hand.
4. Task 1 pastes the SQL from [schema.md](schema.md) in full.
5. Keep the toggle immediate: one request reads status, one request writes `0` or `1`. Do not add a draft/save workflow for this switch.
6. Default missing or unreadable `booking_status` to `1` (booking stays open) so a missing row does not lock the hospital out.
7. Disabled copy is one short centered message plus a link to the FAQs. No modal, no illustration, no shadow.
8. State the scope rule again in the back-end task: reject `INSERT` into `appointments` only.

## Output template

```markdown
# Enable/Disable Booking

## Scope
New appointments only. Existing appointments stay viewable and manageable by admins and patients.

## Tasks
### 1. Database
SQL:
(paste schema.md)
Check: row `booking_status` is `1`.

### 2. Read helper
...

### 3. Admin API
...

### 4. Admin toggle
...

### 5. Patient booking page
...

### 6. Server guard on every insert
...

### 7. Hand check
- Toggle off: form hidden, centered FAQ message, POST insert returns an error, existing appointments still open.
- Toggle on: form returns, a new appointment can be created.
```

Fill every task with the real files and the request shape already used by admin settings (`fetchAll` / scheduling save in `src/services/settingsService.js`). Add `booking_status` to the scheduling payload rather than a new settings stack.
