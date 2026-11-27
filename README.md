# Laravel Webhook Signature Verification

A practical Laravel implementation for verifying incoming webhook signatures and protecting webhook endpoints against tampering and replay attacks.

## Overview

Webhooks allow external services to send event notifications to your application through HTTP requests.

Without proper verification, an attacker may send forged requests to webhook endpoints or replay previously captured requests.

This repository demonstrates a simple webhook verification middleware using HMAC-SHA256.

## Features

- HMAC-SHA256 signature verification
- Raw request body validation
- Timestamp validation
- Replay attack prevention
- Delivery ID validation
- Constant-time signature comparison
- Configurable signing secret
- Laravel feature tests

## Requirements

- PHP 8.2 or compatible with your Laravel version
- Laravel 11 or later
- Composer
- A cache driver supporting atomic cache operations

## Security Design

This repository uses a custom webhook signing format.

The signature is calculated from:

```text
delivery_id.timestamp.raw_request_body
```

The HMAC-SHA256 digest is then represented as a hexadecimal string.

The signature header format is:

```text
sha256=<hexadecimal_signature>
```

The sender and receiver must use the exact same request body bytes.

This implementation is a demonstration of a custom signing protocol. It is not directly compatible with Stripe, GitHub, or Standard Webhooks signatures.

## Installation

Create a Laravel application:

```bash
composer create-project laravel/laravel webhook-verification
```

Move into the project directory:

```bash
cd webhook-verification
```

Copy the middleware and configuration files into the corresponding Laravel directories.

## Environment Configuration

Add the following to your `.env` file:

```env
WEBHOOK_SIGNING_SECRET=your-long-random-secret
WEBHOOK_TIMESTAMP_TOLERANCE=300
WEBHOOK_REPLAY_TTL=600
```

Use a strong, randomly generated secret in production.

Never commit your webhook secret to GitHub.

## Registering the Middleware

The middleware can be applied directly to a webhook route.

Example:

```php
use App\Http\Middleware\VerifyWebhookSignature;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/demo', function () {
    return response()->json([
        'message' => 'Webhook verified successfully',
    ]);
})->middleware(VerifyWebhookSignature::class);
```

The example route is available in:

`examples/api.php`

## Required Headers

Every incoming webhook must contain these headers:

| Header | Description |
|---|---|
| `X-Webhook-Id` | Unique delivery identifier |
| `X-Webhook-Timestamp` | Unix timestamp in seconds |
| `X-Webhook-Signature` | HMAC-SHA256 signature |

The delivery ID and timestamp are included in the signed message.

## Signature Generation

The sender calculates the signature using the shared secret.

Example:

```php
$message = $deliveryId . '.' . $timestamp . '.' . $rawBody;

$signature = hash_hmac(
    'sha256',
    $message,
    $secret
);
```

The sender then sends:

```text
X-Webhook-Id: unique-delivery-id
X-Webhook-Timestamp: 1730000000
X-Webhook-Signature: sha256=<signature>
```

The timestamp in this example is illustrative.

## Signature Verification

The middleware performs the following checks:

1. Confirm that the required headers exist.
2. Validate the delivery ID format.
3. Validate the timestamp.
4. Reject requests outside the allowed time window.
5. Calculate the expected signature from the raw request body.
6. Compare signatures using `hash_equals()`.
7. Reject previously processed delivery IDs.
8. Allow the request to continue only after verification.

Invalid signatures return HTTP 401.

Replayed delivery IDs return HTTP 409.

## Replay Protection

A valid signature alone does not prevent an attacker from sending the same request multiple times.

This implementation uses Laravel's cache to store verified delivery IDs.

The cache key is generated from a SHA-256 hash of the delivery ID.

The middleware uses an atomic cache operation to prevent the same delivery from being accepted twice.

For multiple application servers, configure a shared cache backend such as Redis.

## Timestamp Validation

The middleware accepts requests within the configured timestamp tolerance.

For example, a tolerance of 300 seconds allows a request timestamp up to five minutes away from the server's current time.

The timestamp is included in the signed message so it cannot be changed without invalidating the signature.

## Testing

Run the feature tests:

```bash
php artisan test --filter=WebhookSignatureTest
```

The tests cover:

- Valid signed webhook requests
- Invalid signatures
- Expired timestamps
- Duplicate delivery IDs

## Production Checklist

- [ ] Use a strong webhook signing secret.
- [ ] Keep secrets outside source control.
- [ ] Verify the raw request body.
- [ ] Include the timestamp in the signed message.
- [ ] Use a unique delivery ID for every event.
- [ ] Configure a shared cache for multiple servers.
- [ ] Use HTTPS for webhook endpoints.
- [ ] Log verification failures without exposing secrets.
- [ ] Test signature verification before deployment.
- [ ] Implement idempotent business processing.

## Important Notes

Webhook verification confirms that a request was signed by someone possessing the shared secret and that the signed content has not changed.

It does not guarantee that the business operation will succeed.

For payment, order, or other critical events, use database transactions and idempotent processing in addition to signature verification.

## References

- [Laravel Webhook Client](https://github.com/spatie/laravel-webhook-client)
- [Spatie Webhook Signing Documentation](https://spatie.be/docs/laravel-webhook-server/v4/signing-requests)

## Contributing

Contributions are welcome.

Please include the Laravel version, PHP version, reproduction steps, and expected behavior when reporting an issue.

## License

This project is available under the MIT License.
