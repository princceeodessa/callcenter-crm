<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;

/** Передача денег из кассы кроссовок (страница «Касса»), см. App\Support\Sales\CashBox. */
class CashHandover extends Model
{
    use BelongsToAccount;

    protected $fillable = [
        'account_id', 'from_at', 'handed_at', 'carry', 'expected', 'amount', 'sales_count', 'revenue', 'cost', 'profit',
        'expenses', 'received_by', 'note', 'user_id',
    ];

    protected $casts = [
        'from_at' => 'datetime',
        'handed_at' => 'datetime',
        'carry' => 'decimal:2',
        'expected' => 'decimal:2',
        'amount' => 'decimal:2',
        'revenue' => 'decimal:2',
        'cost' => 'decimal:2',
        'profit' => 'decimal:2',
        'expenses' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
