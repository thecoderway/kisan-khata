<?php

namespace App\Http\Controllers\Admin;

use App\Models\PlatformPaymentSetting;
use App\Support\PlatformAdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class PlatformPaymentSettingController
{
    public function edit(): View
    {
        return view('admin.payment-settings.edit', [
            'settings' => PlatformPaymentSetting::current(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'upi_id' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9._-]{2,100}@[A-Za-z0-9.-]{2,50}$/'],
            'payee_name' => ['required', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'is_enabled' => ['nullable', 'boolean'],
            'qr_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'upi_id.regex' => 'मान्य UPI ID दर्ज करें, जैसे name@bank।',
            'qr_image.max' => 'QR image अधिकतम 2 MB हो सकती है।',
        ]);

        $settings = PlatformPaymentSetting::current();
        $oldPath = $settings->qr_image_path;
        $newPath = null;

        if ($request->hasFile('qr_image')) {
            $newPath = $request->file('qr_image')->store('platform-payment', 'tenant_private');
            if (! $newPath) {
                throw ValidationException::withMessages(['qr_image' => 'QR image सुरक्षित नहीं हो सकी।']);
            }
        }

        $settings->fill([
            'upi_id' => trim($data['upi_id']),
            'payee_name' => trim($data['payee_name']),
            'instructions' => isset($data['instructions']) ? trim($data['instructions']) : null,
            'is_enabled' => $request->boolean('is_enabled'),
            'updated_by' => $request->user('admin')->getKey(),
        ]);

        if ($newPath) {
            $settings->qr_image_path = $newPath;
        }

        try {
            $settings->save();
        } catch (Throwable $exception) {
            if ($newPath) {
                try {
                    Storage::disk('tenant_private')->delete($newPath);
                } catch (Throwable) {
                    // Preserve the original database exception.
                }
            }

            throw $exception;
        }

        if ($newPath && $oldPath && $oldPath !== $newPath) {
            try {
                Storage::disk('tenant_private')->delete($oldPath);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        PlatformAdminAudit::record($request, 'platform_payment_settings.updated', $request->user('admin')->getKey(), [
            'upi_id_changed' => true,
            'qr_replaced' => $newPath !== null,
            'is_enabled' => $settings->is_enabled,
        ]);

        return back()->with('status', 'UPI भुगतान विवरण अपडेट हो गए हैं।');
    }
}
