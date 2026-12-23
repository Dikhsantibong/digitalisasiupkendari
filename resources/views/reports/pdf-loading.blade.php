{{--
    Shown at once in a tab that opens a PDF (App\Http\Middleware\ShowPdfWaitingPage).
    `location.replace` keeps this page on screen until the PDF's first byte arrives.
    `url` is null for a tab opened before its address is known: the page that
    opened it sends it on.
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Menyiapkan PDF…</title>
    @include('reports.partials.pdf-waiting-styles')
</head>
<body>
    <header class="bar" role="status" aria-live="polite">
        <div class="row">
            <div id="pdf-spinner" class="spinner" aria-hidden="true"></div>
            <h1 id="pdf-title">Menyiapkan PDF…</h1>
            <p id="pdf-elapsed" class="elapsed">0 detik</p>
        </div>
        <p id="pdf-message">Dokumen tampil otomatis begitu siap.</p>
        <a id="pdf-retry" class="button hidden" href="{{ $url }}">Unduh lagi</a>
    </header>
    <div id="pdf-sheets" class="sheets" aria-hidden="true">
        @include('reports.partials.pdf-waiting-sheets')
    </div>

    <script>
        (function () {
            var url = @json($url);
            var sentCookie = @json($sentCookie);
            var started = Date.now();
            var byId = function (id) { return document.getElementById(id); };

            var clock = setInterval(function () {
                byId('pdf-elapsed').textContent = Math.floor((Date.now() - started) / 1000) + ' detik';
            }, 1000);

            if (!url) {
                return;
            }

            // Leave after the first paint, so the sheets are really on screen.
            setTimeout(function () { window.location.replace(url); }, 60);

            // Normally the PDF takes this page's place. A browser that saves it instead
            // (a download, or a phone without a PDF viewer) leaves the page here: say so and close.
            var watch = setInterval(function () {
                if (document.cookie.split('; ').indexOf(sentCookie) === -1) {
                    return;
                }

                clearInterval(watch);
                setTimeout(function () {
                    clearInterval(clock);
                    ['pdf-spinner', 'pdf-elapsed', 'pdf-sheets'].forEach(function (id) { byId(id).classList.add('hidden'); });
                    byId('pdf-title').textContent = 'PDF sudah diunduh';
                    byId('pdf-message').textContent = 'Buka berkasnya dari daftar unduhan. Tab ini boleh ditutup.';
                    byId('pdf-retry').classList.remove('hidden');
                    setTimeout(function () { window.close(); }, 1500);
                }, 2000);
            }, 400);
        })();
    </script>
</body>
</html>
