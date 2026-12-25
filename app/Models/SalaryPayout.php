<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مبلغ سحبه البائع من راتبه وعمولاته. ليس من سحوبات المالك (withdrawals). */
#[Fillable(['user_id', 'currency', 'syp_amount', 'exchange_rate', 'amount', 'paid_on', 'note', 'created_by'])]
class SalaryPayout extends Model
{
    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
