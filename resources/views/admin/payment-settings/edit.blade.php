@extends('admin.layout')
@section('title', 'UPI भुगतान सेटिंग')
@section('page-title', 'UPI भुगतान सेटिंग')
@section('body')
<div class="admin-shell-layout">
    @include('admin.partials.sidebar')
    <div class="admin-main">
        @include('admin.partials.topbar')
        <main class="admin-content">
            <div class="admin-page-heading">
                <div><span class="admin-eyebrow">PLATFORM PAYMENT CONFIGURATION</span><h1>UPI भुगतान सेटिंग</h1><p>दुकानदारों को दिखाए जाने वाले आधिकारिक भुगतान विवरण नियंत्रित करें।</p></div>
            </div>
            @if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
            @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
            <section class="admin-card">
                <form method="POST" action="{{ route('admin.payment-settings.update') }}" enctype="multipart/form-data" class="p-3 p-md-4">
                    @csrf
                    @method('PUT')
                    <div class="mb-3">
                        <label class="form-label" for="upi-id">UPI ID <span class="text-danger">*</span></label>
                        <input class="form-control" id="upi-id" name="upi_id" value="{{ old('upi_id', $settings->upi_id) }}" maxlength="120" placeholder="yourname@bank" required>
                        @error('upi_id')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="payee-name">खाता धारक / Payee नाम <span class="text-danger">*</span></label>
                        <input class="form-control" id="payee-name" name="payee_name" value="{{ old('payee_name', $settings->payee_name) }}" maxlength="120" required>
                        @error('payee_name')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="qr-image">UPI QR Code image</label>
                        <input class="form-control" id="qr-image" name="qr_image" type="file" accept="image/jpeg,image/png,image/webp">
                        <div class="form-text">JPG, PNG या WebP · अधिकतम 2 MB। नई image देने पर पुरानी बदल जाएगी।</div>
                        @error('qr_image')<div class="text-danger small">{{ $message }}</div>@enderror
                        @if ($settings->qr_image_path)<div class="small text-secondary mt-2">वर्तमान QR image सुरक्षित रूप से store है।</div>@endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="instructions">भुगतान निर्देश</label>
                        <textarea class="form-control" id="instructions" name="instructions" rows="3" maxlength="2000">{{ old('instructions', $settings->instructions) }}</textarea>
                    </div>
                    <div class="form-check form-switch mb-4">
                        <input type="hidden" name="is_enabled" value="0">
                        <input class="form-check-input" id="is-enabled" type="checkbox" name="is_enabled" value="1" @checked(old('is_enabled', $settings->is_enabled))>
                        <label class="form-check-label" for="is-enabled">दुकानदारों के लिए UPI भुगतान सक्षम करें</label>
                    </div>
                    <button class="btn admin-button admin-button-primary" type="submit">सेटिंग सेव करें</button>
                </form>
            </section>
        </main>
    </div>
</div>
@endsection
