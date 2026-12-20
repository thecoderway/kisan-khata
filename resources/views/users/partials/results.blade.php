@if ($users->isEmpty())
    <div class="empty-state"><i class="ti ti-users"></i><h3>कोई स्टाफ नहीं मिला</h3>
        @if ($isOwner)
            <p>खोज या फ़िल्टर बदलें, या अपनी टीम में नया स्टाफ जोड़ें।</p>
            <button type="button" class="btn btn-primary kk-primary" data-user-drawer data-url="{{ route('users.create', ['drawer' => 1]) }}" data-title="नया स्टाफ जोड़ें" data-submit-label="स्टाफ जोड़ें" data-width="wide">स्टाफ जोड़ें</button>
        @else
            <p>आपकी खोज से मेल खाता कर्मचारी खाता नहीं मिला।</p>
        @endif
    </div>
@else
    <div class="staff-directory-mobile">
        @foreach ($users as $member)
            <article class="staff-member-card">
                <div class="staff-member-card__heading">
                    <div class="member-cell">
                        <span class="member-avatar">{{ mb_substr($member->name, 0, 1) }}</span>
                        <div class="staff-member-card__identity">
                            <strong>{{ $member->name }}</strong>
                            @if ($isOwner)
                                <span class="role-pill">{{ $member->role === 'manager' ? 'प्रबंधक' : 'कर्मचारी' }}</span>
                            @endif
                        </div>
                    </div>
                    <span class="account-status {{ $member->is_active ? 'is-active' : 'is-inactive' }}"><i class="ti ti-circle-filled"></i>{{ $member->is_active ? 'सक्रिय' : 'निष्क्रिय' }}</span>
                </div>
                @if ($isOwner)
                    <div class="staff-member-card__contact">
                        <div><span>मोबाइल</span><strong>{{ $member->mobile ?: 'उपलब्ध नहीं' }}</strong></div>
                        <div><span>ईमेल</span><strong>{{ $member->email ?: 'उपलब्ध नहीं' }}</strong></div>
                    </div>
                    @if (in_array($member->role, [\App\Models\User::ROLE_MANAGER, \App\Models\User::ROLE_STAFF], true))
                        <div class="staff-member-card__actions">
                            @if ($member->is_active)
                                <button type="button" class="btn btn-outline-danger" data-user-drawer data-url="{{ route('users.lifecycle-form', [$member->id, 'deactivate']) }}" data-title="स्टाफ निष्क्रिय करें" data-submit-label="निष्क्रिय करें">निष्क्रिय करें</button>
                            @else
                                <button type="button" class="btn btn-outline-success" data-user-drawer data-url="{{ route('users.lifecycle-form', [$member->id, 'reactivate']) }}" data-title="स्टाफ फिर से सक्रिय करें" data-submit-label="फिर से सक्रिय करें">फिर से सक्रिय करें</button>
                            @endif
                            <button type="button" class="btn btn-outline-secondary" data-user-drawer data-url="{{ route('users.lifecycle-form', [$member->id, 'role']) }}" data-title="भूमिका बदलें" data-submit-label="भूमिका बदलें">भूमिका बदलें</button>
                        </div>
                    @endif
                @endif
            </article>
        @endforeach
    </div>

    <div class="table-responsive kk-data-table-wrap staff-directory-desktop">
        <table class="table table-vcenter user-table">
            <thead><tr>
                <th scope="col">नाम</th>
                @if ($isOwner)
                    <th scope="col">ईमेल</th><th scope="col">मोबाइल</th><th scope="col">भूमिका</th>
                @endif
                <th scope="col">स्थिति</th>
                @if ($isOwner)<th scope="col" class="actions-column">कार्रवाई</th>@endif
            </tr></thead>
            <tbody>
            @foreach ($users as $member)
                <tr>
                    <td><div class="member-cell"><span class="member-avatar">{{ mb_substr($member->name, 0, 1) }}</span><strong>{{ $member->name }}</strong></div></td>
                    @if ($isOwner)
                        <td>{{ $member->email ?: '—' }}</td><td>{{ $member->mobile ?: '—' }}</td>
                        <td><span class="role-pill">{{ $member->role === 'manager' ? 'प्रबंधक' : 'कर्मचारी' }}</span></td>
                    @endif
                    <td><span class="account-status {{ $member->is_active ? 'is-active' : 'is-inactive' }}"><i class="ti ti-circle-filled"></i>{{ $member->is_active ? 'सक्रिय' : 'निष्क्रिय' }}</span></td>
                    @if ($isOwner)
                        <td>
                            @if (in_array($member->role, [\App\Models\User::ROLE_MANAGER, \App\Models\User::ROLE_STAFF], true))
                                <div class="user-actions">
                                    @if ($member->is_active)
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-user-drawer data-url="{{ route('users.lifecycle-form', [$member->id, 'deactivate']) }}" data-title="स्टाफ निष्क्रिय करें" data-submit-label="निष्क्रिय करें">निष्क्रिय करें</button>
                                    @else
                                        <button type="button" class="btn btn-sm btn-outline-success" data-user-drawer data-url="{{ route('users.lifecycle-form', [$member->id, 'reactivate']) }}" data-title="स्टाफ फिर से सक्रिय करें" data-submit-label="फिर से सक्रिय करें">फिर से सक्रिय करें</button>
                                    @endif
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-user-drawer data-url="{{ route('users.lifecycle-form', [$member->id, 'role']) }}" data-title="भूमिका बदलें" data-submit-label="भूमिका बदलें">भूमिका बदलें</button>
                                </div>
                            @else
                                <span class="text-secondary">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif

<div class="customer-pagination-wrap d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div class="customer-pagination-summary text-secondary small" aria-live="polite">
        @if ($users->total() > 0)
            कुल {{ $users->total() }} में से <strong>{{ $users->firstItem() }}–{{ $users->lastItem() }}</strong> स्टाफ
        @else
            कुल 0 में से <strong>0–0</strong> स्टाफ
        @endif
    </div>
    <div class="customer-pagination-controls d-flex flex-wrap align-items-center gap-3">
        <label class="customer-page-size d-flex align-items-center gap-2 small text-secondary">
            <span>एक पेज पर</span>
            <select class="form-select form-select-sm" aria-label="एक पेज पर कितने स्टाफ दिखाएँ" data-user-page-size>
                @foreach ([10, 20, 50, 100] as $size)
                    <option value="{{ $size }}" @selected($users->perPage() === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </label>
        {{ $users->onEachSide(1)->links('pagination::bootstrap-5') }}
    </div>
</div>
