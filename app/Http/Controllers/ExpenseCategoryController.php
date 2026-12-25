<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseCategoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('expenses/Categories', [
            'categories' => ExpenseCategory::query()->withCount('expenses')->orderBy('name')->get()
                ->map(fn (ExpenseCategory $category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'expenses_count' => (int) $category->expenses_count,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('expense_categories', 'name')],
        ], [], ['name' => 'اسم النوع']);

        ExpenseCategory::create($data);

        return back()->with('success', "تمت إضافة النوع «{$data['name']}».");
    }

    public function update(Request $request, ExpenseCategory $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('expense_categories', 'name')->ignore($category->id)],
        ], [], ['name' => 'اسم النوع']);

        $category->update($data);

        return back()->with('success', 'تم حفظ الاسم الجديد.');
    }

    public function destroy(ExpenseCategory $category): RedirectResponse
    {
        if ($category->expenses()->exists()) {
            return back()->with('error', "لا يمكن حذف «{$category->name}» لأنه مستخدم في مصاريف مسجلة.");
        }

        $category->delete();

        return back()->with('success', 'تم حذف النوع.');
    }
}
