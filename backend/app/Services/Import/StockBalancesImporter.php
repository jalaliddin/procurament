<?php

namespace App\Services\Import;

use App\Contracts\Importer;
use App\Exceptions\BusinessRuleException;
use App\Models\CatalogItem;
use App\Models\ImportBatch;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\ActivityLogger;
use App\Services\Stock\StockService;
use App\Support\Excel\Xlsx;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Boshlang‘ich qoldiq importi. Moslik faqat katalog kodi bo‘yicha (C5).
 * Takroriy: omborda shu element bo‘yicha qoldiq allaqachon bor yoki fayl ichida takrorlangan —
 * «baribir qo‘shish» tanlansa miqdor mavjud qoldiqqa qo‘shiladi (initial harakati).
 */
class StockBalancesImporter implements Importer
{
    /** @var array<string, CatalogItem> */
    private array $catalog = [];

    private ?User $actor = null;

    public function __construct(
        private readonly StockService $stock,
        private readonly ActivityLogger $logger,
    ) {}

    public function type(): string
    {
        return 'stock_balances';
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
            'catalog_code' => ['label' => 'Katalog kodi', 'aliases' => ['Kod', 'Catalog code']],
            'name' => ['label' => 'Nomi (ma’lumot uchun)', 'aliases' => ['Nomi', 'Name']],
            'quantity' => ['label' => 'Miqdor', 'aliases' => ['Qoldiq', 'Soni', 'Quantity']],
            'unit_price' => ['label' => 'Narx', 'aliases' => ['Birlik narxi', 'Price']],
            'comment' => ['label' => 'Izoh', 'aliases' => ['Comment']],
        ];
    }

    public function requiredGroups(): array
    {
        return [['catalog_code'], ['quantity']];
    }

    /** @param Warehouse $target */
    public function canImport(User $user, Model $target): bool
    {
        return $target->is_active && Gate::forUser($user)->allows('manageStock', $target);
    }

    public function prepare(Model $target, array $rows): void
    {
        $codes = collect($rows)->pluck('catalog_code')->filter()->map(fn ($c) => mb_strtolower((string) $c))->unique()->values();
        $this->catalog = $codes->isEmpty() ? [] : CatalogItem::query()->whereIn('code', $codes->all())->get()
            ->keyBy(fn (CatalogItem $c) => mb_strtolower($c->code))->all();
    }

    public function validateRow(array $values): array
    {
        $errors = [];
        $data = ['catalog_item_id' => null, 'quantity' => null, 'unit_price' => null, 'comment' => isset($values['comment']) ? mb_substr((string) $values['comment'], 0, 2000) : null];

        $code = isset($values['catalog_code']) ? (string) $values['catalog_code'] : null;
        if ($code === null) {
            $errors[] = ['field' => 'catalog_code', 'message' => __('Katalog kodi majburiy (moslik faqat kod bo‘yicha aniqlanadi).')];
        } else {
            $item = $this->catalog[mb_strtolower($code)] ?? null;
            if (! $item) {
                $errors[] = ['field' => 'catalog_code', 'message' => __('«:code» kodli katalog elementi topilmadi. Avval katalogga qo‘shing.', ['code' => $code])];
            } elseif (! $item->is_active) {
                $errors[] = ['field' => 'catalog_code', 'message' => __('«:code» kodli katalog elementi nofaol.', ['code' => $code])];
            } else {
                $data['catalog_item_id'] = $item->id;
            }
        }

        $quantity = SpreadsheetReader::number($values['quantity'] ?? null);
        if (($values['quantity'] ?? null) === null) {
            $errors[] = ['field' => 'quantity', 'message' => __('Miqdor to‘ldirilishi shart.')];
        } elseif ($quantity === null) {
            $errors[] = ['field' => 'quantity', 'message' => __('Miqdor son bo‘lishi kerak («:v»).', ['v' => $values['quantity']])];
        } elseif (Money::compare($quantity, '0') <= 0) {
            $errors[] = ['field' => 'quantity', 'message' => __('Miqdor 0 dan katta bo‘lishi kerak.')];
        } elseif (SpreadsheetReader::decimals($quantity) > 3) {
            $errors[] = ['field' => 'quantity', 'message' => __('Miqdor ko‘pi bilan 3 kasr xonaga ega bo‘lishi mumkin.')];
        } else {
            $data['quantity'] = Money::normalize($quantity, Money::QUANTITY_SCALE);
        }

        if (isset($values['unit_price'])) {
            $price = SpreadsheetReader::number($values['unit_price']);
            if ($price === null || Money::isNegative($price) || SpreadsheetReader::decimals($price) > 2) {
                $errors[] = ['field' => 'unit_price', 'message' => __('Narx 0 yoki musbat, ko‘pi bilan 2 kasr xonali son bo‘lishi kerak.')];
            } else {
                $data['unit_price'] = Money::normalize($price);
            }
        }

        return ['data' => $data, 'errors' => $errors];
    }

    public function duplicateKey(array $data): ?string
    {
        return empty($data['catalog_item_id']) ? null : 'c:'.$data['catalog_item_id'];
    }

    /** @param Warehouse $target */
    public function existingKeys(Model $target): array
    {
        return StockBalance::query()->where('warehouse_id', $target->id)->where('quantity', '>', 0)->get(['catalog_item_id', 'quantity'])
            ->mapWithKeys(fn (StockBalance $b) => ['c:'.$b->catalog_item_id => __('omborda qoldiq bor (:qty)', ['qty' => rtrim(rtrim((string) $b->quantity, '0'), '.')])])
            ->all();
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
        $this->stock->initial($target, CatalogItem::query()->findOrFail($data['catalog_item_id']), $data['quantity'], $data['unit_price'], $this->actor, [
            'reference' => $batch,
            'document_number' => 'IMPORT-'.$batch->id,
            'comment' => $data['comment'] ?: __('Boshlang‘ich qoldiq importi'),
        ]);
    }

    /** @param Warehouse $target */
    public function finish(Model $target, ImportBatch $batch, User $user): void
    {
        $this->logger->log('warehouse.imported', $target, [
            'causer' => $user,
            'properties' => ['import_batch_id' => $batch->id, 'file' => $batch->original_name, 'imported' => $batch->imported_rows],
        ]);
    }

    public function template(): Spreadsheet
    {
        [$spreadsheet, $sheet] = Xlsx::create('Qoldiqlar');
        Xlsx::table($sheet, 1, [
            ['label' => 'Katalog kodi', 'width' => 16], ['label' => 'Nomi (ma’lumot uchun)', 'width' => 40],
            ['label' => 'Miqdor', 'width' => 12], ['label' => 'Narx', 'width' => 16], ['label' => 'Izoh', 'width' => 30],
        ], []);
        $sheet->freezePane('A2');
        $help = $spreadsheet->createSheet();
        $help->setTitle('Yo‘riqnoma');
        $row = Xlsx::titleRows($help, [
            'Ombor boshlang‘ich qoldig‘ini import qilish',
            '1. «Katalog kodi» majburiy: ombor qoldig‘i katalog elementiga faqat kod orqali bog‘lanadi.',
            '2. «Miqdor» > 0 (3 kasr xonagacha), «Narx» — ixtiyoriy (so‘mda, 2 kasr xonagacha).',
            '3. «Nomi» ustuni faqat siz uchun — import paytida hisobga olinmaydi.',
            '4. Omborda shu element bo‘yicha qoldiq bo‘lsa, qator «takroriy» deb belgilanadi; «baribir qo‘shish» tanlansa miqdor qo‘shiladi.',
        ]);
        $items = CatalogItem::query()->where('is_active', true)->with('unit:id,short_name')->orderBy('code')->limit(5000)->get()
            ->map(fn (CatalogItem $c) => [$c->code, $c->name, $c->unit?->short_name]);
        Xlsx::table($help, $row + 1, [['label' => 'Katalog kodi', 'width' => 16], ['label' => 'Nomi', 'width' => 50], ['label' => 'Birlik', 'width' => 10]], $items);

        return $spreadsheet;
    }
}
