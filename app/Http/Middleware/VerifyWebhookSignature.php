
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class VerifyWebhookSignature
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $secret = config('webhook-verification.secret');

        if (! is_string($secret) || $secret === '') {
            return response()->json([
                'message' => 'Webhook verification is not configured.',
            ], 503);
        }

        $deliveryId = $request->header('X-Webhook-Id');
        $timestamp = $request->header('X-Webhook-Timestamp');
        $signature = $request->header('X-Webhook-Signature');

        if (
            ! is_string($deliveryId) ||
            ! preg_match('/^[A-Za-z0-9._:-]{1,200}$/', $deliveryId) ||
            ! is_string($timestamp) ||
            ! ctype_digit($timestamp) ||
            ! is_string($signature) ||
            ! preg_match('/^sha256=[a-f0-9]{64}$/i', $signature)
        ) {
            return response()->json([
                'message' => 'Invalid webhook headers.',
            ], 401);
        }

        $tolerance = (int) config(
            'webhook-verification.timestamp_tolerance',
            300
        );

        if (
            $tolerance < 0 ||
            abs(now()->timestamp - (int) $timestamp) > $tolerance
        ) {
            return response()->json([
                'message' => 'Webhook timestamp is expired.',
            ], 401);
        }

        $rawBody = $request->getContent();

        $signedMessage = $deliveryId
            . '.'
            . $timestamp
            . '.'
            . $rawBody;

        $expectedSignature = 'sha256=' . hash_hmac(
            'sha256',
            $signedMessage,
            $secret
        );

        if (! hash_equals(
            $expectedSignature,
            strtolower($signature)
        )) {
            return response()->json([
                'message' => 'Invalid webhook signature.',
            ], 401);
        }

        $replayTtl = (int) config(
            'webhook-verification.replay_ttl',
            600
        );

        if ($replayTtl <= 0) {
            return response()->json([
                'message' => 'Webhook replay protection is not configured.',
            ], 503);
        }

        $cacheKey = 'webhook:replay:' . hash(
            'sha256',
            $deliveryId
        );

        if (! Cache::add($cacheKey, true, $replayTtl)) {
            return response()->json([
                'message' => 'Webhook delivery already processed.',
            ], 409);
        }

        return $next($request);
    }
}
