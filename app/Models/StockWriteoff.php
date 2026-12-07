<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Пара ушла со склада без продажи (07.12.2026): в продажи, кассу и прибыль не идёт. Оформляет продавец или руководитель
 * в «Продаже» → «Списать без продажи»; список — страница «Списания», отменить (пара вернётся на склад) — руководитель и владелец.
 */
class StockWriteoff extends Model
{
    use BelongsToAccount;

    public const REASONS = [
        'supplier_return' => 'Возврат поставщику',
        'owner' => 'Взял Рустам',
        'gift' => 'Подарок / бартер',
        'other' => 'Другое',
    ];

    protected $fillable = [
        'account_id', 'warehouse_item_id', 'quantity', 'white_qty', 'reason', 'note', 'unit_cost', 'written_at', 'user_id',
        'cancelled_at', 'cancelled_by',
    ];

    protected $casts = [
        'written_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'unit_cost' => 'decimal:2',
    ];

    public function item()
    {
        return $this->belongsTo(WarehouseItem::class, 'warehouse_item_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('cancelled_at');
    }

    public function getReasonLabelAttribute(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }

    /** закупка всех списанных пар; закупа нет — null */
    public function getCostAttribute(): ?float
    {
        return $this->unit_cost !== null ? round((float) $this->unit_cost * (int) $this->quantity, 2) : null;
    }
}
