@extends('layouts.app')

@section('title', 'बारकोड स्कैनर जोड़ें')
@section('page-title', 'बारकोड स्कैनर जोड़ें')

@section('content')
<div class="page-heading">
    <div>
        <span class="eyebrow">किसान खाता · बिक्री</span>
        <h1>मोबाइल बारकोड स्कैनर</h1>
        <p>मोबाइल को सुरक्षित रूप से जोड़ें और बारकोड सीधे बिक्री फॉर्म में प्राप्त करें।</p>
    </div>
</div>
<div class="content-card">
    <div class="p-3 p-md-4">
        <div class="alert alert-info">मोबाइल पर Kisan Khata में लॉगिन करके <strong>मोबाइल बारकोड स्कैनर</strong> पेज खोलें। QR कोड केवल एक बार उपयोग होगा और तीन मिनट में समाप्त हो जाएगा।</div>
        <div class="row g-4 align-items-center">
            <div class="col-12 col-md-5 text-center">
                <div class="border rounded p-3 d-inline-block bg-white">
                    <canvas id="scanner-pairing-qr" width="280" height="280" aria-label="मोबाइल pairing QR code"></canvas>
                </div>
                <div class="small text-secondary mt-2" id="scanner-pairing-expiry">QR बनाने के लिए बटन दबाएँ।</div>
            </div>
            <div class="col-12 col-md-7">
                <div id="scanner-pairing-status" class="alert alert-secondary" role="status" aria-live="polite">अभी कोई मोबाइल कनेक्ट नहीं है।</div>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <button class="btn btn-primary kk-primary" type="button" id="scanner-pairing-create"><i class="ti ti-qrcode me-1"></i> नया QR बनाएँ</button>
                    <button class="btn btn-outline-danger" type="button" id="scanner-pairing-disconnect" disabled>डिस्कनेक्ट करें</button>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
                    <select class="form-select" id="scanner-pairing-context" aria-label="स्कैन का काम" style="max-width: 240px">
                        <option value="sale">नई बिक्री</option><option value="product_search">उत्पाद खोज</option><option value="barcode_management">बारकोड प्रबंधन</option>
                    </select>
                    <button class="btn btn-outline-primary" type="button" id="scanner-pairing-trigger" disabled><i class="ti ti-camera me-1"></i> मोबाइल कैमरा से स्कैन करें</button>
                </div>
                <div class="border rounded p-3">
                    <div class="text-secondary small">मोबाइल स्कैनर पेज</div>
                    <a href="{{ route('scanner.mobile') }}" target="_blank" rel="noopener">{{ route('scanner.mobile') }}</a>
                </div>
                <div class="mt-3">
                    <h2 class="h3">हाल के स्कैन</h2>
                    <ul class="list-group list-group-flush" id="scanner-pairing-events" aria-live="polite">
                        <li class="list-group-item text-secondary small">कनेक्शन के बाद बारकोड यहाँ दिखेंगे।</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/vendor/qrcode-generator.js') }}"></script>
<script>
(() => {
    const qr = document.getElementById('scanner-pairing-qr');
    const status = document.getElementById('scanner-pairing-status');
    const expiry = document.getElementById('scanner-pairing-expiry');
    const createButton = document.getElementById('scanner-pairing-create');
    const disconnectButton = document.getElementById('scanner-pairing-disconnect');
    const triggerButton = document.getElementById('scanner-pairing-trigger');
    const contextSelect = document.getElementById('scanner-pairing-context');
    const events = document.getElementById('scanner-pairing-events');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let sessionId = null;
    let expiresAt = null;
    let pollTimer = null;
    let afterId = 0;
    let connected = false;
    const scannerChannel = 'BroadcastChannel' in window ? new BroadcastChannel('kk-scanner') : null;

    const setStatus = (message, kind = 'secondary') => {
        status.className = 'alert alert-' + kind;
        status.textContent = message;
    };
    const request = async (url, options = {}) => {
        const response = await fetch(url, {
            credentials: 'same-origin',
            ...options,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest', ...(options.headers || {}) },
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(payload.message || 'अनुरोध पूरा नहीं हो सका।');
        return payload;
    };
    const clearQr = () => {
        const context = qr.getContext('2d');
        context.clearRect(0, 0, qr.width, qr.height);
    };
    const drawQr = (token) => {
        if (typeof window.qrcode !== 'function') throw new Error('QR generator लोड नहीं हुआ।');
        const code = window.qrcode(0, 'M');
        code.addData(JSON.stringify({ type: 'kisan-khata-scanner-pair', token }));
        code.make();
        const cells = code.getModuleCount();
        const cellSize = Math.floor(260 / cells);
        const size = cellSize * cells;
        const offset = Math.floor((qr.width - size) / 2);
        const context = qr.getContext('2d');
        context.fillStyle = '#fff';
        context.fillRect(0, 0, qr.width, qr.height);
        context.fillStyle = '#111';
        for (let row = 0; row < cells; row++) {
            for (let col = 0; col < cells; col++) {
                if (code.isDark(row, col)) context.fillRect(offset + col * cellSize, offset + row * cellSize, cellSize, cellSize);
            }
        }
    };
    const addEvent = (event) => {
        const item = document.createElement('li');
        item.className = 'list-group-item d-flex justify-content-between gap-2';
        const barcode = document.createElement('strong');
        barcode.className = 'font-monospace text-break';
        barcode.textContent = event.barcode;
        const time = document.createElement('span');
        time.className = 'small text-secondary text-nowrap';
        time.textContent = event.created_at ? new Date(event.created_at).toLocaleTimeString() : '';
        item.append(barcode, time);
        if (events.firstElementChild?.classList.contains('text-secondary')) events.replaceChildren();
        events.prepend(item);
        while (events.children.length > 20) events.lastElementChild.remove();
        scannerChannel?.postMessage({ type: 'barcode', barcode: event.barcode, context: event.context || 'sale' });
        window.dispatchEvent(new CustomEvent('kk:scanner-barcode', { detail: { barcode: event.barcode, context: event.context || 'sale' } }));
    };
    const stopPolling = () => {
        if (pollTimer) window.clearTimeout(pollTimer);
        pollTimer = null;
    };
    const poll = async () => {
        if (!sessionId) return;
        try {
            const payload = await request('/scanner/' + encodeURIComponent(sessionId) + '/events?after_id=' + afterId);
            if (payload.connected === true) {
                if (!connected) setStatus('मोबाइल कनेक्ट हो गया है। बारकोड स्कैन किए जा सकते हैं।', 'success');
                connected = true;
                disconnectButton.disabled = false;
                triggerButton.disabled = false;
                for (const event of payload.data || []) {
                    afterId = Math.max(afterId, Number(event.id) || 0);
                    addEvent(event);
                }
            } else if (expiresAt && Date.now() < expiresAt.getTime()) {
                setStatus('QR स्कैन होने की प्रतीक्षा है…', 'info');
            } else {
                throw new Error('Pairing QR की समय-सीमा समाप्त हो गई।');
            }
            pollTimer = window.setTimeout(poll, 900);
        } catch (error) {
            connected = false;
            disconnectButton.disabled = true;
            triggerButton.disabled = true;
            setStatus(error.message + ' नया QR बनाकर फिर से जोड़ें।', 'warning');
            stopPolling();
        }
    };
    const createPairing = async () => {
        stopPolling();
        createButton.disabled = true;
        try {
            const payload = await request('/scanner/pairing', { method: 'POST', body: JSON.stringify({}) });
            sessionId = payload.data.session_id;
            afterId = 0;
            connected = false;
            expiresAt = new Date(payload.data.expires_at);
            drawQr(payload.data.pairing_token);
            expiry.textContent = 'QR समाप्त होगा: ' + expiresAt.toLocaleTimeString();
            events.innerHTML = '<li class="list-group-item text-secondary small">मोबाइल कनेक्शन की प्रतीक्षा है…</li>';
            disconnectButton.disabled = true;
            triggerButton.disabled = true;
            setStatus('QR तैयार है। मोबाइल से स्कैन करें।', 'info');
            pollTimer = window.setTimeout(poll, 900);
        } catch (error) {
            setStatus(error.message, 'danger');
        } finally {
            createButton.disabled = false;
        }
    };
    createButton.addEventListener('click', createPairing);
    triggerButton.addEventListener('click', async () => {
        if (!sessionId || !connected) return;
        triggerButton.disabled = true;
        try {
            await request('/scanner/' + encodeURIComponent(sessionId) + '/trigger', {
                method: 'POST', body: JSON.stringify({ context: contextSelect.value }),
            });
            setStatus('मोबाइल पर कैमरा अनुरोध भेज दिया गया है। मोबाइल स्कैनर पेज खुला रखें।', 'info');
        } catch (error) { setStatus(error.message, 'danger'); }
        finally { triggerButton.disabled = !connected; }
    });
    disconnectButton.addEventListener('click', async () => {
        if (!sessionId) return;
        disconnectButton.disabled = true;
        try {
            await request('/scanner/' + encodeURIComponent(sessionId) + '/disconnect', { method: 'POST', body: JSON.stringify({}) });
            stopPolling();
            sessionId = null;
            connected = false;
            clearQr();
            expiry.textContent = 'मोबाइल डिस्कनेक्ट हो गया।';
            setStatus('स्कैनर डिस्कनेक्ट कर दिया गया।', 'secondary');
        } catch (error) {
            setStatus(error.message, 'danger');
            disconnectButton.disabled = false;
        }
    });
    window.addEventListener('pagehide', () => { stopPolling(); scannerChannel?.close(); });
})();
</script>
@endpush
