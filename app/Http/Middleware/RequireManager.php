<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireManager
{
    /**
     * يوجّه الزائر إلى صفحة الدخول ويسمح للمدير وحده بفتح لوحة الإدارة
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            return redirect()->route('admin.login');
        }
        abort_unless($request->user()->is_manager, 403);

        return $next($request);
    }
}
