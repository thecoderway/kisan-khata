<!doctype html>
<html lang="hi">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:24px;background:#f5f7fb;font-family:Arial,sans-serif;color:#182230">
    <div style="max-width:520px;margin:0 auto;background:#fff;border:1px solid #e5e9f0;border-radius:12px;padding:28px">
        <h1 style="font-size:21px;margin:0 0 12px">Kisan Khata · Platform Admin</h1>
        <p>नमस्कार {{ $userName }},</p>
        <p>आपके Platform Admin login को पूरा करने के लिए यह OTP इस्तेमाल करें:</p>
        <p style="font-size:32px;letter-spacing:9px;font-weight:700;text-align:center;padding:16px;background:#f5f7fb;border-radius:8px">{{ $code }}</p>
        <p>यह OTP {{ $expiresInMinutes }} मिनट में समाप्त हो जाएगा और केवल एक बार इस्तेमाल किया जा सकता है।</p>
        <p>यदि आपने login का प्रयास नहीं किया है, तो इस ईमेल को अनदेखा करें और अपने account password को सुरक्षित रखें।</p>
        <p style="font-size:12px;color:#667085">यह automated security email है। OTP किसी के साथ साझा न करें।</p>
    </div>
</body>
</html>
