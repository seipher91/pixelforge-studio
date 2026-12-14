<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pixelforge-Signature: t=<unix timestamp>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">.
 * Checked against the raw body before anything decodes it.
 */
class VerifyPixelforgeSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('pixelforge.webhook_secret');

        // An HMAC keyed with an empty secret is forgeable by anyone: refuse rather than verify.
        // 5xx (not 4xx) because it's our misconfiguration; Pixelforge will retry the delivery.
        if ($secret === '') {
            Log::error('PIXELFORGE_WEBHOOK_SECRET is not set; refusing webhook.');

            abort(500, 'Webhook signing secret is not configured.');
        }

        if (! $this->isValid($request, $secret)) {
            abort(400, 'Invalid Pixelforge signature.');
        }

        return $next($request);
    }

    private function isValid(Request $request, string $secret): bool
    {
        $parts = $this->parseHeader((string) $request->header('Pixelforge-Signature'));
        $timestamp = (int) ($parts['t'] ?? 0);
        $signature = $parts['v1'] ?? '';

        if (abs(now()->getTimestamp() - $timestamp) > config()->integer('pixelforge.webhook_tolerance_seconds')) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * @return array<string, string>
     */
    private function parseHeader(string $header): array
    {
        $parts = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }

        return $parts;
    }
}
