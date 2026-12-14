<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScannerPairingSession;
use App\Tenancy\CurrentShop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScannerPairingController extends Controller
{
    public function pair(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pairing_token' => ['required', 'string', 'size:64'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $shopId = app(CurrentShop::class)->require()->id;
        $deviceSecret = bin2hex(random_bytes(32));

        $session = DB::transaction(function () use ($validated, $shopId, $deviceSecret): ScannerPairingSession {
            $pairing = ScannerPairingSession::query()
                ->where('shop_id', $shopId)
                ->where('pairing_token_hash', hash('sha256', $validated['pairing_token']))
                ->lockForUpdate()
                ->first();

            abort_unless($pairing && $pairing->isActive() && $pairing->paired_at === null, 410, 'Pairing code is invalid, expired, or already used.');

            $pairing->forceFill([
                'pairing_token_hash' => hash('sha256', random_bytes(32)),
                'device_secret_hash' => hash('sha256', $deviceSecret),
                'device_name' => $validated['device_name'] ?? 'Mobile scanner',
                'paired_at' => now(),
                'last_seen_at' => now(),
                'expires_at' => now()->addMinutes(30),
            ])->save();

            return $pairing;
        });

        return response()->json([
            'data' => [
                'session_id' => $session->session_uuid,
                'device_secret' => $deviceSecret,
                'paired_at' => $session->paired_at->toISOString(),
            ],
        ], 201);
    }

    public function scan(Request $request, string $session): JsonResponse
    {
        $validated = $request->validate([
            'barcode' => ['required', 'string', 'max:255'],
            'context' => ['nullable', 'string', 'in:product_search,barcode_management,sale'],
        ]);
        $barcode = trim($validated['barcode']);

        if ($barcode === '' || preg_match('/[\\s\\x00-\\x1F\\x7F]/u', $barcode)) {
            return response()->json(['message' => 'Invalid barcode.'], 422);
        }

        $shopId = app(CurrentShop::class)->require()->id;
        $secret = (string) $request->header('X-Scanner-Device-Secret', '');

        $pairing = ScannerPairingSession::query()
            ->where('session_uuid', $session)
            ->where('shop_id', $shopId)
            ->whereNotNull('paired_at')
            ->whereNull('disconnected_at')
            ->firstOrFail();

        abort_unless($pairing->isActive(), 410, 'Scanner session expired.');
        abort_unless($secret !== '' && $pairing->device_secret_hash !== null && hash_equals($pairing->device_secret_hash, hash('sha256', $secret)), 403, 'Invalid scanner device credential.');

        $pairing->events()->create(['shop_id' => $shopId, 'barcode' => $barcode, 'context' => $validated['context'] ?? 'sale']);
        $pairing->forceFill([
            'last_seen_at' => now(),
            'expires_at' => now()->addMinutes(30),
        ])->save();

        return response()->json(['accepted' => true], 202);
    }
}
