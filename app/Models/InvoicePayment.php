<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مبلغ حُصّل من الزبون على فاتورة تقسيط. */
#[Fillable(['invoice_id', 'amount', 'paid_on', 'is_down_payment', 'note', 'received_by'])]
class InvoicePayment extends Model
{
    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'decimal:2', 'is_down_payment' => 'boolean'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
