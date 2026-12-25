<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;

/**
 * المخزن: الموجود = مجموع الحركات − ما بيع في فواتير المحل الفعّالة التي تحمل اسم المنتج،
 * منذ أول حركة للمنتج في ذلك المحل. يُحسب ولا يُخزَّن، فالإلغاء والتعديل ومزامنة
 * فواتير بدون إنترنت تنعكس وحدها. المنتج بلا حركات في محلٍّ غير متابَع فيه.
 */
class StockService
{
    /**
     * @param  array<int, int>  $productIds
     * @return array<int, array<int, float>> [product_id => [shop_id => الموجود]]
     */
    public function balances(array $productIds): array
    {
        $balances = [];

        $moved = StockMovement::query()
            ->whereIn('product_id', $productIds)
            ->selectRaw('product_id, shop_id, SUM(quantity) as quantity')
            ->groupBy('product_id', 'shop_id')
            ->toBase()
            ->get();

        foreach ($moved as $row) {
            $balances[$row->product_id][$row->shop_id] = (float) $row->quantity;
        }

        $since = StockMovement::query()
            ->whereIn('product_id', $productIds)
            ->selectRaw('product_id, shop_id, MIN(created_at) as since')
            ->groupBy('product_id', 'shop_id');

        $sold = InvoiceItem::query()
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('products', 'products.name', '=', 'invoice_items.product_name')
            ->joinSub($since, 'tracked', fn ($join) => $join
                ->on('tracked.product_id', '=', 'products.id')
                ->on('tracked.shop_id', '=', 'invoices.shop_id'))
            ->where('invoices.status', Invoice::STATUS_ACTIVE)
            ->whereRaw('COALESCE(invoices.offline_created_at, invoices.created_at) >= tracked.since')
            ->selectRaw('products.id as product_id, invoices.shop_id as shop_id, SUM(invoice_items.quantity) as quantity')
            ->groupBy('products.id', 'invoices.shop_id')
            ->toBase()
            ->get();

        foreach ($sold as $row) {
            $balances[$row->product_id][$row->shop_id] = round($balances[$row->product_id][$row->shop_id] - (float) $row->quantity, 2);
        }

        return $balances;
    }

    /** $type: add إضافة كمية، remove سحب كمية، count جرد (الكمية = الموجود فعلاً). */
    public function record(Product $product, int $shopId, string $type, float $quantity, ?string $note, User $by): void
    {
        $delta = match ($type) {
            'add' => $quantity,
            'remove' => -$quantity,
            'count' => round($quantity - ($this->balances([$product->id])[$product->id][$shopId] ?? 0), 2),
        };

        StockMovement::create([
            'product_id' => $product->id,
            'shop_id' => $shopId,
            'quantity' => $delta,
            'type' => $type,
            'note' => $note,
            'created_by' => $by->id,
        ]);
    }

    /** تغيير اسم المنتج يغيّر الفواتير المطابقة له: يُسجَّل جرد يُبقي الموجود كما كان. */
    public function rename(Product $product, array $attributes, User $by): void
    {
        $before = $this->balances([$product->id])[$product->id] ?? [];
        $product->update($attributes);

        if (! $product->wasChanged('name')) {
            return;
        }

        $after = $this->balances([$product->id])[$product->id] ?? [];
        foreach ($before as $shopId => $quantity) {
            if (abs($quantity - $after[$shopId]) >= 0.005) {
                $this->record($product, $shopId, 'count', $quantity, 'تغيير اسم المنتج', $by);
            }
        }
    }
}
