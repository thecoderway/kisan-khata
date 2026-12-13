<?php

namespace App\Http\Controllers;

use App\Models\ScannerPairingSession;
use App\Tenancy\CurrentShop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

        if (! $pairing->isActive()) {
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
            ->get(['id', 'barcode', 'created_at']);

        return response()->json([
            'data' => $events,
            'connected' => true,
            'next_after_id' => $events->last()?->id ?? (int) ($validated['after_id'] ?? 0),
        ]);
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
