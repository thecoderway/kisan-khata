@extends('layouts.app')

@section('title', 'मोबाइल बारकोड स्कैनर')
@section('page-title', 'मोबाइल बारकोड स्कैनर')

@section('content')
<div class="page-heading">
    <div>
        <span class="eyebrow">किसान खाता · इन्वेंटरी</span>
        <h1>मोबाइल बारकोड स्कैनर</h1>
        <p>पहले लैपटॉप पर बनी pairing QR स्कैन करें, फिर उत्पाद के बारकोड स्कैन करें।</p>
    </div>
</div>

<div class="content-card">
    <div class="p-3 p-md-4">
        <div class="alert alert-info" role="status">
            <i class="ti ti-shield-check me-1" aria-hidden="true"></i>
            स्कैनर उपयोग करने के लिए आपका Kisan Khata खाते में लॉगिन होना आवश्यक है। Pairing केवल एक बार उपयोग होगी और तीन मिनट में समाप्त हो जाएगी।
        </div>
        <div id="mobile-scanner-status" class="alert alert-secondary" role="status" aria-live="polite">कैमरा शुरू करने के लिए नीचे बटन दबाएँ।</div>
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
            <h2 class="h3">मैन्युअल विकल्प</h2>
            <p class="text-secondary small">यदि कैमरा उपलब्ध नहीं है, तो pairing token या बारकोड नीचे दर्ज करें।</p>
            <form id="mobile-scanner-pair-form" class="mb-3">
                <label class="form-label" for="mobile-scanner-pair-token">Pairing token</label>
                <div class="input-group">
                    <input class="form-control" id="mobile-scanner-pair-token" maxlength="64" minlength="64" autocomplete="off" spellcheck="false" placeholder="लैपटॉप की pairing QR से token">
                    <button class="btn btn-outline-primary" type="submit">मोबाइल जोड़ें</button>
                </div>
            </form>
            <form id="mobile-scanner-manual-form">
                <label class="form-label" for="mobile-scanner-barcode">बारकोड</label>
                <div class="input-group">
                    <input class="form-control" id="mobile-scanner-barcode" maxlength="255" autocomplete="off" placeholder="बारकोड नंबर दर्ज करें">
                    <button class="btn btn-outline-primary" type="submit" id="mobile-scanner-send" disabled>भेजें</button>
                </div>
            </form>
        </div>
        <div class="border-top mt-3 pt-3">
            <div class="d-flex justify-content-between align-items-center gap-2">
                <h2 class="h3 mb-0">स्कैन गतिविधि</h2>
                <span class="badge bg-secondary-lt" id="mobile-scanner-count">0 भेजे गए</span>
            </div>
            <ul class="list-group list-group-flush mt-2" id="mobile-scanner-activity" aria-live="polite">
                <li class="list-group-item text-secondary small">अभी कोई बारकोड स्कैन नहीं हुआ।</li>
            </ul>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const video = document.getElementById('mobile-scanner-video');
    const status = document.getElementById('mobile-scanner-status');
    const startButton = document.getElementById('mobile-scanner-start');
    const switchButton = document.getElementById('mobile-scanner-switch');
    const torchButton = document.getElementById('mobile-scanner-torch');
    const stopButton = document.getElementById('mobile-scanner-stop');
    const pairForm = document.getElementById('mobile-scanner-pair-form');
    const pairInput = document.getElementById('mobile-scanner-pair-token');
    const manualForm = document.getElementById('mobile-scanner-manual-form');
    const barcodeInput = document.getElementById('mobile-scanner-barcode');
    const sendButton = document.getElementById('mobile-scanner-send');
    const activity = document.getElementById('mobile-scanner-activity');
    const count = document.getElementById('mobile-scanner-count');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let stream = null;
    let detector = null;
    let animationFrame = null;
    let devices = [];
    let deviceIndex = 0;
    let selectedDeviceId = null;
    let sessionId = null;
    let deviceSecret = null;
    let torchOn = false;
    let scanning = false;
    let sentCount = 0;
    let lastBarcode = '';
    let lastBarcodeAt = 0;
    let pairingInProgress = false;
    let sendingBarcode = false;
    let activeContext = 'sale';
    let pendingCameraRequest = false;
    let commandPollTimer = null;

    const setStatus = (message, kind = 'secondary') => {
        status.className = 'alert alert-' + kind;
        status.textContent = message;
    };
    const api = async (url, options = {}) => {
        const response = await fetch(url, {
            credentials: 'same-origin',
            ...options,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
                ...(options.headers || {}),
            },
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(payload.message || 'अनुरोध पूरा नहीं हो सका।');
        return payload;
    };
    const addActivity = (value, message = 'भेज दिया गया') => {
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
        sentCount += 1;
        count.textContent = sentCount + ' भेजे गए';
    };
    const pauseDetection = () => {
        scanning = false;
        if (animationFrame) cancelAnimationFrame(animationFrame);
        animationFrame = null;
    };
    const pollCommands = async () => {
        if (!sessionId || !deviceSecret) return;
        try {
            const payload = await api('/scanner/' + encodeURIComponent(sessionId) + '/commands', {
                headers: { 'X-Scanner-Device-Secret': deviceSecret },
            });
            if (payload.command?.type === 'start_camera') {
                activeContext = payload.command.context || 'sale';
                pendingCameraRequest = true;
                startButton.disabled = false;
                startButton.textContent = 'स्कैन शुरू करें';
                setStatus('लैपटॉप से स्कैन अनुरोध मिला। कैमरा शुरू करने के लिए यह बटन दबाएँ।', 'info');
            }
        } catch (error) {
            setStatus(error.message, 'warning');
        }
        commandPollTimer = window.setTimeout(pollCommands, 1200);
    };
    const pair = async (token) => {
        if (!/^[A-Za-z0-9]{64}$/.test(token)) throw new Error('Pairing token सही नहीं है।');
        if (sessionId) throw new Error('यह मोबाइल पहले से जुड़ा हुआ है।');
        if (pairingInProgress) return;
        pairingInProgress = true;
        setStatus('लैपटॉप से सुरक्षित कनेक्शन बनाया जा रहा है…');
        try {
        const payload = await api('/api/v1/scanner/pair', {
            method: 'POST',
            body: JSON.stringify({ pairing_token: token, device_name: navigator.userAgent.slice(0, 100) }),
        });
        sessionId = payload.data.session_id;
        deviceSecret = payload.data.device_secret;
        pairInput.value = '';
        sendButton.disabled = false;
        pairInput.disabled = true;
        pairForm.querySelector('button').disabled = true;
        stopCamera();
        startButton.disabled = false;
        startButton.textContent = 'कैमरा शुरू करें';
        setStatus('लैपटॉप से कनेक्शन जुड़ गया है। कैमरा बंद है; स्कैन का अनुरोध आने पर मोबाइल पर बटन दबाएँ।', 'success');
        pollCommands();
        } finally {
            pairingInProgress = false;
        }
    };
    const sendBarcode = async (raw, context = activeContext) => {
        const barcode = String(raw || '').trim();
        if (!sessionId || !deviceSecret) throw new Error('मोबाइल स्कैनर लैपटॉप से कनेक्ट नहीं है। पहले pairing QR स्कैन करें।');
        if (!barcode) throw new Error('बारकोड नंबर दर्ज करें।');
        if (/[\s\x00-\x1F\x7F]/u.test(barcode)) throw new Error('बारकोड में खाली जगह या अमान्य अक्षर नहीं होने चाहिए।');
        const now = Date.now();
        if (barcode === lastBarcode && now - lastBarcodeAt < 1500) return false;
        if (sendingBarcode) return false;
        sendingBarcode = true;
        try {
            const payload = await api('/api/v1/scanner/' + encodeURIComponent(sessionId) + '/scans', {
                method: 'POST',
                headers: { 'X-Scanner-Device-Secret': deviceSecret },
                body: JSON.stringify({ barcode, context }),
            });
            if (payload.accepted !== true) throw new Error('सर्वर ने बारकोड स्वीकार नहीं किया।');
            lastBarcode = barcode;
            lastBarcodeAt = now;
            addActivity(barcode, 'लैपटॉप को भेजा गया');
            pendingCameraRequest = false;
            stopCamera();
            startButton.textContent = 'कैमरा शुरू करें';
            return true;
        } finally {
            sendingBarcode = false;
        }
    };
    const stopCamera = () => {
        scanning = false;
        if (animationFrame) cancelAnimationFrame(animationFrame);
        animationFrame = null;
        if (stream) stream.getTracks().forEach((track) => track.stop());
        stream = null;
        video.srcObject = null;
        startButton.disabled = false;
        switchButton.disabled = true;
        torchButton.disabled = true;
        stopButton.disabled = true;
        torchOn = false;
    };
    const detectFrame = async () => {
        if (!scanning || !detector || video.readyState < HTMLMediaElement.HAVE_CURRENT_DATA) {
            if (scanning) animationFrame = requestAnimationFrame(detectFrame);
            return;
        }
        try {
            const codes = await detector.detect(video);
            for (const result of codes) {
                const value = String(result.rawValue || '').trim();
                if (!value) continue;
                if (!sessionId && result.format === 'qr_code') {
                    let token = value;
                    try {
                        const data = JSON.parse(value);
                        if (data.type === 'kisan-khata-scanner-pair') token = data.token;
                    } catch (_) {}
                    try { await pair(token); } catch (error) { setStatus(error.message, 'danger'); }
                } else if (sessionId && result.format !== 'qr_code') {
                    try { await sendBarcode(value, activeContext); } catch (error) { setStatus(error.message, 'danger'); }
                }
            }
        } catch (error) {
            setStatus('कैमरा स्कैन में समस्या आई: ' + error.message, 'danger');
        }
        if (scanning) animationFrame = requestAnimationFrame(detectFrame);
    };
    const startCamera = async () => {
        if (!('BarcodeDetector' in window) || typeof BarcodeDetector.getSupportedFormats !== 'function') {
            setStatus('इस ब्राउज़र में कैमरा barcode decoding उपलब्ध नहीं है। pairing token और barcode मैन्युअल दर्ज करें।', 'warning');
            return;
        }
        try {
            const supported = await BarcodeDetector.getSupportedFormats();
            const formats = ['qr_code', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf', 'codabar'].filter((format) => supported.includes(format));
            if (!formats.includes('qr_code') || formats.length < 2) throw new Error('इस ब्राउज़र में आवश्यक QR और barcode formats उपलब्ध नहीं हैं।');
            detector = new BarcodeDetector({ formats });
            stream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: selectedDeviceId
                    ? { deviceId: { exact: selectedDeviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }
                    : { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
            });
            devices = (await navigator.mediaDevices.enumerateDevices()).filter((device) => device.kind === 'videoinput');
            if (!selectedDeviceId) {
                const activeId = stream.getVideoTracks()[0]?.getSettings?.().deviceId;
                const activeIndex = devices.findIndex((device) => device.deviceId === activeId);
                deviceIndex = activeIndex >= 0 ? activeIndex : 0;
                selectedDeviceId = devices[deviceIndex]?.deviceId || activeId || null;
            }
            video.srcObject = stream;
            await video.play();
            scanning = !sessionId || pendingCameraRequest;
            startButton.disabled = Boolean(sessionId && !pendingCameraRequest);
            switchButton.disabled = devices.length < 2;
            const capabilities = stream.getVideoTracks()[0]?.getCapabilities?.() || {};
            torchButton.disabled = !capabilities.torch;
            stopButton.disabled = false;
            setStatus(sessionId ? 'कैमरा चालू है। बारकोड कैमरे के सामने रखें।' : 'कैमरा चालू है। पहले pairing QR दिखाएँ।', 'success');
            if (scanning) animationFrame = requestAnimationFrame(detectFrame);
        } catch (error) {
            stopCamera();
            setStatus(error.name === 'NotAllowedError'
                ? 'कैमरा अनुमति नहीं मिली। ब्राउज़र सेटिंग में कैमरा अनुमति दें।'
                : 'कैमरा शुरू नहीं हो सका: ' + error.message, 'danger');
        }
    };
    startButton.addEventListener('click', startCamera);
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
    pairForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        try { await pair(pairInput.value.trim()); }
        catch (error) { setStatus(error.message, 'danger'); }
    });
    manualForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const sent = await sendBarcode(barcodeInput.value);
            if (!sent) throw new Error('यह बारकोड अभी-अभी भेजा गया है या पिछला अनुरोध पूरा हो रहा है।');
            barcodeInput.value = '';
            barcodeInput.focus();
            setStatus('बारकोड सर्वर ने स्वीकार कर लिया है। लैपटॉप पर प्राप्ति की पुष्टि करें।', 'success');
        } catch (error) { setStatus(error.message, 'danger'); }
    });
    window.addEventListener('pagehide', () => {
        stopCamera();
        if (commandPollTimer) window.clearTimeout(commandPollTimer);
    });
})();
</script>
@endpush
