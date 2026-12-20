<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramAccount extends Model
{
    protected $fillable = ['user_id', 'chat_id', 'username', 'link_token_hash', 'link_token_expires_at', 'linked_at', 'is_active'];

    protected $hidden = ['link_token_hash'];

    protected function casts(): array
    {
        return ['link_token_expires_at' => 'datetime', 'linked_at' => 'datetime', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isLinked(): bool
    {
        return $this->chat_id !== null && $this->is_active;
    }
}
