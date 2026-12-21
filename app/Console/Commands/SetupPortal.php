<?php

namespace App\Console\Commands;

use App\Domain\Tenants\Actions\CreateTenantAction;
use App\Models\Tenant;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/** First-time setup of a new installation: the roles, the company and its System Admin account. Runs once. */
class SetupPortal extends Command
{
    protected $signature = 'portal:setup
        {--company= : Company name}
        {--name= : Full name of the System Admin}
        {--email= : E-mail the System Admin signs in with}
        {--phone= : Mobile number of the System Admin}
        {--password= : Password (left out: asked for, or created and printed once when nobody can answer)}';

    protected $description = 'Prepare a new installation: roles, company and the System Admin account';

    public function handle(CreateTenantAction $createCompany): int
    {
        if (Tenant::query()->exists()) {
            $this->error('This installation is already set up.');

            return self::FAILURE;
        }

        $data = [
            'name' => $this->answer('company', 'Company name', 'Global Clear Mission'),
            'admin_name' => $this->answer('name', 'System Admin name'),
            'admin_email' => $this->answer('email', 'System Admin e-mail'),
            'admin_phone' => $this->answer('phone', 'System Admin mobile number'),
            'admin_password' => $this->option('password') ?: ($this->input->isInteractive() ? $this->secret('Password (Enter = create one)') : null),
        ];
        $created = blank($data['admin_password']);
        if ($created) {
            $data['admin_password'] = Str::password(14, symbols: false);
        }

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_phone' => ['required', 'string', 'max:32'],
            'admin_password' => ['required', 'string', Password::defaults()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($createCompany, $data) {
            $this->callSilent('db:seed', ['--class' => RoleSeeder::class, '--force' => true]);
            $createCompany->execute([...$data, 'slug' => Str::slug($data['name']) ?: 'gcm']);
        });

        $this->info('The portal is ready. Sign in at '.route('login'));
        $this->line('E-mail:   '.$data['admin_email']);
        if ($created) {
            $this->line('Password: '.$data['admin_password']);
            $this->warn('Change this password after the first sign-in.');
        }

        return self::SUCCESS;
    }

    private function answer(string $option, string $question, ?string $default = null): ?string
    {
        return $this->option($option) ?: ($this->input->isInteractive() ? $this->ask($question, $default) : $default);
    }
}
