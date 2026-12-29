---
paths:
  - 'app/Services/Notifications/**'
---

# Notifications

## Reminder notifications: one door, gated by permission + own settings
Every reminder goes through ReminderSender::send (checks User::wantsNotification = role holds notifikasi.{jadwal|absensi} AND user did not disable it; dedupes per user via reminder_logs key). Notification class: App\Notifications\ReminderNotification (database + WebPush when the user has push_subscriptions; sent synchronously, no queue worker). `notifications:send-reminders` runs every 5 min (cron schedule:run required): AttendanceReminders (WITA, from Jadwal Shift + presensi, only accounts with operator.presensi) and ScheduleReminders (morning digest per module & unit to {module}.input.write holders who can access the unit; personal duty rows → the employee's own account; Super Admin excluded). Add a new jadwal table to ScheduleCatalog::tables() (cells = list of days or map day→code; yearly month/week plans). Push click goes via notifications.open (marks read, only relative URLs). Windows dev PHP needs OPENSSL_CONF for VAPID/push encryption.

## Event notifications (kejadian, pekerjaan, laporan)
Controllers call App\Services\Notifications\EventNotifier after saving: KondisiAbnormal store (only rows created or whose is_abnormal/is_gangguan changed), Operasi & HAR UnsafeCondition store/update (close → reporter), HAR WorkOrder & ServiceRequest store (one summary per save: wasRecentlyCreated / status changed), K3 Accident store (rows are re-created each save → compare EventNotifier::accidentKey with the keys before the save), ReportWorkflowController after each step (next signer via steps.employee.user + submitter). Recipients = active users with any audience permission who canAccessUnit, never the actor or Super Admin; a link is given only if the recipient may open the page. Sending is deferred (Illuminate\Support\defer) — tests must call $this->withoutDefer(). Categories kejadian/pekerjaan/laporan each have a notifikasi.* permission (default on every role).

## Absen banner + red dot (no cron needed)
User (2026-11-26): AttendanceReminders::pendingFor(user, now) gives the absen still owed by the Jadwal Shift (segera / terlambat until shift end / pulang 4 h), shared lazily as Inertia prop `attendanceAlert` (HandleInertiaRequests; null without operator.presensi or a linked active employee). components/operator/attendance-alert-banner.tsx shows it in AppLayout (hidden on operator/presensi/index, session-dismissable, reloads only that prop every 5 min); attendance-pending.tsx gives the Absensi menu icon a red dot (sidebar + phone tile key `presensi`). Keep pendingFor and run() windows in sync.

## Panel "Lengkapi profil" (user, 2026-12-28)
`ProfileReminders::pendingFor()` → Inertia prop `profileAlert` → components/notifications/profile-completion-banner.tsx in AppLayout and MobileModuleLayout. For every account with a pegawai, except Team Leader and Manager UL (user's decision). It has no close button and goes away only when the 12 FIELDS are filled; a field a pegawai may not have is settled with "Tidak punya" (`MAY_BE_ABSENT`). A new personal field of Master Pegawai that everybody must fill goes into FIELDS and the profile form together.

## P0 - P5 task carries its Formulir Pemeliharaan (user, 2026-12-11)
For `har:p0-p5`, buildTaskPayload adds `forms` from `App\Services\Har\P0P5Formulir::forTask(code, unit, machine, date, user)` (code = first cell detail, e.g. P2; RULES: P1/P2 → prelube, hydrotest, timing, axial, motor-current, battery; P3–P5 → prelube, hydrotest, timing, axial, clearance, injector, crankshaft, counter-weight; P0 none). A form is done when its Har* model has a row for unit+machine+test_date; the task is `completed` only when the inspeksi AND every form are saved. TodayScheduleCard renders the chips (`task.forms`, optional for other keys). Keep RULES in sync with the user's rule if it changes.

## Logsheet hourly & Lembar Mutasi handover panels (2026-12-11)
User (2026-12-11): `LogsheetReminders::pendingFor(user, now)` (prop `logsheetAlert`, banner components/operator/logsheet-alert-banner.tsx, reload every minute) lists every lembar slot of the on-duty operator's unit (Jadwal Shift window via AttendanceReminders::shiftWindow; operator.logsheet.write) from its time until LogsheetController::LOCK_AFTER_MINUTES, unfilled (a reading of that lembar's parameters at the slot) and the machine status allowed by the lembar (LogsheetTemplate::sheetAllows). `MutasiHandoverReminders::pendingFor` (prop `mutasiAlert`, mutasi-alert-banner.tsx) = Leader Shift (is_shift_leader + operator.mutasi.write) from 60 min before the shift end until the Lembar Mutasi of that shift (shiftForHour of end−1 min; malam before 08:00 = yesterday) is diserahkan, max 2 h after end. Both `run()` from notifications:send-reminders (category Jadwal; keys logsheet:{slot datetime}, mutasi-serah:{unit}:{tanggal}:{shift}). Both banners sit in AppLayout and MobileHome next to AttendanceAlertBanner.

Standby machines (user, 2026-12-11): the logsheet reminder only covers OPS machines plus lembar with `fill_statuses` (Super Admin checkbox "Tetap diisi & diingatkan saat RSH"; today only CCR 2 PLTD Poasia). A day without a logsheet yet uses the machine's last logged status (latest earlier operator_logsheet), never an assumed OPS. Do not hardcode units — the template setting is the switch.

`assign_employees` (user, 2026-12-11): a `ScheduleCatalog` entry may give `'assign_employees' => fn (Unit $unit): iterable<Employee>`. Rows with no PIC/assignee are then tasks for those employees (those with a user, and `is_active !== false`, because `PdmPersonnel::forUnit` selects no `is_active` column), not for every permission holder. Used by `pdm:5s-5r` (PdM personnel of the unit).

## Patrol Check Operasi follows the status mesin (2026-12-22)
- When `PatrolCheckMachineState::noMachineRunning(unit, date, shiftCode)` is true, `ScheduleTaskTracker::isOperasiPatrolCompleted` treats the patrol as done.
  - This means every active machine of the unit is non-OPS during the shift window (P 08–16, S 16–22, M 22–08+1, none = whole day).
  - Kepatuhan (`auditMissedTasksForTable`), Resume Statistik and the reminders then leave it out.
- The status comes from the Logsheet slot_statuses through `LogsheetMachineHours::statusAt` and `statusBefore`.
- Unknown status, or a unit without machines, still counts as due.
- Don't change the Jadwal realisasi for this.

## Logsheet reminder: warning before an hour locks (2026-12-22)
- `closing_within_minutes` of Pengaturan Notifikasi (built-in 30) sets `item.closing`, but not for `always_open` sheets.
- `pendingFor()['closing']` is the earliest hour about to lock: its title, plus a message to fill it or update the status mesin.
- `run()` sends one extra push with key `logsheet-closing:{due_at}`.
- `LogsheetAlertBanner` shows the closing title and message in red, and the item reads "terkunci HH:MM".
- An hourly run now sends 2 pushes when the previous hour is about to lock.

## Missed / today tasks open the input on their day (user, 2026-12-22)
"Isi" on the Beranda must land on the day to fill. A ScheduleCatalog `action` with `pass_day` / `pass_date` adds `day` / `tanggal`; the target page must then open that day itself. `operasi:flm` has `pass_date`: `FlmMonitoringController@index` passes `focus_date` (only a valid Y-m-d inside the shown month) and the page opens / prefills a finding on that date (`prefilled` rows are never saved or exported until edited; phone opens the form, desktop scrolls to the highlighted row). Program 5S5R (Operasi/HAR/K3) opens its phone form when the URL has `?day=` (Operasi: the account's own shift that day from `user_context.shift`); Patrol Check Mesin (monthly view) accepts `?tanggal=` / `?day=`.

## Modules without InputCatalog: OFFICE_MODULES
UP Kendari (2026-12-24) has reminders without being a module of InputCatalog: ScheduleCatalog::OFFICE_MODULES holds its label, permission and page. A new office module with jadwal reminders goes there, not in MODULES (that one also feeds Kelengkapan Input).

## Month-end warning to submit the reports (user, 2026-12-29)
User: at the last date of the month warn to submit the Laporan Project and the non project reports. `ReportSubmissionReminders::pendingFor()` → prop `reportSubmissionAlert` → components/notifications/report-submission-banner.tsx (AppLayout and HomeAlerts); `run()` sends one push per report a day (category Laporan).
- `periodDue()` (WITA) is the one window of the panel and the push: the last date of the month, then the first days of the next month for the month that ended (`before_end_days` 0 and `grace_days` 5 of Pengaturan Notifikasi).
- `SUBMITTERS` maps the role that is asked to its reports: the Koordinator of Operasi, Pemeliharaan and K3 both the Laporan Project and the non project report (user, 2026-12-30; the Staf before), Logistik and PdM the Laporan Project. `ReportWorkflowService::canSubmit()` decides whether it may. Don't widen it to every holder of the write permission: the Project Leader holds it too, and whoever submits a report cannot approve it.
- A non project report is filed once per UL on its induk unit (`UlReportScope::induk`), so only accounts that reach that unit are asked.
- Not asked: the reports of the Project Leader and the Laporan UL.

## Pengaturan Notifikasi: times, texts, channels and recipients are never constants (user, 2026-12-29)
User: "penjadwalan notifikasi bisa di atur", then "bisa di atur fleksibel, dari narasinya, akan di kirim ke user siapa". `NotificationCatalog` is the only list of the built-in notifications (`REMINDERS` and `EVENTS`): the page admin/reminder-settings, its validation, every `pendingFor()` and every `run()` read it.
- A new automatic reminder gets an entry there (built-in values, limits, `panel` / `push`) and asks `active()` in both `pendingFor()` and `run()`. A time goes in `fields`, read with `number()` or `time()`; don't add a constant for it.
- The table `reminder_settings` holds only what differs from the built-in value; no row = built-in. Changing a `default` therefore changes every site that never set it.
- Rules are not settings: when the absen opens or closes, `LogsheetController::LOCK_AFTER_MINUTES`. The min / max of a field keep the reminder inside them.
- `stored()` swallows a QueryException on purpose: the panels run on every page, also between a deploy and its migration.
- The daily hour is `User::digestTime()` (own choice, else the setting); its end is `ReminderSettings::GENERAL` `digest_until`.
- No title or sentence in a reminder class, EventNotifier or a panel TSX: it is an entry in `messages` with `{codes}`, filled by `ReminderSettings::compose()` (push) or `text()` (panel). A code used in a text must be in `codes` with a label and an example; `[ … ]` around a code that can be empty.
- Panels ask `ReminderSettings::shows($key, $user)`, sending goes through `ReminderSender`, which applies channels, audience and copies. An audience only narrows the built-in recipients; others are added as copies, never by widening the query. A copy of a personal message has no link.
- In `ReminderSender` loop with `foreach`, not `each()`: `deliver()` returns false for an account that already has it, which would stop `each()`.
- Tests: trait `Tests\Concerns\ChangesReminderSettings::setReminder($key, $values, $active, ['texts' | 'channels' | 'audience' => …])`.
- In-app duty panel (ScheduleTaskBanner) follows the shared prop `scheduleTaskReminder`; the task list on the Beranda stays.

## Notifications written by the Super Admin (custom_notifications, 2026-12-29)
`CustomNotifications` sends them from `notifications:send-reminders` (every 5 min) and shows their panels through the shared prop `customNotifications` → components/notifications/custom-notification-panels.tsx (AppLayout, and `full` on the phone Beranda). Separate from AnnouncementBanner (image modal).
- "Kirim" marks `queued_at` and runs `notifications:send-custom` detached (`config('webpush.detached')`, off in tests); PHP-FPM would cut a long send.
- `last_slot` keeps a scheduled time from going out twice; a slot older than 6 hours is skipped. The panel counts its own hours, so it also works without cron.
- Category `pengumuman` has no permission and cannot be switched off by an account: use `NotificationCategory::choices()`, not `cases()`, for what an account may choose.
- The key of a closed panel holds the sending time and the account (operators share one PC).
- Recipient lists use components/multi-select.tsx; texts use lib/notification-text.ts, the same rules as `NotificationText` in PHP: change both.
