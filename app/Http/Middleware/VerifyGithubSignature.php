<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class VerifyGithubSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('services.github.webhook_secret');

        // Without a secret anyone could compute a "valid" signature.
        if (! is_string($secret) || $secret === '') {
            Log::error('Webhook rejected: DEVSYNC_GITHUB_WEBHOOK_SECRET is not set.');

            return response()->json(['message' => 'Webhooks are not configured.'], 503);
        }

        // Sign the raw body: decoding and re-encoding JSON could change it.
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        // hash_equals takes the same time wherever the first difference is, so
        // response times do not help an attacker guess the signature.
        if (! hash_equals($expected, (string) $request->header('X-Hub-Signature-256'))) {
            Log::warning('Webhook rejected: invalid signature.', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        return $next($request);
    }
}
