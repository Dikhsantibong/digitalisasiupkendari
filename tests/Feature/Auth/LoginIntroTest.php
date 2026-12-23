<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

/**
 * The circle animation shown once after logging in, before the Beranda (user,
 * 2026-12-23, instead of the logo animation): the login form and app layout are
 * wired to it (components/login-intro.tsx, lib/login-intro.ts).
 */
class LoginIntroTest extends TestCase
{
    public function test_the_logo_animation_is_gone_and_circles_take_its_place(): void
    {
        $this->assertFileDoesNotExist(public_path('images/login-intro.webp'));
        $this->assertFileDoesNotExist(public_path('images/login-intro-still.webp'));

        $intro = (string) file_get_contents(resource_path('js/components/login-intro.tsx'));
        $this->assertStringNotContainsString('<img', $intro);

        // Every animation the component switches on exists, and stays off the main thread.
        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach (['login-ring-half', 'login-iris', 'login-lens', 'login-opening'] as $class) {
            $this->assertStringContainsString($class, $intro);
            $this->assertStringContainsString('.'.$class, $css);
        }
    }

    public function test_the_login_form_marks_it_and_the_app_layout_plays_it(): void
    {
        $login = (string) file_get_contents(resource_path('js/pages/auth/login.tsx'));
        $this->assertStringContainsString('onStart={markLoginIntro}', $login);
        $this->assertStringContainsString('onError={clearLoginIntro}', $login);

        $layout = (string) file_get_contents(resource_path('js/layouts/app-layout.tsx'));
        $this->assertStringContainsString('<LoginIntro />', $layout);

        $intro = (string) file_get_contents(resource_path('js/components/login-intro.tsx'));
        $this->assertStringContainsString('prefers-reduced-motion', $intro);
        $this->assertStringContainsString('login-iris', $intro, 'The white screen (user, 2026-12-22: not black) that opens onto the Beranda.');
    }
}
