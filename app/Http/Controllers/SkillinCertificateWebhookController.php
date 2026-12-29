<?php

namespace App\Http\Controllers;

use App\Services\SkillinCertificateSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SkillinCertificateWebhookController extends Controller
{
    public function __invoke(Request $request, SkillinCertificateSyncService $syncService): JsonResponse
    {
        $secret = (string) config('services.lms_skillin.webhook_secret');
        $timestamp = $request->header('X-Skillin-Timestamp');
        $signature = $request->header('X-Skillin-Signature');

        if ($secret === '') {
            return response()->json(['message' => 'Webhook integration is not configured.'], 503);
        }

        if (
            ! is_string($timestamp)
            || preg_match('/^\d+$/D', $timestamp) !== 1
            || abs(now()->timestamp - (int) $timestamp) > config('services.lms_skillin.webhook_timestamp_tolerance')
            || ! is_string($signature)
            || preg_match('/^sha256=[a-f0-9]{64}$/D', $signature) !== 1
        ) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $expectedSignature = 'sha256='.hash_hmac(
            'sha256',
            $timestamp.'.'.$request->getContent(),
            $secret,
        );
        if (! hash_equals($expectedSignature, $signature)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $payload = json_decode($request->getContent(), true);
        if (! is_array($payload)) {
            return response()->json(['message' => 'Invalid JSON payload.'], 400);
        }

        $validator = Validator::make($payload, [
            'event_id' => ['required', 'uuid'],
            'event' => ['required', 'in:certificate.issued'],
            'occurred_at' => ['required', 'date'],
            'data' => ['required', 'array'],
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => 'Invalid webhook payload.'], 422);
        }

        try {
            $processed = $syncService->receiveCertificateWebhook($payload);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => 'Invalid certificate event data.',
                'errors' => $exception->errors(),
            ], 422);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => 'Certificate webhook could not be processed.'], 503);
        }

        return response()->json([
            'received' => true,
            'event_id' => $payload['event_id'],
            'duplicate' => ! $processed,
        ], 202);
    }
}
