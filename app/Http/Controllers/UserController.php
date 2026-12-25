<?php

namespace App\Http\Controllers;

use App\Models\SalaryEntry;
use App\Models\SalaryPayout;
use App\Models\Shop;
use App\Models\User;
use App\Services\SalaryService;
use App\Support\Digits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        $users = User::query()
            ->with('shops:id,name')
            ->withCount('invoices')
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $me = request()->user();

        return Inertia::render('users/Index', [
            'users' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'role' => $user->role,
                'role_label' => $user->roleLabel(),
                'is_admin' => $user->isAdmin(),
                'is_active' => (bool) $user->is_active,
                'is_self' => $user->is($me),
                'commission_rate' => $user->isSeller() ? (float) $user->commission_rate : null,
                'invoices_count' => (int) $user->invoices_count,
                'shops' => $user->shops->pluck('name')->values(),
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('users/Form', [
            'user' => null,
            'shops' => $this->shopOptions(),
            'linked' => [],
            'roles' => User::ROLES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $user = User::create($data);
        $user->shops()->sync($user->isSeller() ? ($data['shop_ids'] ?? []) : []);

        return redirect()->route('users.index')->with('success', "تم إنشاء حساب «{$user->name}».");
    }

    public function edit(User $user): Response
    {
        return Inertia::render('users/Form', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'phone' => $user->phone ?? '',
                'role' => $user->role,
                // 10 وليس 10.00 في حقل الإدخال
                'commission_rate' => (float) $user->commission_rate > 0 ? rtrim(rtrim((string) $user->commission_rate, '0'), '.') : '',
                'is_active' => (bool) $user->is_active,
            ],
            'shops' => $this->shopOptions(),
            'linked' => $user->shops()->pluck('shops.id')->all(),
            'roles' => User::ROLES,
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, Shop> */
    private function shopOptions()
    {
        return Shop::query()->orderBy('name')->get(['id', 'name', 'is_active']);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $isSelf = $request->user()->is($user);

        if ($isSelf && ($data['role'] !== User::ROLE_ADMIN || ! $data['is_active'])) {
            return back()->withInput()->with('error', 'لا يمكنك تعطيل حسابك أو إزالة صلاحية المدير عن نفسك.');
        }

        if ($user->isAdmin() && $user->is_active
            && ($data['role'] !== User::ROLE_ADMIN || ! $data['is_active'])
            && $this->isLastActiveAdmin($user)) {
            return back()->withInput()->with('error', 'يجب أن يبقى مدير واحد فعّال على الأقل.');
        }

        $this->changeStatus($user, fn () => $user->update($data));
        $user->shops()->sync($user->isSeller() ? ($data['shop_ids'] ?? []) : []);

        return redirect()->route('users.index')->with('success', "تم حفظ تعديلات «{$user->name}».");
    }

    public function toggle(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back()->with('error', 'لا يمكنك تعطيل حسابك.');
        }

        if ($user->is_active && $user->isAdmin() && $this->isLastActiveAdmin($user)) {
            return back()->with('error', 'يجب أن يبقى مدير واحد فعّال على الأقل.');
        }

        $this->changeStatus($user, fn () => $user->update(['is_active' => ! $user->is_active]));

        return back()->with('success', $user->is_active
            ? "تم تفعيل حساب «{$user->name}»."
            : "تم تعطيل حساب «{$user->name}». لن يستطيع تسجيل الدخول.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back()->with('error', 'لا يمكنك حذف حسابك.');
        }

        if ($user->invoices()->exists()) {
            return back()->with('error', "لا يمكن حذف «{$user->name}» لأن له فواتير مسجلة. يمكنك تعطيل الحساب بدلاً من ذلك.");
        }

        if (SalaryEntry::query()->where('user_id', $user->id)->exists()
            || SalaryPayout::query()->where('user_id', $user->id)->exists()) {
            return back()->with('error', "لا يمكن حذف «{$user->name}» لأن له رواتب أو سحوبات مسجلة. يمكنك تعطيل الحساب بدلاً من ذلك.");
        }

        if ($user->isAdmin() && $user->is_active && $this->isLastActiveAdmin($user)) {
            return back()->with('error', 'يجب أن يبقى مدير واحد فعّال على الأقل.');
        }

        $name = $user->name;
        $user->delete();

        return redirect()->route('users.index')->with('success', "تم حذف حساب «{$name}».");
    }

    /** ما استُحق من راتب يُسجَّل قبل التغيير، وفترة التعطيل لا يُستحق عنها شيء. */
    private function changeStatus(User $user, \Closure $change): void
    {
        $salaries = app(SalaryService::class);
        $wasSelling = $user->isSeller() && $user->is_active;

        $salaries->accrue($user);
        $change();

        if (! $wasSelling && $user->isSeller() && $user->is_active) {
            $salaries->skipToToday($user);
        }
    }

    private function isLastActiveAdmin(User $user): bool
    {
        return ! User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->exists();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        // اسم المستخدم يُخزَّن بأحرف صغيرة حتى لا يتكرر الحساب بـ Samer و samer
        if (is_string($request->input('username'))) {
            $request->merge(['username' => Str::lower(trim(Digits::normalize($request->input('username'))))]);
        }
        // تقبل 10 أو 10% أو ١٠٪
        $rate = Digits::normalize($request->input('commission_rate'));
        $request->merge(['commission_rate' => is_string($rate) ? trim(str_replace(['%', '٪'], '', $rate)) : $rate]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => [
                'required', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('users', 'username')->ignore($user?->id),
            ],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:6', 'max:100'],
            'commission_rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'is_active' => ['boolean'],
            'shop_ids' => ['array'],
            'shop_ids.*' => ['integer', Rule::exists('shops', 'id')],
        ], [
            'username.regex' => 'اسم المستخدم يجب أن يحتوي على حروف إنجليزية وأرقام فقط (ويمكن استخدام . _ -).',
        ], [
            'name' => 'الاسم',
            'username' => 'اسم المستخدم',
            'phone' => 'الهاتف',
            'role' => 'نوع الحساب',
            'password' => 'كلمة المرور',
            'shop_ids' => 'المحلات',
            'commission_rate' => 'نسبة العمولة',
        ]);

        $data['is_active'] = $request->boolean('is_active');
        // العمولة للبائعين فقط. تغييرها يسري على الفواتير الجديدة؛ القديمة تحتفظ بنسبتها.
        $data['commission_rate'] = $data['role'] === User::ROLE_SELLER ? (($data['commission_rate'] ?? null) ?: 0) : 0;

        return $data;
    }
}
