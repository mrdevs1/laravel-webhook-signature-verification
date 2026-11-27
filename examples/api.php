
<?php

use App\Http\Middleware\VerifyWebhookSignature;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/demo', function () {
    return response()->json([
        'message' => 'Webhook verified successfully',
    ]);
})->middleware(VerifyWebhookSignature::class);
