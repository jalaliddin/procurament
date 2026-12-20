<?php

namespace App\Contracts;

use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/** Excel import turi (talabnoma bandlari, ombor qoldiqlari). */
interface Importer
{
    public function type(): string;

    /** @return class-string<Model> */
    public function targetClass(): string;

    public function targetLabel(Model $target): string;

    /** @return array<string, array{label: string, aliases?: string[]}> */
    public function columns(): array;

    /** @return array<int, string[]> */
    public function requiredGroups(): array;

    public function canImport(User $user, Model $target): bool;

    /** Qatorlar validatsiyasidan oldin lug‘atlarni yuklash (kodlar, birliklar). */
    public function prepare(Model $target, array $rows): void;

    /** @return array{data: array, errors: array<int, array{field: string, message: string}>} */
    public function validateRow(array $values): array;

    public function duplicateKey(array $data): ?string;

    /** @return array<string, string> mavjud yozuvlar: kalit => izoh («3-band») */
    public function existingKeys(Model $target): array;

    /** Tranzaksiya ichida: maqsadni bloklaydi va import hali mumkinligini tekshiradi. */
    public function lockTarget(int $targetId): Model;

    public function importRow(Model $target, array $data, ImportBatch $batch): void;

    public function finish(Model $target, ImportBatch $batch, User $user): void;

    public function template(): Spreadsheet;
}
