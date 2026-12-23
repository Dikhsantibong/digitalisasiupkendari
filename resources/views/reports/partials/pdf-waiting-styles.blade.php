{{-- Shared by the two waiting pages: pdf-waiting (reports rendered in the background) and pdf-loading (every other PDF). --}}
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
        .sheet i { display: block; height: 10px; margin-bottom: 12px; border-radius: 4px; background: #e2edf5; }
        .sheet .kop { display: flex; gap: 12px; align-items: center; border-bottom: 1px solid #d7e3ee; padding-bottom: 12px; margin-bottom: 12px; }
        .sheet .kop i { margin: 0; }
        .sheet .kop i:first-child { flex: none; width: 36px; height: 36px; }
        .sheet .kop i:last-child { flex: 1; max-width: 70%; }
        .sheet .table { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; }
        .sheet .table i { height: 16px; margin: 0; }
        /* One band of light over all the sheets, moved by the compositor (as .shimmer-group in app.css). */
        .sheets { position: relative; }
        .sheets::after {
            content: ''; position: absolute; inset: 0; transform: translateX(-100%); animation: shimmer 1.6s ease-in-out infinite;
            background: linear-gradient(100deg, transparent 30%, rgba(255,255,255,.75) 50%, transparent 70%);
        }
        @keyframes shimmer { to { transform: translateX(100%); } }
        @media (prefers-reduced-motion: reduce) { .spinner { animation-duration: 3s; } .sheets::after { animation: none; } }
        .hidden { display: none !important; }
    </style>
