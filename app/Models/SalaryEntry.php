<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** راتب فترة مكتملة. المبلغ محفوظ كما كان وقت الاستحقاق. */
#[Fillable(['user_id', 'type', 'currency', 'period_start', 'period_end', 'amount'])]
class SalaryEntry extends Model
{
    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'amount' => 'decimal:2'];
    }
}
