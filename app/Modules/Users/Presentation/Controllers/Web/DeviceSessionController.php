<?php

namespace App\Modules\Users\Presentation\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DeviceSessionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $currentSessionId = $request->session()->getId();
        $expiredBefore = now()->subMinutes((int) config('session.lifetime', 120))->timestamp;

        $data = $request->validate([
            'pageSize' => ['sometimes', 'integer', 'in:10,20,50,100'],
        ]);

        $sessions = DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->where('last_activity', '>=', $expiredBefore)
            ->orderByDesc('last_activity')
            ->paginate($data['pageSize'] ?? 10)
            ->withQueryString();

        $sessions->getCollection()->transform(function (object $session) use ($currentSessionId): object {
            $userAgent = (string) ($session->user_agent ?? '');
            $session->selector = Crypt::encryptString((string) $session->id);
            $session->is_current = hash_equals($currentSessionId, (string) $session->id);
            $session->browser = $this->browserName($userAgent);
            $session->platform = $this->platformName($userAgent);
            $session->device_type = preg_match('/Android|iPhone|iPad|iPod|Mobile/i', $userAgent)
                ? 'मोबाइल'
                : 'कंप्यूटर';

            return $session;
        });

        return view('users.devices.index', compact('sessions'));
    }

    public function revoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'session' => ['required', 'string', 'max:8192'],
        ]);

        try {
            $sessionId = Crypt::decryptString($data['session']);
        } catch (DecryptException) {
            abort(404);
        }

        if (hash_equals($request->session()->getId(), $sessionId)) {
            return back()->withErrors([
                'session' => 'इस डिवाइस को यहाँ से लॉगआउट नहीं किया जा सकता।',
            ]);
        }

        $sessions = DB::table(config('session.table', 'sessions'));
        $exists = (clone $sessions)
            ->where('id', $sessionId)
            ->where('user_id', $request->user()->getKey())
            ->exists();

        abort_unless($exists, 404);

        $sessions
            ->where('id', $sessionId)
            ->where('user_id', $request->user()->getKey())
            ->delete();

        return back()->with('status', 'चुने हुए डिवाइस को लॉगआउट कर दिया गया।');
    }

    public function revokeOthers(Request $request): RedirectResponse
    {
        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->getKey())
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        return back()->with('status', 'बाकी सभी डिवाइस से लॉगआउट कर दिया गया।');
    }

    private function browserName(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'Edg/') => 'Microsoft Edge',
            str_contains($userAgent, 'OPR/') => 'Opera',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Chrome/') => 'Google Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'अनजान ब्राउज़र',
        };
    }

    private function platformName(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') || str_contains($userAgent, 'iPod') => 'Apple',
            str_contains($userAgent, 'Windows NT') => 'Windows',
            str_contains($userAgent, 'Mac OS X') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'अनजान डिवाइस',
        };
    }
}
