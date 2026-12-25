<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Shop;
use App\Models\StockMovement;
use App\Services\StockService;
use App\Support\Digits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** المنتجات (للمدير). قائمة مساعدة فقط: الفاتورة لا تُلزم بالاختيار منها. */
class ProductController extends Controller
{
    public function __construct(private readonly StockService $stock) {}

    public function index(Request $request): Response
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $products = Product::query()
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')
            ->paginate(30)
            ->withQueryString();

        $ids = $products->getCollection()->modelKeys();
        $balances = $this->stock->balances($ids);
        $movements = StockMovement::query()->with('shop')->whereIn('product_id', $ids)->latest('id')->get()->groupBy('product_id');
        $shops = Shop::query()->orderBy('name')->get(['id', 'name', 'is_active']);

        return Inertia::render('products/Index', [
            'products' => $products->through(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'unit_price' => $product->unit_price,
                'unit_cost' => $product->unit_cost,
                // المحلات المتابَع فيها المنتج فقط
                'stock' => $shops->filter(fn (Shop $shop) => isset($balances[$product->id][$shop->id]))
                    ->map(fn (Shop $shop) => ['shop_id' => $shop->id, 'shop' => $shop->name, 'quantity' => $balances[$product->id][$shop->id]])
                    ->values(),
                'movements' => ($movements[$product->id] ?? collect())->take(6)->map(fn (StockMovement $movement) => [
                    'id' => $movement->id,
                    'date' => $movement->created_at->format('Y/m/d'),
                    'shop' => $movement->shop->name,
                    'type' => StockMovement::TYPES[$movement->type],
                    'quantity' => (float) $movement->quantity,
                    'note' => $movement->note,
                ])->values(),
            ]),
            'shops' => $shops->where('is_active', true)->map(fn (Shop $shop) => ['id' => $shop->id, 'name' => $shop->name])->values(),
            'filters' => ['q' => $search],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        // الكمية الأولى اختيارية: محل وعدد معاً أو لا شيء
        $request->merge(['quantity' => Digits::normalize($request->input('quantity'))]);
        $opening = $request->validate([
            'shop_id' => ['nullable', 'required_with:quantity', Rule::exists('shops', 'id')->where('is_active', true)],
            'quantity' => ['nullable', 'required_with:shop_id', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999'],
        ], [], ['shop_id' => 'المحل', 'quantity' => 'العدد']);

        DB::transaction(function () use ($data, $opening, $request) {
            $product = Product::create($data);
            if (isset($opening['shop_id'], $opening['quantity'])) {
                $this->stock->record($product, (int) $opening['shop_id'], 'add', (float) $opening['quantity'], null, $request->user());
            }
        });

        return back()->with('success', 'تمت إضافة المنتج.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);
        DB::transaction(fn () => $this->stock->rename($product, $data, $request->user()));

        return back()->with('success', 'تم حفظ المنتج.');
    }

    public function adjustStock(Request $request, Product $product): RedirectResponse
    {
        $request->merge(['quantity' => Digits::normalize($request->input('quantity'))]);
        $data = $request->validate([
            'shop_id' => ['required', Rule::exists('shops', 'id')->where('is_active', true)],
            'type' => ['required', Rule::in(array_keys(StockMovement::TYPES))],
            'quantity' => ['required', 'numeric', 'decimal:0,2', $request->input('type') === 'count' ? 'min:0' : 'min:0.01', 'max:99999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], ['shop_id' => 'المحل', 'type' => 'العملية', 'quantity' => 'العدد', 'note' => 'الملاحظة']);

        DB::transaction(fn () => $this->stock->record($product, (int) $data['shop_id'], $data['type'], (float) $data['quantity'], $data['note'] ?? null, $request->user()));

        return back()->with('success', 'تم تحديث المخزن.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return back()->with('success', 'تم حذف المنتج. الفواتير السابقة لا تتأثر.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Product $product = null): array
    {
        // الاسم يُنظَّف كما تُنظَّف أسماء أسطر الفواتير حتى يتطابقا
        $name = $request->input('name');
        $request->merge([
            'name' => is_string($name) ? Str::squish($name) : $name,
            'unit_price' => Digits::normalize($request->input('unit_price')),
            'unit_cost' => Digits::normalize($request->input('unit_cost')),
        ]);

        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('products', 'name')->ignore($product?->id)],
            'unit_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'unit_cost' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
        ], ['name.unique' => 'هذا المنتج مضاف من قبل.'], ['name' => 'اسم المنتج', 'unit_price' => 'السعر', 'unit_cost' => 'التكلفة']);
    }
}
