<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Models\Withdrawal;
use App\Support\DateRange;
use App\Support\Digits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OwnerWithdrawalController extends Controller
{
    public function index(Request $request): Response
    {
        $range = DateRange::fromRequest($request, 'month');

        $query = Withdrawal::query()
            ->with(['shop', 'creator'])
            ->whereBetween('withdrawal_date', $range->bounds())
            ->when($request->integer('shop_id'), fn ($q, $id) => $q->where('shop_id', $id));

        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        if ($search !== '') {
            $query->where('recipient', 'like', '%'.addcslashes($search, '%_\\').'%');
        }

        $total = (float) (clone $query)->sum('amount');

        $withdrawals = $query->orderByDesc('withdrawal_date')->orderByDesc('id')->paginate(25)->withQueryString()
            ->through(fn (Withdrawal $withdrawal) => [
                'id' => $withdrawal->id,
                'withdrawal_date' => $withdrawal->withdrawal_date->format('Y-m-d'),
                'shop' => $withdrawal->shop->name,
                'recipient' => $withdrawal->recipient,
                'reason' => $withdrawal->reason,
                'amount' => $withdrawal->amount,
            ]);

        return Inertia::render('owner-withdrawals/Index', [
            'withdrawals' => $withdrawals,
            'total' => round($total, 2),
            'range' => $range->toArray(),
            'filters' => [
                'shop_id' => $request->integer('shop_id') ? (string) $request->integer('shop_id') : '',
                'q' => $search,
            ],
            'shops' => Shop::query()->orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('owner-withdrawals/Form', [
            'withdrawal' => null,
            'defaults' => [
                'shop_id' => $request->integer('shop_id') ?: '',
                'withdrawal_date' => today()->toDateString(),
            ],
            'shops' => Shop::query()->active()->orderBy('name')->get(['id', 'name']),
            'recipients' => $this->recipients(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['created_by'] = $request->user()->id;

        Withdrawal::create($data);

        return redirect()->route('owner-withdrawals.index')->with('success', 'تم تسجيل السحب.');
    }

    public function edit(Withdrawal $withdrawal): Response
    {
        return Inertia::render('owner-withdrawals/Form', [
            'withdrawal' => [
                'id' => $withdrawal->id,
                'shop_id' => $withdrawal->shop_id,
                'recipient' => $withdrawal->recipient,
                'amount' => (string) (float) $withdrawal->amount,
                'withdrawal_date' => $withdrawal->withdrawal_date->format('Y-m-d'),
                'reason' => $withdrawal->reason ?? '',
            ],
            'defaults' => null,
            'shops' => Shop::query()
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $withdrawal->shop_id))
                ->orderBy('name')->get(['id', 'name']),
            'recipients' => $this->recipients(),
        ]);
    }

    public function update(Request $request, Withdrawal $withdrawal): RedirectResponse
    {
        $withdrawal->update($this->validated($request));

        return redirect()->route('owner-withdrawals.index')->with('success', 'تم حفظ تعديلات السحب.');
    }

    public function destroy(Withdrawal $withdrawal): RedirectResponse
    {
        $withdrawal->delete();

        return back()->with('success', 'تم حذف السحب.');
    }

    /** @return array<int, string> */
    private function recipients(): array
    {
        return Withdrawal::query()->distinct()->orderBy('recipient')->limit(100)->pluck('recipient')->all();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $request->merge(['amount' => Digits::normalize($request->input('amount'))]);

        return $request->validate([
            'shop_id' => ['required', 'integer', Rule::exists('shops', 'id')],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'withdrawal_date' => ['required', 'date_format:Y-m-d'],
            'recipient' => ['required', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], [
            'shop_id' => 'المحل',
            'amount' => 'المبلغ',
            'withdrawal_date' => 'التاريخ',
            'recipient' => 'اسم الساحب',
            'reason' => 'السبب',
        ]);
    }
}
