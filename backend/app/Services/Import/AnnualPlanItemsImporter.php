<?php

namespace App\Services\Import;

use App\Contracts\Importer;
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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class AnnualPlanItemsImporter implements Importer
{
    public const MONTHS = ['yanvar' => 1, 'fevral' => 2, 'mart' => 3, 'aprel' => 4, 'may' => 5, 'iyun' => 6, 'iyul' => 7, 'avgust' => 8, 'sentabr' => 9, 'sentyabr' => 9, 'oktabr' => 10, 'oktyabr' => 10, 'noyabr' => 11, 'dekabr' => 12];

    /** @var array<string, CatalogItem> */
    private array $catalog = [];

    /** @var array<string, int> */
    private array $units = [];

    /** @var array<string, int> */
    private array $categories = [];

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

    public function columns(): array
    {
        return [
            'catalog_code' => ['label' => 'Katalog kodi', 'aliases' => ['Kod', 'Katalog kod', 'Catalog code']],
            'name' => ['label' => 'Nomi', 'aliases' => ['Nomlanishi', 'Tovar nomi', 'Band nomi', 'Name']],
            'type' => ['label' => 'Turi', 'aliases' => ['Tur', 'Type']],
            'category' => ['label' => 'Kategoriya kodi', 'aliases' => ['Kategoriya', 'Category']],
            'unit' => ['label' => 'O‘lchov birligi', 'aliases' => ['Birlik', 'O‘lchov', 'Unit']],
            'specifications' => ['label' => 'Texnik xususiyatlar', 'aliases' => ['Xususiyatlar', 'Texnik tavsif', 'Tavsif']],
            'quantity' => ['label' => 'Miqdor', 'aliases' => ['Miqdori', 'Soni', 'Quantity']],
            'unit_price' => ['label' => 'Narx', 'aliases' => ['Narxi', 'Birlik narxi', 'Taxminiy narx', 'Price']],
            'expected_month' => ['label' => 'Kutilayotgan oy', 'aliases' => ['Oy', 'Xarid oyi', 'Muddat', 'Month']],
            'justification' => ['label' => 'Asoslash', 'aliases' => ['Asos', 'Izoh', 'Zarurat']],
        ];
    }

    public function requiredGroups(): array
    {
        return [['name', 'catalog_code'], ['quantity'], ['unit_price']];
    }

    /** @param AnnualPlan $target */
    public function canImport(User $user, Model $target): bool
    {
        return Gate::forUser($user)->allows('update', $target);
    }

    public function prepare(Model $target, array $rows): void
    {
        $codes = collect($rows)->pluck('catalog_code')->filter()->map(fn ($c) => mb_strtolower((string) $c))->unique()->values();
        $this->catalog = $codes->isEmpty() ? [] : CatalogItem::query()
            ->whereIn('code', $codes->all())
            ->get()
            ->keyBy(fn (CatalogItem $c) => mb_strtolower($c->code))
            ->all();

        $this->units = [];
        foreach (Unit::query()->where('is_active', true)->get() as $unit) {
            foreach ([$unit->code, $unit->short_name, $unit->name] as $alias) {
                if ($alias) {
                    $this->units[mb_strtolower($alias)] ??= $unit->id;
                }
            }
        }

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

            $unit = isset($values['unit']) ? (string) $values['unit'] : null;
            if ($unit === null) {
                $err('unit', __('Katalogda yo‘q band uchun o‘lchov birligi majburiy.'));
            } elseif (! isset($this->units[mb_strtolower($unit)])) {
                $err('unit', __('«:unit» o‘lchov birligi topilmadi.', ['unit' => $unit]));
            } else {
                $data['unit_id'] = $this->units[mb_strtolower($unit)];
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
        $data['type'] ??= ItemType::Goods->value;

        // Miqdor
        $quantity = SpreadsheetReader::number($values['quantity'] ?? null);
        if (($values['quantity'] ?? null) === null) {
            $err('quantity', __('Miqdor to‘ldirilishi shart.'));
        } elseif ($quantity === null) {
            $err('quantity', __('Miqdor son bo‘lishi kerak («:v»).', ['v' => $values['quantity']]));
        } elseif (Money::compare($quantity, '0') <= 0) {
            $err('quantity', __('Miqdor 0 dan katta bo‘lishi kerak.'));
        } elseif (SpreadsheetReader::decimals($quantity) > 3) {
            $err('quantity', __('Miqdor ko‘pi bilan 3 kasr xonaga ega bo‘lishi mumkin.'));
        } elseif (Money::compare($quantity, '999999999999') > 0) {
            $err('quantity', __('Miqdor juda katta.'));
        } else {
            $data['quantity'] = Money::normalize($quantity, Money::QUANTITY_SCALE);
        }

        // Narx
        $price = SpreadsheetReader::number($values['unit_price'] ?? null);
        if (($values['unit_price'] ?? null) === null) {
            $err('unit_price', __('Narx to‘ldirilishi shart.'));
        } elseif ($price === null) {
            $err('unit_price', __('Narx son bo‘lishi kerak («:v»).', ['v' => $values['unit_price']]));
        } elseif (Money::isNegative($price)) {
            $err('unit_price', __('Narx manfiy bo‘lishi mumkin emas.'));
        } elseif (SpreadsheetReader::decimals($price) > 2) {
            $err('unit_price', __('Narx ko‘pi bilan 2 kasr xonaga ega bo‘lishi mumkin.'));
        } elseif (Money::compare($price, '9999999999999999') > 0) {
            $err('unit_price', __('Narx juda katta.'));
        } else {
            $data['unit_price'] = Money::normalize($price);
        }

        // Oy: 1–12 yoki oy nomi
        if (isset($values['expected_month'])) {
            $raw = mb_strtolower(trim((string) $values['expected_month']));
            $month = self::MONTHS[$raw] ?? (ctype_digit($raw) ? (int) $raw : (is_numeric($raw) && (float) $raw == (int) $raw ? (int) $raw : null));
            ($month !== null && $month >= 1 && $month <= 12) ? $data['expected_month'] = $month : $err('expected_month', __('Kutilayotgan oy 1–12 oralig‘idagi son yoki oy nomi bo‘lishi kerak.'));
        }

        if ($data['quantity'] !== null && $data['unit_price'] !== null) {
            $data['total_amount'] = Money::multiply($data['quantity'], $data['unit_price']);
        }

        return ['data' => $data, 'errors' => $errors];
    }

    public function duplicateKey(array $data): ?string
    {
        if (! empty($data['catalog_item_id'])) {
            return 'c:'.$data['catalog_item_id'];
        }
        if (empty($data['name']) || empty($data['unit_id'])) {
            return null;
        }

        return 'n:'.mb_strtolower(trim((string) $data['name'])).'|'.$data['unit_id'];
    }

    /** @param AnnualPlan $target */
    public function existingKeys(Model $target): array
    {
        $keys = [];
        AnnualPlanItem::query()->where('annual_plan_id', $target->id)
            ->get(['id', 'line_no', 'catalog_item_id', 'name', 'unit_id'])
            ->each(function (AnnualPlanItem $item) use (&$keys) {
                $key = $this->duplicateKey($item->only(['catalog_item_id', 'name', 'unit_id']));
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
        [$spreadsheet, $sheet] = Xlsx::create('Bandlar');
        $columns = [];
        $widths = ['catalog_code' => 16, 'name' => 40, 'type' => 10, 'category' => 16, 'unit' => 14, 'specifications' => 40, 'quantity' => 12, 'unit_price' => 16, 'expected_month' => 12, 'justification' => 40];
        foreach ($this->columns() as $key => $column) {
            $columns[] = ['label' => $column['label'], 'width' => $widths[$key]];
        }
        Xlsx::table($sheet, 1, $columns, []);
        $sheet->freezePane('A2');
        $sheet->getStyle('G2:G5001')->getNumberFormat()->setFormatCode(Xlsx::QTY);
        $sheet->getStyle('H2:H5001')->getNumberFormat()->setFormatCode(Xlsx::MONEY);

        $typeValidation = $sheet->getCell('C2')->getDataValidation();
        $typeValidation->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)
            ->setShowErrorMessage(true)->setErrorTitle('Turi')->setError('TMB, Ish yoki Xizmat')->setFormula1('"TMB,Ish,Xizmat"');
        $sheet->setDataValidation('C2:C5001', $typeValidation);

        $monthValidation = $sheet->getCell('I2')->getDataValidation();
        $monthValidation->setType(DataValidation::TYPE_WHOLE)->setAllowBlank(true)->setOperator(DataValidation::OPERATOR_BETWEEN)
            ->setFormula1('1')->setFormula2('12')->setShowErrorMessage(true)->setErrorTitle('Kutilayotgan oy')->setError('1 dan 12 gacha son kiriting');
        $sheet->setDataValidation('I2:I5001', $monthValidation);

        $help = $spreadsheet->createSheet();
        $help->setTitle('Yo‘riqnoma');
        $row = Xlsx::titleRows($help, [
            'Yillik talabnoma bandlarini import qilish',
            '1. «Bandlar» varag‘ini to‘ldiring. Sarlavhalarni o‘zgartirmang; ustunlar tartibi muhim emas.',
            '2. Katalogdagi tovar uchun «Katalog kodi»ni kiriting — nomi, turi va o‘lchov birligi katalogdan olinadi.',
            '3. Katalogda yo‘q band uchun «Nomi» va «O‘lchov birligi» majburiy (yangi band taklifi sifatida qo‘shiladi).',
            '4. «Miqdor» > 0 (3 kasr xonagacha), «Narx» ≥ 0 (2 kasr xonagacha, so‘mda). Summa avtomatik hisoblanadi.',
            '5. «Kutilayotgan oy» — 1–12 yoki oy nomi (masalan, «Mart»). «Turi» — TMB, Ish yoki Xizmat (bo‘sh bo‘lsa TMB).',
            '6. Yuklangandan keyin preview ko‘rsatiladi: xatoli va takroriy qatorlar belgilanadi, tasdiqlamaguningizcha hech narsa yozilmaydi.',
        ]);
        $row++;
        $units = Unit::query()->where('is_active', true)->orderBy('name')->get()->map(fn ($u) => [$u->code, $u->short_name, $u->name]);
        $row = Xlsx::table($help, $row, [['label' => 'Birlik kodi', 'width' => 16], ['label' => 'Qisqa nomi', 'width' => 40], ['label' => 'To‘liq nomi', 'width' => 30]], $units) + 2;
        $categories = Category::query()->where('is_active', true)->orderBy('name')->get()->map(fn ($c) => [$c->code, $c->name]);
        Xlsx::table($help, $row, [['label' => 'Kategoriya kodi'], ['label' => 'Kategoriya nomi']], $categories);

        return $spreadsheet;
    }
}
