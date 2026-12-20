<?php

namespace App\Services\Import;

use App\Contracts\CustomReader;
use App\Contracts\Importer;
use App\Exceptions\BusinessRuleException;
use App\Jobs\ProcessImportBatch;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Import jarayoni: yuklash → validatsiya va preview (talabnomaga hech narsa yozilmaydi)
 * → foydalanuvchi tasdig‘i (takroriylar strategiyasi) → bitta tranzaksiyada import (katta fayllar — queue).
 */
class ImportService
{
    /** @var array<string, class-string<Importer>> */
    public const IMPORTERS = [
        'annual_plan_items' => AnnualPlanItemsImporter::class,
        'stock_balances' => StockBalancesImporter::class,
        'stock_report_1c' => StockReport1cImporter::class,
    ];

    public const STATUS_LABELS = [
        'previewed' => 'Tekshirildi — tasdiq kutilmoqda',
        'queued' => 'Navbatda',
        'processing' => 'Bajarilmoqda',
        'completed' => 'Yakunlandi',
        'failed' => 'Xato bilan tugadi',
        'cancelled' => 'Bekor qilindi',
    ];

    public const ROW_STATUS_LABELS = [
        'valid' => 'To‘g‘ri',
        'invalid' => 'Xato',
        'duplicate' => 'Takroriy',
        'imported' => 'Import qilindi',
        'skipped' => 'O‘tkazib yuborildi',
        'failed' => 'Xato',
    ];

    public function __construct(private readonly SpreadsheetReader $reader) {}

    public function importer(string $type): Importer
    {
        $class = self::IMPORTERS[$type] ?? throw new InvalidArgumentException("Import turi noma’lum: {$type}");

        return app($class);
    }

    /** @param  array{section?: int}  $options */
    public function preview(User $user, string $type, int $targetId, UploadedFile $file, array $options = []): ImportBatch
    {
        $importer = $this->importer($type);
        $target = $importer->targetClass()::query()->findOrFail($targetId);
        if (! $importer->canImport($user, $target)) {
            throw new AuthorizationException(__('Bu obyektga import qilishga ruxsat yo‘q.'));
        }

        $rows = $importer instanceof CustomReader
            ? $importer->readRows($target, $file->getRealPath(), $options)
            : $this->reader->read($file->getRealPath(), $importer->columns(), $importer->requiredGroups(), (int) config('procurement.imports.max_rows', 5000));
        $path = $file->storeAs('imports/'.now()->format('Y/m'), Str::uuid()->toString().'.'.strtolower($file->getClientOriginalExtension() ?: 'xlsx'), 'local');

        return DB::transaction(function () use ($importer, $target, $rows, $user, $file, $path, $type) {
            $batch = ImportBatch::create([
                'type' => $type,
                'target_type' => $target->getMorphClass(),
                'target_id' => $target->getKey(),
                'user_id' => $user->id,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'file_path' => $path,
                'status' => 'previewed',
                'total_rows' => count($rows),
            ]);

            $importer->prepare($target, $rows);
            $existing = $importer->existingKeys($target);
            $seen = [];
            $insert = [];
            $counts = ['valid' => 0, 'invalid' => 0, 'duplicate' => 0];

            foreach ($rows as $rowNumber => $values) {
                ['data' => $data, 'errors' => $errors] = $importer->validateRow($values);
                $status = 'valid';
                $message = null;
                if ($errors) {
                    $status = 'invalid';
                } elseif (($key = $importer->duplicateKey($data)) !== null) {
                    if (isset($existing[$key])) {
                        $status = 'duplicate';
                        $message = __('Allaqachon mavjud: :ref', ['ref' => $existing[$key]]);
                    } elseif (isset($seen[$key])) {
                        $status = 'duplicate';
                        $message = __('Fayldagi :row-qator bilan takrorlanadi', ['row' => $seen[$key]]);
                    } else {
                        $seen[$key] = $rowNumber;
                    }
                }
                $counts[$status]++;
                $insert[] = [
                    'import_batch_id' => $batch->id,
                    'row_number' => $rowNumber,
                    'data' => json_encode(['raw' => $values, 'values' => $data], JSON_UNESCAPED_UNICODE),
                    'status' => $status,
                    'errors' => $errors ? json_encode($errors, JSON_UNESCAPED_UNICODE) : null,
                    'message' => $message,
                ];
                if (count($insert) >= 500) {
                    ImportRow::insert($insert);
                    $insert = [];
                }
            }
            if ($insert) {
                ImportRow::insert($insert);
            }

            $batch->update([
                'valid_rows' => $counts['valid'], 'error_rows' => $counts['invalid'], 'duplicate_rows' => $counts['duplicate'],
                'options' => $importer instanceof CustomReader ? $importer->previewOptions($target) : null,
            ]);

            return $batch;
        });
    }

    /**
     * @param  array{duplicate_strategy?: string, row_overrides?: array<int|string, string>, accept_partial?: bool}  $options
     */
    public function confirm(ImportBatch $batch, User $user, array $options): ImportBatch
    {
        $batch = DB::transaction(function () use ($batch, $user, $options) {
            /** @var ImportBatch $batch */
            $batch = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($batch->status !== 'previewed') {
                throw new BusinessRuleException(__('Import allaqachon tasdiqlangan yoki bekor qilingan.'), [], 'conflict');
            }
            $importer = $this->importer($batch->type);
            $target = $importer->targetClass()::query()->findOrFail($batch->target_id);
            if (! $importer->canImport($user, $target)) {
                throw new AuthorizationException(__('Bu obyektga import qilishga ruxsat yo‘q.'));
            }
            if ($batch->error_rows > 0 && empty($options['accept_partial'])) {
                throw new BusinessRuleException(__('Faylda :count ta xatoli qator bor. Xatolarni tuzatib qayta yuklang yoki faqat to‘g‘ri qatorlarni import qilishni tasdiqlang.', ['count' => $batch->error_rows]), [], 'has_errors');
            }

            $toImport = $this->selectRows($batch, $options['duplicate_strategy'] ?? 'skip', $options['row_overrides'] ?? []);
            if ($toImport === 0) {
                throw new BusinessRuleException(__('Import qilinadigan qator qolmadi.'), [], 'nothing_to_import');
            }

            $batch->update([
                'status' => $toImport > (int) config('procurement.imports.sync_row_limit', 200) ? 'queued' : 'processing',
                'options' => array_merge($batch->options ?? [], [
                    'duplicate_strategy' => $options['duplicate_strategy'] ?? 'skip',
                    'row_overrides' => $options['row_overrides'] ?? [],
                    'confirmed_by' => $user->id,
                ]),
            ]);

            return $batch;
        });

        if ($batch->status === 'queued') {
            ProcessImportBatch::dispatch($batch->id)->onQueue('imports');
        } else {
            $this->execute($batch);
        }

        return $batch->fresh();
    }

    /** Barcha tanlangan qatorlarni bitta tranzaksiyada yozadi: yoki hammasi, yoki hech biri. */
    public function execute(ImportBatch $batch): void
    {
        $importer = $this->importer($batch->type);
        $user = User::withTrashed()->findOrFail($batch->options['confirmed_by'] ?? $batch->user_id);
        $strategy = $batch->options['duplicate_strategy'] ?? 'skip';

        try {
            DB::transaction(function () use ($batch, $importer, $user, $strategy) {
                $batch->update(['status' => 'processing']);
                $target = $importer->lockTarget($batch->target_id);
                $existing = $importer->existingKeys($target);
                $imported = 0;
                $lateDuplicates = [];

                ImportRow::query()->where('import_batch_id', $batch->id)->where('decision', 'import')
                    ->orderBy('id')
                    ->chunkById(500, function ($rows) use ($importer, $target, $batch, $strategy, &$imported, &$existing, &$lateDuplicates) {
                        $importedIds = [];
                        foreach ($rows as $row) {
                            $data = $row->data['values'];
                            $key = $importer->duplicateKey($data);
                            // Preview’dan keyin boshqa yo‘l bilan qo‘shilgan yozuv bilan takrorlanish
                            if ($row->status === 'valid' && $key !== null && isset($existing[$key]) && $strategy === 'skip') {
                                $lateDuplicates[] = $row->id;

                                continue;
                            }
                            $importer->importRow($target, $data, $batch);
                            if ($key !== null) {
                                $existing[$key] = __(':row-qator', ['row' => $row->row_number]);
                            }
                            $importedIds[] = $row->id;
                        }
                        if ($importedIds) {
                            ImportRow::query()->whereIn('id', $importedIds)->update(['status' => 'imported']);
                        }
                        $imported += count($importedIds);
                    });

                if ($lateDuplicates) {
                    ImportRow::query()->whereIn('id', $lateDuplicates)->update(['status' => 'skipped', 'decision' => 'skip', 'message' => __('Import paytida allaqachon mavjud edi')]);
                }
                $skipped = ImportRow::query()->where('import_batch_id', $batch->id)->where('decision', 'skip')->whereIn('status', ['valid', 'duplicate'])->update(['status' => 'skipped']);

                $batch->update([
                    'status' => 'completed',
                    'imported_rows' => $imported,
                    'skipped_rows' => $skipped + count($lateDuplicates),
                    'completed_at' => now(),
                ]);
                $importer->finish($target, $batch, $user);
            });
        } catch (Throwable $e) {
            $batch->refresh()->update([
                'status' => 'failed',
                'failed_rows' => ImportRow::query()->where('import_batch_id', $batch->id)->where('decision', 'import')->count(),
                'error_message' => $e instanceof BusinessRuleException ? $e->getMessage() : __('Import vaqtida kutilmagan xato yuz berdi. Hech qanday ma’lumot yozilmadi.'),
                'completed_at' => now(),
            ]);
            if (! $e instanceof BusinessRuleException) {
                report($e);
            }
        }
    }

    public function cancel(ImportBatch $batch): ImportBatch
    {
        $updated = ImportBatch::query()->whereKey($batch->id)->where('status', 'previewed')->update(['status' => 'cancelled', 'completed_at' => now()]);
        if (! $updated) {
            throw new BusinessRuleException(__('Faqat tasdiqlanmagan importni bekor qilish mumkin.'));
        }

        return $batch->fresh();
    }

    /** Qarorlar: to‘g‘ri qatorlar — import, takroriylar — strategiya bo‘yicha, alohida qatorlar — override. */
    private function selectRows(ImportBatch $batch, string $strategy, array $overrides): int
    {
        $rows = ImportRow::query()->where('import_batch_id', $batch->id);
        (clone $rows)->where('status', 'valid')->update(['decision' => 'import']);
        (clone $rows)->where('status', 'duplicate')->update(['decision' => $strategy === 'import' ? 'import' : 'skip']);
        (clone $rows)->where('status', 'invalid')->update(['decision' => null]);

        foreach ($overrides as $rowNumber => $decision) {
            if (in_array($decision, ['import', 'skip'], true)) {
                (clone $rows)->where('row_number', (int) $rowNumber)->whereIn('status', ['valid', 'duplicate'])->update(['decision' => $decision]);
            }
        }

        return (clone $rows)->where('decision', 'import')->count();
    }
}
