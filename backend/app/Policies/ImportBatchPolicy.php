<?php

namespace App\Policies;

use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ImportBatchPolicy
{
    /** Yuklagan shaxs yoki maqsad obyektni ko‘ra oladigan foydalanuvchi. */
    public function view(User $user, ImportBatch $batch): bool
    {
        if ($batch->user_id === $user->id) {
            return true;
        }
        $target = $batch->target;

        return $target !== null && Gate::forUser($user)->allows('view', $target);
    }

    /** Tasdiqlash/bekor qilish — faqat yuklagan shaxs. */
    public function manage(User $user, ImportBatch $batch): bool
    {
        return $batch->user_id === $user->id;
    }
}
