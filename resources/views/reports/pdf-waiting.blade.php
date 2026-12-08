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
            display: flex; align-items: center; justify-content: center;
            background: #f1f5f9; color: #0f172a; padding: 24px;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
        }
        .card {
            width: 100%; max-width: 440px; background: #fff; border: 1px solid #e2e8f0;
            border-radius: 14px; padding: 28px 24px; text-align: center;
            box-shadow: 0 10px 30px rgba(15, 23, 42, .06);
        }
        .spinner {
            width: 44px; height: 44px; margin: 0 auto 16px; border-radius: 50%;
            border: 4px solid #dbeafe; border-top-color: #1d4ed8; animation: spin 1s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .spinner { animation-duration: 3s; } }
        h1 { font-size: 17px; margin: 0 0 8px; }
        p { font-size: 14px; line-height: 1.55; color: #475569; margin: 0 0 6px; }
        .name { font-size: 12px; color: #64748b; word-break: break-all; }
        .elapsed { font-variant-numeric: tabular-nums; font-size: 13px; color: #1d4ed8; margin-top: 10px; }
        .error { color: #b91c1c; }
        .button {
            display: inline-block; margin-top: 14px; padding: 9px 18px; border-radius: 8px;
            background: #1d4ed8; color: #fff; text-decoration: none; font-size: 14px; font-weight: 600;
        }
        .progress { height: 6px; margin: 12px auto 4px; max-width: 280px; border-radius: 999px; background: #dbeafe; overflow: hidden; }
        .progress span { display: block; height: 100%; width: 0; background: #1d4ed8; transition: width .4s ease; }
        .hidden { display: none; }
    </style>
</head>
<body>
    <main class="card" role="status" aria-live="polite">
        <div id="pdf-spinner" class="spinner {{ $failed ? 'hidden' : '' }}" aria-hidden="true"></div>
        <h1 id="pdf-title">{{ $failed ? 'PDF gagal dibuat' : 'Menyiapkan PDF laporan…' }}</h1>
        <p id="pdf-message" class="{{ $failed ? 'error' : '' }}">
            {{ $failed ?: 'Laporan dengan data banyak dibuat di latar belakang. Halaman ini akan menampilkan PDF otomatis begitu siap — tidak perlu dimuat ulang.' }}
        </p>
        <p class="name">{{ $filename }}</p>
        <div id="pdf-progress" class="progress hidden" aria-hidden="true"><span id="pdf-progress-bar"></span></div>
        <p id="pdf-progress-text" class="name hidden"></p>
        <p id="pdf-elapsed" class="elapsed {{ $failed ? 'hidden' : '' }}">0 detik</p>
        <a id="pdf-retry" class="button {{ $failed ? '' : 'hidden' }}" href="{{ $retryUrl }}">Coba lagi</a>
    </main>

    <script>
        (function () {
            var statusUrl = @json($statusUrl);
            var readyUrl = @json($readyUrl);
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
                            window.location.replace(readyUrl);
                            return;
                        }
                        if (status.total > 0) {
                            var percent = Math.min(100, Math.round((status.done / status.total) * 100));
                            document.getElementById('pdf-progress').classList.remove('hidden');
                            document.getElementById('pdf-progress-bar').style.width = percent + '%';
                            var label = document.getElementById('pdf-progress-text');
                            label.classList.remove('hidden');
                            label.textContent = status.done >= status.total
                                ? 'Menggabungkan halaman…'
                                : 'Bagian ' + status.done + ' dari ' + status.total + ' selesai';
                        }
                        timer = setTimeout(poll, 2000);
                    })
                    .catch(function () { timer = setTimeout(poll, 5000); });
            }

            if (!failed) {
                setInterval(tick, 1000);
                timer = setTimeout(poll, 2500);
            }
        })();
    </script>
</body>
</html>
