<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsPro
{
    /**
     * @param  Closure(Request):Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isPro()) {
            if (! $request->expectsJson()) {
                return redirect()->to(route('billing.index') . '#pro')
                    ->with('flash.banner', 'That feature is part of Knuckleball Pro.');
            }

            return response()->json([
                'message' => 'This feature is part of Knuckleball Pro.',
                'upgrade_required' => true,
            ], 403);
        }

        return $next($request);
    }
}
