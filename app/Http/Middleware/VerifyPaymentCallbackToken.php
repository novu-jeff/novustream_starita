<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Legacy payment callbacks are not NovuPay's signed webhook.
 * They stay closed unless PAYMENT_CALLBACK_TOKEN is configured and sent.
 */
class VerifyPaymentCallbackToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.payment_callback.token', '');
        $provided = (string) $request->header('X-Payment-Callback-Token', '');

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized',
            ], 401);
        }

        return $next($request);
    }
}
