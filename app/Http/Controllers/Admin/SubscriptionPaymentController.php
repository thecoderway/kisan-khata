<?php

namespace App\Http\Controllers\Admin;

use App\Models\SubscriptionPayment;
use App\Modules\Subscriptions\Application\ApproveSubscriptionPayment;
use App\Modules\Subscriptions\Application\RejectSubscriptionPayment;
use App\Support\PlatformAdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubscriptionPaymentController
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));

        $payments = SubscriptionPayment::query()
            ->with(['shop', 'plan', 'reviewer'])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when($search !== '', fn ($query) => $query->where(fn ($nested) => $nested
                ->where('utr', 'like', '%'.$search.'%')
                ->orWhereHas('shop', fn ($shop) => $shop->where('name', 'like', '%'.$search.'%'))))
            ->latest('submitted_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.subscription-payments.index', [
            'payments' => $payments,
            'status' => $filters['status'] ?? '',
            'search' => $search,
            'pendingCount' => SubscriptionPayment::query()->where('status', SubscriptionPayment::STATUS_PENDING)->count(),
        ]);
    }

    public function screenshot(SubscriptionPayment $subscriptionPayment): StreamedResponse
    {
        abort_unless(Storage::disk('tenant_private')->exists($subscriptionPayment->screenshot_path), 404);

        return Storage::disk('tenant_private')->download(
            $subscriptionPayment->screenshot_path,
            'subscription-payment-'.$subscriptionPayment->getKey().'.'.pathinfo($subscriptionPayment->screenshot_path, PATHINFO_EXTENSION),
            ['Content-Type' => Storage::disk('tenant_private')->mimeType($subscriptionPayment->screenshot_path) ?: 'application/octet-stream']
        );
    }

    public function approve(Request $request, SubscriptionPayment $subscriptionPayment, ApproveSubscriptionPayment $approve): RedirectResponse
    {
        $payment = $approve->handle($subscriptionPayment->getKey(), (int) $request->user('admin')->getKey());

        PlatformAdminAudit::record($request, 'subscription_payment.approved', $request->user('admin')->getKey(), [
            'payment_id' => $payment->getKey(),
            'shop_id' => $payment->shop_id,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
        ]);

        return back()->with('status', 'भुगतान स्वीकृत हुआ और सब्सक्रिप्शन सक्रिय कर दिया गया।');
    }

    public function reject(Request $request, SubscriptionPayment $subscriptionPayment, RejectSubscriptionPayment $reject): RedirectResponse
    {
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'min:5', 'max:1000']]);
        $payment = $reject->handle($subscriptionPayment->getKey(), (int) $request->user('admin')->getKey(), trim($data['rejection_reason']));

        PlatformAdminAudit::record($request, 'subscription_payment.rejected', $request->user('admin')->getKey(), [
            'payment_id' => $payment->getKey(),
            'shop_id' => $payment->shop_id,
            'reason_length' => mb_strlen((string) $payment->rejection_reason),
        ]);

        return back()->with('status', 'भुगतान अस्वीकृत कर दिया गया है।');
    }
}
