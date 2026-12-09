<?php

namespace App\Http\Controllers;

use App\Services\SubotStudentIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SubotWebhookController extends Controller
{
    public function __invoke(Request $request, SubotStudentIntegrationService $integration): JsonResponse
    {
        $secret = (string) config('services.subot.webhook_secret');
        $timestamp = $request->header('X-Subot-Timestamp');
        $signature = $request->header('X-Subot-Signature');

        if ($secret === '') {
            return response()->json(['message' => 'Webhook integration is not configured.'], 503);
        }

        if (
            ! is_string($timestamp)
            || preg_match('/^\d+$/D', $timestamp) !== 1
            || abs(now()->timestamp - (int) $timestamp) > config('services.subot.webhook_timestamp_tolerance')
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
            'event' => ['required', 'in:student.registered,student.updated,student.status_changed,student.deleted'],
            'occurred_at' => ['required', 'date'],
            'data' => ['required', 'array'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Invalid webhook payload.'], 422);
        }

        try {
            $processed = $integration->receiveWebhook($payload);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => 'Invalid webhook event data.',
                'errors' => $exception->errors(),
            ], 422);
        }

        return response()->json([
            'received' => true,
            'event_id' => $payload['event_id'],
            'duplicate' => ! $processed,
        ], 202);
    }
}
