<?php

namespace App\Http\Middleware;

use App\Support\DateRange;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * القالب الجذري الذي يُحمَّل في أول زيارة (resources/views/app.blade.php).
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * البيانات المشتركة لكل الصفحات. كل ما يُرسل هنا يصل للمتصفح، فلا نرسل إلا الضروري.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'auth' => fn () => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'username' => $request->user()->username,
                    'role' => $request->user()->role,
                    'role_label' => $request->user()->roleLabel(),
                    'is_admin' => $request->user()->isAdmin(),
                ] : null,
            ],
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            // تاريخ اليوم بتوقيت الخادم (دمشق)، لا بتوقيت جهاز المستخدم
            'today' => fn () => today()->toDateString(),
            'periods' => DateRange::PERIODS,
        ];
    }
}
