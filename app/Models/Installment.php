<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** قسط مجدول. ما سُدد منه يُحسب من الدفعات (الأقدم أولاً) ولا يُخزَّن. */
#[Fillable(['invoice_id', 'sequence', 'due_date', 'amount'])]
class Installment extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['due_date' => 'date', 'amount' => 'decimal:2'];
    }
}
