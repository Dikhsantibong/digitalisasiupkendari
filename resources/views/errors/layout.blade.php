@php
    $code = (int) ($errorCode ?? ($definition['status'] ?? 500));
    $def = $definition ?? \App\Support\ErrorPage::definition($code);
    $customDetail = $detail ?? \App\Support\ErrorPage::customDetail($code, $exception ?? null);
    $tone = $def['tone'] ?? 'danger';
    $path = request()?->getPathInfo() ?? '/';
    $homeUrl = '/';
    $loginUrl = '/login';
    $preferReload = in_array($code, [429, 500, 503], true);
    $preferLogin = in_array($code, [401, 419], true);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $def['status'] }} - {{ $def['badge'] }} | KIT-SIPP</title>
    <link rel="icon" href="/logo/icon.png" type="image/png">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            background-color: #F1F7FC;
            color: #16323F;
            font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }
        .card {
            width: 100%;
            max-width: 32rem;
            background-color: #FFFFFF;
            border: 1px solid #CFE1EE;
            border-radius: 6px;
            padding: 24px;
        }
        @media (min-width: 640px) {
            .card { padding: 32px; }
        }
        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 16px;
            margin-bottom: 20px;
            border-bottom: 1px solid #DCEAF4;
        }
        .logos {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .logos img {
            height: 28px;
            width: auto;
            display: block;
        }
        .divider {
            width: 1px;
            height: 20px;
            background-color: #CFE1EE;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            border: 1px solid transparent;
            white-space: nowrap;
        }
        .badge-danger {
            background-color: #FEF2F2;
            border-color: #FCA5A5;
            color: #991B1B;
        }
        .badge-warning {
            background-color: #FFFBEB;
            border-color: #FCD34D;
            color: #92400E;
        }
        .badge-info {
            background-color: #EAF4FB;
            border-color: #B6D7EC;
            color: #0B5580;
        }
        .eyebrow {
            margin: 0 0 6px;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #0C7DBB;
        }
        .title-row {
            display: flex;
            align-items: baseline;
            gap: 12px;
            margin: 0 0 8px;
        }
        .status-code {
            font-size: 30px;
            line-height: 1;
            font-weight: 700;
            letter-spacing: -0.02em;
            font-variant-numeric: tabular-nums;
            color: #16323F;
        }
        h1 {
            margin: 0;
            font-size: 20px;
            line-height: 1.3;
            font-weight: 600;
            color: #16323F;
        }
        .description {
            margin: 0 0 14px;
            font-size: 14px;
            color: #40566B;
        }
        .detail-box {
            margin: 0 0 14px;
            padding: 10px 14px;
            border-radius: 6px;
            border: 1px solid #CFE1EE;
            background-color: #EAF4FB;
            font-size: 13px;
            color: #16323F;
        }
        .hint {
            margin: 0 0 14px;
            font-size: 13px;
            color: #5B7280;
        }
        .meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px 12px;
            margin-bottom: 20px;
            padding: 8px 12px;
            border-radius: 6px;
            border: 1px solid #DCEAF4;
            background-color: #F7FAFD;
            font-size: 12px;
            color: #5B7280;
        }
        .meta strong {
            color: #16323F;
            font-variant-numeric: tabular-nums;
        }
        .meta code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 11.5px;
            word-break: break-all;
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 36px;
            padding: 0 14px;
            border-radius: 6px;
            font-size: 13.5px;
            font-weight: 500;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            font-family: inherit;
        }
        .btn-primary {
            background-color: #0C7DBB;
            color: #FFFFFF;
        }
        .btn-primary:hover {
            background-color: #0A6BA1;
        }
        .btn-outline {
            background-color: #FFFFFF;
            border-color: #CFE1EE;
            color: #16323F;
        }
        .btn-outline:hover {
            background-color: #EAF4FB;
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="topbar">
            <div class="logos">
                <img src="/logo/sidebar-logo.png" alt="PLN Nusantara Power">
                <span class="divider" aria-hidden="true"></span>
                <img src="/logo/k3.png" alt="K3">
            </div>
            <span class="badge badge-{{ $tone }}">{{ $def['badge'] }}</span>
        </div>

        <p class="eyebrow">KIT-SIPP · UP Kendari</p>
        <div class="title-row">
            <span class="status-code">{{ $def['status'] }}</span>
            <h1>{{ $def['title'] }}</h1>
        </div>
        <p class="description">{{ $def['description'] }}</p>

        @if($customDetail)
            <div class="detail-box">{{ $customDetail }}</div>
        @endif

        <p class="hint">{{ $def['hint'] }}</p>

        <div class="meta">
            <span>Kode: <strong>HTTP {{ $def['status'] }}</strong></span>
            <code>{{ $path }}</code>
        </div>

        <div class="actions">
            @if($preferReload)
                <button type="button" class="btn btn-primary" onclick="window.location.reload()">
                    Muat Ulang Halaman
                </button>
                <a href="{{ $homeUrl }}" class="btn btn-outline">Ke Beranda</a>
            @elseif($preferLogin)
                <a href="{{ $loginUrl }}" class="btn btn-primary">Masuk ke Aplikasi</a>
                @if($code === 419)
                    <button type="button" class="btn btn-outline" onclick="window.location.reload()">
                        Muat Ulang Halaman
                    </button>
                @else
                    <a href="{{ $homeUrl }}" class="btn btn-outline">Ke Beranda</a>
                @endif
            @else
                <a href="{{ $homeUrl }}" class="btn btn-primary">Ke Beranda</a>
                <button type="button" class="btn btn-outline" onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.assign('{{ $homeUrl }}'); }">
                    Halaman Sebelumnya
                </button>
            @endif
        </div>
    </main>
</body>
</html>
