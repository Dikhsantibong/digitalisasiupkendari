---
paths:
  - 'resources/js/components/login-intro.tsx, resources/js/lib/login-intro.ts, resources/js/pages/auth/login.tsx, resources/js/layouts/app-layout.tsx'
---

# Layouts

## Circle animation after login (LoginIntro)
User (2026-12-23): the PLN logo animation is removed ("hapus saja animasi logonya, ganti dengan animasi circle premium dan bukan ai slop"). Do not bring a logo back here. After a successful login (desktop and phone) two thin rings draw themselves closed, then the white screen opens like an iris onto the Beranda (DRAW_MS 1250 + OPEN_MS 700).
- Background is WHITE (user, 2026-12-22: "bukan hitam"). Flat: no gradient fills, glow or text.
- CSS `.login-ring-half`, `.login-iris`, `.login-lens` in app.css: only transform/opacity, because the Beranda loads underneath. Do not switch the rings to stroke-dashoffset. The durations are mirrored in login-intro.tsx.
- Flow: login.tsx `<Form onStart={markLoginIntro} onError={clearLoginIntro}>` sets a sessionStorage flag. `<LoginIntro />` in AppLayout reads it in the useState initializer and clears it in a mount effect (not in the initializer: StrictMode calls it twice).
- Tap/click/Esc/Enter opens it at once; prefers-reduced-motion disables it. It is not shown for Pindah Akun or page reloads.
- Tests: tests/Feature/Auth/LoginIntroTest.php.
