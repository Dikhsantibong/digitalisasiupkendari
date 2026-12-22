<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

/**
 * The PLN logo animation shown once after logging in, before the Beranda
 * (user, 2026-12-22): the assets are there and the login form and app layout
 * are wired to it (components/login-intro.tsx, lib/login-intro.ts).
 */
class LoginIntroTest extends TestCase
{
    public function test_the_animation_plays_once_and_its_last_frame_is_there(): void
    {
        $animation = (string) file_get_contents(public_path('images/login-intro.webp'));
        $this->assertStringStartsWith('RIFF', $animation);
        $this->assertSame('WEBP', substr($animation, 8, 4));

        $anim = strpos($animation, 'ANIM');
        $this->assertNotFalse($anim, 'The logo intro must be an animated WebP.');
        $this->assertSame(1, unpack('v', substr($animation, $anim + 12, 2))[1], 'The animation plays once (loop count 1).');
        $this->assertSame(30, substr_count($animation, 'ANMF'));
        $this->assertLessThan(320 * 1024, strlen($animation));
        $this->assertStringContainsString('ALPH', $animation, 'Transparent frames, shown on a white background.');

        $still = (string) file_get_contents(public_path('images/login-intro-still.webp'));
        $this->assertSame('WEBP', substr($still, 8, 4));
        $this->assertStringNotContainsString('ANIM', substr($still, 0, 64));
    }

    public function test_the_login_form_marks_it_and_the_app_layout_plays_it(): void
    {
        $login = (string) file_get_contents(resource_path('js/pages/auth/login.tsx'));
        $this->assertStringContainsString('onStart={markLoginIntro}', $login);
        $this->assertStringContainsString('onError={clearLoginIntro}', $login);

        $layout = (string) file_get_contents(resource_path('js/layouts/app-layout.tsx'));
        $this->assertStringContainsString('<LoginIntro />', $layout);

        $intro = (string) file_get_contents(resource_path('js/components/login-intro.tsx'));
        $this->assertStringContainsString('/images/login-intro.webp', $intro);
        $this->assertStringContainsString('/images/login-intro-still.webp', $intro);
        $this->assertStringContainsString('prefers-reduced-motion', $intro);
        $this->assertStringContainsString('bg-white', $intro, 'The loading background is white (user, 2026-12-22).');
    }
}
