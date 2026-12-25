<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['name', 'username', 'phone', 'role', 'commission_rate', 'is_active', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_SELLER = 'seller';

    public const ROLES = [
        self::ROLE_ADMIN => 'مدير',
        self::ROLE_SELLER => 'بائع',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'commission_rate' => 'decimal:2',
            'salary_amount' => 'decimal:2',
            'salary_starts_on' => 'date',
            'salary_accrued_until' => 'date',
        ];
    }

    public function shops(): BelongsToMany
    {
        return $this->belongsToMany(Shop::class)->withTimestamps();
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isSeller(): bool
    {
        return $this->role === self::ROLE_SELLER;
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }

    /**
     * المحلات التي يمكن لهذا المستخدم إصدار فواتير لها.
     * المدير: كل المحلات الفعّالة. البائع: المحلات الفعّالة المربوط بها.
     */
    public function sellableShops(): \Illuminate\Support\Collection
    {
        $query = $this->isAdmin() ? Shop::query() : $this->shops();

        return $query->where('shops.is_active', true)->orderBy('shops.name')->get();
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
