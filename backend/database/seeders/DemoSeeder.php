<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * FAQAT DEVELOPMENT UCHUN demo ma’lumotlar. Barcha demo foydalanuvchilar paroli: Demo12345
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo12345';

    /** @var array<string, Organization> */
    private array $orgs = [];

    /** @var array<string, Department> */
    private array $departments = [];

    /** @var array<string, User> */
    public array $users = [];

    public function run(): void
    {
        if (User::query()->where('email', 'admin@procurament.test')->exists()) {
            $this->command?->info('Demo ma’lumotlar allaqachon mavjud — o‘tkazib yuborildi.');

            return;
        }

        $this->seedOrganizations();
        $this->seedUsers();
        $this->call(DemoDataSeeder::class, false, ['users' => $this->users, 'orgs' => $this->orgs, 'departments' => $this->departments]);
    }

    private function seedOrganizations(): void
    {
        $hq = Organization::create(['name' => 'Bosh tashkilot — markaziy apparat', 'short_name' => 'Markaziy apparat', 'code' => 'HQ', 'type' => 'head', 'address' => 'Toshkent sh.']);
        $this->orgs = [
            'hq' => $hq,
            'tashkent' => Organization::create(['parent_id' => $hq->id, 'name' => 'Toshkent mintaqaviy bo‘linmasi', 'short_name' => 'Toshkent MB', 'code' => 'TSH', 'type' => 'subsidiary', 'address' => 'Toshkent sh.']),
            'samarkand' => Organization::create(['parent_id' => $hq->id, 'name' => 'Samarqand mintaqaviy bo‘linmasi', 'short_name' => 'Samarqand MB', 'code' => 'SMQ', 'type' => 'subsidiary', 'address' => 'Samarqand sh.']),
            'ssc' => Organization::create(['parent_id' => $hq->id, 'name' => 'Shared Service Center (SSC)', 'short_name' => 'SSC', 'code' => 'SSC', 'type' => 'ssc', 'address' => 'Toshkent sh.']),
        ];

        $map = [
            'hq' => [['it', 'Axborot texnologiyalari bo‘limi', 'AT'], ['procurement', 'Xaridlar bo‘limi', 'XB'], ['accounting', 'Buxgalteriya', 'BUX'], ['admin', 'Xo‘jalik bo‘limi', 'XO'], ['hr', 'Kadrlar bo‘limi', 'KB']],
            'tashkent' => [['tsh_it', 'Axborot texnologiyalari xizmati', 'AT'], ['tsh_admin', 'Xo‘jalik xizmati', 'XO']],
            'samarkand' => [['smq_it', 'Axborot texnologiyalari xizmati', 'AT'], ['smq_admin', 'Xo‘jalik xizmati', 'XO']],
            'ssc' => [['ssc_proc', 'Markazlashgan xaridlar xizmati', 'MXX'], ['ssc_wh', 'Ombor xo‘jaligi', 'OMB']],
        ];
        foreach ($map as $orgKey => $deps) {
            foreach ($deps as [$key, $name, $code]) {
                $this->departments[$key] = Department::create(['organization_id' => $this->orgs[$orgKey]->id, 'name' => $name, 'code' => $code]);
            }
        }
    }

    private function seedUsers(): void
    {
        $rows = [
            ['admin', 'Tizim administratori', 'admin@procurament.test', 'hq', null, 'super_admin', 'Administrator', false],
            ['management', 'Rahimov Bahodir Akmalovich', 'rahbar@procurament.test', 'hq', null, 'management', 'Boshqaruv raisi o‘rinbosari', true],
            ['procurement', 'Karimova Dilnoza Rustamovna', 'xarid@procurament.test', 'hq', 'procurement', 'procurement_officer', 'Xaridlar bo‘limi bosh mutaxassisi', true],
            ['it_head', 'Toshmatov Jasur Olimovich', 'at.boshliq@procurament.test', 'hq', 'it', 'department_head', 'AT bo‘limi boshlig‘i', false],
            ['it_staff', 'Yusupova Malika Shavkatovna', 'at.xodim@procurament.test', 'hq', 'it', 'department_staff', 'AT bo‘limi yetakchi mutaxassisi', false],
            ['admin_head', 'Nazarov Sardor Ilhomovich', 'xojalik.boshliq@procurament.test', 'hq', 'admin', 'department_head', 'Xo‘jalik bo‘limi boshlig‘i', false],
            ['admin_staff', 'Qosimova Gulnora Erkinovna', 'xojalik.xodim@procurament.test', 'hq', 'admin', 'department_staff', 'Xo‘jalik bo‘limi mutaxassisi', false],
            ['tsh_head', 'Ergashev Anvar Botirovich', 'toshkent.boshliq@procurament.test', 'tashkent', 'tsh_it', 'department_head', 'AT xizmati boshlig‘i', false],
            ['ssc_specialist', 'Aliyev Farrux Komilovich', 'ssc.mutaxassis@procurament.test', 'ssc', 'ssc_proc', 'ssc_specialist', 'Xarid mutaxassisi', false],
            ['ssc_warehouse', 'Qodirov Otabek Nurmatovich', 'ssc.ombor@procurament.test', 'ssc', 'ssc_wh', 'ssc_warehouse_manager', 'Ombor mudiri', false],
            ['auditor', 'Sobirova Nilufar Akramovna', 'auditor@procurament.test', 'hq', null, 'auditor', 'Ichki auditor', false],
        ];
        foreach ($rows as [$key, $name, $email, $org, $dept, $role, $position, $descendants]) {
            $user = User::create([
                'name' => $name, 'email' => $email, 'position' => $position, 'phone' => '+998 90 000 00 00',
                'organization_id' => $this->orgs[$org]->id, 'department_id' => $dept ? $this->departments[$dept]->id : null,
                'include_descendants' => $descendants, 'password' => self::PASSWORD, 'is_active' => true,
            ]);
            $user->assignRole($role);
            $this->users[$key] = $user;
        }
    }
}
