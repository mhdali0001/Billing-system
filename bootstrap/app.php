<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IgnoreArrayQueryParameters;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'active' => EnsureUserIsActive::class,
        ]);

        $middleware->web(append: [
            IgnoreArrayQueryParameters::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // صفحات الأخطاء بواجهة Vue (صفحة Error). خطأ 500 في وضع التطوير يبقى صفحة Laravel التفصيلية.
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            $status = $response->getStatusCode();

            // 303 لا 302: هذا الخطأ يقع قبل وسيط Inertia، و302 بعد PUT/DELETE يجعل المتصفح يكرر نفس الطلب
            // طلبات JSON (مزامنة الفواتير المحفوظة بدون إنترنت) تأخذ 419 كما هو، فيجدّد المتصفح الرمز ويعيد المحاولة
            if ($status === 419 && ! $request->expectsJson()) {
                return back(303)->with('error', 'انتهت صلاحية الصفحة بسبب عدم النشاط. أعد المحاولة.');
            }

            if (in_array($status, [403, 404, 429, 500, 503], true)
                && ! ($status === 500 && config('app.debug'))
                && ! $request->expectsJson()) {
                return Inertia::render('Error', ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            return $response;
        });
    })->create();
