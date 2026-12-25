<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'shop_id', 'quantity', 'type', 'note', 'created_by'])]
class StockMovement extends Model
{
    public const TYPES = ['add' => 'إضافة', 'remove' => 'سحب', 'count' => 'جرد'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
