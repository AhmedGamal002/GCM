<?php

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** A sign-in on the website lasts SESSION_LIFETIME minutes (or the hours set in General Settings) from the sign-in itself, however active the user is. */
class SignInWindowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['session.sign_in_minutes' => 1440]);
        $this->seed(RoleSeeder::class);
        $this->app->instance('tenant', Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']));
        $this->user = User::factory()->create(['email' => 'admin@example.com', 'password' => bcrypt('secret-password')])->assignRole('system_admin');
    }

    private function signIn(array $extra = []): void
    {
        $this->withHeader('Referer', config('app.url'))
            ->postJson('/api/v1/auth/login', ['email' => 'admin@example.com', 'password' => 'secret-password', ...$extra])
            ->assertOk()->assertJsonMissingPath('token');
    }

    public function test_using_the_site_does_not_extend_the_sign_in(): void
    {
        $this->signIn();

        foreach (range(1, 23) as $hour) {
            $this->travel(1)->hours();
            $this->getJson('/api/v1/me')->assertOk();
        }

        $this->travel(61)->minutes();
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'session_ended');
        $this->assertGuest('web');

        $this->signIn();
        $this->getJson('/api/v1/me')->assertOk();
    }

    public function test_a_page_sends_the_user_to_sign_in_and_says_why(): void
    {
        $this->signIn();
        $this->travel(1441)->minutes();

        $this->get('/dashboard')->assertRedirect(route('login', ['ended' => 1]));
        $this->get(route('login', ['ended' => 1]))->assertOk()->assertSee('Your session has expired. Please sign in again.');
    }

    public function test_every_page_knows_how_long_is_left(): void
    {
        $this->signIn();
        $this->travel(1000)->minutes();

        $this->assertSame(1, preg_match('/gcmSignInEndsIn = (\d+);/', $this->get('/dashboard')->assertOk()->getContent(), $m));
        $this->assertEqualsWithDelta(440 * 60, (int) $m[1], 5);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get(route('login'))->assertDontSee('gcmSignInEndsIn = ', false);
    }

    public function test_remember_me_is_gone(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('remember-me');

        $this->signIn(['remember' => true]);
        $this->assertSame([], array_filter(Auth::guard('web')->getCookieJar()->getQueuedCookies(), fn ($c) => str_starts_with($c->getName(), 'remember_')));
    }

    public function test_an_old_remember_me_cookie_does_not_open_a_new_window(): void
    {
        $this->signIn();
        request()->setLaravelSession($this->app['session.store']);
        event(new Login('web', $this->user, true)); // what the guard fires when the cookie signs the user in
        $this->app['session.store']->save();

        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'session_ended');
    }

    public function test_the_length_follows_the_setting(): void
    {
        config(['session.sign_in_minutes' => 120]);
        $this->signIn();

        $this->travel(119)->minutes();
        $this->getJson('/api/v1/me')->assertOk();
        $this->travel(2)->minutes();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_the_mobile_token_is_not_affected(): void
    {
        $token = $this->user->createToken('mobile')->plainTextToken;

        $this->travel(3)->days();
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
    }

    public function test_the_verification_code_lasts_as_long_as_the_sign_in(): void
    {
        $this->assertNull(config('otp.verified_for_minutes'), 'null = as long as the sign-in, see GeneralSettingsTest for the setting');
    }
}
