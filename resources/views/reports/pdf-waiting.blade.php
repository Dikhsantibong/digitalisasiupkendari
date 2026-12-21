<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Menyiapkan PDF – {{ $filename }}</title>
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; height: 100%; }
        body {
            display: flex; flex-direction: column; overflow: hidden; background: #eef3f8; color: #0f172a;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
        }
        .bar { flex: none; position: relative; background: #fff; border-bottom: 1px solid #d7e3ee; padding: 12px 16px; }
        .row { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; }
        .spinner {
            flex: none; width: 16px; height: 16px; border-radius: 50%;
            border: 2px solid #cfe2f0; border-top-color: #0b76b8; animation: spin 1s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        h1 { font-size: 13px; font-weight: 600; margin: 0; }
        p { font-size: 12px; line-height: 1.5; color: #55677a; margin: 0; }
        #pdf-message { margin-top: 4px; }
        .name { word-break: break-all; }
        .elapsed { margin-left: auto; font-variant-numeric: tabular-nums; }
        .error { color: #b91c1c; }
        .button {
            display: inline-block; margin-top: 10px; padding: 8px 16px; border-radius: 6px;
            background: #0b76b8; color: #fff; text-decoration: none; font-size: 13px; font-weight: 600;
        }
        .progress { position: absolute; left: 0; right: 0; bottom: 0; height: 3px; background: #dcebf5; overflow: hidden; }
        .progress span { display: block; height: 100%; width: 4%; background: #0b76b8; transition: width .3s ease; }
        .sheets {
            flex: 1; min-height: 0; overflow: hidden; display: grid; grid-auto-rows: max-content; gap: 16px; padding: 16px;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr));
        }
        .sheet { background: #fff; border: 1px solid #d7e3ee; border-radius: 3px; padding: 20px; }
        .sheet i { display: block; height: 10px; margin-bottom: 12px; border-radius: 4px; background: #e2edf5; animation: pulse 2s ease-in-out infinite; }
        .sheet .kop { display: flex; gap: 12px; align-items: center; border-bottom: 1px solid #d7e3ee; padding-bottom: 12px; margin-bottom: 12px; }
        .sheet .kop i { margin: 0; }
        .sheet .kop i:first-child { flex: none; width: 36px; height: 36px; }
        .sheet .kop i:last-child { flex: 1; max-width: 70%; }
        .sheet .table { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; }
        .sheet .table i { height: 16px; margin: 0; }
        @keyframes pulse { 50% { opacity: .5; } }
        @media (prefers-reduced-motion: reduce) { .spinner { animation-duration: 3s; } .sheet i { animation: none; } }
        .hidden { display: none; }
    </style>
</head>
<body>
    <header class="bar" role="status" aria-live="polite">
        <div class="row">
            <div id="pdf-spinner" class="spinner {{ $failed ? 'hidden' : '' }}" aria-hidden="true"></div>
            <h1 id="pdf-title">{{ $failed ? 'PDF gagal dibuat' : 'Menyiapkan PDF laporan…' }}</h1>
            <p id="pdf-progress-text" class="hidden"></p>
            <p id="pdf-elapsed" class="elapsed {{ $failed ? 'hidden' : '' }}">0 detik</p>
        </div>
        <p id="pdf-message" class="{{ $failed ? 'error' : '' }}">{{ $failed ?: 'PDF tampil otomatis begitu siap, tidak perlu dimuat ulang.' }}</p>
        <p class="name">{{ $filename }}</p>
        <a id="pdf-retry" class="button {{ $failed ? '' : 'hidden' }}" href="{{ $retryUrl }}">Coba lagi</a>
        <div id="pdf-progress" class="progress {{ $failed ? 'hidden' : '' }}" aria-hidden="true"><span id="pdf-progress-bar"></span></div>
    </header>
    <div id="pdf-sheets" class="sheets {{ $failed ? 'hidden' : '' }}" aria-hidden="true">
        @for ($sheet = 0; $sheet < 8; $sheet++)
            <div class="sheet">
                <div class="kop"><i></i><i></i></div>
                <i style="width: 50%; margin-left: auto; margin-right: auto"></i><i></i><i style="width: 90%"></i>
                <div class="table">{!! str_repeat('<i></i>', 28) !!}</div>
            </div>
        @endfor
    </div>

    <script>
        (function () {
            var statusUrl = @json($statusUrl);
            var readyUrl = @json($readyUrl);
            var reloadUrl = @json($reloadUrl);
            var failed = @json((bool) $failed);
            var started = Date.now();
            var elapsed = document.getElementById('pdf-elapsed');
            var timer = null;

            function tick() {
                var seconds = Math.floor((Date.now() - started) / 1000);
                elapsed.textContent = seconds < 60
                    ? seconds + ' detik'
                    : Math.floor(seconds / 60) + ' menit ' + (seconds % 60) + ' detik';
            }

            function showFailure(message) {
                document.getElementById('pdf-spinner').classList.add('hidden');
                elapsed.classList.add('hidden');
                document.getElementById('pdf-sheets').classList.add('hidden');
                document.getElementById('pdf-progress').classList.add('hidden');
                document.getElementById('pdf-progress-text').classList.add('hidden');
                document.getElementById('pdf-title').textContent = 'PDF gagal dibuat';
                var text = document.getElementById('pdf-message');
                text.textContent = message;
                text.classList.add('error');
                document.getElementById('pdf-retry').classList.remove('hidden');
            }

            function poll() {
                fetch(statusUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
                    .then(function (response) { return response.ok ? response.json() : { state: 'rendering' }; })
                    .then(function (status) {
                        if (status.state === 'ready') {
                            document.getElementById('pdf-title').textContent = 'PDF siap';
                            window.location.replace(readyUrl);
                            return;
                        }
                        if (status.state === 'failed') {
                            showFailure('PDF gagal dibuat. Silakan coba lagi.');
                            return;
                        }
                        if (status.state === 'idle') {
                            // The render stopped without a result (e.g. server restart): start it again.
                            window.location.replace(reloadUrl);
                            return;
                        }
                        if (status.total > 0) {
                            var percent = Math.min(100, Math.round((status.done / status.total) * 100));
                            document.getElementById('pdf-progress-bar').style.width = Math.max(4, percent) + '%';
                            var label = document.getElementById('pdf-progress-text');
                            label.classList.remove('hidden');
                            label.textContent = status.done >= status.total
                                ? 'Menggabungkan halaman…'
                                : 'Bagian ' + status.done + ' dari ' + status.total + ' selesai';
                        }
                        timer = setTimeout(poll, 700);
                    })
                    .catch(function () { timer = setTimeout(poll, 3000); });
            }

            if (!failed) {
                setInterval(tick, 1000);
                timer = setTimeout(poll, 700);
            }
        })();
    </script>
</body>
</html>
