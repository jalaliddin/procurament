<?php

namespace Tests\Feature\Console;

use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminTest extends TestCase
{
    public function test_interactive_creates_super_admin_and_head_organization(): void
    {
        $this->artisan('app:create-admin')
            ->expectsQuestion('To‘liq ism', 'Bosh administrator')
            ->expectsQuestion('Login (e-mail)', 'Admin@Example.UZ')
            ->expectsQuestion('Bosh tashkilot nomi', 'Bosh tashkilot')
            ->expectsQuestion('Parol (kamida 12 belgi: katta-kichik harf va raqam)', 'Kuchli-Parol-2026')
            ->expectsQuestion('Parolni takrorlang', 'Kuchli-Parol-2026')
            ->expectsOutputToContain('Super Admin yaratildi: admin@example.uz')
            ->assertSuccessful();

        $user = User::query()->where('email', 'admin@example.uz')->firstOrFail();
        $this->assertTrue($user->hasRole('super_admin'));
        $this->assertTrue(Hash::check('Kuchli-Parol-2026', $user->password));
        $this->assertSame('head', Organization::query()->findOrFail($user->organization_id)->type);
        $this->assertTrue(ActivityLog::query()->where('action', 'user.created')->where('subject_id', $user->id)->exists());
    }

    public function test_generated_password_and_existing_head_organization(): void
    {
        $head = $this->organization(['type' => 'head', 'parent_id' => null]);

        $this->artisan('app:create-admin', ['--name' => 'Admin', '--email' => 'root@example.uz', '--generate-password' => true, '--no-interaction' => true])
            ->expectsOutputToContain('Parol (faqat hozir ko‘rsatiladi')
            ->assertSuccessful();

        $this->assertSame($head->id, User::query()->where('email', 'root@example.uz')->value('organization_id'));
    }

    public function test_rejects_weak_password_duplicate_email_and_non_interactive_without_generation(): void
    {
        $this->organization(['type' => 'head', 'parent_id' => null]);

        $this->artisan('app:create-admin')
            ->expectsQuestion('To‘liq ism', 'Admin')
            ->expectsQuestion('Login (e-mail)', 'weak@example.uz')
            ->expectsQuestion('Parol (kamida 12 belgi: katta-kichik harf va raqam)', 'password')
            ->expectsQuestion('Parolni takrorlang', 'password')
            ->assertFailed();
        $this->assertFalse(User::query()->where('email', 'weak@example.uz')->exists());

        $existing = User::factory()->create(['email' => 'taken@example.uz']);
        $this->artisan('app:create-admin', ['--name' => 'X', '--email' => $existing->email, '--generate-password' => true, '--no-interaction' => true])
            ->assertFailed();

        $this->artisan('app:create-admin', ['--name' => 'X', '--email' => 'new@example.uz', '--no-interaction' => true])
            ->expectsOutputToContain('--generate-password')
            ->assertFailed();
        $this->assertFalse(User::query()->where('email', 'new@example.uz')->exists());
    }
}
