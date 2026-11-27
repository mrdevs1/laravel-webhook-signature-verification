
<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyWebhookSignature;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class WebhookSignatureTest extends TestCase
{
    private string $secret = 'test-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'webhook-verification.secret' => $this->secret,
            'webhook-verification.timestamp_tolerance' => 300,
            'webhook-verification.replay_ttl' => 600,
        ]);

        Route::post('/testing/webhook', function () {
            return response()->json([
                'message' => 'Webhook accepted',
            ]);
        })->middleware(VerifyWebhookSignature::class);
    }

    private function signedRequest(
        string $deliveryId,
        string $body,
        ?int $timestamp = null
    ): array {
        $timestamp ??= now()->timestamp;

        $message = $deliveryId
            . '.'
            . $timestamp
            . '.'
            . $body;

        $signature = hash_hmac(
            'sha256',
            $message,
            $this->secret
        );

        return [
            'HTTP_X_WEBHOOK_ID' => $deliveryId,
            'HTTP_X_WEBHOOK_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $signature,
            'CONTENT_TYPE' => 'application/json',
        ];
    }

    public function test_valid_webhook_is_accepted(): void
    {
        $body = '{"event":"order.created"}';

        $response = $this->call(
            'POST',
            '/testing/webhook',
            [],
            [],
            [],
            $this->signedRequest('delivery-valid', $body),
            $body
        );

        $response->assertOk()
            ->assertJson([
                'message' => 'Webhook accepted',
            ]);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $body = '{"event":"order.created"}';

        $headers = $this->signedRequest(
            'delivery-invalid',
            $body
        );

        $headers['HTTP_X_WEBHOOK_SIGNATURE'] = 'sha256='
            . str_repeat('0', 64);

        $response = $this->call(
            'POST',
            '/testing/webhook',
            [],
            [],
            [],
            $headers,
            $body
        );

        $response->assertUnauthorized();
    }

    public function test_expired_timestamp_is_rejected(): void
    {
        $body = '{"event":"order.created"}';

        $oldTimestamp = now()->subMinutes(10)->timestamp;

        $response = $this->call(
            'POST',
            '/testing/webhook',
            [],
            [],
            [],
            $this->signedRequest(
                'delivery-expired',
                $body,
                $oldTimestamp
            ),
            $body
        );

        $response->assertUnauthorized()
            ->assertJson([
                'message' => 'Webhook timestamp is expired.',
            ]);
    }

    public function test_duplicate_delivery_is_rejected(): void
    {
        $body = '{"event":"order.created"}';

        $headers = $this->signedRequest(
            'delivery-duplicate',
            $body
        );

        $first = $this->call(
            'POST',
            '/testing/webhook',
            [],
            [],
            [],
            $headers,
            $body
        );

        $first->assertOk();

        $second = $this->call(
            'POST',
            '/testing/webhook',
            [],
            [],
            [],
            $headers,
            $body
        );

        $second->assertStatus(409)
            ->assertJson([
                'message' => 'Webhook delivery already processed.',
            ]);
    }
}
