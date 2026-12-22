---
paths:
  - 'resources/js/components/login-intro.tsx, resources/js/lib/login-intro.ts, resources/js/pages/auth/login.tsx, resources/js/layouts/app-layout.tsx'
---

# Layouts

## Logo animation after login (LoginIntro)
User (2026-12-22): after a successful login (desktop and phone), a full-screen PLN logo animation plays once, then the Beranda appears.
- Background is WHITE (user: "bukan hitam"). public/images/login-intro.webp is the user's clip with the black made transparent (alpha = max channel above a floor of 30, colour un-premultiplied), loop count 1, 30 × 100 ms. login-intro-still.webp is its last frame, swapped in when it ends.
- Flow: login.tsx `<Form onStart={markLoginIntro} onError={clearLoginIntro}>` sets a sessionStorage flag. `<LoginIntro />` in AppLayout reads it in the useState initializer and clears it in a mount effect (not in the initializer: StrictMode calls it twice).
- Tap/click/Esc/Enter skips it; prefers-reduced-motion disables it; it gives up after 4 s if the image doesn't load. It is not shown for Pindah Akun or page reloads.
- Tests: tests/Feature/Auth/LoginIntroTest.php.
