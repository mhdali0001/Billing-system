<?php

namespace App\Http\Controllers;

use App\Models\Withdrawal;
use App\Support\DateRange;
use App\Support\Digits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OwnerWithdrawalController extends Controller
{
    public function index(Request $request): Response
    {
        $range = DateRange::fromRequest($request, 'month');

        $query = Withdrawal::query()
            ->with('creator')
            ->whereBetween('withdrawal_date', $range->bounds());

        // مجموع كل ساحب في الفترة (قبل البحث، حتى تبقى كل الأسماء ظاهرة للتنقل بينها)
        $byRecipient = (clone $query)->toBase()
            ->selectRaw('recipient, SUM(amount) as total, COUNT(*) as records')
            ->groupBy('recipient')->orderByDesc('total')->get()
            ->map(fn ($row) => ['name' => $row->recipient, 'total' => round((float) $row->total, 2), 'records' => (int) $row->records])
            ->all();

        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        if ($search !== '') {
            $query->where('recipient', 'like', '%'.addcslashes($search, '%_\\').'%');
        }

        $total = (float) (clone $query)->sum('amount');

        $withdrawals = $query->orderByDesc('withdrawal_date')->orderByDesc('id')->paginate(25)->withQueryString()
            ->through(fn (Withdrawal $withdrawal) => [
                'id' => $withdrawal->id,
                'withdrawal_date' => $withdrawal->withdrawal_date->format('Y-m-d'),
                'recipient' => $withdrawal->recipient,
                'reason' => $withdrawal->reason,
                'amount' => $withdrawal->amount,
            ]);

        return Inertia::render('owner-withdrawals/Index', [
            'withdrawals' => $withdrawals,
            'total' => round($total, 2),
            'byRecipient' => $byRecipient,
            'range' => $range->toArray(),
            'filters' => ['q' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('owner-withdrawals/Form', [
            'withdrawal' => null,
            'defaults' => [
                'withdrawal_date' => today()->toDateString(),
            ],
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
                'recipient' => $withdrawal->recipient,
                'amount' => (string) (float) $withdrawal->amount,
                'withdrawal_date' => $withdrawal->withdrawal_date->format('Y-m-d'),
                'reason' => $withdrawal->reason ?? '',
            ],
            'defaults' => null,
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

    /**
     * الأسماء التي سبق إدخالها، الأحدث استعمالاً أولاً.
     *
     * @return array<int, string>
     */
    private function recipients(): array
    {
        return Withdrawal::query()->groupBy('recipient')
            ->orderByRaw('MAX(withdrawal_date) DESC, MAX(id) DESC')
            ->limit(100)->pluck('recipient')->all();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $request->merge(['amount' => Digits::normalize($request->input('amount'))]);

        return $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'withdrawal_date' => ['required', 'date_format:Y-m-d'],
            'recipient' => ['required', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [], [
            'amount' => 'المبلغ',
            'withdrawal_date' => 'التاريخ',
            'recipient' => 'اسم الساحب',
            'reason' => 'السبب',
        ]);
    }
}
