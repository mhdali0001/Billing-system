<?php

namespace App\Models;

use App\Support\VerifyCode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'number', 'verify_code', 'year', 'sequence', 'shop_id', 'user_id', 'customer_name', 'customer_phone',
    'invoice_date', 'subtotal', 'discount', 'total', 'total_cost', 'profit', 'commission_rate', 'commission',
    'status', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'notes', 'created_by',
    'client_uuid', 'offline_created_at',
    'payment_type', 'installments_count', 'installment_frequency', 'first_due_date', 'paid', 'next_due_date',
])]
class Invoice extends Model
{
    protected static function booted(): void
    {
        // يُولَّد مرة واحدة عند الإنشاء ولا يتغير
        static::creating(function (Invoice $invoice) {
            $code = $invoice->client_uuid ? VerifyCode::fromUuid($invoice->client_uuid) : VerifyCode::random();
            while (static::query()->where('verify_code', $code)->exists()) {
                $code = VerifyCode::random();
            }
            $invoice->verify_code = $code;
        });
    }

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CANCELLED = 'cancelled';

    public const PAYMENT_CASH = 'cash';

    public const PAYMENT_INSTALLMENT = 'installment';

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'cancelled_at' => 'datetime',
            'offline_created_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'profit' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'commission' => 'decimal:2',
            'first_due_date' => 'date',
            'next_due_date' => 'date',
            'paid' => 'decimal:2',
            'installments_count' => 'integer',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('id');
    }

    /** أُدخلت على جهاز البائع بدون إنترنت ثم أُرسلت لاحقاً */
    public function wasEnteredOffline(): bool
    {
        return $this->offline_created_at !== null;
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function isInstallment(): bool
    {
        return $this->payment_type === self::PAYMENT_INSTALLMENT;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /** الفواتير التي تدخل في الحسابات (غير الملغاة) */
    public function scopeCounted(Builder $query): void
    {
        $query->where('invoices.status', self::STATUS_ACTIVE);
    }
}
