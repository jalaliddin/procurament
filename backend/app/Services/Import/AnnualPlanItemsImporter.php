<?php

namespace App\Services\Import;

use App\Contracts\Importer;
use App\Enums\ExecutionMethod;
use App\Enums\ItemType;
use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\ImportBatch;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Planning\AnnualPlanService;
use App\Support\Excel\Xlsx;
use App\Support\Money;
use App\Support\StandardUnits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class AnnualPlanItemsImporter implements Importer
{
    public const MONTHS = ['yanvar' => 1, 'fevral' => 2, 'mart' => 3, 'aprel' => 4, 'may' => 5, 'iyun' => 6, 'iyul' => 7, 'avgust' => 8, 'sentabr' => 9, 'sentyabr' => 9, 'oktabr' => 10, 'oktyabr' => 10, 'noyabr' => 11, 'dekabr' => 12];

    /** @var array<string, CatalogItem> */
    private array $catalog = [];

    /** @var array<string, int> */
    private array $units = [];

    /** @var array<string, int> */
    private array $categories = [];

    private ?AnnualPlan $plan = null;

    /** Valyuta yozuvlari => ISO kod */
    private const CURRENCIES = ['сум' => 'UZS', 'сўм' => 'UZS', 'so‘m' => 'UZS', 'som' => 'UZS', 'sum' => 'UZS', 'uzs' => 'UZS',
        'доллар' => 'USD', 'долл.' => 'USD', 'usd' => 'USD', '$' => 'USD', 'евро' => 'EUR', 'eur' => 'EUR', '€' => 'EUR', 'рубль' => 'RUB', 'руб.' => 'RUB', 'rub' => 'RUB'];

    public function __construct(
        private readonly AnnualPlanService $plans,
        private readonly ActivityLogger $logger,
    ) {}

    public function type(): string
    {
        return 'annual_plan_items';
    }

    public function targetClass(): string
    {
        return AnnualPlan::class;
    }

    /** @param AnnualPlan $target */
    public function targetLabel(Model $target): string
    {
        return $target->title;
    }

    /**
     * Tizim shabloni (o‘zbekcha) va bo‘limlarning yillik talabnoma shakllari:
     * «Годовые МТР заявки» (TMB, choraklar bilan) va «Годовые заявки по Услугам» (miqdorsiz, taxminiy qiymat).
     */
    public function columns(): array
    {
        return [
            'catalog_code' => ['label' => 'Katalog kodi', 'aliases' => ['Kod', 'Katalog kod', 'Catalog code', 'Код', 'Код 1С']],
            'name' => ['label' => 'Nomi', 'aliases' => ['Nomlanishi', 'Tovar nomi', 'Band nomi', 'Name', 'Наименование МТР', 'Наименование', 'Наименование работ, услуг']],
            'type' => ['label' => 'Turi', 'aliases' => ['Tur', 'Type', 'Тип']],
            'category' => ['label' => 'Kategoriya kodi', 'aliases' => ['Kategoriya', 'Category', 'Категория']],
            'unit' => ['label' => 'O‘lchov birligi', 'aliases' => ['Birlik', 'O‘lchov', 'Unit', 'Ед. Изм.', 'Ед. изм', 'Единица измерения']],
            'specifications' => ['label' => 'Texnik xususiyatlar', 'aliases' => ['Xususiyatlar', 'Texnik tavsif', 'Tavsif', 'Технические данные', 'Технические характеристики']],
            'quantity' => ['label' => 'Miqdor', 'aliases' => ['Miqdori', 'Soni', 'Quantity', 'Заявленное Кол-во', 'Количество']],
            'executed_quantity' => ['label' => 'Tizimdan oldin bajarilgan miqdor', 'aliases' => ['Bajarilgan miqdor', 'Исполненное Кол-во']],
            'currency' => ['label' => 'Valyuta', 'aliases' => ['Вид валюты контракта', 'Вид валюты', 'Валюта']],
            'unit_price' => ['label' => 'Narx', 'aliases' => ['Narxi', 'Birlik narxi', 'Taxminiy narx', 'Price', 'Цена за единицу', 'Цена']],
            'estimated_cost' => ['label' => 'Taxminiy qiymat', 'aliases' => ['Ориентировочная стоимость работ, услуг', 'Ориентировочная стоимость']],
            'executed_cost' => ['label' => 'Tizimdan oldin bajarilgan qiymat', 'aliases' => ['Bajarilgan qiymat', 'Исполненная стоимость работ, услуг', 'Исполненная стоимость']],
            'q1_quantity' => ['label' => 'I chorak miqdori', 'aliases' => ['1-квартал Кол-во', '1 квартал Кол-во', 'I квартал Кол-во']],
            'q2_quantity' => ['label' => 'II chorak miqdori', 'aliases' => ['2-квартал Кол-во', '2 квартал Кол-во', 'II квартал Кол-во']],
            'q3_quantity' => ['label' => 'III chorak miqdori', 'aliases' => ['3-квартал Кол-во', '3 квартал Кол-во', 'III квартал Кол-во']],
            'q4_quantity' => ['label' => 'IV chorak miqdori', 'aliases' => ['4-квартал Кол-во', '4 квартал Кол-во', 'IV квартал Кол-во']],
            'execution_own' => ['label' => 'O‘z kuchi bilan', 'aliases' => ['Собственными силами']],
            'execution_local' => ['label' => 'Mahalliy pudratchilar', 'aliases' => ['Местными подрядчиками']],
            'execution_foreign' => ['label' => 'Xorijiy kompaniyalar', 'aliases' => ['Привлечение иностранных компаний']],
            'object_name' => ['label' => 'Obyekt', 'aliases' => ['На какой объект', 'Объект']],
            'expected_month' => ['label' => 'Kutilayotgan oy', 'aliases' => ['Oy', 'Xarid oyi', 'Muddat', 'Month']],
            'justification' => ['label' => 'Asoslash', 'aliases' => ['Asos', 'Izoh', 'Zarurat', 'Обоснование']],
            'note' => ['label' => 'Qo‘shimcha izoh', 'aliases' => ['Примечание']],
            'contract_number' => ['label' => 'Shartnoma raqami', 'aliases' => ['Контракт номер', 'Номер контракта', 'Номер договора']],
            'year' => ['label' => 'Yil', 'aliases' => ['Год']],
        ];
    }

    public function requiredGroups(): array
    {
        return [['name', 'catalog_code'], ['quantity', 'estimated_cost'], ['unit_price', 'estimated_cost']];
    }

    /** @param AnnualPlan $target */
    public function canImport(User $user, Model $target): bool
    {
        return Gate::forUser($user)->allows('update', $target);
    }

    /** @param AnnualPlan $target */
    public function prepare(Model $target, array $rows): void
    {
        $this->plan = $target;
        $codes = collect($rows)->pluck('catalog_code')->filter()->map(fn ($c) => mb_strtolower((string) $c))->unique()->values();
        $this->catalog = $codes->isEmpty() ? [] : CatalogItem::query()
            ->whereIn('code', $codes->all())
            ->get()
            ->keyBy(fn (CatalogItem $c) => mb_strtolower($c->code))
            ->all();

        $this->units = StandardUnits::lookup();

        $this->categories = [];
        foreach (Category::query()->where('is_active', true)->get() as $category) {
            foreach ([$category->code, $category->name] as $alias) {
                if ($alias) {
                    $this->categories[mb_strtolower($alias)] ??= $category->id;
                }
            }
        }
    }

    public function validateRow(array $values): array
    {
        $errors = [];
        $err = function (string $field, string $message) use (&$errors) {
            $errors[] = ['field' => $field, 'message' => $message];
        };

        // Xizmatlar shakli: miqdor va narx o‘rniga taxminiy qiymat — 1 × xizmat
        $serviceForm = ($values['quantity'] ?? null) === null && ($values['unit_price'] ?? null) === null && ($values['estimated_cost'] ?? null) !== null;

        $data = [
            'catalog_item_id' => null,
            'name' => $values['name'] ?? null,
            'type' => null,
            'category_id' => null,
            'unit_id' => null,
            'specifications' => isset($values['specifications']) ? mb_substr((string) $values['specifications'], 0, 5000) : null,
            'quantity' => null,
            'unit_price' => null,
            'expected_month' => null,
            'justification' => isset($values['justification']) ? mb_substr((string) $values['justification'], 0, 5000) : null,
            'q1_quantity' => null, 'q2_quantity' => null, 'q3_quantity' => null, 'q4_quantity' => null,
            'object_name' => self::text($values['object_name'] ?? null),
            'contract_number' => self::text($values['contract_number'] ?? null),
            'note' => isset($values['note']) ? mb_substr((string) $values['note'], 0, 5000) : null,
            'execution_method' => null,
            'executed_before_quantity' => null,
            'executed_before_amount' => null,
        ];

        // Katalog elementi
        $code = isset($values['catalog_code']) ? (string) $values['catalog_code'] : null;
        $catalog = null;
        if ($code !== null) {
            $catalog = $this->catalog[mb_strtolower($code)] ?? null;
            if (! $catalog || $catalog->trashed()) {
                $err('catalog_code', __('«:code» kodli katalog elementi topilmadi.', ['code' => $code]));
            } elseif (! $catalog->is_active) {
                $err('catalog_code', __('«:code» kodli katalog elementi nofaol.', ['code' => $code]));
                $catalog = null;
            } else {
                $data['catalog_item_id'] = $catalog->id;
                $data['name'] = $catalog->name;
                $data['type'] = $catalog->type->value;
                $data['category_id'] = $catalog->category_id;
                $data['unit_id'] = $catalog->unit_id;
            }
        }

        if (! $catalog) {
            if (! $data['name'] && $code === null) {
                $err('name', __('Nomi yoki katalog kodi to‘ldirilishi shart.'));
            } elseif ($data['name'] && mb_strlen((string) $data['name']) > 500) {
                $err('name', __('Nomi 500 belgidan oshmasligi kerak.'));
            }

            $unit = isset($values['unit']) ? (string) $values['unit'] : ($serviceForm ? 'SRV' : null);
            if ($unit === null) {
                $err('unit', __('Katalogda yo‘q band uchun o‘lchov birligi majburiy.'));
            } elseif (! isset($this->units[StandardUnits::key($unit)])) {
                $err('unit', __('«:unit» o‘lchov birligi topilmadi.', ['unit' => $unit]));
            } else {
                $data['unit_id'] = $this->units[StandardUnits::key($unit)];
            }

            if (isset($values['category'])) {
                $category = $this->categories[mb_strtolower((string) $values['category'])] ?? null;
                $category ? $data['category_id'] = $category : $err('category', __('«:cat» kategoriyasi topilmadi.', ['cat' => $values['category']]));
            }
        }

        // Tur
        if (isset($values['type'])) {
            $type = ItemType::fromLabel((string) $values['type']);
            $type ? $data['type'] = $type->value : $err('type', __('Turi «TMB», «Ish» yoki «Xizmat» bo‘lishi kerak.'));
        }
        $data['type'] ??= $serviceForm ? ItemType::Service->value : ItemType::Goods->value;

        // Miqdor
        if ($serviceForm) {
            $data['quantity'] = Money::normalize('1', Money::QUANTITY_SCALE);
        } else {
            $data['quantity'] = $this->quantity($values['quantity'] ?? null, 'quantity', __('Miqdor'), $err, required: true, positive: true);
        }

        // Narx (xizmatlarda — taxminiy qiymat)
        $priceField = $serviceForm ? 'estimated_cost' : 'unit_price';
        $data['unit_price'] = $this->money($values[$priceField] ?? null, $priceField, $serviceForm ? __('Taxminiy qiymat') : __('Narx'), $err, required: true);

        // Oy: 1–12 yoki oy nomi
        if (isset($values['expected_month'])) {
            $raw = mb_strtolower(trim((string) $values['expected_month']));
            $month = self::MONTHS[$raw] ?? (ctype_digit($raw) ? (int) $raw : (is_numeric($raw) && (float) $raw == (int) $raw ? (int) $raw : null));
            ($month !== null && $month >= 1 && $month <= 12) ? $data['expected_month'] = $month : $err('expected_month', __('Kutilayotgan oy 1–12 oralig‘idagi son yoki oy nomi bo‘lishi kerak.'));
        }

        $this->validateTemplateFields($values, $data, $serviceForm, $err);

        if ($data['quantity'] !== null && $data['unit_price'] !== null) {
            $data['total_amount'] = Money::multiply($data['quantity'], $data['unit_price']);
        }

        return ['data' => $data, 'errors' => $errors];
    }

    /** Talabnoma shaklidagi maydonlar: choraklar, tizimdan oldin bajarilgan, bajarish usuli, valyuta, yil. */
    private function validateTemplateFields(array $values, array &$data, bool $serviceForm, callable $err): void
    {
        // Choraklar: ko‘rsatilsa, yig‘indisi umumiy miqdorga teng bo‘lishi shart
        $quartersValid = true;
        $sum = Money::zero(Money::QUANTITY_SCALE);
        foreach (AnnualPlanItem::QUARTERS as $n => $key) {
            $value = $this->quantity($values[$key] ?? null, $key, __(':n-chorak miqdori', ['n' => $n + 1]), $err);
            $quartersValid = $quartersValid && ($value !== null || ($values[$key] ?? null) === null);
            $data[$key] = $value;
            if ($value !== null) {
                $sum = Money::addQty($sum, $value);
            }
        }
        if ($quartersValid && $data['quantity'] !== null && Money::isPositive($sum) && Money::compare($sum, $data['quantity']) !== 0) {
            $err('q1_quantity', __('Choraklar yig‘indisi (:sum) umumiy miqdorga (:qty) teng emas.', ['sum' => Money::trimQty($sum), 'qty' => Money::trimQty($data['quantity'])]));
        }

        // Tizimdan oldin bajarilgan: TMB — miqdor, xizmat — qiymat
        if ($serviceForm) {
            $data['executed_before_quantity'] = Money::zero(Money::QUANTITY_SCALE);
            $data['executed_before_amount'] = $this->money($values['executed_cost'] ?? null, 'executed_cost', __('Bajarilgan qiymat'), $err) ?? Money::zero();
        } else {
            $data['executed_before_quantity'] = $this->quantity($values['executed_quantity'] ?? null, 'executed_quantity', __('Bajarilgan miqdor'), $err) ?? Money::zero(Money::QUANTITY_SCALE);
        }

        // Bajarish usuli: uchta ustundan faqat bittasi to‘ldiriladi (qiymati 0 bo‘lsa — belgilanmagan)
        $methods = [];
        foreach (['execution_own' => ExecutionMethod::Own, 'execution_local' => ExecutionMethod::Local, 'execution_foreign' => ExecutionMethod::Foreign] as $key => $method) {
            $raw = $values[$key] ?? null;
            $number = SpreadsheetReader::number($raw);
            if ($raw !== null && ($number === null || Money::isPositive($number))) {
                $methods[] = $method;
            }
        }
        if (count($methods) > 1) {
            $err('execution_own', __('Bajarish usulidan faqat bittasini belgilang.'));
        } elseif ($methods) {
            $data['execution_method'] = $methods[0]->value;
        }

        if (isset($values['currency'])) {
            $currency = self::CURRENCIES[mb_strtolower(trim((string) $values['currency']))] ?? null;
            if ($currency === null) {
                $err('currency', __('«:cur» valyutasi noma’lum.', ['cur' => $values['currency']]));
            } elseif ($this->plan && $currency !== $this->plan->currency) {
                $err('currency', __('Qator valyutasi :cur, talabnoma valyutasi esa :plan.', ['cur' => $currency, 'plan' => $this->plan->currency]));
            }
        }

        if (isset($values['year']) && $this->plan) {
            $year = SpreadsheetReader::number($values['year']);
            if ($year === null || (int) $year !== (int) $this->plan->year) {
                $err('year', __('Fayldagi yil (:year) talabnoma yiliga (:plan) mos emas.', ['year' => $values['year'], 'plan' => $this->plan->year]));
            }
        }

        foreach (['object_name' => 500, 'contract_number' => 255] as $field => $max) {
            if ($data[$field] !== null && mb_strlen($data[$field]) > $max) {
                $err($field, __(':max belgidan oshmasligi kerak.', ['max' => $max]));
            }
        }
    }

    /** Miqdor: 0 yoki musbat (positive — faqat musbat), 3 kasr xonagacha. Bo‘sh bo‘lsa null. */
    private function quantity(mixed $raw, string $field, string $label, callable $err, bool $required = false, bool $positive = false): ?string
    {
        if ($raw === null) {
            if ($required) {
                $err($field, __(':label to‘ldirilishi shart.', ['label' => $label]));
            }

            return null;
        }
        $number = SpreadsheetReader::number($raw);
        $message = match (true) {
            $number === null => __(':label son bo‘lishi kerak («:v»).', ['label' => $label, 'v' => $raw]),
            $positive && Money::compare($number, '0') <= 0 => __(':label 0 dan katta bo‘lishi kerak.', ['label' => $label]),
            Money::isNegative($number) => __(':label manfiy bo‘lishi mumkin emas.', ['label' => $label]),
            SpreadsheetReader::decimals($number) > 3 => __(':label ko‘pi bilan 3 kasr xonaga ega bo‘lishi mumkin.', ['label' => $label]),
            Money::compare($number, '999999999999') > 0 => __(':label juda katta.', ['label' => $label]),
            default => null,
        };
        if ($message !== null) {
            $err($field, $message);

            return null;
        }

        return Money::normalize($number, Money::QUANTITY_SCALE);
    }

    /** Narx yoki summa: 0 yoki musbat, 2 kasr xonagacha. Bo‘sh bo‘lsa null. */
    private function money(mixed $raw, string $field, string $label, callable $err, bool $required = false): ?string
    {
        if ($raw === null) {
            if ($required) {
                $err($field, __(':label to‘ldirilishi shart.', ['label' => $label]));
            }

            return null;
        }
        $number = SpreadsheetReader::number($raw);
        $message = match (true) {
            $number === null => __(':label son bo‘lishi kerak («:v»).', ['label' => $label, 'v' => $raw]),
            Money::isNegative($number) => __(':label manfiy bo‘lishi mumkin emas.', ['label' => $label]),
            SpreadsheetReader::decimals($number) > 2 => __(':label ko‘pi bilan 2 kasr xonaga ega bo‘lishi mumkin.', ['label' => $label]),
            Money::compare($number, '9999999999999999') > 0 => __(':label juda katta.', ['label' => $label]),
            default => null,
        };
        if ($message !== null) {
            $err($field, $message);

            return null;
        }

        return Money::normalize($number);
    }

    /** Matnli katak: Excel raqam sifatida saqlagan shartnoma raqami «1947600046» bo‘lib qoladi. */
    private static function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_float($value) && floor($value) === $value) {
            return sprintf('%.0f', $value);
        }

        return trim((string) $value) ?: null;
    }

    public function duplicateKey(array $data): ?string
    {
        if (! empty($data['catalog_item_id'])) {
            return 'c:'.$data['catalog_item_id'];
        }
        if (empty($data['name']) || empty($data['unit_id'])) {
            return null;
        }

        // Bir xil nomli, lekin texnik xususiyatlari farqli bandlar (masalan, turli modeldagi telefonlar) takroriy emas
        $specs = preg_replace('/\s+/u', ' ', mb_strtolower(trim((string) ($data['specifications'] ?? ''))));

        return 'n:'.mb_strtolower(trim((string) $data['name'])).'|'.$data['unit_id'].'|'.md5($specs);
    }

    /** @param AnnualPlan $target */
    public function existingKeys(Model $target): array
    {
        $keys = [];
        AnnualPlanItem::query()->where('annual_plan_id', $target->id)
            ->get(['id', 'line_no', 'catalog_item_id', 'name', 'unit_id', 'specifications'])
            ->each(function (AnnualPlanItem $item) use (&$keys) {
                $key = $this->duplicateKey($item->only(['catalog_item_id', 'name', 'unit_id', 'specifications']));
                if ($key !== null) {
                    $keys[$key] = __('talabnomaning :n-bandi', ['n' => $item->line_no]);
                }
            });

        return $keys;
    }

    public function lockTarget(int $targetId): Model
    {
        return $this->plans->lockEditable(AnnualPlan::query()->findOrFail($targetId));
    }

    /** @param AnnualPlan $target */
    public function importRow(Model $target, array $data, ImportBatch $batch): void
    {
        $this->plans->createItem($target, $data);
    }

    /** @param AnnualPlan $target */
    public function finish(Model $target, ImportBatch $batch, User $user): void
    {
        $this->plans->recalculate($target);
        $this->logger->log('annual_plan.imported', $target, [
            'causer' => $user,
            'properties' => ['import_batch_id' => $batch->id, 'file' => $batch->original_name, 'imported' => $batch->imported_rows, 'skipped' => $batch->skipped_rows],
        ]);
    }

    public function template(): Spreadsheet
    {
        return $this->templateFor('mtr');
    }

    /**
     * Bo‘limlar ishlatadigan shakllar: «mtr» — «Годовые МТР заявки», «services» — «Годовые заявки по Услугам».
     * «Подразделение», «Департамент», «Номер заявки», «Тип заявки» ustunlari ma’lumot uchun, import ularni o‘qimaydi.
     */
    public function templateFor(string $variant): Spreadsheet
    {
        $services = $variant === 'services';
        [$spreadsheet, $sheet] = Xlsx::create($services ? 'Услуги' : 'МТР');

        // [sarlavha, kenglik, format, pastki sarlavhalar (birlashtirilgan guruh uchun)]
        $columns = $services ? [
            ['№', 5], ['Подразделение', 18], ['Департамент', 18], ['Наименование работ, услуг (кроме СМР)', 40], ['Вид валюты', 9],
            ['Ориентировочная стоимость работ, услуг', 18, 'money'], ['Исполненная стоимость работ, услуг', 18, 'money'],
            ['Возможность проведения работ, услуг', 18, 'money', ['Собственными силами', 'Местными подрядчиками', 'Привлечение иностранных компаний']],
            ['Объект', 28], ['Обоснование', 28], ['Примечание', 20], ['Номер заявки', 12], ['Контракт номер', 18], ['Тип заявки', 11], ['Год', 8],
        ] : [
            ['№', 5], ['Подразделение', 18], ['Департамент', 18], ['Наименование МТР', 32], ['Технические данные', 40], ['Ед. Изм.', 8],
            ['Заявленное Кол-во', 11, 'qty'], ['Исполненное Кол-во', 11, 'qty'], ['Вид валюты контракта', 9], ['Цена за единицу', 16, 'money'],
            ['1-квартал', 12, 'qty', ['Кол-во', 'Сумма']], ['2-квартал', 12, 'qty', ['Кол-во', 'Сумма']],
            ['3-квартал', 12, 'qty', ['Кол-во', 'Сумма']], ['4-квартал', 12, 'qty', ['Кол-во', 'Сумма']],
            ['На какой объект', 28], ['Примечание', 20], ['Номер заявки', 12], ['Контракт номер', 18], ['Тип заявки', 11], ['Год', 8],
        ];

        $col = 1;
        foreach ($columns as $column) {
            [$label, $width] = $column;
            $subs = $column[3] ?? [];
            $first = Coordinate::stringFromColumnIndex($col);
            $sheet->setCellValue("{$first}2", $label);
            if ($subs) {
                $last = Coordinate::stringFromColumnIndex($col + count($subs) - 1);
                $sheet->mergeCells("{$first}2:{$last}2");
                foreach ($subs as $i => $sub) {
                    $letter = Coordinate::stringFromColumnIndex($col + $i);
                    $sheet->setCellValue("{$letter}3", $sub);
                    $sheet->getColumnDimension($letter)->setWidth($width);
                    $format = $sub === 'Сумма' || $column[2] === 'money' ? Xlsx::MONEY : Xlsx::QTY;
                    $sheet->getStyle("{$letter}4:{$letter}2000")->getNumberFormat()->setFormatCode($format);
                }
                $col += count($subs);

                continue;
            }
            $sheet->mergeCells("{$first}2:{$first}3");
            $sheet->getColumnDimension($first)->setWidth($width);
            if (isset($column[2])) {
                $sheet->getStyle("{$first}4:{$first}2000")->getNumberFormat()->setFormatCode($column[2] === 'qty' ? Xlsx::QTY : Xlsx::MONEY);
            }
            $col++;
        }
        $lastCol = Coordinate::stringFromColumnIndex($col - 1);
        $sheet->setCellValue('A1', $services ? 'Годовые заявки по Услугам' : 'Годовые МТР заявки');
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        Xlsx::headerStyle($sheet, "A2:{$lastCol}3");
        $sheet->getStyle("A2:{$lastCol}3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension(2)->setRowHeight(42);
        $sheet->freezePane('A4');

        $help = $spreadsheet->createSheet();
        $help->setTitle('Yo‘riqnoma');
        $row = Xlsx::titleRows($help, $services ? [
            'Xizmatlar bo‘yicha yillik talabnomani import qilish',
            '1. Har bir ish yoki xizmat — alohida qator. Majburiy: «Наименование…» va «Ориентировочная стоимость…».',
            '2. Tizimda band «1 × xizmat» bo‘lib yoziladi, narxi — taxminiy qiymat.',
            '3. «Исполненная стоимость» — tizimdan oldin bajarilgan qism: limitdan ayriladi.',
            '4. «Возможность проведения» ustunlaridan faqat bittasini to‘ldiring (summa yoki istalgan belgi).',
            '5. «Год» talabnoma yiliga, «Вид валюты» talabnoma valyutasiga mos bo‘lishi kerak.',
            '6. Yuklangandan keyin preview ko‘rsatiladi: tasdiqlamaguningizcha hech narsa yozilmaydi.',
        ] : [
            'TMB bo‘yicha yillik talabnomani import qilish',
            '1. Har bir tovar — alohida qator. Majburiy: «Наименование МТР», «Ед. Изм.», «Заявленное Кол-во», «Цена за единицу».',
            '2. Choraklar bo‘yicha miqdor ixtiyoriy, lekin to‘ldirilsa yig‘indisi «Заявленное Кол-во»ga teng bo‘lishi shart. «Сумма» ustunlari o‘qilmaydi — tizim o‘zi hisoblaydi.',
            '3. «Исполненное Кол-во» — tizimdan oldin bajarilgan miqdor: limitdan ayriladi.',
            '4. Nomi bir xil, texnik xususiyatlari farqli tovarlar alohida band bo‘ladi.',
            '5. «Год» talabnoma yiliga, «Вид валюты» talabnoma valyutasiga mos bo‘lishi kerak.',
            '6. Yuklangandan keyin preview ko‘rsatiladi: tasdiqlamaguningizcha hech narsa yozilmaydi.',
        ]);
        $row++;
        $units = Unit::query()->where('is_active', true)->orderBy('name')->get()->map(fn (Unit $u) => [
            $u->short_name, $u->name, implode(', ', StandardUnits::UNITS[$u->code]['aliases'] ?? []),
        ]);
        Xlsx::table($help, $row, [['label' => 'Birlik', 'width' => 14], ['label' => 'To‘liq nomi', 'width' => 24], ['label' => 'Faylda shunday yozilishi mumkin', 'width' => 60]], $units);
        $help->getColumnDimension('A')->setWidth(14);

        return $spreadsheet;
    }
}
