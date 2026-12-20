@if ($errors->any())
    <div class="alert alert-danger" role="alert" tabindex="-1" data-drawer-error-summary>
        <strong>कार्रवाई पूरी नहीं हो सकी।</strong>
        <ul class="mb-0 mt-2">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
<form id="user-drawer-form" method="POST" action="{{ $action === 'deactivate' ? route('users.deactivate', $member->id) : ($action === 'reactivate' ? route('users.reactivate', $member->id) : route('users.role', $member->id)) }}" data-drawer-ajax>
    @csrf
    @if ($action === 'role') @method('PATCH') @endif
    <input type="hidden" name="drawer_context" value="1">
    <div class="staff-lifecycle-person">
        <span class="member-avatar">{{ mb_substr($member->name, 0, 1) }}</span>
        <div><strong>{{ $member->name }}</strong><span>{{ $member->role === 'manager' ? 'प्रबंधक' : 'कर्मचारी' }} · {{ $member->is_active ? 'अभी सक्रिय' : 'अभी निष्क्रिय' }}</span></div>
    </div>
    @if ($action === 'role')
        <div class="staff-lifecycle-explainer"><strong>इस स्टाफ की जिम्मेदारी चुनें</strong><p>प्रबंधक को दुकान के काम संभालने की अधिक अनुमति होती है। कर्मचारी की अनुमति सीमित रहती है।</p></div>
        <div class="mb-3">
            <label for="user-new-role" class="form-label">नई भूमिका <span class="text-danger">*</span></label>
            <select id="user-new-role" name="role" class="form-select" required>
                <option value="manager" @selected($member->role === 'manager')>प्रबंधक</option>
                <option value="staff" @selected($member->role === 'staff')>कर्मचारी</option>
            </select>
        </div>
    @elseif ($action === 'deactivate')
        <div class="staff-lifecycle-explainer staff-lifecycle-explainer--warning"><strong>क्या इस स्टाफ को निष्क्रिय करना है?</strong><p>निष्क्रिय करने के बाद यह व्यक्ति लॉगिन नहीं कर पाएगा। उसका पुराना हिसाब और रिकॉर्ड सुरक्षित रहेंगे।</p></div>
    @else
        <div class="staff-lifecycle-explainer"><strong>क्या इस स्टाफ को फिर से सक्रिय करना है?</strong><p>सक्रिय करने के बाद यह व्यक्ति फिर से लॉगिन कर सकेगा। दुकान की स्टाफ सीमा लागू रहेगी।</p></div>
    @endif
    <div class="mb-3">
        <label for="user-lifecycle-reason" class="form-label">कारण (ज़रूरी नहीं)</label>
        <textarea id="user-lifecycle-reason" name="reason" class="form-control" rows="3" maxlength="500" placeholder="चाहें तो बदलाव का कारण लिखें">{{ old('reason') }}</textarea>
    </div>
</form>