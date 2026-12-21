<?php

namespace Tests\Feature\Auth;

use App\Models\ServiceUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        ServiceUnit::factory()->create(['name' => 'UL PLTD Poasia']);
        ServiceUnit::factory()->create(['name' => 'UL PLTD Bau-Bau']);
        ServiceUnit::factory()->inactive()->create(['name' => 'UL Nonaktif']);

        $response = $this->get(route('login'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->where('serviceUnits', ['UL PLTD Bau-Bau', 'UL PLTD Poasia'])
        );
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_ingat_saya_keeps_the_user_signed_in_after_the_session_ends()
    {
        $user = User::factory()->create();
        $recaller = Auth::guard('web')->getRecallerName();

        // The login form sends the checked "Ingat saya" checkbox as remember=on.
        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => 'on',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $response->assertCookie($recaller);
        $this->assertNotNull($user->fresh()->remember_token);
        $cookie = $response->getCookie($recaller);

        // The browser is reopened later: the session is gone, only the remember-me cookie is left.
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->withCookie($recaller, $cookie->getValue())
            ->get(route('login'))
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->withCookie($recaller, $cookie->getValue())
            ->get(route('home'))
            ->assertRedirect(route('dashboard'));

        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->withCookie($recaller, $cookie->getValue())
            ->get(route('dashboard'))
            ->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_without_ingat_saya_no_remember_me_cookie_is_issued()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertCookieMissing(Auth::guard('web')->getRecallerName());

        $this->assertAuthenticated();
    }

    public function test_logout_signs_out_only_this_device_and_keeps_ingat_saya_on_the_others()
    {
        $user = User::factory()->create();
        $recaller = Auth::guard('web')->getRecallerName();

        $cookie = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => 'on',
        ])->getCookie($recaller);
        $token = $user->fresh()->remember_token;

        // "Keluar" on this device (e.g. the shared control-room PC) forgets its remember cookie...
        $logout = $this->withCookie($recaller, $cookie->getValue())->post(route('logout'));
        $logout->assertRedirect(route('home'));
        $this->assertTrue($logout->getCookie($recaller, false)->isCleared());
        $this->assertGuest();

        // ...but does not rotate the account's token, so the phone kept with "Ingat saya" stays signed in.
        $this->assertSame($token, $user->fresh()->remember_token);

        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->withCookie($recaller, $cookie->getValue())
            ->get(route('dashboard'))
            ->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_changing_the_password_ends_ingat_saya_on_every_device()
    {
        $user = User::factory()->create();
        $recaller = Auth::guard('web')->getRecallerName();

        $cookie = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => 'on',
        ])->getCookie($recaller);
        $token = $user->fresh()->remember_token;

        $this->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertSessionHasNoErrors();

        $this->assertNotSame($token, $user->fresh()->remember_token);

        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->withCookie($recaller, $cookie->getValue())
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_saving_a_user_without_a_new_password_keeps_ingat_saya()
    {
        $user = User::factory()->create(['remember_token' => 'token-lama']);

        $user->update(['name' => 'Nama Baru']);

        $this->assertSame('token-lama', $user->fresh()->remember_token);
    }

    public function test_users_with_two_factor_enabled_are_redirected_to_two_factor_challenge()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertTooManyRequests();
    }
}
