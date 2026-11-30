<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;

/** Цифры блока «Вложения и поставщики» на одно сохранение (сводка кроссовок), см. App\Support\Sales\OwnerBalance. */
class OwnerBalance extends Model
{
    use BelongsToAccount;

    protected $fillable = ['account_id', 'values', 'note', 'user_id'];

    protected $casts = [
        'values' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
