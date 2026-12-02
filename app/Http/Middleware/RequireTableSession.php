<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTableSession
{
    /**
     * Require a verified table QR session (or authenticated user) for customer ordering routes.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        if ($request->session()->has('order_table_token') || ($user && ! $user->is_guest)) {
            return $next($request);
        }

        return redirect()->route('home')->with('error', 'Please scan the QR code at your table first.');
    }
}
