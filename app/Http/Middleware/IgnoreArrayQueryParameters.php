<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * فلاتر الصفحات (?q=...&shop_id=...&period=...) كلها قيم نصية مفردة.
 * رابط مثل ?q[]=x كان يُسقط الصفحة بخطأ 500 عند عرض القيمة في الواجهة، لذلك تُحذف المصفوفات من الرابط.
 */
class IgnoreArrayQueryParameters
{
    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->query->all() as $key => $value) {
            if (is_array($value)) {
                $request->query->remove($key);
            }
        }

        return $next($request);
    }
}
