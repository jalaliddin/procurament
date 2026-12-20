<?php

namespace App\Services\Import;

use App\Contracts\CustomReader;
use App\Contracts\Importer;
use App\Enums\ItemType;
use App\Exceptions\BusinessRuleException;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\ImportBatch;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\ActivityLogger;
use App\Services\Stock\StockService;
use App\Support\Money;
use App\Support\StandardUnits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use LogicException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * 1C «Отчет по складу» bo‘yicha oylik tenglashtirish: ombordagi qoldiq hisobotdagi miqdorga keltiriladi,
 * farq ombor jurnaliga yoziladi. Katalogda yo‘q tovar 1C kodi bilan yaratiladi (kategoriya — 1C guruhi).
 * Hisobotda yo‘q tovarlarning qoldig‘i 0 bo‘ladi. Band qilingan miqdordan kamaytirib bo‘lmaydi.
 */
class StockReport1cImporter implements CustomReader, Importer
{
    private const SUMMARY_LIMIT = 50;

    /** @var array{title: string, date: ?string, index: int, total: int}|null */
    private ?array $section = null;

    /** @var string[] bo‘limdagi barcha kodlar (xatoli qatorlarniki ham) — ular «hisobotda yo‘q» hisoblanmaydi */
    private array $codes = [];

    /** @var array<string, CatalogItem> */
    private array $catalog = [];

    /** @var array<string, int> */
    private array $units = [];

    /** @var array<int, StockBalance> catalog_item_id => qoldiq */
    private array $balances = [];

    private array $stats = ['created' => 0, 'increase' => 0, 'decrease' => 0, 'unchanged' => 0];

    /** @var array<int, true> import paytida qayta ishlangan katalog elementlari */
    private array $touched = [];

    /** @var array<string, Category> */
    private array $categories = [];

    private ?User $actor = null;

    public function __construct(
        private readonly StockReport1cParser $parser,
        private readonly StockService $stock,
        private readonly ActivityLogger $logger,
    ) {}

    public function type(): string
    {
        return 'stock_report_1c';
    }

    public function targetClass(): string
    {
        return Warehouse::class;
    }

    /** @param Warehouse $target */
    public function targetLabel(Model $target): string
    {
        return $target->name;
    }

    public function columns(): array
    {
        return [
            'code' => ['label' => 'Код'],
            'name' => ['label' => 'Наименование'],
            'unit' => ['label' => 'Ед. изм.'],
            'quantity' => ['label' => 'Остаток'],
            'group' => ['label' => 'Guruh'],
        ];
    }

    public function requiredGroups(): array
    {
        return [];
    }

    /** @param Warehouse $target */
    public function canImport(User $user, Model $target): bool
    {
        return $target->is_active && Gate::forUser($user)->allows('manageStock', $target);
    }

    /** @param Warehouse $target */
    public function readRows(Model $target, string $path, array $options): array
    {
        $sections = $this->parser->parse($path);
        if ($sections === []) {
            throw new BusinessRuleException(__('Fayl 1C «Отчет по складу» hisobotiga o‘xshamaydi: «Код», «Наименование» va «Остаток» ustunlari topilmadi.'), [], 'invalid_file');
        }

        $index = $options['section'] ?? $this->matchSection($target, $sections);
        if ($index === null || ! isset($sections[$index])) {
            throw new BusinessRuleException(
                __('Faylda :count ta ombor bo‘limi bor. «:warehouse» omboriga qaysi bo‘lim yozilishini tanlang.', ['count' => count($sections), 'warehouse' => $target->name]),
                [], 'section_required',
                ['sections' => array_map(fn (array $s, int $i) => ['index' => $i, 'title' => $s['title'], 'date' => $s['date'], 'items' => count($s['rows'])], $sections, array_keys($sections))],
            );
        }
        $section = $sections[$index];
        if ($section['rows'] === []) {
            throw new BusinessRuleException(__('Tanlangan bo‘limda tovar qatorlari yo‘q.'), [], 'empty_file');
        }

        // Bir bo‘limda takrorlangan kod — miqdorlar qo‘shiladi
        $rows = [];
        $byCode = [];
        foreach ($section['rows'] as $rowNumber => $row) {
            $code = StockReport1cParser::normalizeCode($row['code']);
            $quantity = SpreadsheetReader::number($row['quantity']);
            if ($code !== null) {
                $this->codes[$code] = true;
            }
            if ($code !== null && isset($byCode[$code]) && $quantity !== null && ($first = SpreadsheetReader::number($rows[$byCode[$code]]['quantity'])) !== null) {
                $rows[$byCode[$code]]['quantity'] = Money::trimQty(Money::addQty($first, $quantity));
                $rows[$byCode[$code]]['merged_rows'][] = $rowNumber;

                continue;
            }
            if ($code !== null) {
                $byCode[$code] = $rowNumber;
            }
            $rows[$rowNumber] = ['code' => $code ?? $row['code'], 'name' => $row['name'], 'unit' => $row['unit'], 'quantity' => $row['quantity'], 'group' => $row['group'], 'group_code' => $row['group_code']];
        }
        foreach ($rows as &$row) {
            $notes = [];
            if (isset($row['merged_rows'])) {
                $notes[] = __(':rows-qatorlar bilan qo‘shildi.', ['rows' => implode(', ', $row['merged_rows'])]);
                unset($row['merged_rows']);
            }
            // Tizim qoldiqni 3 kasr xonagacha saqlaydi (1C’da tonnalar 4 xonali bo‘lishi mumkin: 0,0278 t)
            $quantity = SpreadsheetReader::number($row['quantity']);
            if ($quantity !== null && ! Money::isNegative($quantity) && SpreadsheetReader::decimals($quantity) > 3) {
                $row['quantity'] = Money::trimQty(Money::round($quantity, Money::QUANTITY_SCALE));
                $notes[] = __('1C’dagi :q qoldig‘i 3 kasr xonagacha yaxlitlandi.', ['q' => $quantity]);
            }
            if ($notes) {
                $row['note'] = implode(' ', $notes);
            }
        }
        unset($row);

        $max = (int) config('procurement.imports.max_rows', 5000);
        if (count($rows) > $max) {
            throw new BusinessRuleException(__('Faylda :max tadan ortiq qator bor (:count). Faylni bo‘lib yuklang.', ['max' => $max, 'count' => count($rows)]), [], 'too_many_rows');
        }
        $this->section = ['title' => $section['title'], 'date' => $section['date'], 'index' => $index, 'total' => count($sections)];

        return $rows;
    }

    /** Bo‘lim bitta bo‘lsa — o‘sha; bir nechta bo‘lsa — nomi ombor nomi yoki kodiga mos keladigani (aniq bittasi). */
    private function matchSection(Warehouse $warehouse, array $sections): ?int
    {
        if (count($sections) === 1) {
            return 0;
        }
        $names = array_filter([StandardUnits::key($warehouse->name), StandardUnits::key($warehouse->code)]);
        $matches = [];
        foreach ($sections as $i => $section) {
            $title = StandardUnits::key($section['title']);
            foreach ($names as $name) {
                if ($title === $name || str_contains($title, $name) || str_contains($name, $title)) {
                    $matches[] = $i;
                    break;
                }
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    /** @param Warehouse $target */
    public function prepare(Model $target, array $rows): void
    {
        $codes = collect($rows)->pluck('code')->filter(fn ($c) => is_string($c))->unique()->values();
        $this->catalog = $codes->isEmpty() ? [] : CatalogItem::withTrashed()->whereIn('code', $codes->all())->get()->keyBy('code')->all();
        $this->units = StandardUnits::lookup();
        $this->balances = StockBalance::query()->where('warehouse_id', $target->id)->with('catalogItem:id,code,name,unit_id')->get()->keyBy('catalog_item_id')->all();
    }

    public function validateRow(array $values): array
    {
        $errors = [];
        $err = function (string $field, string $message) use (&$errors) {
            $errors[] = ['field' => $field, 'message' => $message];
        };

        $code = is_string($values['code'] ?? null) ? $values['code'] : StockReport1cParser::normalizeCode($values['code'] ?? null);
        $name = isset($values['name']) ? trim((string) $values['name']) : null;
        $data = [
            'code' => $code, 'catalog_item_id' => null, 'name' => $name, 'unit_id' => null,
            'category_name' => $values['group'] ?? null, 'category_code' => $values['group_code'] ?? null,
            'quantity' => null, 'current_quantity' => null, 'reserved_quantity' => null, 'change' => null,
        ];

        if ($code === null) {
            $err('code', __('Tovar kodi ko‘rsatilmagan.'));
        }
        $unitId = isset($values['unit']) ? ($this->units[StandardUnits::key((string) $values['unit'])] ?? null) : null;

        $catalog = $code !== null ? ($this->catalog[$code] ?? null) : null;
        if ($catalog?->trashed()) {
            $err('code', __('«:code» kodli tovar katalogdan o‘chirilgan.', ['code' => $code]));
        } elseif ($catalog) {
            $data['catalog_item_id'] = $catalog->id;
            $data['unit_id'] = $catalog->unit_id;
            if ($unitId !== null && $unitId !== $catalog->unit_id) {
                $err('unit', __('Katalogda bu tovar boshqa o‘lchov birligida («:unit») hisoblanadi.', ['unit' => $catalog->unit?->short_name]));
            }
        } else {
            if ($name === null || $name === '') {
                $err('name', __('Yangi tovar uchun nomi majburiy.'));
            } elseif (mb_strlen($name) > 255) {
                $err('name', __('Nomi 255 belgidan oshmasligi kerak.'));
            }
            if ($unitId === null) {
                $err('unit', isset($values['unit'])
                    ? __('«:unit» o‘lchov birligi topilmadi — uni «TMB va xizmatlar katalogi → O‘lchov birliklari»da qo‘shing.', ['unit' => $values['unit']])
                    : __('O‘lchov birligi ko‘rsatilmagan.'));
            }
            $data['unit_id'] = $unitId;
        }

        $quantity = SpreadsheetReader::number($values['quantity'] ?? null);
        if (($values['quantity'] ?? null) === null) {
            $err('quantity', __('Qoldiq ko‘rsatilmagan.'));
        } elseif ($quantity === null) {
            $err('quantity', __('Qoldiq son bo‘lishi kerak («:v»).', ['v' => $values['quantity']]));
        } elseif (Money::isNegative($quantity)) {
            $err('quantity', __('Qoldiq manfiy bo‘lishi mumkin emas.'));
        } elseif (SpreadsheetReader::decimals($quantity) > 3) {
            $err('quantity', __('Qoldiq ko‘pi bilan 3 kasr xonaga ega bo‘lishi mumkin.'));
        } else {
            $data['quantity'] = Money::normalize($quantity, Money::QUANTITY_SCALE);
        }

        $balance = $data['catalog_item_id'] ? ($this->balances[$data['catalog_item_id']] ?? null) : null;
        $data['current_quantity'] = Money::normalize((string) ($balance?->quantity ?? '0'), Money::QUANTITY_SCALE);
        $data['reserved_quantity'] = Money::normalize((string) ($balance?->reserved_quantity ?? '0'), Money::QUANTITY_SCALE);
        if ($data['quantity'] !== null) {
            $data['change'] = Money::sub($data['quantity'], $data['current_quantity'], Money::QUANTITY_SCALE);
            if (Money::compare($data['quantity'], $data['reserved_quantity']) < 0) {
                $err('quantity', __('Xarid so‘rovlari uchun :reserved band qilingan — qoldiqni undan kam qilib bo‘lmaydi. Avval rezervni bering yoki bo‘shating.', ['reserved' => Money::trimQty($data['reserved_quantity'])]));
            }
        }

        if (! $errors) {
            $this->stats[match (true) {
                $data['catalog_item_id'] === null => 'created',
                Money::isPositive($data['change']) => 'increase',
                Money::isNegative($data['change']) => 'decrease',
                default => 'unchanged',
            }]++;
        }

        return ['data' => $data, 'errors' => $errors];
    }

    public function duplicateKey(array $data): ?string
    {
        return null;
    }

    public function existingKeys(Model $target): array
    {
        return [];
    }

    /** @param Warehouse $target */
    public function previewOptions(Model $target): array
    {
        $zeroed = [];
        $kept = [];
        foreach ($this->balances as $balance) {
            $code = $balance->catalogItem?->code;
            if (! Money::isPositive((string) $balance->quantity) || ($code !== null && isset($this->codes[$code]))) {
                continue;
            }
            $line = ['code' => $code, 'name' => $balance->catalogItem?->name, 'quantity' => (string) $balance->quantity, 'reserved' => (string) $balance->reserved_quantity];
            Money::isPositive((string) $balance->reserved_quantity) ? $kept[] = $line : $zeroed[] = $line;
        }

        return [
            'section' => $this->section,
            'codes' => array_keys($this->codes),
            'summary' => $this->stats + [
                'section' => $this->section['title'] ?? null,
                'report_date' => $this->section['date'] ?? null,
                'sections_total' => $this->section['total'] ?? 1,
                'zeroed_count' => count($zeroed),
                'zeroed' => array_slice($zeroed, 0, self::SUMMARY_LIMIT),
                'kept_count' => count($kept),
                'kept' => array_slice($kept, 0, self::SUMMARY_LIMIT),
            ],
        ];
    }

    public function lockTarget(int $targetId): Model
    {
        $warehouse = Warehouse::query()->whereKey($targetId)->lockForUpdate()->firstOrFail();
        if (! $warehouse->is_active) {
            throw new BusinessRuleException(__('Ombor nofaol — import qilib bo‘lmaydi.'));
        }

        return $warehouse;
    }

    /** @param Warehouse $target */
    public function importRow(Model $target, array $data, ImportBatch $batch): void
    {
        $this->actor ??= User::withTrashed()->findOrFail($batch->options['confirmed_by'] ?? $batch->user_id);
        $item = $this->catalogItem($data);
        $this->touched[$item->id] = true;

        $current = (string) (StockBalance::query()->where('warehouse_id', $target->id)->where('catalog_item_id', $item->id)->lockForUpdate()->value('quantity') ?? '0');
        $change = Money::sub($data['quantity'], Money::normalize($current, Money::QUANTITY_SCALE), Money::QUANTITY_SCALE);
        if (! Money::isPositive($change) && ! Money::isNegative($change)) {
            return;
        }

        $this->move($target, $item, $change, $batch, __('1C hisoboti bo‘yicha tenglashtirish (:date)', ['date' => $this->reportDate($batch)]));
    }

    /** Hisobotda yo‘q tovarlar qoldig‘i 0 ga tushiriladi; band qilingan qoldiqqa tegilmaydi. */
    public function finish(Model $target, ImportBatch $batch, User $user): void
    {
        $this->actor ??= $user;
        $codes = array_flip($batch->options['codes'] ?? []);
        $zeroed = 0;
        $kept = 0;
        $balances = StockBalance::query()->where('warehouse_id', $target->id)->where('quantity', '>', 0)->with('catalogItem')->orderBy('id')->lockForUpdate()->get();
        foreach ($balances as $balance) {
            $code = $balance->catalogItem?->code;
            if (isset($this->touched[$balance->catalog_item_id]) || ($code !== null && isset($codes[$code]))) {
                continue;
            }
            if (Money::isPositive((string) $balance->reserved_quantity)) {
                $kept++;

                continue;
            }
            $this->move($target, $balance->catalogItem, Money::sub('0', (string) $balance->quantity, Money::QUANTITY_SCALE), $batch,
                __('1C hisobotida yo‘q — qoldiq 0 ga tushirildi (:date)', ['date' => $this->reportDate($batch)]));
            $zeroed++;
        }

        $batch->update(['options' => array_merge($batch->options ?? [], ['result' => ['zeroed' => $zeroed, 'kept' => $kept]])]);
        $this->logger->log('warehouse.synced_1c', $target, [
            'causer' => $user,
            'properties' => ['import_batch_id' => $batch->id, 'file' => $batch->original_name, 'section' => $batch->options['section']['title'] ?? null,
                'report_date' => $batch->options['section']['date'] ?? null, 'rows' => $batch->imported_rows, 'zeroed' => $zeroed, 'kept_reserved' => $kept],
        ]);
    }

    public function template(): Spreadsheet
    {
        throw new LogicException('1C hisoboti shablonsiz — 1C’dagi «Отчет по складу» yuklanadi.');
    }

    private function move(Warehouse $warehouse, CatalogItem $item, string $change, ImportBatch $batch, string $comment): void
    {
        $meta = ['reference' => $batch, 'document_number' => 'IMPORT-'.$batch->id, 'comment' => $comment];
        try {
            if (Money::isPositive($change) && ! StockBalance::query()->where('warehouse_id', $warehouse->id)->where('catalog_item_id', $item->id)->exists()) {
                $this->stock->initial($warehouse, $item, $change, null, $this->actor, $meta);
            } else {
                $this->stock->adjust($warehouse, $item, ltrim($change, '-'), Money::isNegative($change) ? 'decrease' : 'increase', $this->actor, $meta);
            }
        } catch (BusinessRuleException $e) {
            throw new BusinessRuleException(__('«:name» (:code): :message', ['name' => $item->name, 'code' => $item->code, 'message' => $e->getMessage()]), [], $e->errorCode);
        }
    }

    private function catalogItem(array $data): CatalogItem
    {
        if ($data['catalog_item_id']) {
            return CatalogItem::withTrashed()->findOrFail($data['catalog_item_id']);
        }
        $existing = CatalogItem::withTrashed()->where('code', $data['code'])->first();
        if ($existing) {
            return $existing;
        }

        return CatalogItem::query()->create([
            'code' => $data['code'],
            'name' => $data['name'],
            'type' => ItemType::Goods->value,
            'category_id' => $this->category($data['category_code'], $data['category_name'])->id,
            'unit_id' => $data['unit_id'],
            'is_active' => true,
            'created_by' => $this->actor?->id,
        ]);
    }

    /** 1C guruhi («Запасные части (1040)») → «1C-1040» kodli kategoriya. Guruhsiz tovarlar — «1C». */
    private function category(?string $groupCode, ?string $groupName): Category
    {
        $code = $groupCode ? mb_substr('1C-'.$groupCode, 0, 50) : ($groupName ? mb_substr('1C-'.md5($groupName), 0, 11) : '1C');
        if (isset($this->categories[$code])) {
            return $this->categories[$code];
        }
        $category = Category::withTrashed()->where('code', $code)->first();
        if ($category?->trashed()) {
            $category->restore();
        }

        return $this->categories[$code] = $category ?? Category::query()->create([
            'code' => $code,
            'name' => mb_substr($groupName ?: __('1C: guruhsiz tovarlar'), 0, 255),
            'is_active' => true,
        ]);
    }

    private function reportDate(ImportBatch $batch): string
    {
        $date = $batch->options['section']['date'] ?? null;

        return $date ? date('d.m.Y', strtotime($date)) : $batch->created_at->format('d.m.Y');
    }
}
