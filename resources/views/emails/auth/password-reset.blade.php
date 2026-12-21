<!doctype html>
<html lang="hi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Kisan Khata · पासवर्ड रीसेट</title>
</head>
<body style="margin:0;padding:0;background-color:#f5f7fb;color:#344054;font-family:Arial,Helvetica,sans-serif;-webkit-text-size-adjust:100%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f5f7fb;padding:32px 12px;">
<tr><td align="center">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #e6eaf0;border-radius:12px;overflow:hidden;">
        <tr><td style="padding:28px 32px;background:#ffffff;border-bottom:1px solid #edf0f4;text-align:center;">
            <div style="display:inline-block;width:42px;height:42px;line-height:42px;border-radius:10px;background:#eaf7ef;color:#218653;font-size:24px;font-weight:bold;">&#10047;</div>
            <div style="margin-top:10px;color:#182230;font-size:21px;font-weight:700;">Kisan Khata</div>
            <div style="margin-top:4px;color:#667085;font-size:12px;">खेती और व्यापार का हिसाब</div>
        </td></tr>
        <tr><td style="padding:36px 32px 28px;">
            <p style="margin:0 0 10px;color:#182230;font-size:21px;font-weight:700;">पासवर्ड रीसेट करें</p>
            <p style="margin:0 0 22px;color:#475467;font-size:15px;line-height:1.7;">नमस्कार {{ $userName }},</p>
            <p style="margin:0 0 24px;color:#475467;font-size:15px;line-height:1.7;">हमें आपके Kisan Khata खाते का पासवर्ड बदलने का अनुरोध मिला है। नया पासवर्ड सेट करने के लिए नीचे दिए गए बटन पर क्लिक करें।</p>
            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto 24px;"><tr><td align="center" style="border-radius:7px;background:#218653;">
                <a href="{{ $resetUrl }}" target="_blank" style="display:inline-block;padding:13px 26px;border:1px solid #218653;border-radius:7px;color:#ffffff;text-decoration:none;font-size:15px;font-weight:700;">पासवर्ड रीसेट करें</a>
            </td></tr></table>
            <p style="margin:0 0 8px;color:#667085;font-size:13px;line-height:1.6;">यह लिंक {{ $expireMinutes }} मिनट में समाप्त हो जाएगा।</p>
            <p style="margin:0;color:#667085;font-size:13px;line-height:1.6;">अगर आपने यह अनुरोध नहीं किया है, तो इस ईमेल को अनदेखा कर सकते हैं। आपका पासवर्ड नहीं बदलेगा।</p>
            <div style="margin-top:28px;padding-top:20px;border-top:1px solid #edf0f4;">
                <p style="margin:0 0 8px;color:#667085;font-size:12px;line-height:1.6;">अगर बटन काम न करे, तो इस लिंक को अपने ब्राउज़र में खोलें:</p>
                <p style="margin:0;word-break:break-all;font-size:12px;line-height:1.6;"><a href="{{ $resetUrl }}" style="color:#218653;">{{ $resetUrl }}</a></p>
            </div>
        </td></tr>
        <tr><td style="padding:20px 28px;background:#fafbfc;border-top:1px solid #edf0f4;text-align:center;">
            <p style="margin:0;color:#98a2b3;font-size:12px;">© {{ date('Y') }} Kisan Khata. सभी अधिकार सुरक्षित।</p>
            <p style="margin:6px 0 0;color:#98a2b3;font-size:12px;">सरल, सुरक्षित और भरोसेमंद</p>
        </td></tr>
    </table>
    <p style="max-width:560px;margin:16px auto 0;color:#98a2b3;font-size:11px;line-height:1.5;text-align:center;">यह एक स्वचालित संदेश है। कृपया इस ईमेल का जवाब न दें।</p>
</td></tr>
</table>
</body>
</html>
