<?php

namespace Tests\Feature\Security;

use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/**
 * The login and the "forgot password" form must not tell a stranger which email addresses have an account.
 */
class AccountEnumerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance('tenant', Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']));
    }

    public function test_forgot_password_answers_the_same_for_known_and_unknown_addresses(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'known@gcm.test']);

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'known@gcm.test']);
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@gcm.test']);

        $this->assertSame(200, $known->status());
        $this->assertSame($known->status(), $unknown->status());
        $this->assertSame($known->json(), $unknown->json());

        // …while a reset link really goes out only for the real account.
        Notification::assertSentToTimes(User::where('email', 'known@gcm.test')->first(), ResetPassword::class, 1);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'nobody@gcm.test']);
    }

    public function test_the_per_user_reset_throttle_is_not_visible_either(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'known@gcm.test']);

        // The broker refuses a second link within 60 seconds for a real account — that must look like any other answer.
        $first = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'known@gcm.test']);
        $second = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'known@gcm.test']);

        $this->assertSame(200, $second->status());
        $this->assertSame($first->json(), $second->json());
    }

    public function test_a_mail_server_that_fails_looks_the_same_for_known_and_unknown_addresses(): void
    {
        Exceptions::fake();
        $this->breakMail();
        User::factory()->create(['email' => 'known@gcm.test']);

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'known@gcm.test']);
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@gcm.test']);

        $this->assertSame(200, $known->status());
        $this->assertSame($known->status(), $unknown->status());
        $this->assertSame($known->json(), $unknown->json());

        // The administrators still see it in the log, once: the unknown address sent nothing.
        Exceptions::assertReported(fn (TransportException $e) => $e->getMessage() === 'mail server down');
        Exceptions::assertReportedCount(1);
    }

    public function test_a_reset_link_that_could_not_be_sent_does_not_hold_back_the_next_try(): void
    {
        Exceptions::fake();
        $this->breakMail();
        $user = User::factory()->create(['email' => 'known@gcm.test']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'known@gcm.test'])->assertOk();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'known@gcm.test']);

        // The mail server is back, well within the broker's 60 seconds.
        Notification::fake();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'known@gcm.test'])->assertOk();

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_a_failed_send_leaves_a_newer_link_of_the_same_account_alone(): void
    {
        Exceptions::fake();
        $user = User::factory()->create(['email' => 'known@gcm.test']);
        $newer = null;

        // Another request sends a link while this one is still waiting for its mail server.
        $this->breakMail(function () use ($user, &$newer) {
            $newer = Password::broker('users')->createToken($user);
        });

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'known@gcm.test'])->assertOk();

        $this->assertNotNull($newer);
        $this->assertTrue(Password::broker('users')->tokenExists($user, $newer));
    }

    public function test_login_gives_one_message_for_a_wrong_password_and_an_unknown_email(): void
    {
        User::factory()->create(['email' => 'known@gcm.test', 'password' => Hash::make('right-password')]);

        $wrongPassword = $this->postJson('/api/v1/auth/login', ['email' => 'known@gcm.test', 'password' => 'wrong-password']);
        $unknownEmail = $this->postJson('/api/v1/auth/login', ['email' => 'nobody@gcm.test', 'password' => 'wrong-password']);

        $wrongPassword->assertStatus(422);
        $this->assertSame($wrongPassword->json(), $unknownEmail->json());
    }

    public function test_the_right_password_still_logs_in(): void
    {
        User::factory()->create(['email' => 'known@gcm.test', 'password' => Hash::make('right-password')]);

        $this->postJson('/api/v1/auth/login', ['email' => 'known@gcm.test', 'password' => 'right-password'])
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'email']]);
    }

    /** A mail server that refuses every e-mail, after $before (if any). */
    private function breakMail(?Closure $before = null): void
    {
        Mail::extend('broken', fn () => new class($before) extends AbstractTransport
        {
            public function __construct(private ?Closure $before)
            {
                parent::__construct();
            }

            protected function doSend(SentMessage $message): void
            {
                $this->before?->__invoke();

                throw new TransportException('mail server down');
            }

            public function __toString(): string
            {
                return 'broken';
            }
        });

        config()->set('mail.mailers.broken', ['transport' => 'broken']);
        config()->set('mail.default', 'broken');
    }
}
