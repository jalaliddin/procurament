<?php

namespace App\Contracts;

use Illuminate\Database\Eloquent\Model;

/** Fayl tuzilishi oddiy jadvaldan farq qiladigan import (masalan, bir nechta bo‘limli 1C hisoboti). */
interface CustomReader
{
    /**
     * @param  array<string, mixed>  $options  yuklashdagi tanlovlar (masalan, hisobot bo‘limi)
     * @return array<int, array<string, mixed>> Excel qator raqami => qiymatlar
     */
    public function readRows(Model $target, string $path, array $options): array;

    /** Preview bilan birga saqlanadi; «summary» kaliti foydalanuvchiga ko‘rsatiladi. */
    public function previewOptions(Model $target): array;
}
