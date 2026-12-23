<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Menyiapkan PDF – {{ $filename }}</title>
    @include('reports.partials.pdf-waiting-styles')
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
        @include('reports.partials.pdf-waiting-sheets')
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
