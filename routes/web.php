<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InstallmentController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\OfflineInvoiceController;
use App\Http\Controllers\OwnerWithdrawalController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalaryController;
use App\Http\Controllers\SellerSummaryController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VerifyInvoiceController;
use App\Http\Controllers\WithdrawalController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:30,1');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // تحويل وسيط فقط: نُبقي رسائل النجاح/الخطأ (flash) للصفحة التي نحوّل إليها، وإلا ضاعت هنا
    Route::get('/', function (Request $request) {
        $request->session()->reflash();

        return redirect()->route($request->user()->isAdmin() ? 'dashboard' : 'invoices.create');
    })->name('home');

    Route::get('/account/password', [AccountController::class, 'edit'])->name('account.password');
    Route::put('/account/password', [AccountController::class, 'update'])->name('account.password.update');

    // الفواتير: البائع والمدير
    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
    Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    Route::get('/invoices/verify', VerifyInvoiceController::class)->middleware('throttle:60,1')->name('invoices.verify');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');

    // أقساط الزبائن: البائع يحصّل على فواتيره
    Route::get('/installments', [InstallmentController::class, 'index'])->name('installments.index');
    Route::post('/invoices/{invoice}/payments', [InstallmentController::class, 'store'])->name('invoices.payments.store');

    // فواتير حُفظت على الجهاز بدون إنترنت، يرسلها المتصفح عند عودة الاتصال (JSON)
    Route::post('/offline/invoices', [OfflineInvoiceController::class, 'store'])
        ->middleware('throttle:120,1')
        ->name('offline.invoices.store');
    Route::get('/offline/ping', [OfflineInvoiceController::class, 'ping'])->name('offline.ping');

    Route::get('/my-summary', SellerSummaryController::class)->name('seller.summary');

    // راتب البائع ومستحقاته والسحب منها
    Route::get('/my-salary', [SalaryController::class, 'mine'])->name('salary.mine');
    Route::post('/my-salary/withdraw', [SalaryController::class, 'withdraw'])->name('salary.withdraw');

    // المصاريف: البائع يسجّل مصاريف محلاته ويرى ما سجّله (التعديل والحذف للمدير فقط)
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('/expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');

    // المدير فقط
    Route::middleware('role:admin')->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/reports', ReportController::class)->name('reports');

        Route::get('/invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
        Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
        Route::post('/invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');
        Route::post('/invoices/{invoice}/restore', [InvoiceController::class, 'restore'])->name('invoices.restore');

        Route::delete('/invoice-payments/{payment}', [InstallmentController::class, 'destroy'])->name('invoice-payments.destroy');

        Route::resource('products', ProductController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('products/{product}/stock', [ProductController::class, 'adjustStock'])->name('products.stock.store');

        Route::resource('shops', ShopController::class);
        Route::patch('/shops/{shop}/toggle', [ShopController::class, 'toggle'])->name('shops.toggle');

        Route::resource('users', UserController::class)->except('show');
        Route::patch('/users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');

        Route::get('/salaries', [SalaryController::class, 'index'])->name('salaries.index');
        Route::get('/salaries/{user}', [SalaryController::class, 'show'])->name('salaries.show');
        Route::put('/salaries/{user}', [SalaryController::class, 'update'])->name('salaries.update');
        Route::post('/salaries/{user}/payouts', [SalaryController::class, 'pay'])->name('salaries.pay');
        Route::delete('/salary-payouts/{payout}', [SalaryController::class, 'destroyPayout'])->name('salary-payouts.destroy');

        Route::get('/expense-categories', [ExpenseCategoryController::class, 'index'])->name('expense-categories.index');
        Route::post('/expense-categories', [ExpenseCategoryController::class, 'store'])->name('expense-categories.store');
        Route::put('/expense-categories/{category}', [ExpenseCategoryController::class, 'update'])->name('expense-categories.update');
        Route::delete('/expense-categories/{category}', [ExpenseCategoryController::class, 'destroy'])->name('expense-categories.destroy');

        Route::resource('expenses', ExpenseController::class)->only(['edit', 'update', 'destroy']);
        Route::resource('withdrawals', WithdrawalController::class)->only(['index', 'create', 'store']);
        Route::resource('owner-withdrawals', OwnerWithdrawalController::class)
            ->except('show')->parameters(['owner-withdrawals' => 'withdrawal']);
    });
});
