@extends('layouts.app')

@section('title', 'स्टाफ प्रबंधन')
@section('page-title', 'स्टाफ प्रबंधन')

@section('content')
    @php($isOwner = auth()->user()->role === \App\Models\User::ROLE_OWNER)
    <div class="page-heading staff-page-heading">
        <div>
            <span class="eyebrow">टीम और पहुँच</span>
            <h1>स्टाफ प्रबंधन</h1>
            <p>{{ $isOwner ? 'अपनी दुकान के प्रबंधक और कर्मचारियों के खाते यहाँ संभालें।' : 'दुकान के कर्मचारियों के नाम और खाते की स्थिति देखें।' }}</p>
        </div>
        @if ($isOwner)
            <button type="button" class="btn btn-primary kk-primary" data-user-drawer data-url="{{ route('users.create', ['drawer' => 1]) }}" data-title="नया स्टाफ जोड़ें" data-submit-label="स्टाफ जोड़ें" data-width="wide"><i class="ti ti-user-plus me-1"></i> नया स्टाफ जोड़ें</button>
        @endif
    </div>

    @if (session('status'))
        <div class="alert alert-success alert-dismissible" role="status">
            {{ session('status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="बंद करें"></button>
        </div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    @if ($isOwner && $capacity)
        <details class="staff-disclosure staff-report-disclosure">
            <summary>
                <span><i class="ti ti-chart-bar me-2" aria-hidden="true"></i><span><strong>स्टाफ रिपोर्ट</strong><small>सक्रिय खाते और उपलब्ध क्षमता देखें</small></span></span>
                <i class="ti ti-chevron-down staff-disclosure-chevron" aria-hidden="true"></i>
            </summary>
            <section class="capacity-grid" aria-label="सक्रिय स्टाफ सीमा">
                @foreach ($capacity['roles'] as $roleName => $usage)
                    <article class="capacity-card">
                        <span>{{ $roleName === 'manager' ? 'प्रबंधक' : 'कर्मचारी' }}</span>
                        <strong>{{ $usage['active'] }} <small>/ {{ $usage['limit'] }}</small></strong>
                        <div class="capacity-track"><span style="width: {{ min(100, ($usage['active'] / $usage['limit']) * 100) }}%"></span></div>
                        <small>सक्रिय खाते</small>
                    </article>
                @endforeach
                <article class="capacity-card capacity-total">
                    <span>कुल सक्रिय स्टाफ</span>
                    <strong>{{ $capacity['active_total'] }} <small>/ {{ $capacity['total_limit'] }}</small></strong>
                    <div class="capacity-track"><span style="width: {{ min(100, ($capacity['active_total'] / $capacity['total_limit']) * 100) }}%"></span></div>
                    <small>दुकान की कुल क्षमता</small>
                </article>
            </section>
        </details>
    @endif

    <section class="content-card staff-directory" data-user-directory>
        <div class="content-card-header staff-directory-header">
            <div><h2>{{ $isOwner ? 'आपकी दुकान का स्टाफ' : 'कर्मचारी सूची' }}</h2><p>{{ $users->total() }} सदस्य</p></div>
        </div>

        <details class="staff-disclosure staff-filter-disclosure" @if (request()->filled('q') || request('role', 'all') !== 'all' || request('status', 'all') !== 'all') open @endif>
            <summary>
                <span><i class="ti ti-filter me-2" aria-hidden="true"></i><span><strong>खोज और फ़िल्टर</strong><small>नाम, भूमिका या खाते की स्थिति चुनें</small></span></span>
                <i class="ti ti-chevron-down staff-disclosure-chevron" aria-hidden="true"></i>
            </summary>
            <form method="GET" action="{{ route('users.index') }}" class="staff-filter-form" role="search" data-user-filters>
                <div class="staff-filter-fields">
                    <div class="staff-filter-search">
                        <label for="user-search" class="form-label">नाम से खोजें</label>
                        <input id="user-search" type="search" name="q" value="{{ request('q') }}" class="form-control" maxlength="100" placeholder="स्टाफ का नाम लिखें" autocomplete="off">
                    </div>
                    @if ($isOwner)
                        <div>
                            <label for="user-role-filter" class="form-label">भूमिका</label>
                            <select id="user-role-filter" name="role" class="form-select">
                                <option value="all" @selected(request('role', 'all') === 'all')>सभी भूमिकाएँ</option>
                                <option value="manager" @selected(request('role') === 'manager')>प्रबंधक</option>
                                <option value="staff" @selected(request('role') === 'staff')>कर्मचारी</option>
                            </select>
                        </div>
                    @endif
                    <div>
                        <label for="user-status-filter" class="form-label">खाते की स्थिति</label>
                        <select id="user-status-filter" name="status" class="form-select">
                            <option value="all" @selected(request('status', 'all') === 'all')>सभी खाते</option>
                            <option value="active" @selected(request('status') === 'active')>सक्रिय</option>
                            <option value="inactive" @selected(request('status') === 'inactive')>निष्क्रिय</option>
                        </select>
                    </div>
                    <input type="hidden" name="pageSize" value="{{ $users->perPage() }}">
                    <a href="{{ route('users.index') }}" class="btn btn-outline-secondary staff-filter-reset" data-user-filter-reset @if (!request('q') && request('role', 'all') === 'all' && request('status', 'all') === 'all') hidden @endif>फ़िल्टर साफ़ करें</a>
                </div>
            </form>
        </details>

        <div class="visually-hidden" data-user-filter-status role="status" aria-live="polite"></div>
        <div id="user-results" data-user-results>
            @include('users.partials.results', ['users' => $users, 'isOwner' => $isOwner])
        </div>
    </section>
@endsection

@if ($isOwner)
    @push('drawers')
        <x-ui.action-drawer id="user-action-drawer" title="नया स्टाफ जोड़ें" width="wide">
            <x-slot:footer>
                <button type="button" class="btn btn-outline-secondary" data-drawer-close>रद्द करें</button>
                <button type="submit" form="user-drawer-form" class="btn btn-primary kk-primary"><span data-drawer-submit-label>स्टाफ जोड़ें</span> <i class="ti ti-check ms-1"></i></button>
            </x-slot:footer>
        </x-ui.action-drawer>
    @endpush
@endif
