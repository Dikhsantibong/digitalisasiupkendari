{{--
    What the screen shows until the app has started: without it a first visit or
    a reload is an empty page while the scripts are fetched (user, 2026-12-23).
    Plain CSS: it goes away by itself as soon as #app has content.
--}}
@php
    $component = (string) data_get($page ?? [], 'component', '');
    $isGuestPage = \Illuminate\Support\Str::startsWith($component, ['auth/', 'public/']) || in_array($component, ['error', 'maintenance'], true);
@endphp
<div id="boot-outline" role="status" aria-label="Memuat aplikasi…">
    <style>
        #boot-outline { position: fixed; inset: 0; display: flex; overflow: hidden; --line: #e2eaf1; --bar: #e2edf5; --paper: #fff; --glow: rgba(255, 255, 255, .85); animation: boot-in .2s ease-out .15s backwards; }
        .dark #boot-outline { --line: #1e293b; --bar: #1e293b; --paper: #111c30; --glow: rgba(148, 163, 184, .18); }
        #app:not(:empty) ~ #boot-outline { display: none; }
        #boot-outline i { display: block; height: 12px; border-radius: 6px; background: var(--bar); }
        #boot-outline::after { content: ''; position: absolute; inset: 0; background: linear-gradient(100deg, transparent 30%, var(--glow) 50%, transparent 70%); transform: translateX(-100%); animation: boot-shimmer 1.6s ease-in-out infinite; }
        #boot-outline .side { width: 256px; flex: none; background: #0b6aa2; position: relative; z-index: 1; }
        #boot-outline .page { flex: 1; min-width: 0; }
        #boot-outline .top { height: 48px; border-bottom: 1px solid var(--line); display: flex; align-items: center; padding: 0 16px; }
        #boot-outline .body { padding: 24px; display: grid; gap: 14px; }
        #boot-outline .card { background: var(--paper); border: 1px solid var(--line); border-radius: 8px; padding: 18px; display: grid; gap: 12px; }
        #boot-outline .center { margin: auto; width: min(360px, calc(100vw - 32px)); }
        @keyframes boot-in { from { opacity: 0; } }
        @keyframes boot-shimmer { to { transform: translateX(100%); } }
        @media (max-width: 767px) { #boot-outline .side { display: none; } #boot-outline .top { height: 56px; } #boot-outline .body { padding: 16px; } }
        @media (prefers-reduced-motion: reduce) { #boot-outline::after { animation: none; } }
        @media print { #boot-outline { display: none; } }
    </style>
    @if ($isGuestPage)
        <div class="card center"><i style="width: 40%; height: 28px"></i><i style="width: 70%"></i><i style="height: 40px"></i><i style="height: 40px"></i><i style="height: 40px; width: 60%"></i></div>
    @else
        <div class="side"></div>
        <div class="page">
            <div class="top"><i style="width: 160px"></i></div>
            <div class="body">
                <i style="width: 45%; height: 22px"></i>
                @for ($card = 0; $card < 6; $card++)
                    <div class="card"><i style="width: 60%"></i><i style="width: 85%"></i></div>
                @endfor
            </div>
        </div>
    @endif
</div>
