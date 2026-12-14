<?php

namespace App\Http\Controllers;

use App\Models\ScannerPairingSession;
use App\Tenancy\CurrentShop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ScannerPairingController extends Controller
{
    public function create(Request $request): JsonResponse
    {
        $shop = app(CurrentShop::class)->require();
        $plainToken = Str::random(64);

        ScannerPairingSession::query()
            ->where('shop_id', $shop->id)
            ->where('created_by', $request->user()->id)
            ->whereNull('disconnected_at')
            ->where('expires_at', '>', now())
            ->update(['disconnected_at' => now()]);

        $session = ScannerPairingSession::query()->create([
            'session_uuid' => (string) Str::uuid(),
            'shop_id' => $shop->id,
            'created_by' => $request->user()->id,
            'pairing_token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addMinutes(3),
        ]);

        return response()->json([
            'data' => [
                'session_id' => $session->session_uuid,
                'pairing_token' => $plainToken,
                'expires_at' => $session->expires_at->toISOString(),
            ],
        ], 201);
    }

    public function events(Request $request, string $session): JsonResponse
    {
        $validated = $request->validate(['after_id' => ['sometimes', 'integer', 'min:0']]);
        $pairing = $this->ownedSession($request, $session);

        if ($pairing->isActive() === false) {
            return response()->json(['message' => 'Scanner session expired.'], 410);
        }

        if ($pairing->paired_at === null) {
            return response()->json([
                'data' => [],
                'connected' => false,
                'next_after_id' => (int) ($validated['after_id'] ?? 0),
            ]);
        }

        $events = $pairing->events()
            ->where('id', '>', (int) ($validated['after_id'] ?? 0))
            ->orderBy('id')
            ->limit(50)
            ->get(['id', 'barcode', 'context', 'created_at']);

        return response()->json([
            'data' => $events,
            'connected' => true,
            'next_after_id' => $events->last()?->id ?? (int) ($validated['after_id'] ?? 0),
        ]);
    }

    public function trigger(Request $request, string $session): JsonResponse
    {
        $validated = $request->validate(['context' => ['required', 'string', 'in:product_search,barcode_management,sale']]);
        $pairing = $this->ownedSession($request, $session);

        if ($pairing->isActive() === false || $pairing->paired_at === null) {
            abort(409, 'पहले मोबाइल स्कैनर कनेक्ट करें।');
        }
        $pairing->forceFill([
            'camera_command_id' => (string) Str::uuid(),
            'camera_command_context' => $validated['context'],
            'camera_command_requested_at' => now(),
            'camera_command_consumed_at' => null,
        ])->save();

        return response()->json(['accepted' => true], 202);
    }

    public function command(Request $request, string $session): JsonResponse
    {
        $shopId = app(CurrentShop::class)->require()->id;
        $secret = (string) $request->header('X-Scanner-Device-Secret', '');
        $pairing = ScannerPairingSession::query()
            ->where('session_uuid', $session)->where('shop_id', $shopId)
            ->whereNotNull('paired_at')->whereNull('disconnected_at')->firstOrFail();

        if ($pairing->isActive() === false) {
            abort(403, 'Invalid scanner device credential.');
        }

        if ($secret === '' || $pairing->device_secret_hash === null) {
            abort(403, 'Invalid scanner device credential.');
        }

        if (hash_equals($pairing->device_secret_hash, hash('sha256', $secret)) === false) {
            abort(403, 'Invalid scanner device credential.');
        }

        $command = DB::transaction(function () use ($pairing): ?array {
            $locked = ScannerPairingSession::query()->whereKey($pairing->id)->lockForUpdate()->firstOrFail();

            if ($locked->isActive() === false) {
                abort(410, 'Scanner session expired.');
            }
            $pending = $locked->camera_command_id !== null
                && $locked->camera_command_consumed_at === null
                && $locked->camera_command_requested_at?->greaterThan(now()->subMinutes(2));
            $locked->forceFill([
                'last_seen_at' => now(),
                'expires_at' => now()->addMinutes(30),
                ...($pending ? ['camera_command_consumed_at' => now()] : []),
            ])->save();

            return $pending ? [
                'id' => $locked->camera_command_id,
                'type' => 'start_camera',
                'context' => $locked->camera_command_context,
            ] : null;
        });

        return response()->json(['command' => $command]);
    }

    public function disconnect(Request $request, string $session): JsonResponse
    {
        $pairing = $this->ownedSession($request, $session);
        $pairing->forceFill(['disconnected_at' => now()])->save();

        return response()->json(['message' => 'Scanner disconnected.']);
    }

    private function ownedSession(Request $request, string $session): ScannerPairingSession
    {
        return ScannerPairingSession::query()
            ->where('session_uuid', $session)
            ->where('shop_id', app(CurrentShop::class)->require()->id)
            ->where('created_by', $request->user()->id)
            ->firstOrFail();
    }
}
