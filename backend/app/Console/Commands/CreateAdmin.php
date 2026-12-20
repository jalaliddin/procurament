<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Production’dagi birinchi administrator (demo foydalanuvchilar production’da seed qilinmaydi).
 * Parol buyruq argumentida berilmaydi (shell tarixi va jarayonlar ro‘yxatida qolmasligi uchun):
 * yo interaktiv kiritiladi, yo --generate-password bilan tasodifiy yaratilib bir marta ko‘rsatiladi.
 */
class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin
        {--name= : To‘liq ism}
        {--email= : Login (e-mail)}
        {--organization= : Bosh tashkilot nomi (tizimda tashkilot bo‘lmasa yaratiladi)}
        {--generate-password : Tasodifiy kuchli parol yaratish va bir marta chiqarish}';

    protected $description = 'Super Admin foydalanuvchisini yaratish (production’da birinchi kirish uchun)';

    public function handle(ActivityLogger $logger): int
    {
        $role = Role::query()->where('name', 'super_admin')->where('guard_name', 'web')->first();
        if (! $role) {
            $this->error('super_admin roli topilmadi. Avval: php artisan db:seed --force');

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: $this->ask('To‘liq ism', 'Tizim administratori')));
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask('Login (e-mail)'))));

        $headOrganization = Organization::query()->whereNull('parent_id')->orderBy('id')->first();
        $organizationName = null;
        if (! $headOrganization) {
            $organizationName = trim((string) ($this->option('organization') ?: $this->ask('Bosh tashkilot nomi')));
        }

        $generated = (bool) $this->option('generate-password');
        if ($generated) {
            $password = Str::password(20);
        } else {
            if (! $this->input->isInteractive()) {
                $this->error('Non-interaktiv rejimda --generate-password bering (parol argument sifatida qabul qilinmaydi).');

                return self::FAILURE;
            }
            $password = (string) $this->secret('Parol (kamida 12 belgi: katta-kichik harf va raqam)');
            if ($password !== (string) $this->secret('Parolni takrorlang')) {
                $this->error('Parollar mos kelmadi.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'organization' => $organizationName, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'organization' => [$headOrganization ? 'nullable' : 'required', 'string', 'max:255'],
                'password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()],
            ],
            [],
            ['name' => 'ism', 'email' => 'e-mail', 'organization' => 'tashkilot nomi', 'password' => 'parol'],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($headOrganization, $organizationName, $name, $email, $password, $role, $logger) {
            $organization = $headOrganization;
            if (! $organization) {
                $organization = Organization::create(['name' => $organizationName, 'short_name' => Str::limit($organizationName, 100, ''), 'code' => 'HQ', 'type' => 'head', 'is_active' => true]);
                $logger->log('organization.created', $organization, ['causer' => null, 'properties' => ['name' => $organizationName, 'source' => 'console']]);
            }

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'organization_id' => $organization->id,
                'include_descendants' => true,
                'password' => $password,
                'is_active' => true,
            ]);
            $user->assignRole($role);
            $logger->log('user.created', $user, ['causer' => null, 'properties' => ['email' => $email, 'roles' => ['super_admin'], 'source' => 'console']]);

            return $user;
        });

        $this->info("Super Admin yaratildi: {$user->email}");
        if ($generated) {
            $this->warn('Parol (faqat hozir ko‘rsatiladi, birinchi kirishdan keyin o‘zgartiring): '.$password);
        }

        return self::SUCCESS;
    }
}
