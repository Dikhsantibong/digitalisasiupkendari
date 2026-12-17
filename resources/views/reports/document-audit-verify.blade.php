<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Audit &amp; Sumber Data Dokumen — PLN Nusantara Power UP Kendari</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 20px 14px 36px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            line-height: 1.5;
        }
        .card {
            max-width: 760px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        }
        .header {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 16px 20px;
            border-bottom: 1px solid #e2e8f0;
            background: #f8fafc;
        }
        .header img { height: 34px; width: auto; }
        .header-title { font-size: 15px; font-weight: 700; color: #0b4a6f; margin: 0; }
        .header-sub { font-size: 12px; color: #475569; margin: 0; }
        .banner { padding: 15px 20px; border-bottom: 1px solid #e2e8f0; }
        .banner.valid { background: #ecfdf5; color: #065f46; }
        .banner.invalid { background: #fef2f2; color: #991b1b; }
        .badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.4px;
            padding: 3px 10px;
            border-radius: 999px;
            margin-bottom: 6px;
        }
        .banner.valid .badge { background: #10b981; color: #fff; }
        .banner.invalid .badge { background: #ef4444; color: #fff; }
        .reason { margin: 0; font-size: 13px; }
        .section { padding: 16px 20px; }
        .section + .section { border-top: 1px solid #e2e8f0; }
        .section-title {
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #475569;
            margin: 0 0 10px;
        }
        .meta { width: 100%; border-collapse: collapse; font-size: 13px; }
        .meta td { padding: 5px 0; vertical-align: top; }
        .meta td.label { width: 34%; color: #64748b; padding-right: 12px; }
        .meta td.value { font-weight: 600; color: #0f172a; word-break: break-word; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; }
        .list-card {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 12px;
            margin-bottom: 8px;
            background: #f8fafc;
        }
        .list-card:last-child { margin-bottom: 0; }
        .list-title { font-weight: 600; font-size: 13px; color: #0f172a; }
        .list-sub { font-size: 12px; color: #475569; margin-top: 2px; }
        .pill {
            display: inline-block;
            font-size: 11px;
            font-weight: 600;
            padding: 1px 7px;
            border-radius: 6px;
            background: #e2e8f0;
            color: #334155;
        }
        .pill.ok { background: #d1fae5; color: #065f46; }
        .pill.warn { background: #fef3c7; color: #92400e; }
        .pill.danger { background: #fee2e2; color: #991b1b; }
        .step-row {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            padding: 6px 0;
            border-top: 1px dashed #e2e8f0;
            font-size: 12.5px;
        }
        .step-row:first-child { border-top: none; padding-top: 0; }
        .empty { font-size: 12.5px; color: #64748b; font-style: italic; margin: 0; }
        .footer {
            padding: 12px 20px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            font-size: 11.5px;
            color: #64748b;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="header">
            <img src="/logo/icon.png" alt="Logo PLN Nusantara Power">
            <div>
                <p class="header-title">Verifikasi Dokumen &amp; Audit Sumber Data</p>
                <p class="header-sub">PT PLN Nusantara Power — Unit Pembangkitan Kendari</p>
            </div>
        </div>

        <div class="banner {{ $valid ? 'valid' : 'invalid' }}">
            <span class="badge">{{ $statusBadge }}</span>
            <p class="reason">{{ $reason }}</p>
        </div>

        @if($found)
            <div class="section">
                <h2 class="section-title">Identitas &amp; Metadata Dokumen</h2>
                <table class="meta">
                    <tr>
                        <td class="label">Kode Audit</td>
                        <td class="value mono">{{ $snapshot->code }}</td>
                    </tr>
                    <tr>
                        <td class="label">Kategori</td>
                        <td class="value">{{ $snapshot->category }}</td>
                    </tr>
                    <tr>
                        <td class="label">Judul Dokumen</td>
                        <td class="value">{{ $snapshot->document_title }}</td>
                    </tr>
                    <tr>
                        <td class="label">Unit / UL</td>
                        <td class="value">{{ $unitScope }}</td>
                    </tr>
                    @if($snapshot->period_label)
                        <tr>
                            <td class="label">Periode Data</td>
                            <td class="value">{{ $snapshot->period_label }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td class="label">Jumlah Halaman</td>
                        <td class="value">{{ $snapshot->page_count }} halaman</td>
                    </tr>
                    @if($filename)
                        <tr>
                            <td class="label">Nama Berkas</td>
                            <td class="value mono">{{ $filename }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td class="label">Dicetak / Diunduh Oleh</td>
                        <td class="value">
                            {{ $snapshot->exported_by_name ?: 'Sistem' }}
                            @if($snapshot->exported_by_email)
                                <span class="mono" style="font-weight:400; color:#475569;">({{ $snapshot->exported_by_email }})</span>
                            @endif
                            @if($snapshot->exported_by_role)
                                <div class="list-sub">{{ $snapshot->exported_by_role }}</div>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="label">Waktu Cetak Dokumen</td>
                        <td class="value">{{ $generatedAt }}</td>
                    </tr>
                    <tr>
                        <td class="label">Sidik Jari (SHA-256)</td>
                        <td class="value mono">{{ substr($snapshot->document_hash, 0, 24) }}…</td>
                    </tr>
                </table>
            </div>

            @if(count($workflows) > 0)
                <div class="section">
                    <h2 class="section-title">Status Pengesahan &amp; Review</h2>
                    @foreach($workflows as $wf)
                        <div class="list-card">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px;">
                                <span class="list-title">{{ $wf['label'] }}</span>
                                <span class="pill {{ str_contains(strtolower($wf['status']), 'final') || str_contains(strtolower($wf['status']), 'diterima') || str_contains(strtolower($wf['status']), 'tl operasi') ? 'ok' : 'warn' }}">{{ $wf['status'] }}</span>
                            </div>
                            @foreach($wf['steps'] ?? [] as $step)
                                <div class="step-row">
                                    <div>
                                        <div style="font-weight:600;">{{ $step['caption'] }}</div>
                                        <div class="list-sub">
                                            {{ $step['name'] }}
                                            @if(!empty($step['account']))
                                                <span class="mono">({{ $step['account'] }})</span>
                                            @endif
                                        </div>
                                    </div>
                                    <div style="text-align:right; white-space:nowrap;">
                                        <span class="pill {{ !empty($step['done']) ? 'ok' : '' }}">
                                            {{ !empty($step['done']) ? ($step['at'] ?: 'Sah') : 'Belum' }}
                                        </span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="section">
                <h2 class="section-title">Akun Penginput &amp; Kontributor Data ({{ count($contributors) }})</h2>
                @if(count($contributors) > 0)
                    @foreach($contributors as $person)
                        <div class="list-card">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                                <div>
                                    <span class="list-title">{{ $person['name'] }}</span>
                                    @if(!empty($person['email']))
                                        <span class="mono" style="color:#475569; margin-left:4px;">({{ $person['email'] }})</span>
                                    @endif
                                    <div class="list-sub">
                                        {{ $person['roles'] ?: ($person['position'] ?: 'Penginput') }}
                                        @if(!empty($person['nip']))
                                            · NIP/NID: <span class="mono">{{ $person['nip'] }}</span>
                                        @endif
                                    </div>
                                </div>
                                <span class="pill">{{ $person['count'] }} catatan</span>
                            </div>
                            @if(!empty($person['first_at']) || !empty($person['last_at']))
                                <div class="list-sub" style="margin-top:4px;">
                                    @if(!empty($person['first_at']) && $person['first_at'] !== $person['last_at'])
                                        Input pertama: {{ $person['first_at'] }} · Terakhir: {{ $person['last_at'] }}
                                    @else
                                        Waktu input: {{ $person['last_at'] ?? $person['first_at'] }}
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                @else
                    <p class="empty">Belum ada akun penginput individu yang tercatat secara terpisah untuk dokumen ini.</p>
                @endif
            </div>

            @if(count($sources) > 0)
                <div class="section">
                    <h2 class="section-title">Rincian Sumber Data ({{ count($sources) }})</h2>
                    @foreach($sources as $src)
                        <div class="list-card">
                            <div style="display:flex; justify-content:space-between; gap:8px;">
                                <span class="list-title">{{ $src['label'] }}</span>
                                @if(!empty($src['at']))
                                    <span class="list-sub" style="white-space:nowrap;">{{ $src['at'] }}</span>
                                @endif
                            </div>
                            @if(!empty($src['detail']))
                                <div class="list-sub">{{ $src['detail'] }}</div>
                            @endif
                            @if(!empty($src['actor']))
                                <div class="list-sub">Penginput: <strong>{{ $src['actor'] }}</strong></div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="section">
                <h2 class="section-title">Riwayat Aktivitas Sumber Data ({{ count($activities) }})</h2>
                @if(count($activities) > 0)
                    @foreach($activities as $act)
                        <div class="list-card">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                                <span class="pill {{ $act['tone'] === 'success' ? 'ok' : ($act['tone'] === 'danger' ? 'danger' : ($act['tone'] === 'warning' ? 'warn' : '')) }}">
                                    {{ $act['event'] }}
                                </span>
                                <span class="list-sub" style="margin:0;">{{ $act['at'] }}</span>
                            </div>
                            <div style="font-size:13px; margin-top:4px; color:#0f172a;">{{ $act['description'] }}</div>
                            <div class="list-sub">
                                Oleh: <strong>{{ $act['user_name'] }}</strong>
                                @if(!empty($act['user_email']))
                                    <span class="mono">({{ $act['user_email'] }})</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                @else
                    <p class="empty">Tidak ada log aktivitas penginputan tambahan pada rentang periode ini.</p>
                @endif
            </div>
        @endif

        <div class="footer">
            Diverifikasi melalui sistem KIT-SIPP (Sistem Informasi Pelaporan Pembangkit) UP Kendari · Halaman audit publik resmi
        </div>
    </div>
</body>
</html>
