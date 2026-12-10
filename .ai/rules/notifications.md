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

## P0 - P5 task carries its Formulir Pemeliharaan (user, 2026-12-11)
For `har:p0-p5`, buildTaskPayload adds `forms` from `App\Services\Har\P0P5Formulir::forTask(code, unit, machine, date, user)` (code = first cell detail, e.g. P2; RULES: P1/P2 → prelube, hydrotest, timing, axial, motor-current, battery; P3–P5 → prelube, hydrotest, timing, axial, clearance, injector, crankshaft, counter-weight; P0 none). A form is done when its Har* model has a row for unit+machine+test_date; the task is `completed` only when the inspeksi AND every form are saved. TodayScheduleCard renders the chips (`task.forms`, optional for other keys). Keep RULES in sync with the user's rule if it changes.
