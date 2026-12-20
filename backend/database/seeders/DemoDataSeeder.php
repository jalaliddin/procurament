<?php

namespace Database\Seeders;

use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Department;
use App\Models\Organization;
use App\Models\ProcurementAssignment;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\StockReservation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\ActivityLogger;
use App\Services\Planning\AnnualPlanService;
use App\Services\Procurement\AssignmentService;
use App\Services\Procurement\StageService;
use App\Services\Purchasing\PurchaseRequestService;
use App\Services\Stock\StockService;
use App\Services\Workflow\WorkflowService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * FAQAT DEVELOPMENT UCHUN: katalog, ombor qoldiqlari, yillik talabnomalar va turli holatdagi xarid so‘rovlari.
 *
 * Hamma amal haqiqiy servislar orqali bajariladi (limit, rezerv, workflow, EDO xati, bosqichlar, timeline, audit),
 * shuning uchun demo ma’lumotlar biznes qoidalariga to‘liq mos keladi. Sanalar Carbon::setTestNow() bilan
 * joriy yil ichida orqaga suriladi: dashboard va hisobotlarda yil bo‘yi taqsimlangan ma’lumot ko‘rinadi.
 */
class DemoDataSeeder extends Seeder
{
    private const TZ = 'Asia/Tashkent';

    /** Eng eski demo hodisa necha kun oldin bo‘ladi (yil boshida bo‘lsa — proporsional siqiladi). */
    private const MAX_DAYS_AGO = 345;

    private const PRICES = [
        'monoblock' => '9800000', 'laptop' => '11500000', 'monitor' => '2400000', 'printer' => '3200000',
        'mfp' => '7900000', 'toner' => '390000', 'switch' => '6800000', 'ups' => '1450000',
        'desk' => '1650000', 'chair' => '1250000', 'cabinet' => '2100000', 'paper' => '52000',
        'pens' => '48000', 'cleaning' => '185000', 'aircon' => '5600000', 'license' => '1150000',
        'it_service' => '3500000',
    ];

    private CarbonImmutable $now;

    private float $scale = 1.0;

    private int $year;

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, Unit> */
    private array $units = [];

    /** @var array<string, Category> */
    private array $categories = [];

    /** @var array<string, CatalogItem> */
    private array $items = [];

    /** @var array<string, Warehouse> */
    private array $warehouses = [];

    /** Demo EDO xatlari tartib raqami */
    private int $edoLetterNo = 0;

    public function __construct(
        private readonly AnnualPlanService $plans,
        private readonly PurchaseRequestService $requests,
        private readonly WorkflowService $workflow,
        private readonly StockService $stock,
        private readonly AssignmentService $assignments,
        private readonly StageService $stages,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, User>  $users
     * @param  array<string, Organization>  $orgs
     * @param  array<string, Department>  $departments
     */
    public function run(array $users = [], array $orgs = [], array $departments = []): void
    {
        if ($users === [] || $orgs === [] || $departments === []) {
            $this->command?->warn('DemoDataSeeder faqat DemoSeeder orqali chaqiriladi.');

            return;
        }
        $this->users = $users;
        $previousTestNow = Carbon::getTestNow();
        $this->now = CarbonImmutable::now(self::TZ);
        $this->year = $this->now->year;
        $elapsed = (int) floor($this->now->startOfYear()->diffInDays($this->now));
        $this->scale = min(1.0, max(0.0, ($elapsed - 1) / self::MAX_DAYS_AGO));

        try {
            $this->seedMasterData();
            $this->seedOpeningStock($orgs);
            [$itPlan, $adminPlan] = $this->seedPlans($departments);
            $this->seedRequests($itPlan, $adminPlan);
        } finally {
            Carbon::setTestNow($previousTestNow);
        }
    }

    // ---------------------------------------------------------------- Ma’lumotnomalar

    private function seedMasterData(): void
    {
        $this->at(self::MAX_DAYS_AGO, '09:00');

        foreach ([
            ['PCS', 'dona', 'dona'], ['SET', 'komplekt', 'kompl.'], ['PACK', 'pachka', 'pachka'], ['BOX', 'quti', 'quti'],
            ['MONTH', 'oy', 'oy'], ['LIC', 'litsenziya', 'lits.'], ['SRV', 'xizmat', 'xizmat'], ['MTR', 'metr', 'm'],
        ] as [$code, $name, $short]) {
            $this->units[$code] = Unit::query()->firstOrCreate(['code' => $code], ['name' => $name, 'short_name' => $short, 'is_active' => true]);
        }

        foreach ([
            'IT' => ['Kompyuter texnikasi', null],
            'IT-PC' => ['Kompyuterlar va monitorlar', 'IT'],
            'IT-PRN' => ['Printerlar va sarf materiallari', 'IT'],
            'IT-NET' => ['Tarmoq va quvvat uskunalari', 'IT'],
            'MEB' => ['Ofis mebeli', null],
            'KAN' => ['Kanselyariya tovarlari', null],
            'XOJ' => ['Xo‘jalik tovarlari va jihozlari', null],
            'DT' => ['Dasturiy ta’minot', null],
            'XIZ' => ['Xizmatlar va ishlar', null],
        ] as $code => [$name, $parent]) {
            $this->categories[$code] = Category::query()->firstOrCreate(['code' => $code], [
                'name' => $name, 'parent_id' => $parent ? $this->categories[$parent]->id : null, 'is_active' => true,
            ]);
        }

        $catalog = [
            'monoblock' => ['KT-0001', 'Monoblok 23,8"', 'goods', 'IT-PC', 'PCS', ['Protsessor' => 'Intel Core i5 (12-avlod yoki yuqori)', 'Operativ xotira' => '16 GB', 'Disk' => '512 GB SSD', 'Ekran' => '23,8" IPS, 1920×1080']],
            'laptop' => ['KT-0002', 'Noutbuk 15,6"', 'goods', 'IT-PC', 'PCS', ['Protsessor' => 'Intel Core i5 / AMD Ryzen 5', 'Operativ xotira' => '16 GB', 'Disk' => '512 GB SSD', 'Kafolat' => 'kamida 12 oy']],
            'monitor' => ['KT-0003', 'Monitor 27"', 'goods', 'IT-PC', 'PCS', ['Matritsa' => 'IPS', 'Ruxsat' => '2560×1440', 'Ulanish' => 'HDMI, DisplayPort']],
            'printer' => ['KT-0010', 'Lazerli printer A4 (oq-qora)', 'goods', 'IT-PRN', 'PCS', ['Tezlik' => '35 bet/daqiqa', 'Dupleks' => 'avtomatik', 'Tarmoq' => 'Ethernet']],
            'mfp' => ['KT-0011', 'Rangli lazerli MFU A4', 'goods', 'IT-PRN', 'PCS', ['Funksiyalar' => 'chop etish, nusxa, skaner', 'Tezlik' => '28 bet/daqiqa', 'Tarmoq' => 'Ethernet, Wi-Fi']],
            'toner' => ['KT-0012', 'Printer kartriji (tonerli)', 'goods', 'IT-PRN', 'PCS', ['Resurs' => 'kamida 3000 bet', 'Moslik' => 'KT-0010 printeri']],
            'switch' => ['KT-0020', 'Kommutator 24 port (PoE)', 'goods', 'IT-NET', 'PCS', ['Portlar' => '24 × 1 Gbit/s PoE+, 4 × SFP', 'Boshqaruv' => 'L2, web/CLI']],
            'ups' => ['KT-0021', 'Uzluksiz quvvat manbai 1500 VA', 'goods', 'IT-NET', 'PCS', ['Quvvat' => '1500 VA / 900 W', 'Turi' => 'line-interactive']],
            'desk' => ['MB-0001', 'Ofis stoli 140×70 sm', 'goods', 'MEB', 'PCS', ['Material' => 'LDSP 25 mm', 'Rangi' => 'yong‘oq']],
            'chair' => ['MB-0002', 'Ofis kreslosi', 'goods', 'MEB', 'PCS', ['Mexanizm' => 'tebranish, balandligi sozlanadi', 'Qoplama' => 'to‘r mato']],
            'cabinet' => ['MB-0003', 'Hujjatlar shkafi', 'goods', 'MEB', 'PCS', ['O‘lcham' => '80×40×200 sm', 'Eshik' => 'qulfli']],
            'paper' => ['KN-0001', 'A4 qog‘oz, 80 g/m² (500 varaq)', 'goods', 'KAN', 'PACK', ['Oqlik' => 'kamida 146% CIE']],
            'pens' => ['KN-0002', 'Sharikli ruchka, ko‘k (50 dona)', 'goods', 'KAN', 'BOX', []],
            'cleaning' => ['XJ-0001', 'Tozalash vositalari to‘plami', 'goods', 'XOJ', 'SET', ['Tarkibi' => 'pol, oyna va sirt yuvish vositalari']],
            'aircon' => ['XJ-0002', 'Konditsioner 12000 BTU (inverter)', 'goods', 'XOJ', 'PCS', ['Quvvat' => '12000 BTU', 'Rejim' => 'sovutish/isitish']],
            'license' => ['DT-0001', 'Ofis dasturlari litsenziyasi (1 yil)', 'service', 'DT', 'LIC', ['Muddat' => '12 oy', 'Foydalanuvchilar' => '1 ta']],
            'it_service' => ['XZ-0001', 'Kompyuter texnikasiga texnik xizmat ko‘rsatish', 'service', 'XIZ', 'MONTH', ['Qamrov' => 'profilaktika, ta’mirlash, ehtiyot qismlarni almashtirish']],
        ];
        foreach ($catalog as $key => [$code, $name, $type, $category, $unit, $specs]) {
            $this->items[$key] = CatalogItem::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'type' => $type,
                'category_id' => $this->categories[$category]->id,
                'unit_id' => $this->units[$unit]->id,
                'specifications' => array_map(fn ($n, $v) => ['name' => $n, 'value' => $v], array_keys($specs), array_values($specs)),
                'is_active' => true,
                'created_by' => $this->users['admin']->id,
            ]);
        }
    }

    // ---------------------------------------------------------------- Ombor

    /** @param array<string, Organization> $orgs */
    private function seedOpeningStock(array $orgs): void
    {
        $this->at(self::MAX_DAYS_AGO, '10:00');
        $keeper = $this->users['ssc_warehouse'];
        $this->warehouses['central'] = Warehouse::create([
            'organization_id' => $orgs['ssc']->id, 'name' => 'SSC markaziy ombori', 'code' => 'SSC-01',
            'address' => 'Toshkent sh.', 'manager_id' => $keeper->id, 'is_active' => true,
        ]);
        $this->warehouses['samarkand'] = Warehouse::create([
            'organization_id' => $orgs['samarkand']->id, 'name' => 'Samarqand MB ombori', 'code' => 'SMQ-01',
            'address' => 'Samarqand sh.', 'is_active' => true,
        ]);

        $opening = [
            'central' => [['monoblock', 2, '9650000'], ['monitor', 6, '2350000'], ['toner', 25, '380000'], ['ups', 3, '1420000'], ['paper', 120, '51000'], ['pens', 15, '47000'], ['desk', 2, '1600000'], ['chair', 4, '1200000']],
            'samarkand' => [['paper', 30, '50000'], ['cleaning', 10, '180000'], ['printer', 1, '3150000']],
        ];
        foreach ($opening as $warehouse => $rows) {
            foreach ($rows as [$key, $qty, $price]) {
                $this->stock->initial($this->warehouses[$warehouse], $this->items[$key], (string) $qty, $price, $keeper, ['comment' => 'Boshlang‘ich qoldiq (demo)']);
            }
        }
    }

    /** Oddiy kirim/chiqim harakatlari (rezervsiz). */
    private function seedStockMovements(): void
    {
        $keeper = $this->users['ssc_warehouse'];
        $central = $this->warehouses['central'];

        $this->at(60, '11:00');
        $this->stock->receipt($central, $this->items['toner'], '20', '395000', $keeper, ['document_number' => 'YuX-0412', 'comment' => 'Yetkazib beruvchidan kirim (demo)']);
        $this->at(45, '10:15');
        $this->stock->issue($central, $this->items['paper'], '10', $keeper, ['comment' => 'Kadrlar bo‘limi ehtiyoji uchun berildi (demo)']);
        $this->at(41, '14:20');
        $this->stock->receipt($central, $this->items['paper'], '100', '54000', $keeper, ['document_number' => 'YuX-0587', 'comment' => 'Yetkazib beruvchidan kirim (demo)']);
    }

    // ---------------------------------------------------------------- Yillik talabnomalar

    /**
     * @param  array<string, Department>  $departments
     * @return array{0: AnnualPlan, 1: AnnualPlan}
     */
    private function seedPlans(array $departments): array
    {
        // AT bo‘limi — mas’ul xodim kiritadi, bo‘lim boshlig‘i tasdiqlaydi
        $this->at(340, '09:40');
        $it = $this->createPlan($departments['it'], 'it_staff', [
            ['monoblock', 12, 2, 'Eskirgan kompyuterlarni almashtirish'], ['laptop', 6, 3, 'Xizmat safarlari va masofaviy ish uchun'],
            ['monitor', 14, 2, 'Ikkinchi monitor bilan ishlovchi xodimlar uchun'], ['printer', 4, 4, null], ['mfp', 2, 5, null],
            ['switch', 3, 3, 'Tarmoqni PoE kameralar uchun kengaytirish'], ['ups', 10, 3, null], ['toner', 60, 1, 'Yil davomida sarf materiallari'],
            ['it_service', 12, 1, 'Yillik texnik xizmat shartnomasi'], ['license', 30, 2, null],
        ]);
        $this->plans->addItem($it, [
            'name' => 'Server xonasi sovutish tizimini ta’mirlash', 'type' => 'work',
            'category_id' => $this->categories['XIZ']->id, 'unit_id' => $this->units['SRV']->id,
            'quantity' => '1', 'unit_price' => '18000000', 'expected_month' => 6,
            'justification' => 'Sovutish tizimi eskirgan, yozgi davrda serverlar qizib ketish xavfi bor',
        ], $this->users['it_staff']);
        $this->at(339, '15:10');
        $this->planAction($it, 'submit', 'it_staff');
        $this->at(337, '11:25');
        $this->planAction($it, 'approve', 'it_head');

        // Xo‘jalik bo‘limi
        $this->at(338, '10:05');
        $admin = $this->createPlan($departments['admin'], 'admin_staff', [
            ['desk', 10, 3, 'Yangi ish o‘rinlari uchun'], ['chair', 12, 3, null], ['cabinet', 6, 4, 'Arxiv hujjatlarini saqlash uchun'],
            ['paper', 400, 1, null], ['pens', 40, 1, null], ['cleaning', 24, 1, null], ['aircon', 4, 5, 'Yozgi mavsumga tayyorgarlik'],
        ]);
        $this->at(337, '16:40');
        $this->planAction($admin, 'submit', 'admin_staff');
        $this->at(336, '09:50');
        $this->planAction($admin, 'approve', 'admin_head');

        // Toshkent MB — tasdiq kutilmoqda (bo‘lim boshlig‘ining tasdiqlash ro‘yxatida ko‘rinadi)
        $this->at(12, '10:30');
        $tashkent = $this->createPlan($departments['tsh_it'], 'tsh_head', [
            ['laptop', 4, 2, null], ['monitor', 4, 2, null], ['printer', 2, 3, null], ['toner', 20, 1, null],
        ]);
        $this->at(9, '12:00');
        $this->planAction($tashkent, 'submit', 'tsh_head');

        return [$it->fresh(), $admin->fresh()];
    }

    /** @param array<int, array{0: string, 1: int, 2: int, 3: ?string}> $rows [katalog kaliti, miqdor, oy, asoslash] */
    private function createPlan(Department $department, string $userKey, array $rows): AnnualPlan
    {
        $user = $this->users[$userKey];
        $plan = $this->plans->create($user, ['department_id' => $department->id, 'year' => $this->year]);
        foreach ($rows as [$key, $qty, $month, $justification]) {
            $this->plans->addItem($plan, [
                'catalog_item_id' => $this->items[$key]->id,
                'quantity' => (string) $qty,
                'unit_price' => self::PRICES[$key],
                'expected_month' => $month,
                'justification' => $justification,
            ], $user);
        }

        return $plan;
    }

    private function planAction(AnnualPlan $plan, string $action, string $userKey): void
    {
        $this->workflow->transition($plan->fresh(), $action, $this->users[$userKey]);
    }

    // ---------------------------------------------------------------- Xarid so‘rovlari

    private function seedRequests(AnnualPlan $it, AnnualPlan $admin): void
    {
        // 1. Yakunlangan (muddatdan kech): ombordagi monoblok va UPS rezerv qilinib berildi, qolgani SSC orqali xarid qilindi
        $this->at(300, '09:20');
        $r = $this->newRequest($it, 'it_staff', 'Yangi xodimlar uchun monobloklar', 'AT bo‘limiga 5 nafar yangi xodim qabul qilindi — ish o‘rinlarini jihozlash zarur.', [
            ['monoblock', 5, ['central', 2]], ['ups', 5, ['central', 3]],
        ]);
        $this->flow($r, [
            [300, '09:45', 'submit', 'it_staff'],
            [299, '11:10', 'approve', 'it_head'],
            [297, '10:00', 'approve', 'procurement'],
            [295, '14:30', 'send_to_ssc', 'it_head'],
        ]);
        $this->comment($r, 'procurement', 297, '09:55', 'Omborda 2 dona monoblok va 3 dona UPS bor — rezerv qilingan, qolgan qismi SSC orqali xarid qilinadi.');
        $this->issueReserved($r, 294);
        $a = $this->accept($r, 294, 'Topshiriq qabul qilindi.');
        $this->progressStages($a, [
            ['completed', 293, null], ['completed', 292, null], ['completed', 287, 'Texnik topshiriq tayyorlandi'],
            ['completed', 284, null], ['completed', 277, '3 ta tijorat taklifi olindi'], ['completed', 273, null],
            ['completed', 270, 'Eng past narx taklif qilgan yetkazib beruvchi tanlandi'], ['completed', 265, null],
            ['completed', 263, 'Shartnoma imzolandi (demo)'], ['completed', 250, null],
            ['completed', 244, 'Tovarlar to‘liq qabul qilindi'], ['completed', 240, null],
        ]);
        $this->complete($a, 238, 'Xarid yakunlandi, tovarlar bo‘limga topshirildi.');

        // 2. Yakunlangan (Xo‘jalik): kreslolar to‘liq ombordan, stollar qisman; bitta bosqich o‘tkazib yuborilgan
        $this->at(250, '10:10');
        $r = $this->newRequest($admin, 'admin_staff', 'Yangi ish o‘rinlari uchun mebel', 'Ikkinchi qavatdagi xona ta’mirdan chiqdi — 4 ta ish o‘rni jihozlanadi.', [
            ['desk', 4, ['central', 2]], ['chair', 4, ['central', 4]], ['cabinet', 2],
        ]);
        $this->flow($r, [
            [250, '10:30', 'submit', 'admin_staff'],
            [249, '09:15', 'approve', 'admin_head'],
            [247, '11:40', 'approve', 'procurement'],
            [245, '16:00', 'send_to_ssc', 'admin_head'],
        ]);
        $this->issueReserved($r, 244);
        $a = $this->accept($r, 244, null);
        // Muddat: SSCga yuborilgan kun (245 kun oldin) + 30 kun = 215 kun oldin → 217 kun oldin yakunlanadi (o‘z vaqtida)
        $this->progressStages($a, [
            ['completed', 243, null], ['completed', 242, null], ['completed', 239, null],
            ['skipped', 239, 'To‘g‘ridan-to‘g‘ri shartnoma — alohida tanlov o‘tkazilmadi'],
            ['completed', 235, null], ['completed', 232, null], ['completed', 230, null], ['completed', 228, null],
            ['completed', 227, null], ['completed', 222, null], ['completed', 219, null], ['completed', 218, null],
        ]);
        $this->complete($a, 217, null);

        // 3. Rad etilgan (katalogda yo‘q ish turi)
        $this->at(200, '11:00');
        $r = $this->newRequest($it, 'it_staff', 'Server xonasi sovutish tizimini ta’mirlash', 'Yozgi mavsumdan oldin sovutish tizimini ta’mirlash kerak.', [
            ['cooling', 1],
        ]);
        $this->flow($r, [
            [200, '11:20', 'submit', 'it_staff'],
            [199, '10:00', 'approve', 'it_head'],
            [197, '15:30', 'reject', 'procurement', 'Ta’mirlash ishlari bino balansida turuvchi tashkilot hisobidan bajariladi — xarid talab etilmaydi.'],
        ]);

        // 4. Bekor qilingan qoralama
        $this->at(150, '14:00');
        $r = $this->newRequest($admin, 'admin_staff', 'Konditsionerlar', 'Yozgi mavsum uchun.', [['aircon', 2]]);
        $this->flow($r, [[149, '09:30', 'cancel', 'admin_staff']]);

        // 5. SSC’da, muddati o‘tgan (kechikayotgan topshiriq)
        $this->at(80, '09:10');
        $r = $this->newRequest($it, 'it_staff', 'Tarmoq uskunalarini yangilash', 'Videokuzatuv kameralarini ulash uchun PoE kommutatorlar va UPS kerak.', [
            ['switch', 2], ['ups', 3],
        ]);
        $this->flow($r, [
            [80, '09:30', 'submit', 'it_staff'],
            [79, '10:20', 'approve', 'it_head'],
            [77, '14:00', 'approve', 'procurement'],
            [75, '11:30', 'send_to_ssc', 'it_head'],
        ]);
        $a = $this->accept($r, 74, null);
        $this->progressStages($a, [
            ['completed', 73, null], ['completed', 72, null], ['completed', 66, null], ['completed', 61, null],
            ['in_progress', 57, 'Ikki yetkazib beruvchidan taklif olindi, uchinchisi kutilmoqda'],
        ]);
        $this->comment($r, 'ssc_specialist', 40, '16:10', 'Yetkazib beruvchilardan biri narxni qayta ko‘rib chiqmoqda — muddat uzayishi mumkin.');

        // Oddiy ombor harakatlari (keyingi rezervlardan oldin, sanalar tartibi saqlanadi)
        $this->seedStockMovements();

        // 6. SSC’da, topshiriq muddati yaqinlashgan: qog‘oz va ruchkaning bir qismi ombordan
        $this->at(35, '10:00');
        $r = $this->newRequest($admin, 'admin_staff', 'Kanselyariya tovarlari (IV chorak)', 'Choraklik ehtiyoj.', [
            ['paper', 150, ['central', 100]], ['pens', 20, ['central', 15]],
        ]);
        $this->flow($r, [
            [35, '10:20', 'submit', 'admin_staff'],
            [34, '09:40', 'approve', 'admin_head'],
            [33, '15:00', 'approve', 'procurement'],
            [29, '10:30', 'send_to_ssc', 'admin_head'],
        ]);
        $this->issueReserved($r, 28);
        $a = $this->accept($r, 28, null);
        $this->progressStages($a, [
            ['completed', 27, null], ['completed', 26, null], ['completed', 22, null], ['completed', 20, null],
            ['completed', 13, null], ['completed', 10, null], ['completed', 8, null], ['completed', 3, null],
            ['completed', 2, 'Shartnoma imzolandi (demo)'], ['in_progress', 2, 'Yetkazib berish kutilmoqda'],
        ]);

        // 7. SSC’da, o‘z vaqtida: kartrijlar ombordan, printerlar xarid qilinadi
        $this->at(15, '09:00');
        $r = $this->newRequest($it, 'it_staff', 'Printerlar va kartrijlar', 'Ikkita printer ishdan chiqdi, kartrij zaxirasi tugagan.', [
            ['printer', 2], ['toner', 20, ['central', 20]],
        ]);
        $this->flow($r, [
            [15, '09:20', 'submit', 'it_staff'],
            [14, '10:45', 'approve', 'it_head'],
            [13, '11:00', 'approve', 'procurement'],
            [11, '15:20', 'send_to_ssc', 'it_head'],
        ]);
        $this->issueReserved($r, 10);
        $a = $this->accept($r, 10, null);
        $this->progressStages($a, [
            ['completed', 9, null], ['completed', 8, null], ['completed', 4, null], ['completed', 2, null],
            ['in_progress', 2, 'Tijorat takliflari so‘ralgan'],
        ]);

        // 8. SSC’ga yuborilgan, hali qabul qilinmagan («kerak bo‘lgan sana» muddatni qisqartiradi)
        $this->at(8, '09:30');
        $r = $this->newRequest($it, 'it_staff', 'Xizmat safarlari uchun noutbuklar', 'Hududiy bo‘linmalarga chiqadigan mutaxassislar uchun.', [
            ['laptop', 3],
        ], $this->now->addDays(12)->toDateString());
        $this->flow($r, [
            [8, '09:50', 'submit', 'it_staff'],
            [7, '11:30', 'approve', 'it_head'],
            [6, '10:10', 'approve', 'procurement'],
            [4, '14:45', 'send_to_ssc', 'it_head'],
        ]);

        // 9. Qaytarilgan: omborda monitor bor — avval rezerv qilish so‘ralgan
        $this->at(6, '11:00');
        $r = $this->newRequest($it, 'it_staff', 'Qo‘shimcha monitorlar', 'Dasturchilar uchun ikkinchi monitor.', [['monitor', 4]]);
        $this->flow($r, [
            [6, '11:15', 'submit', 'it_staff'],
            [5, '09:40', 'return', 'it_head', 'Omborda 6 dona monitor bor — avval ombordan rezerv qiling, keyin qayta yuboring.'],
        ]);

        // 10. Xaridlar bo‘limi kelishgan — bo‘lim boshlig‘i EDO xatini ilova qilib SSCga yuborishi kutilmoqda
        $this->at(5, '10:00');
        $r = $this->newRequest($it, 'it_staff', 'Texnik xizmat ko‘rsatish (II yarim yil)', 'Yillik texnik xizmat shartnomasining ikkinchi yarmi.', [['it_service', 6]]);
        $this->flow($r, [
            [5, '10:20', 'submit', 'it_staff'],
            [4, '09:30', 'approve', 'it_head'],
            [3, '16:00', 'approve', 'procurement'],
        ]);
        $this->comment($r, 'procurement', 3, '15:55', 'Narxlar o‘tgan yilgi shartnoma asosida tekshirildi.');

        // 11. Xaridlar bo‘limi ko‘rib chiqmoqda
        $this->at(3, '09:00');
        $r = $this->newRequest($it, 'it_staff', 'Ofis dasturlari litsenziyalari', 'Yangi kompyuterlar uchun litsenziyalar.', [['license', 12]]);
        $this->flow($r, [
            [3, '09:15', 'submit', 'it_staff'],
            [2, '14:00', 'approve', 'it_head'],
        ]);

        // 12. Qoralama
        $this->at(2, '16:30');
        $this->newRequest($it, 'it_staff', 'Monitorlar (keyingi chorak)', 'Rejalashtirilmoqda.', [['monitor', 2]]);

        // 13. Bo‘lim boshlig‘i tasdig‘ida
        $this->at(1, '10:00');
        $r = $this->newRequest($it, 'it_staff', 'Rangli MFU', 'Taqdimot materiallarini chop etish uchun.', [['mfp', 1]]);
        $this->flow($r, [[1, '10:10', 'submit', 'it_staff']]);
    }

    /**
     * @param  array<int, array{0: string, 1: int, 2?: array{0: string, 1: int}}>  $lines  [katalog kaliti yoki 'cooling', miqdor, ?[ombor, rezerv miqdori]]
     */
    private function newRequest(AnnualPlan $plan, string $userKey, string $title, string $justification, array $lines, ?string $neededBy = null): PurchaseRequest
    {
        $user = $this->users[$userKey];
        $request = $this->requests->create($user, [
            'annual_plan_id' => $plan->id,
            'title' => $title,
            'justification' => $justification,
            'needed_by' => $neededBy,
            'items' => array_map(fn ($line) => [
                'annual_plan_item_id' => $this->planItem($plan, $line[0])->id,
                'quantity' => (string) $line[1],
            ], $lines),
        ]);

        $items = PurchaseRequestItem::query()->where('purchase_request_id', $request->id)->orderBy('id')->get()->values();
        foreach (array_values($lines) as $i => $line) {
            $this->requests->stockCheck($items[$i]);
            if (isset($line[2])) {
                [$warehouse, $qty] = $line[2];
                $this->requests->reserve($items[$i]->fresh(), $this->warehouses[$warehouse], (string) $qty, true, $user);
            }
        }

        return $request->fresh();
    }

    private function planItem(AnnualPlan $plan, string $key): AnnualPlanItem
    {
        $query = AnnualPlanItem::query()->where('annual_plan_id', $plan->id);

        return ($key === 'cooling' ? $query->whereNull('catalog_item_id') : $query->where('catalog_item_id', $this->items[$key]->id))->firstOrFail();
    }

    /** @param array<int, array{0: int, 1: string, 2: string, 3: string, 4?: string}> $steps [kun oldin, vaqt, amal, foydalanuvchi, ?izoh] */
    private function flow(PurchaseRequest $request, array $steps): void
    {
        foreach ($steps as $step) {
            [$daysAgo, $time, $action, $userKey] = $step;
            $this->at($daysAgo, $time);
            $input = isset($step[4]) ? ['comment' => $step[4]] : [];
            if ($action === 'send_to_ssc') {
                $this->sendToSsc($request, $this->users[$userKey], $input);

                continue;
            }
            $this->workflow->transition($request->fresh(), $action, $this->users[$userKey], $input);
        }
    }

    /** Bo‘lim boshlig‘i EDO xatini (demo PDF) ilova qilib so‘rovni SSCga yuboradi; xat sanasi — shu qadam sanasi. */
    private function sendToSsc(PurchaseRequest $request, User $head, array $input): void
    {
        $number = '01-12/'.(++$this->edoLetterNo);
        $date = CarbonImmutable::now(self::TZ)->toDateString();
        $pdf = Pdf::setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false])
            ->loadHTML('<h3>EDO xati № '.e($number).' ('.$date.')</h3><p>'.e($request->title).'</p><p><i>Demo hujjat</i></p>')
            ->output();
        $tmp = tempnam(sys_get_temp_dir(), 'edo');
        file_put_contents($tmp, $pdf);

        try {
            $this->workflow->transition($request->fresh(), 'send_to_ssc', $head, $input + [
                'edo_files' => [new UploadedFile($tmp, 'EDO-xat.pdf', 'application/pdf', null, true)],
                'letter_number' => $number,
                'letter_date' => $date,
            ]);
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    private function comment(PurchaseRequest $request, string $userKey, int $daysAgo, string $time, string $body): void
    {
        $this->at($daysAgo, $time);
        $comment = Comment::create([
            'commentable_type' => $request->getMorphClass(),
            'commentable_id' => $request->id,
            'user_id' => $this->users[$userKey]->id,
            'body' => $body,
        ]);
        $this->logger->log('comment.created', $comment, ['context' => $request, 'causer' => $this->users[$userKey], 'properties' => ['body' => $body]]);
    }

    private function issueReserved(PurchaseRequest $request, int $daysAgo): void
    {
        $this->at($daysAgo, '15:30');
        $reservations = StockReservation::query()
            ->whereIn('purchase_request_item_id', PurchaseRequestItem::query()->where('purchase_request_id', $request->id)->select('id'))
            ->where('status', 'active')
            ->orderBy('id')
            ->get();
        foreach ($reservations as $reservation) {
            $this->stock->issueReserved($reservation, null, $this->users['ssc_warehouse'], 'So‘rov bo‘yicha bo‘limga berildi (demo)');
        }
    }

    private function accept(PurchaseRequest $request, int $daysAgo, ?string $comment): ProcurementAssignment
    {
        $this->at($daysAgo, '16:30');
        $specialist = $this->users['ssc_specialist'];
        $assignment = ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail();

        return $this->assignments->accept($assignment, $specialist->id, $comment, $specialist);
    }

    /** @param array<int, array{0: string, 1: int, 2: ?string}> $updates bosqichlar tartibida: [holat, kun oldin, ?izoh] */
    private function progressStages(ProcurementAssignment $assignment, array $updates): void
    {
        $stages = $assignment->stages()->get()->values();
        $specialist = $this->users['ssc_specialist'];
        $previousEnd = null;
        foreach ($updates as $i => [$status, $daysAgo, $comment]) {
            $this->at($daysAgo, CarbonImmutable::createFromTime(9)->addMinutes(20 * $i)->format('H:i'));
            $data = ['status' => $status, 'comment' => $comment];
            if ($status === 'completed' && $previousEnd) {
                $data['started_at'] = $previousEnd;
            }
            $this->stages->update($stages[$i], $data, $specialist);
            if ($status === 'completed') {
                $previousEnd = CarbonImmutable::now(self::TZ)->toDateString();
            }
        }
    }

    private function complete(ProcurementAssignment $assignment, int $daysAgo, ?string $comment): void
    {
        $this->at($daysAgo, '17:00');
        $this->assignments->complete($assignment->fresh(), $comment, $this->users['ssc_specialist']);
    }

    /** Vaqtni «N kun oldin, HH:MM (Toshkent)» ga suradi; yil boshida N proporsional qisqaradi, kelajakka chiqmaydi. */
    private function at(int $daysAgo, string $time): void
    {
        $moment = $this->now->subDays((int) round($daysAgo * $this->scale))->setTimeFromTimeString($time);
        if ($moment->greaterThan($this->now)) {
            $moment = $this->now->subMinute();
        }
        Carbon::setTestNow($moment->utc());
    }
}
