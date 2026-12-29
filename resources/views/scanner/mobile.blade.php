@extends('layouts.app')

@section('title', 'मोबाइल बारकोड स्कैनर')
@section('page-title', 'मोबाइल बारकोड स्कैनर')

@section('content')
<div class="page-heading">
    <div>
        <span class="eyebrow">किसान खाता · इन्वेंटरी</span>
        <h1>मोबाइल बारकोड स्कैनर</h1>
        <p>इसी मोबाइल पर कैमरे से बारकोड स्कैन करें। किसी लैपटॉप से pairing की आवश्यकता नहीं है।</p>
    </div>
</div>
<div class="content-card">
    <div class="p-3 p-md-4">
        <div id="mobile-scanner-status" class="alert alert-secondary" role="status" aria-live="polite">स्कैन शुरू करने के लिए कैमरा बटन दबाएँ।</div>
        <div class="scanner-video-wrap mb-3">
            <video id="mobile-scanner-video" class="w-100 rounded" autoplay muted playsinline></video>
        </div>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <button type="button" class="btn btn-primary kk-primary" id="mobile-scanner-start"><i class="ti ti-camera me-1"></i> कैमरा शुरू करें</button>
            <button type="button" class="btn btn-outline-secondary" id="mobile-scanner-switch" disabled><i class="ti ti-camera-rotate me-1"></i> कैमरा बदलें</button>
            <button type="button" class="btn btn-outline-secondary" id="mobile-scanner-torch" disabled><i class="ti ti-flashlight me-1"></i> टॉर्च</button>
            <button type="button" class="btn btn-outline-danger" id="mobile-scanner-stop" disabled><i class="ti ti-player-stop me-1"></i> रोकें</button>
        </div>
        <div class="border-top pt-3">
            <h2 class="h3">मैन्युअल बारकोड</h2>
            <form id="mobile-scanner-manual-form">
                <label class="form-label" for="mobile-scanner-barcode">बारकोड नंबर</label>
                <div class="input-group">
                    <input class="form-control" id="mobile-scanner-barcode" maxlength="255" autocomplete="off" placeholder="बारकोड नंबर दर्ज करें">
                    <button class="btn btn-outline-primary" type="submit">भेजें</button>
                </div>
            </form>
            <p class="form-hint mt-2">स्कैन किया गया बारकोड इसी मोबाइल ब्राउज़र के खुले Kisan Khata पेजों तक पहुँचेगा।</p>
        </div>
        <div class="border-top mt-3 pt-3">
            <div class="d-flex justify-content-between align-items-center gap-2">
                <h2 class="h3 mb-0">स्कैन गतिविधि</h2>
                <span class="badge bg-secondary-lt" id="mobile-scanner-count">0 स्कैन</span>
            </div>
            <ul class="list-group list-group-flush mt-2" id="mobile-scanner-activity" aria-live="polite">
                <li class="list-group-item text-secondary small">अभी कोई बारकोड स्कैन नहीं हुआ।</li>
            </ul>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
(() => {
    const video = document.getElementById('mobile-scanner-video');
    const status = document.getElementById('mobile-scanner-status');
    const startButton = document.getElementById('mobile-scanner-start');
    const switchButton = document.getElementById('mobile-scanner-switch');
    const torchButton = document.getElementById('mobile-scanner-torch');
    const stopButton = document.getElementById('mobile-scanner-stop');
    const manualForm = document.getElementById('mobile-scanner-manual-form');
    const barcodeInput = document.getElementById('mobile-scanner-barcode');
    const activity = document.getElementById('mobile-scanner-activity');
    const count = document.getElementById('mobile-scanner-count');
    const channel = 'BroadcastChannel' in window ? new BroadcastChannel('kk-scanner') : null;
    let stream = null, detector = null, frame = null, devices = [], deviceIndex = 0;
    let selectedDeviceId = null, scanning = false, torchOn = false, lastBarcode = '', lastBarcodeAt = 0;
    let scanCount = 0, detecting = false;

    const setStatus = (message, kind = 'secondary') => {
        status.className = 'alert alert-' + kind;
        status.textContent = message;
    };
    const addActivity = (value, message = 'इस डिवाइस पर भेजा') => {
        const item = document.createElement('li');
        item.className = 'list-group-item d-flex justify-content-between gap-2';
        const code = document.createElement('strong');
        code.className = 'font-monospace text-break';
        code.textContent = value;
        const note = document.createElement('span');
        note.className = 'text-success small text-nowrap';
        note.textContent = message;
        item.append(code, note);
        if (activity.firstElementChild?.classList.contains('text-secondary')) activity.replaceChildren();
        activity.prepend(item);
        while (activity.children.length > 8) activity.lastElementChild.remove();
        scanCount += 1;
        count.textContent = scanCount + ' स्कैन';
    };
    const publishBarcode = (raw) => {
        const barcode = String(raw || '').trim();
        if (!barcode || /[\s\x00-\x1F\x7F]/u.test(barcode)) {
            setStatus('अमान्य बारकोड।', 'warning');
            return false;
        }
        if (!channel) {
            setStatus('इस browser में सुरक्षित tab-to-tab संदेश सुविधा उपलब्ध नहीं है।', 'warning');
            return false;
        }
        const now = Date.now();
        if (barcode === lastBarcode && now - lastBarcodeAt < 1500) return false;
        lastBarcode = barcode;
        lastBarcodeAt = now;
        channel?.postMessage({ type: 'barcode', barcode });
        addActivity(barcode);
        setStatus('बारकोड इसी मोबाइल ब्राउज़र के Kisan Khata पेजों पर भेज दिया गया।', 'success');
        return true;
    };
    const stopCamera = () => {
        scanning = false;
        if (frame) cancelAnimationFrame(frame);
        frame = null;
        stream?.getTracks().forEach(track => track.stop());
        stream = null;
        video.srcObject = null;
        startButton.disabled = false;
        switchButton.disabled = true;
        torchButton.disabled = true;
        stopButton.disabled = true;
        torchOn = false;
    };
    const detectFrame = async () => {
        if (!scanning || detecting || !detector || video.readyState < HTMLMediaElement.HAVE_CURRENT_DATA) {
            if (scanning) frame = requestAnimationFrame(detectFrame);
            return;
        }
        detecting = true;
        try {
            const results = await detector.detect(video);
            const result = results.find(item => item.rawValue);
            if (result && publishBarcode(result.rawValue)) {
                stopCamera();
                return;
            }
        } catch (error) {
            setStatus('बारकोड पढ़ने में समस्या: ' + error.message, 'danger');
        } finally {
            detecting = false;
        }
        if (scanning) frame = requestAnimationFrame(detectFrame);
    };
    const startCamera = async () => {
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            setStatus('कैमरा उपयोग करने के लिए HTTPS और मोबाइल कैमरा अनुमति आवश्यक है।', 'warning');
            return;
        }
        if (!('BarcodeDetector' in window) || typeof BarcodeDetector.getSupportedFormats !== 'function') {
            setStatus('इस ब्राउज़र में कैमरा बारकोड decoding उपलब्ध नहीं है। बारकोड मैन्युअल दर्ज करें।', 'warning');
            return;
        }
        try {
            const supported = await BarcodeDetector.getSupportedFormats();
            const formats = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf', 'codabar'].filter(format => supported.includes(format));
            if (!formats.length) throw new Error('समर्थित बारकोड format उपलब्ध नहीं है।');
            detector = new BarcodeDetector({ formats });
            stream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: selectedDeviceId
                    ? { deviceId: { exact: selectedDeviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }
                    : { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
            });
            devices = (await navigator.mediaDevices.enumerateDevices()).filter(device => device.kind === 'videoinput');
            const activeId = stream.getVideoTracks()[0]?.getSettings?.().deviceId;
            if (!selectedDeviceId) {
                const index = devices.findIndex(device => device.deviceId === activeId);
                deviceIndex = index >= 0 ? index : 0;
                selectedDeviceId = devices[deviceIndex]?.deviceId || activeId || null;
            }
            video.srcObject = stream;
            await video.play();
            scanning = true;
            startButton.disabled = true;
            switchButton.disabled = devices.length < 2;
            const capabilities = stream.getVideoTracks()[0]?.getCapabilities?.() || {};
            torchButton.disabled = !capabilities.torch;
            stopButton.disabled = false;
            setStatus('कैमरा चालू है। बारकोड को कैमरे के सामने रखें।', 'success');
            frame = requestAnimationFrame(detectFrame);
        } catch (error) {
            stopCamera();
            setStatus(error.name === 'NotAllowedError'
                ? 'कैमरा अनुमति नहीं मिली। ब्राउज़र सेटिंग में कैमरा अनुमति दें।'
                : 'कैमरा शुरू नहीं हो सका: ' + error.message, 'danger');
        }
    };
    const isMobileDevice = navigator.userAgentData?.mobile === true
        || /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);
    if (!isMobileDevice) {
        startButton.disabled = true;
        setStatus('कैमरा स्कैन केवल मोबाइल पर उपलब्ध है। Laptop पर मैन्युअल barcode search/entry का उपयोग करें।', 'warning');
    }
    startButton.addEventListener('click', () => {
        if (!isMobileDevice) return;
        startCamera();
    });
    stopButton.addEventListener('click', stopCamera);
    switchButton.addEventListener('click', async () => {
        if (devices.length < 2) return;
        deviceIndex = (deviceIndex + 1) % devices.length;
        selectedDeviceId = devices[deviceIndex]?.deviceId || null;
        stopCamera();
        await startCamera();
    });
    torchButton.addEventListener('click', async () => {
        const track = stream?.getVideoTracks()[0];
        if (!track) return;
        try {
            torchOn = !torchOn;
            await track.applyConstraints({ advanced: [{ torch: torchOn }] });
            torchButton.classList.toggle('active', torchOn);
        } catch (_) {
            torchOn = false;
            setStatus('इस कैमरे में टॉर्च नियंत्रण उपलब्ध नहीं है।', 'warning');
        }
    });
    manualForm.addEventListener('submit', event => {
        event.preventDefault();
        if (publishBarcode(barcodeInput.value)) barcodeInput.value = '';
    });
    window.addEventListener('pagehide', () => {
        stopCamera();
        channel?.close();
    });
})();
</script>
@endpush
