---
paths:
  - 'app/Services/Broadcast/**'
  - 'app/Http/Controllers/Admin/BroadcastController.php'
  - 'resources/js/pages/admin/broadcast/**'
  - 'resources/js/components/broadcast/**'
  - 'app/Http/Controllers/WhatsappWebhookController.php'
  - 'app/Console/Commands/AnswerBotMessages.php'
---

# Broadcast WhatsApp otomatis

## Architecture (user, 2026-12-21: Fonnte + cadangan jika diblokir)
Tables broadcast_templates / broadcast_targets / broadcast_schedules (+ pivot broadcast_schedule_target) / broadcast_logs; permission `broadcast.kelola` (Super Admin via Gate bypass); page Administrasi → Broadcast WhatsApp (`admin.broadcast.*`). `broadcast:kirim` runs every minute (routes/console.php, no queue worker): BroadcastDispatcher::queueDue composes one log per active target for each due schedule (time passed today in WITA, weekday matches, last_run_on ≠ today → catch-up after downtime, once), dedupe_key `jadwal|schedule|target|date` (Kirim sekarang = `manual|…|timestamp`), then process() sends with `delay_seconds` between messages.

## Fallback chain — keep it
Gateway chain from BroadcastGateways (config/wa_broadcast.php, tokens only in .env: WA_BROADCAST_DRIVER, FONNTE_TOKEN, FONNTE_BACKUP_TOKEN, FONNTE_ACCOUNT_TOKEN): main number → backup number ONLY when the result is `blocked` (disconnected/banned/token invalid/quota; Fonnte called with connectOnly=true so a disconnected number is refused, not silently queued). `temporary` (HTTP 5xx/429/timeout) → status retry after 5 then 15 min, max 3 tries. `permanent` (target/input invalid) or all blocked or tries used up → BroadcastFallback: status `manual`, full text kept, one ReminderNotification per run to Super Admin + broadcast.kelola holders linking to `?tab=riwayat` (Salin pesan, Kirim ulang, Tandai sudah dikirim manual). Driver `log` (default) never sends — local/testing are safe. Store timestamps via the dispatcher's stored() (app tz UTC; $now is WITA).

## Message = template + data blocks
MessageComposer fills {tanggal} {tanggal_panjang} {hari} {bulan} {tahun} {unit} {jam_kirim} and `[[blok:key]]`. A new kind of data = a class implementing Blocks\BroadcastBlock added to MessageComposer::BLOCKS (render() returns WhatsApp text; a throwing block prints "(data … gagal dimuat)" instead of breaking the message). The target's unit_id is the BroadcastContext unit (null = all units). StatusMesinBlock is only the skeleton example; the user supplies the real data blocks. Another provider = another WhatsappGateway driver in BroadcastGateways — templates/schedules/logs stay.

## Per jam, one message per unit (Data Engine, user 2026-12-25)
broadcast_schedules.frequency `per_jam`: due each hour at the MINUTE of send_time, from its hour to until_hour (may wrap past midnight), once per last_run_hour; missed hours are never sent afterwards. Data = BroadcastContext::lastHour(): 14:30 → "14:00", 00:30 → "24:00" of yesterday (DataEngineBlock also reads 00:00 of the next day for forms that start there). per_unit = one log per unit. The units ticked on the schedule (unit_ids) win over the target's own unit_id (user, 2026-12-26: four units ticked, only the target's PLTD Poasia was sent); with none ticked a target gets its own unit, or all of BroadcastContext::unitsWithData() when it has none. `messagesOf()` on the page counts by the same rule: change both together. Slot and unit are part of dedupe_key; daily keys unchanged.
DataEngineBlock follows the user's chat format literally (since 2026-12-29 with bold headings); the power lines are Daya Terpasang, DMN, DMN/SLO, DMP (user, 2026-12-28), in kW, or MW for a master value below `EngineReport::MW_BELOW`. Figures only from Logsheet of that hour and Master Mesin; missing = "-". Total uses kW; master values < 50 are read as MW for Cadangan Daya only = DMP of OPS+RSH − beban ("-" if one has no DMP). HOP = OpnameSheet::hariOperasi().
FonnteGateway::groups() only reads Fonnte's stored list; /fetch-group (ban risk) only when there is no list or `?perbarui=1`, max once per 10 minutes. Never call it on every press.

## Cuaca per unit (user, 2026-12-27)
`[[blok:cuaca]]` = CuacaBlock + UnitWeather: OpenWeather `/data/2.5/weather` at units.latitude/longitude (Lokasi Absensi), key only in .env (`OPENWEATHER_API_KEY` → wa_broadcast.weather.key; phpunit.xml empties it).
- Chosen because it answers per coordinate and its free plan may be used by a company. Its licence wants the source named: keep the line "Data cuaca © OpenWeather". Open-Meteo's free API is non-commercial only; BMKG is a forecast per kelurahan.
- It is the weather while the message is written, with its own hour, whatever the date of the data.
- No key → the block is empty and the message equals the one without weather. No answer or no coordinates → "- (…)"; never let it stop or delay a message: one cache miss reads all units in one Http::pool (5 s, one retry), kept 10 minutes, a failure 2 minutes.
- The key is in the address: never log or report() the exception of a weather request, only the status.

## Infografis per unit (user, 2026-12-28: "JAM 6, 11, 14, 18, 19"; text stays every hour)
broadcast_schedules.image_hours (hours of the DATA, 0 = 24:00; default BroadcastSchedule::IMAGE_HOURS). At those hours queueSchedule() adds one more log per unit with `card` filled, after all the texts: a picture never delays or replaces a text. `sendsImage()` decides (per_jam + per_unit + template with `[[blok:data_engine]]`; Kirim sekarang always). `imageHoursOf()` on the page follows the same rule: change both together.
- Figures come once from EngineReport, for the chat (DataEngineBlock) and the picture (EngineCard). Never compute a figure in either of them.
- Layout = the form the user drew (2026-12-29), in a corporate style ("jangan terlalu polos"): navy letterhead with three boxes (logo `public/logo/sidebar-logo.png` cropped by `imagecropauto`, title + unit, tanggal/pukul), three-colour PLN line, band "Data Engine", table with one column per mesin + Total, HOP BBM | Safety Stock Pelumas, Mesin PO | MO | FO, Data Cuaca, navy foot. Keep the order and the boxes; "-" where nothing is known, never leave a box out. No gradients, no emoji.
- PO/MO/FO in that form are the status of a mesin, not a kind of mesin (the words between brackets in the user's picture were filler).
- Tables are measured first (`table()`), then drawn (`draw()`): the picture's height follows from them, tables next to each other share one height. More than `COLUMNS` columns → another table under it, the Total in the last.
- `fuels` / `lubricants` / `total_kvar` are missing in cards kept before 2026-12-29: always read them with `??`.
- HOP per jenis: `OpnameSheet::hariOperasiPerJenis()`; the flowmeter counts for the one jenis that is not MFO (as in Stand Flow Meter), else "-"; the line "Semua BBM" = the HOP of the chat. Sisa pelumas: `sisaPelumas()` in the satuan of the master; there is no drum → liter figure in the application, do not invent one.
- Message style (user, 2026-12-29): WhatsApp bold for title, unit, mesin, status and totals. The content and order of the hourly text stay the user's.
- EngineCardImage draws with GD. Never replace it by an AI image model: they get figures wrong. The typeface (resources/fonts, OFL) has no φ, ±, ², ³: letters outside it are drawn in DejaVu (`runs()`), emoji are dropped.
- No image file is stored: `broadcast_logs.card` keeps the data and `admin.broadcast.logs.image` draws it again.
- Fonnte gets the PNG as `file` (upload), so no public address is needed; packages Super / Advanced / Ultra only. Do not call asForm() on that request: its Content-Type header stays and the upload arrives empty.

## Bot WhatsApp, stage 1: commands without AI (user, 2026-12-28)
Fonnte webhook → `WhatsappWebhookController` → `BotRunner::receive()` stores the command → `bot:jawab` (own process, web process as fallback, cron as safety net) answers with the main gateway. Read only: it never changes data.
- The number is the key to the account: only `users.phone` (menu Pengguna, administrators). Never `employees.phone`: a Manager UL edits it and may link the pegawai to another account of the UL, so it would open somebody else's access. Two active accounts with one number = refused.
- Access is that of the application: permission + `canAccessUnit()`, never a role name. A report is made by running its own PDF route as the user (`BotReportPdf`); it boots the HTTP kernel first, or an Artisan command knows no middleware ("Target class [web]").
- The number belongs to a person too: `BotCommandParser::parse()` returns null for anything that is not clearly a command, and then nothing is answered or stored. Same for groups. Do not loosen it to "helpful" replies.
- Fonnte repeats a post up to 15 times without a 200: always answer 200 at once (also when switched off), de-duplicate by `inboxid`. It signs nothing, so the secret in the address (from APP_KEY) is the only proof; answers only ever go to the registered number.
- No answer may itself parse as a command (test_no_answer_can_start_the_bot_again): with self chat on, the bot would talk to itself.
- Switched off, nothing reads `bot_messages`, so the page works before the migration.
- `WhatsappGateway::sendPdf()` is for the bot; `send()` (text, PNG) must stay as it is.
- Never write "Pengusahaan" in an answer or file name.

## Bot WhatsApp, stage 2: AI is optional (user, 2026-12-28: "siapkan saja arsitekturnya … saya masih gunakan yang tanpa AI")
`BotQuestions::command()` asks `BotInterpreter` (bound to `ClaudeBotInterpreter`, `anthropic-ai/sdk`) only when `WA_BOT_AI_KEY` is set, the chat starts with "bot", "/" or "!", the account is known and `BotCommandParser` found no readable command. Without a key stage 1 must stay exactly as it is.
- The AI turns the sentence into a `BotCommand`, nothing else. Never send it figures, names or numbers, and never let it write an answer: rights and figures stay in `BotAnswers`.
- Every failure (key, credit, limit, timeout, refusal) ends in the stage 1 answer and a reason in the Bot tab.
- Never `report()` or log an SDK exception: it holds the request with the key.
- Tests bind a fake interpreter or HTTP client; phpunit.xml keeps the key empty.

## Sending does not depend on the cron alone (BroadcastRunner)
User (2026-12-26): in production nothing was ever sent, not even by Kirim sekarang, because everything waited for the server's cron. All sending now starts in `BroadcastRunner` (one run at a time by a cache lock, max 50 s per run):
- `broadcast:kirim` by the scheduler; each run leaves a heartbeat, and the admin page shows a warning with the cron line when it is older than 5 minutes. `--dari-web` never beats it.
- Kirim sekarang / Kirim ulang / an open Riwayat: `sendAfterResponse()` / `continueWaiting()` start a detached process, or send in the web process when that cannot start.
- No heartbeat: `coverForScheduler()` from the bell feed runs what is due (config wa_broadcast.web_fallback, off in local/testing). Keep it in `rescue()`: the bell must never fail because of it.
- Messages waiting longer than STALE_HOURS (3) become "Perlu dikirim manual"; never blast an old backlog into the groups.
A test server that shares the project folder starts its process with the project's .env unless the variables are exported: check driver and database first.

## Closed units (2026-12-28)
A target of a closed unit gets nothing and no message or bot answer holds a closed unit (`BroadcastContext::unitsWithData()`). The number of an account whose units are all closed is known but refused with "Akses unit Anda belum dibuka", not "Nomor belum terdaftar". See "Closed units" in app.md.
