---
paths:
  - 'app/Services/Broadcast/**'
  - 'app/Http/Controllers/Admin/BroadcastController.php'
  - 'resources/js/pages/admin/broadcast/**'
---

# Broadcast WhatsApp otomatis

## Architecture (user, 2026-12-21: Fonnte + cadangan jika diblokir)
Tables broadcast_templates / broadcast_targets / broadcast_schedules (+ pivot broadcast_schedule_target) / broadcast_logs; permission `broadcast.kelola` (Super Admin via Gate bypass); page Administrasi → Broadcast WhatsApp (`admin.broadcast.*`). `broadcast:kirim` runs every minute (routes/console.php, no queue worker): BroadcastDispatcher::queueDue composes one log per active target for each due schedule (time passed today in WITA, weekday matches, last_run_on ≠ today → catch-up after downtime, once), dedupe_key `jadwal|schedule|target|date` (Kirim sekarang = `manual|…|timestamp`), then process() sends with `delay_seconds` between messages.

## Fallback chain — keep it
Gateway chain from BroadcastGateways (config/wa_broadcast.php, tokens only in .env: WA_BROADCAST_DRIVER, FONNTE_TOKEN, FONNTE_BACKUP_TOKEN, FONNTE_ACCOUNT_TOKEN): main number → backup number ONLY when the result is `blocked` (disconnected/banned/token invalid/quota; Fonnte called with connectOnly=true so a disconnected number is refused, not silently queued). `temporary` (HTTP 5xx/429/timeout) → status retry after 5 then 15 min, max 3 tries. `permanent` (target/input invalid) or all blocked or tries used up → BroadcastFallback: status `manual`, full text kept, one ReminderNotification per run to Super Admin + broadcast.kelola holders linking to `?tab=riwayat` (Salin pesan, Kirim ulang, Tandai sudah dikirim manual). Driver `log` (default) never sends — local/testing are safe. Store timestamps via the dispatcher's stored() (app tz UTC; $now is WITA).

## Message = template + data blocks
MessageComposer fills {tanggal} {tanggal_panjang} {hari} {bulan} {tahun} {unit} {jam_kirim} and `[[blok:key]]`. A new kind of data = a class implementing Blocks\BroadcastBlock added to MessageComposer::BLOCKS (render() returns WhatsApp text; a throwing block prints "(data … gagal dimuat)" instead of breaking the message). The target's unit_id is the BroadcastContext unit (null = all units). StatusMesinBlock is only the skeleton example; the user supplies the real data blocks. Another provider = another WhatsappGateway driver in BroadcastGateways — templates/schedules/logs stay.
