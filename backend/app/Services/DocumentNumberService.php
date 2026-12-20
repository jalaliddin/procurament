<?php

namespace App\Services;

use App\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;

/**
 * Noyob, ketma-ket hujjat raqamlari: PR-2026-000001 (xarid so‘rovi), TX-2026-00001 (SSC topshiriq xati),
 * OB-2026-00001 (ombor harakatlari jurnali).
 * document_sequences qatori lockForUpdate bilan qulflanadi.
 */
class DocumentNumberService
{
    public const PADDING = ['PR' => 6, 'TX' => 5, 'OB' => 5];

    public function next(string $type, ?int $year = null): string
    {
        $year ??= (int) now(config('app.display_timezone'))->format('Y');

        return DB::transaction(function () use ($type, $year) {
            // Avval bloklamasdan tekshiramiz: mavjud qatorga INSERT IGNORE shared lock oladi va
            // keyingi FOR UPDATE bilan parallel tranzaksiyalarda deadlock’ga olib keladi.
            $query = fn () => DocumentSequence::query()->where('type', $type)->where('year', $year);
            if (! $query()->exists()) {
                DocumentSequence::query()->insertOrIgnore([
                    'type' => $type, 'year' => $year, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $sequence = $query()->lockForUpdate()->firstOrFail();
            $sequence->increment('last_number');

            return sprintf('%s-%d-%s', $type, $year, str_pad((string) $sequence->last_number, self::PADDING[$type] ?? 5, '0', STR_PAD_LEFT));
        }, 3);
    }
}
