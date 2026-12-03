<?php

namespace Tests\Feature\Settings;

use App\Domain\Reports\Sustainability\Mail\MonthlyReportReminderMail;
use App\Domain\Settings\Actions\UpdateMailSettingsAction;
use App\Domain\Settings\Mail\MailFailure;
use App\Domain\Settings\Mail\MailHostGuard;
use App\Domain\Settings\Mail\MailSettingsTestMail;
use App\Domain\Settings\Mail\MailTenant;
use App\Domain\Settings\Mail\SmtpSettings;
use App\Models\Tenant;
use App\Models\TenantMailSetting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeSmtpServer;
use Tests\TestCase;

/**
 * The tenant's outgoing mailbox (General Settings, system admin): who may see it, what is kept and never given back,
 * the "send test e-mail" button, and that every e-mail the system sends follows it — checked over real connections to a
 * pretend mail server.
 */
class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'S3cret-Mailbox!Pass';

    private Tenant $tenant;

    private User $admin;

    /** @var list<FakeSmtpServer> */
    private array $servers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->tenant = Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']);
        app()->instance('tenant', $this->tenant);
        $this->admin = $this->userWithRole('system_admin');
        config()->set('mail_settings.test_timeout', 2);
        config()->set('mail_settings.timeout', 4);
    }

    protected function tearDown(): void
    {
        // Close our side first, so nothing waits for a server that is gone.
        app('mail.manager')->forgetMailers();
        foreach ($this->servers as $server) {
            $server->stop();
        }

        parent::tearDown();
    }

    private function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    private function server(array $options = []): FakeSmtpServer
    {
        return $this->servers[] = new FakeSmtpServer($options);
    }

    /** A server that asks for the mailbox's login. */
    private function mailbox(array $options = []): FakeSmtpServer
    {
        return $this->server(['user' => 'box@example.com', 'pass' => self::PASSWORD, ...$options]);
    }

    private function payload(int $port = 587, array $with = []): array
    {
        return [
            'host' => '127.0.0.1', 'port' => $port, 'encryption' => 'none',
            'username' => 'box@example.com', 'password' => self::PASSWORD,
            'from_address' => 'box@example.com', 'from_name' => 'GCM Mail',
            ...$with,
        ];
    }

    private function save(array $payload)
    {
        return $this->actingAs($this->admin, 'web')->patchJson('/api/v1/settings/mail', $payload);
    }

    private function sendTest(array $payload, string $to = 'reader@example.com')
    {
        return $this->actingAs($this->admin, 'web')->postJson('/api/v1/settings/mail/test', [...$payload, 'test_to' => $to]);
    }

    /** Saves a tenant's mailbox without going through the API. */
    private function saveFor(Tenant $tenant, array $payload): void
    {
        $bound = app('tenant');
        app()->instance('tenant', $tenant);
        app(UpdateMailSettingsAction::class)->execute($payload, $this->admin);
        app()->instance('tenant', $bound);
    }

    /** What the emergency command in DEPLOYMENT.md does. */
    private function switchOffOnTheServer(): void
    {
        DB::table('tenant_mail_settings')->update(['enabled' => false]);
    }

    private function forgetTenant(): void
    {
        app()->forgetInstance('tenant');
    }

    // ── who, and what is kept ───────────────────────────────────────

    /** @return array<string, array{0: string}> */
    public static function otherRoles(): array
    {
        return array_combine($roles = ['data_entry', 'auditor', 'driver', 'client_project_manager', 'client_project_auditor', 'contractor_user'], array_map(fn ($r) => [$r], $roles));
    }

    #[DataProvider('otherRoles')]
    public function test_only_the_system_admin_reads_saves_or_tests(string $role): void
    {
        $user = $this->userWithRole($role);

        $this->actingAs($user, 'web')->getJson('/api/v1/settings/mail')->assertForbidden();
        $this->actingAs($user, 'web')->patchJson('/api/v1/settings/mail', $this->payload())->assertForbidden();
        $this->actingAs($user, 'web')->postJson('/api/v1/settings/mail/test', [...$this->payload(), 'test_to' => 'a@b.com'])->assertForbidden();
        $this->assertDatabaseCount('tenant_mail_settings', 0);
    }

    public function test_a_visitor_is_refused(): void
    {
        $this->getJson('/api/v1/settings/mail')->assertUnauthorized();
        $this->postJson('/api/v1/settings/mail/test', $this->payload())->assertUnauthorized();
    }

    public function test_the_page_shows_the_card_to_the_system_admin_only(): void
    {
        $this->withoutVite();

        $this->actingAs($this->admin, 'web')->get('/app/settings')->assertOk()
            ->assertSee('id="mailSettingsForm"', false)->assertSee('id="mailTestForm"', false);
    }

    public function test_the_providers_list_leaves_out_the_hidden_ones(): void
    {
        $this->withoutVite();

        $this->actingAs($this->admin, 'web')->get('/app/settings')->assertOk()
            ->assertSee('<option value="hostinger">', false)->assertSee('<option value="google">', false)->assertSee('<option value="zoho">', false)
            ->assertDontSee('<option value="microsoft">', false)->assertDontSee('smtp.office365.com');
    }

    public function test_the_page_is_closed_to_data_entry(): void
    {
        $this->withoutVite();

        $this->actingAs($this->userWithRole('data_entry'), 'web')->get('/app/settings')->assertForbidden();
    }

    public function test_before_anything_is_saved_the_server_default_is_in_use(): void
    {
        $this->actingAs($this->admin, 'web')->getJson('/api/v1/settings/mail')->assertOk()
            ->assertJsonPath('data.in_use', false)
            ->assertJsonPath('data.has_password', false)
            ->assertJsonPath('data.last_test', null)
            ->assertJsonPath('data.delivers', false);
    }

    public function test_the_password_is_kept_encrypted_and_never_given_back(): void
    {
        $answers = [
            $this->save($this->payload())->assertOk()->assertJsonPath('data.has_password', true)->getContent(),
            $this->actingAs($this->admin, 'web')->getJson('/api/v1/settings/mail')->assertOk()->getContent(),
        ];

        foreach ($answers as $answer) {
            $this->assertStringNotContainsString(self::PASSWORD, $answer);
            $this->assertArrayNotHasKey('password', json_decode($answer, true)['data']);
        }

        $stored = DB::table('tenant_mail_settings')->value('password');
        $this->assertStringNotContainsString(self::PASSWORD, $stored);
        $this->assertSame(self::PASSWORD, TenantMailSetting::current()->storedPassword());
        $this->assertArrayNotHasKey('password', TenantMailSetting::current()->toArray());
        $this->assertStringNotContainsString(self::PASSWORD, print_r(TenantMailSetting::current()->smtp(), true));
    }

    public function test_a_blank_password_keeps_the_saved_one(): void
    {
        $this->save($this->payload())->assertOk();
        $this->save($this->payload(465, ['password' => '', 'from_name' => 'New name']))->assertOk();

        $this->assertSame(self::PASSWORD, TenantMailSetting::current()->storedPassword());
        $this->assertSame('New name', TenantMailSetting::current()->from_name);
        $this->assertDatabaseCount('tenant_mail_settings', 1);
    }

    public function test_changing_the_server_needs_the_password_again_saved_or_tested(): void
    {
        $this->save($this->payload())->assertOk();
        $elsewhere = ['host' => '127.0.0.2', 'password' => ''];

        $this->save($this->payload(587, $elsewhere))->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->sendTest($this->payload(587, $elsewhere))->assertUnprocessable()->assertJsonValidationErrors('password');
        // Nor by asking for them to be off, which is not a choice.
        $this->save($this->payload(587, [...$elsewhere, 'enabled' => false]))->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertSame('127.0.0.1', TenantMailSetting::current()->host);
        $this->save($this->payload(587, ['host' => '127.0.0.2', 'password' => 'another']))->assertOk();
        $this->assertSame('another', TenantMailSetting::current()->storedPassword());
    }

    public function test_the_same_server_name_in_other_letters_is_not_a_change(): void
    {
        $this->save($this->payload(587, ['host' => 'localhost']))->assertOk();
        $this->save($this->payload(587, ['host' => ' LOCALHOST. ', 'password' => '']))->assertOk();

        $this->assertSame(self::PASSWORD, TenantMailSetting::current()->storedPassword());
    }

    public function test_taking_the_login_out_drops_the_saved_password(): void
    {
        $this->save($this->payload())->assertOk();
        $this->save($this->payload(587, ['username' => '', 'password' => '']))->assertOk()->assertJsonPath('data.has_password', false);

        $this->assertNull(DB::table('tenant_mail_settings')->value('password'));
    }

    public function test_a_login_needs_a_password_the_first_time(): void
    {
        $this->save($this->payload(587, ['password' => '']))->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_saving_puts_the_mailbox_in_use_and_the_api_cannot_take_it_out(): void
    {
        $this->save($this->payload())->assertOk()->assertJsonPath('data.in_use', true)->assertJsonPath('data.delivers', true);
        $this->save($this->payload(587, ['enabled' => false, 'in_use' => false]))->assertOk()->assertJsonPath('data.in_use', true);
    }

    public function test_saving_with_the_server_fields_missing_is_refused(): void
    {
        $this->save(['enabled' => false])->assertUnprocessable()->assertJsonValidationErrors(['host', 'port', 'encryption', 'from_address', 'from_name']);
        $this->assertDatabaseCount('tenant_mail_settings', 0);
    }

    public function test_settings_switched_off_on_the_server_show_as_not_in_use_until_saved_again(): void
    {
        $this->save($this->payload())->assertOk();
        $this->switchOffOnTheServer();

        $this->actingAs($this->admin, 'web')->getJson('/api/v1/settings/mail')->assertOk()
            ->assertJsonPath('data.in_use', false)->assertJsonPath('data.host', '127.0.0.1')->assertJsonPath('data.has_password', true);
        $this->save($this->payload(587, ['password' => '']))->assertOk()->assertJsonPath('data.in_use', true);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function badFields(): array
    {
        return [
            'no server' => [['host' => ''], 'host'],
            'an address with a path' => [['host' => 'smtp.example.com/x'], 'host'],
            'a scheme' => [['host' => 'ssl://smtp.example.com'], 'host'],
            'a user in the server' => [['host' => 'a@smtp.example.com'], 'host'],
            'a port in the server' => [['host' => 'smtp.example.com:25'], 'host'],
            'IPv6 text' => [['host' => '::1'], 'host'],
            'not a mail port' => [['port' => 3306], 'port'],
            'port text' => [['port' => 'x'], 'port'],
            'encryption' => [['encryption' => 'tls1'], 'encryption'],
            'no sender' => [['from_address' => ''], 'from_address'],
            'bad sender' => [['from_address' => 'not-an-address'], 'from_address'],
            'a second header in the sender' => [['from_address' => "a@b.com\r\nBcc: x@y.com"], 'from_address'],
            'two senders' => [['from_address' => 'a@b.com,c@d.com'], 'from_address'],
            'no name' => [['from_name' => ''], 'from_name'],
            'a second header in the name' => [['from_name' => "GCM\r\nBcc: x@y.com"], 'from_name'],
            'a line break in the name' => [['from_name' => "GCM\nX"], 'from_name'],
            'a line break in the username' => [['username' => "a\r\nQUIT"], 'username'],
            'a line break in the password' => [['password' => "a\r\nQUIT"], 'password'],
        ];
    }

    #[DataProvider('badFields')]
    public function test_bad_fields_are_refused_on_save_and_on_test(array $with, string $field): void
    {
        $this->save($this->payload(587, $with))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->sendTest($this->payload(587, $with))->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_the_recipient_of_the_test_must_be_one_address(): void
    {
        foreach (['', 'x', 'a@b.com,c@d.com', "a@b.com\r\nBcc: c@d.com"] as $bad) {
            $this->sendTest($this->payload(), $bad)->assertUnprocessable()->assertJsonValidationErrors('test_to');
        }
    }

    // ── the internal network is out of reach ────────────────────────

    /** @return array<string, array{0: string}> */
    public static function internalHosts(): array
    {
        return [
            'loopback' => ['127.0.0.1'], 'short loopback' => ['127.1'], 'number loopback' => ['2130706433'], 'localhost' => ['localhost'],
            '10.x' => ['10.0.0.5'], '172.16.x' => ['172.16.3.4'], '192.168.x' => ['192.168.1.1'],
            'cloud metadata' => ['169.254.169.254'], 'carrier NAT' => ['100.64.0.1'], 'any' => ['0.0.0.0'], 'multicast' => ['224.0.0.1'],
        ];
    }

    #[DataProvider('internalHosts')]
    public function test_an_internal_server_is_refused_outside_a_developers_machine(string $host): void
    {
        config()->set('mail_settings.allow_private_hosts', false);

        $this->save($this->payload(587, ['host' => $host]))->assertUnprocessable()->assertJsonValidationErrors('host');
        $test = $this->sendTest($this->payload(587, ['host' => $host]))->assertOk()->json('data.last_test');
        $this->assertFalse($test['ok']);
        // "127.1" and the number are not names everywhere: where the system can't read them they are simply not found.
        $this->assertContains($test['code'], [MailFailure::HOST_BLOCKED, MailFailure::HOST_NOT_FOUND]);
    }

    public function test_a_name_that_resolves_to_the_internal_network_is_refused_at_sending_time_too(): void
    {
        $server = $this->mailbox();
        $this->save($this->payload($server->port))->assertOk();
        config()->set('mail_settings.allow_private_hosts', false);

        try {
            Mail::to('a@example.com')->send(new MailSettingsTestMail);
            $this->fail('it was sent');
        } catch (MailFailure $e) {
            $this->assertSame(MailFailure::HOST_BLOCKED, $e->reason);
        }
        $this->assertStringNotContainsString('CONNECT', $server->transcript());
    }

    public function test_one_internal_address_among_several_is_enough_to_refuse(): void
    {
        config()->set('mail_settings.allow_private_hosts', false);
        $guard = new class extends MailHostGuard
        {
            protected function addresses(string $host): array
            {
                return ['8.8.8.8', '10.0.0.1'];
            }
        };

        $this->expectException(MailFailure::class);
        $guard->resolve('mixed.example.com');
    }

    public function test_which_addresses_count_as_public(): void
    {
        foreach (['8.8.8.8', '142.250.1.108', '2607:f8b0:4004:c07::6c'] as $public) {
            $this->assertTrue(MailHostGuard::isPublic($public), $public);
        }
        foreach (['127.0.0.1', '::1', '::', 'fe80::1', 'fc00::1', 'ff02::1', '::ffff:127.0.0.1', '::127.0.0.1', '64:ff9b::7f00:1', '2002:7f00:1::', '2001:0:1::1', '255.255.255.255', '198.18.0.1'] as $internal) {
            $this->assertFalse(MailHostGuard::isPublic($internal), $internal);
        }
    }

    // ── the test button ─────────────────────────────────────────────

    public function test_a_test_e_mail_goes_out_at_once_with_the_typed_settings_before_saving(): void
    {
        Queue::fake();
        $server = $this->mailbox();

        $test = $this->sendTest($this->payload($server->port))->assertOk()->json('data.last_test');

        $this->assertTrue($test['ok']);
        $this->assertSame('sent', $test['code']);
        $this->assertFalse($test['current'], 'the typed settings are not the ones in use');
        Queue::assertNothingPushed();

        $sent = $server->messages();
        $this->assertCount(1, $sent);
        $this->assertSame(['box@example.com', ['reader@example.com'], 'box@example.com'], [$sent[0]['from'], $sent[0]['to'], $sent[0]['user']]);
        $this->assertStringContainsString('From: GCM Mail <box@example.com>', $sent[0]['data']);
        // Only the result is kept.
        $this->assertDatabaseHas('tenant_mail_settings', ['enabled' => false, 'host' => null, 'password' => null, 'last_test_ok' => true, 'last_test_to' => 'reader@example.com']);
    }

    public function test_a_blank_password_in_the_test_means_the_saved_one_and_the_result_is_about_the_settings_in_use(): void
    {
        $server = $this->mailbox();
        $this->save($this->payload($server->port))->assertOk();

        $this->sendTest($this->payload($server->port, ['password' => '']))->assertOk()
            ->assertJsonPath('data.last_test.ok', true)->assertJsonPath('data.last_test.current', true);

        // Changing the settings makes that result an old one.
        $this->save($this->payload($server->port, ['password' => '', 'from_name' => 'Other']))->assertOk()
            ->assertJsonPath('data.last_test.ok', true)->assertJsonPath('data.last_test.current', false);
    }

    public function test_a_server_without_a_login_works(): void
    {
        $server = $this->server();

        $this->sendTest($this->payload($server->port, ['username' => '', 'password' => '']))->assertOk()->assertJsonPath('data.last_test.ok', true);
        $this->assertNull($server->messages()[0]['user']);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string}> */
    public static function failures(): array
    {
        return [
            'wrong password' => [[], ['password' => 'wrong'], MailFailure::AUTH],
            'login not given' => [[], ['username' => '', 'password' => ''], MailFailure::AUTH],
            'app password' => [['auth' => '534 5.7.9 Application-specific password required'], [], MailFailure::APP_PASSWORD],
            'microsoft login off' => [['auth' => '535 5.7.139 Authentication unsuccessful, SmtpClientAuthentication is disabled for the Tenant'], [], MailFailure::SMTP_LOGIN_OFF],
            'microsoft basic retired' => [['auth' => '550 5.7.30 Basic authentication is not supported for Client Submission'], [], MailFailure::SMTP_LOGIN_OFF],
            'sender refused' => [['mail' => '553 5.7.1 Sender address rejected'], [], MailFailure::SENDER],
            'sender refused at the recipient' => [['rcpt' => '553 5.7.1 <box@example.com>: Sender address rejected: not owned by user'], [], MailFailure::SENDER],
            'sender refused at the end' => [['end' => '554 5.2.252 SendAsDenied; box not allowed to send as other'], [], MailFailure::SENDER],
            'recipient refused' => [['rcpt' => '550 5.1.1 No such user'], [], MailFailure::RECIPIENT],
            'message refused' => [['end' => '550 5.7.1 Daily limit reached'], [], MailFailure::REJECTED],
            'try later' => [['mail' => '451 4.7.1 Greylisted'], [], MailFailure::TEMPORARY],
            'server turns us away' => [['greeting' => '554 5.7.1 Go away'], [], MailFailure::REJECTED],
            'TLS wanted but not offered' => [[], ['encryption' => 'starttls'], MailFailure::ENCRYPTION],
            'SSL to a plain port' => [[], ['encryption' => 'ssl'], MailFailure::ENCRYPTION],
            'plain to a port that expects SSL' => [['silent' => true], [], MailFailure::ENCRYPTION],
            'server asks for encryption first' => [['mail' => '530 5.7.0 Must issue a STARTTLS command first'], [], MailFailure::ENCRYPTION],
        ];
    }

    #[DataProvider('failures')]
    public function test_each_failure_has_its_own_reason(array $options, array $with, string $reason): void
    {
        $server = $this->mailbox($options);
        $log = Log::spy();

        $answer = $this->sendTest($this->payload($server->port, $with))->assertOk();

        $answer->assertJsonPath('data.last_test.ok', false)
            ->assertJsonPath('data.last_test.code', $reason)
            ->assertJsonPath('data.last_test.message', MailFailure::message($reason));
        $this->assertDatabaseHas('tenant_mail_settings', ['last_test_ok' => false, 'last_test_code' => $reason]);

        // Neither the login nor the server's own words reach the reader, and the login doesn't reach the log.
        foreach ([self::PASSWORD, base64_encode(self::PASSWORD), '127.0.0.1', '5.7.', 'Symfony'] as $secret) {
            $this->assertStringNotContainsString($secret, $answer->getContent());
        }
        $log->shouldHaveReceived('warning')->withArgs(fn ($line) => ! str_contains($line, self::PASSWORD) && ! str_contains($line, base64_encode(self::PASSWORD)))->once();
    }

    public function test_a_server_that_is_not_found_and_one_that_does_not_answer(): void
    {
        $this->sendTest($this->payload(587, ['host' => 'no-such-server.invalid']))->assertOk()
            ->assertJsonPath('data.last_test.code', MailFailure::HOST_NOT_FOUND);

        $server = $this->server();
        $port = $server->port;
        $server->stop();

        $this->sendTest($this->payload($port))->assertOk()->assertJsonPath('data.last_test.code', MailFailure::CONNECT);
        $this->save($this->payload(587, ['host' => 'no-such-server.invalid']))->assertUnprocessable()->assertJsonValidationErrors('host');
    }

    public function test_the_result_is_in_the_readers_language(): void
    {
        $server = $this->mailbox();
        $this->sendTest($this->payload($server->port, ['password' => 'wrong']))->assertOk();

        $message = $this->withSession(['locale' => 'ar'])->actingAs($this->admin, 'web')->withHeader('Referer', config('app.url'))
            ->getJson('/api/v1/settings/mail')->assertOk()->json('data.last_test.message');
        app()->setLocale('ar');

        $this->assertSame(MailFailure::message(MailFailure::AUTH), $message);
        $this->assertStringContainsString('رفض خادم البريد', $message);
    }

    public function test_every_reason_has_an_arabic_sentence(): void
    {
        app()->setLocale('ar');

        foreach ((new \ReflectionClass(MailFailure::class))->getConstants() as $name => $reason) {
            if (! str_starts_with($name, 'STAGE_')) {
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', MailFailure::message($reason), $name);
            }
        }
    }

    public function test_the_button_is_rate_limited(): void
    {
        config()->set('mail_settings.tests_per_minute', 2);
        $port = $this->mailbox()->port;

        $this->sendTest($this->payload($port))->assertOk();
        $this->sendTest($this->payload($port))->assertOk();
        $this->sendTest($this->payload($port))->assertStatus(429);
    }

    // ── every e-mail follows the settings ───────────────────────────

    public function test_with_nothing_saved_or_switched_off_on_the_server_e_mail_goes_through_the_server_default(): void
    {
        $server = $this->mailbox();
        $default = app('mail.manager')->mailer('array')->getSymfonyTransport();

        Mail::to('a@example.com')->send(new MailSettingsTestMail);
        $this->saveFor($this->tenant, $this->payload($server->port));
        $this->switchOffOnTheServer();
        Mail::to('b@example.com')->send(new MailSettingsTestMail);

        $this->assertCount(2, $default->messages());
        $this->assertSame(config('mail.from.address'), $default->messages()->last()->getOriginalMessage()->getFrom()[0]->getAddress());
        $this->assertSame([], $server->messages());
    }

    public function test_the_verification_code_goes_through_the_tenants_mailbox(): void
    {
        $server = $this->mailbox();
        $this->save($this->payload($server->port))->assertOk();

        $this->actingAs($this->admin, 'web')->postJson('/api/v1/otp/send')->assertOk();

        $this->assertSame([[$this->admin->email]], array_column($server->messages(), 'to'));
        $this->assertSame('box@example.com', $server->messages()[0]['from']);
    }

    public function test_a_failing_mailbox_keeps_todays_behaviour_and_never_falls_back_to_the_server_default(): void
    {
        $server = $this->mailbox();
        $this->save($this->payload($server->port, ['password' => 'wrong']))->assertOk();
        $default = app('mail.manager')->mailer('array')->getSymfonyTransport();

        // The same answer as any mail failure before: the code could not be sent, and none is left waiting.
        $this->actingAs($this->admin, 'web')->postJson('/api/v1/otp/send')->assertStatus(503);

        $this->assertDatabaseCount('otp_challenges', 0);
        $this->assertCount(0, $default->messages());
    }

    public function test_the_failure_itself_holds_nothing_of_the_login(): void
    {
        $server = $this->mailbox(['auth' => '535 no']);
        $this->save($this->payload($server->port))->assertOk();

        try {
            Mail::to('a@example.com')->send(new MailSettingsTestMail);
            $this->fail('it was sent');
        } catch (MailFailure $e) {
            $this->assertNull($e->getPrevious());
            $this->assertSame('', $e->getDebug());
            foreach ([self::PASSWORD, substr(base64_encode(self::PASSWORD), 0, 12), base64_encode('box@example.com')] as $secret) {
                $this->assertStringNotContainsString($secret, (string) $e);
            }
        }
    }

    public function test_the_password_reset_link_uses_the_tenant_of_the_account(): void
    {
        $server = $this->mailbox();
        $this->saveFor($this->tenant, $this->payload($server->port));
        $user = $this->userWithRole('data_entry', ['email' => 'forgot@gcm.test']);
        $this->forgetTenant();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();

        $this->assertSame([['forgot@gcm.test']], array_column($server->messages(), 'to'));
        $this->assertSame('box@example.com', $server->messages()[0]['from']);
        $this->assertNull(app(MailTenant::class)->currentId(), 'the tenant is not left behind');
    }

    public function test_the_password_reset_link_of_a_tenant_without_settings_uses_the_server_default(): void
    {
        $server = $this->mailbox();
        $other = Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        $this->saveFor($other, $this->payload($server->port));
        $user = $this->userWithRole('data_entry', ['email' => 'forgot@gcm.test']);
        $this->forgetTenant();

        Password::broker('users')->sendResetLink(['email' => $user->email]);

        $this->assertSame([], $server->messages());
        $this->assertCount(1, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_two_tenants_in_one_process_never_mix(): void
    {
        $other = Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        $none = Tenant::create(['name' => 'None', 'slug' => 'none', 'status' => 'active']);
        $first = $this->mailbox();
        $second = $this->mailbox(['user' => 'second@example.com']);
        $this->saveFor($this->tenant, $this->payload($first->port));
        $this->saveFor($other, $this->payload($second->port, ['username' => 'second@example.com', 'from_address' => 'second@example.com']));

        // The order a command that walks the tenants has, with a way back.
        foreach ([[$this->tenant, 'a1'], [$none, 'n1'], [$other, 'b1'], [$none, 'n2'], [$this->tenant, 'a2']] as [$tenant, $to]) {
            app()->instance('tenant', $tenant);
            Mail::to("{$to}@example.com")->send(new MailSettingsTestMail);
        }

        $this->assertSame([['a1@example.com'], ['a2@example.com']], array_column($first->messages(), 'to'));
        $this->assertSame([['b1@example.com']], array_column($second->messages(), 'to'));
        $this->assertSame(['second@example.com'], array_column($second->messages(), 'from'));
        $this->assertCount(2, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_one_tenant_cannot_read_or_change_another_tenants_settings(): void
    {
        $other = Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        $this->saveFor($other, $this->payload(587, ['host' => '127.0.0.9']));

        $this->actingAs($this->admin, 'web')->getJson('/api/v1/settings/mail')->assertOk()->assertJsonPath('data.host', null)->assertJsonPath('data.has_password', false);
        // …nor borrow its password.
        $this->save($this->payload(587, ['host' => '127.0.0.9', 'password' => '']))->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->save($this->payload())->assertOk();

        $this->assertSame('127.0.0.9', DB::table('tenant_mail_settings')->where('tenant_id', $other->id)->value('host'));
        $this->assertDatabaseCount('tenant_mail_settings', 2);
    }

    public function test_a_change_is_followed_at_once_by_a_process_that_is_already_running(): void
    {
        $before = $this->mailbox();
        $after = $this->mailbox();
        $this->saveFor($this->tenant, $this->payload($before->port));
        Mail::to('one@example.com')->send(new MailSettingsTestMail);

        $this->saveFor($this->tenant, $this->payload($after->port));
        Mail::to('two@example.com')->send(new MailSettingsTestMail);

        $this->switchOffOnTheServer();
        Mail::to('three@example.com')->send(new MailSettingsTestMail);

        $this->assertSame([['one@example.com']], array_column($before->messages(), 'to'));
        $this->assertSame([['two@example.com']], array_column($after->messages(), 'to'));
        $this->assertCount(1, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_one_connection_is_reused_while_the_settings_stay_the_same(): void
    {
        $server = $this->mailbox();
        $this->saveFor($this->tenant, $this->payload($server->port));

        foreach (['a', 'b', 'c'] as $to) {
            Mail::to("{$to}@example.com")->send(new MailSettingsTestMail);
        }

        $this->assertCount(3, $server->messages());
        $this->assertSame(1, substr_count($server->transcript(), 'CONNECT'));
    }

    public function test_a_queued_e_mail_reads_the_settings_when_its_job_runs(): void
    {
        Queue::fake();
        $server = $this->mailbox();

        // Queued while the tenant has no settings, sent after it got them — by a worker with no tenant bound.
        Mail::to('queued@example.com')->queue(new MailSettingsTestMail);
        $this->saveFor($this->tenant, $this->payload($server->port));
        $this->forgetTenant();

        $job = Queue::pushed(SendQueuedMailable::class)->sole();
        $this->assertStringNotContainsString(self::PASSWORD, $stored = serialize($job));
        unserialize($stored)->handle(app('mail.manager'));

        $this->assertSame([['queued@example.com']], array_column($server->messages(), 'to'));
    }

    public function test_walking_the_tenants_like_the_monthly_command_uses_each_ones_own_mailbox(): void
    {
        $other = Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        $first = $this->mailbox();
        $second = $this->mailbox();
        $this->saveFor($this->tenant, $this->payload($first->port));
        $this->saveFor($other, $this->payload($second->port));

        // What the command does for each tenant, without building completed trips for both: bind, then send.
        Tenant::query()->each(function (Tenant $tenant) {
            app()->instance('tenant', $tenant);
            $manager = new User(['name' => 'Manager', 'email' => "pm{$tenant->id}@example.com"]);
            Mail::to($manager->email)->send(new MonthlyReportReminderMail($manager, 'November 2026', 3, 'http://localhost/app/reports'));
        });

        $this->assertSame([["pm{$this->tenant->id}@example.com"]], array_column($first->messages(), 'to'));
        $this->assertSame([["pm{$other->id}@example.com"]], array_column($second->messages(), 'to'));
    }

    public function test_a_password_that_can_no_longer_be_read_fails_clearly_and_can_be_typed_again(): void
    {
        $server = $this->mailbox();
        $this->saveFor($this->tenant, $this->payload($server->port));
        DB::table('tenant_mail_settings')->update(['password' => 'from-another-app-key']);

        try {
            Mail::to('a@example.com')->send(new MailSettingsTestMail);
            $this->fail('it was sent');
        } catch (MailFailure $e) {
            $this->assertSame(MailFailure::PASSWORD_UNREADABLE, $e->reason);
        }

        $this->sendTest($this->payload($server->port, ['password' => '']))->assertOk()->assertJsonPath('data.last_test.code', MailFailure::PASSWORD_UNREADABLE);
        // It can be dropped as well as replaced.
        $this->save($this->payload($server->port, ['username' => '', 'password' => '']))->assertOk()->assertJsonPath('data.has_password', false);
        DB::table('tenant_mail_settings')->update(['password' => 'from-another-app-key']);
        $this->save($this->payload($server->port))->assertOk();
        Mail::to('a@example.com')->send(new MailSettingsTestMail);
        $this->assertCount(1, $server->messages());
    }

    public function test_mail_settings_are_never_serialized(): void
    {
        $this->expectException(\LogicException::class);

        serialize(new SmtpSettings('h', 25, 'none', 'u', 'p', 'a@b.com', 'n'));
    }
}
