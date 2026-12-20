<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SystemSeeder::class);

        // Demo ma’lumotlar faqat development/testing muhitida.
        if (app()->environment(['local', 'development', 'testing'])) {
            $this->call(DemoSeeder::class);
        } else {
            $this->command?->warn('Production muhit: demo ma’lumotlar seed qilinmadi. Admin: php artisan app:create-admin');
        }
    }
}
