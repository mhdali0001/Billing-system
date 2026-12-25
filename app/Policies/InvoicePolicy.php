<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    /** المدير يرى كل الفواتير، والبائع يرى فواتيره فقط. */
    public function view(User $user, Invoice $invoice): bool
    {
        return $user->isAdmin() || $invoice->user_id === $user->id;
    }

    /** البائع لا يعدّل ولا يلغي بعد الحفظ؛ المدير فقط. */
    public function update(User $user, Invoice $invoice): bool
    {
        return $user->isAdmin();
    }

    public function cancel(User $user, Invoice $invoice): bool
    {
        return $user->isAdmin() && ! $invoice->isCancelled();
    }

    public function restore(User $user, Invoice $invoice): bool
    {
        return $user->isAdmin() && $invoice->isCancelled();
    }
}
