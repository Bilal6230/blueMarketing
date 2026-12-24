<nav class="main-header navbar navbar-expand navbar-dark">
    <!-- Project branding at left; links and project rights unchanged -->
    @php
        $navbarIsSuperadmin = Auth::user()->hasAnyRole(['superadmin', 'super-admin']);
        $navbarProject = \App\Support\ProjectBranding::project(
            !$navbarIsSuperadmin && Auth::user()->project_id
                ? Auth::user()->project_id
                : null
        );
        $navbarProjectName = \App\Support\ProjectBranding::title($navbarProject);
    @endphp
    <ul class="navbar-nav bm-project-brand">
        <li class="nav-item">
            <a class="nav-link bm-project-logo-link" href="{{ route('dashboard') }}"
                role="button" aria-label="Go to Dashboard" title="Dashboard">
                <img class="bm-project-nav-logo" src="{{ \App\Support\ProjectBranding::logoUrl($navbarProject) }}"
                    alt="{{ $navbarProjectName }} logo">
            </a>
        </li>
        <li class="nav-item bm-project-nav-name">
            @if($navbarIsSuperadmin && Auth::user()->can('can project shift'))
                @php
                    $navbarSwitchProjects = getProjects();
                    $navbarSelectedProject = collect($navbarSwitchProjects)->firstWhere('id', getSelectedTown());
                @endphp
                <span class="bm-project-switcher">
                    <span class="bm-project-nav-text bm-project-switcher-title"
                        title="{{ $navbarSelectedProject->project ?? $navbarProjectName }}">{{ $navbarSelectedProject->project ?? $navbarProjectName }}</span>
                    <span class="bm-project-switcher-control">
                        <span class="bm-project-switcher-arrow" aria-hidden="true"><i class="fas fa-chevron-down"></i></span>
                        <select id="actionDropdown" class="bm-project-nav-select"
                            aria-label="Switch selected project" title="Switch project">
                            @foreach ($navbarSwitchProjects as $v)
                                <option value="{{ $v->id }}" @selected((int) getSelectedTown() === (int) $v->id)>{{ $v->project }}</option>
                            @endforeach
                        </select>
                    </span>
                </span>
            @else
                <span class="bm-project-nav-text" title="{{ $navbarProjectName }}">{{ $navbarProjectName }}</span>
            @endif
        </li>
    </ul>

    {{-- Menu categories are constructed from the existing permission-filtered sidebar. --}}
    <div id="bm-capsule-tabs" class="bm-capsule-tabs" role="toolbar" aria-label="{{ config('app.product_name') }} module navigation"></div>

    <!-- Right navbar links -->
    <ul class="navbar-nav ml-auto">
        <li class="nav-item">
            <a class="nav-link" id="btntheme" role="button">
                <i id="icontheme" class="fas fa-sun"></i>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" data-widget="fullscreen" href="#" role="button">
                <i class="fas fa-expand-arrows-alt"></i>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" data-widget="control-sidebar" data-slide="true" href="#" role="button">
                <i class="fas fa-th-large"></i>
            </a>
        </li>

        <li class="nav-item" id="bm-notification-inbox"
            data-alert-scope="{{ hash_hmac('sha256', Auth::id().':'.(int)getSelectedTown(), config('app.key')) }}"
            data-list="{{ route('notifications.index', [], false) }}"
            data-count="{{ route('notifications.count', [], false) }}"
            data-realtime="{{ route('notifications.realtime', [], false) }}"
            data-auth="{{ route('notifications.channel-auth', [], false) }}"
            data-all="{{ route('notifications.read-all', [], false) }}">
            <button type="button" class="nav-link btn btn-link bm-inbox-trigger" id="bm-inbox-nav"
                aria-label="Notifications" aria-expanded="false" aria-controls="bm-inbox-panel">
                <i class="far fa-bell" aria-hidden="true"></i><span class="badge badge-danger navbar-badge bm-inbox-count" hidden></span>
            </button>
            <button type="button" class="btn btn-primary bm-inbox-float bm-inbox-trigger" id="bm-inbox-float"
                aria-label="Open notifications" aria-expanded="false" aria-controls="bm-inbox-panel">
                <i class="far fa-bell" aria-hidden="true"></i><span class="badge badge-danger bm-inbox-count" hidden></span>
            </button>
            <section id="bm-inbox-panel" class="dropdown-menu dropdown-menu-right bm-inbox-panel" aria-label="Notifications" hidden>
                <div class="bm-inbox-heading"><strong>Notifications</strong><button type="button" class="btn btn-link btn-sm bm-inbox-close" aria-label="Close notifications">&times;</button></div>
                <div class="bm-inbox-tools">
                    <button type="button" class="btn btn-outline-primary btn-sm bm-inbox-filter active" data-status="all" aria-pressed="true">All</button>
                    <button type="button" class="btn btn-outline-primary btn-sm bm-inbox-filter" data-status="unread" aria-pressed="false">Unread</button>
                    <button type="button" class="btn btn-link btn-sm bm-inbox-all">Mark all read</button>
                </div>
                <div class="bm-inbox-state small" role="status" aria-live="polite">Loading notifications…</div>
                <div class="bm-inbox-items"></div>
                <div class="bm-inbox-footer small d-flex justify-content-between align-items-center"><span>Recent 10 notifications</span><a href="{{ route('notifications.center') }}">View all notifications</a></div>
            </section>
        </li>

        <li class="nav-item dropdown user-menu">
            <a href="#" class="nav-link dropdown-toggle" data-toggle="dropdown">
                <img src="{{ Auth::user()->avatar ? route('my-profile.avatar') : asset('images/default-avatar.svg') }}" class="user-image img-circle elevation-2" alt="profile">
                {{-- <span class="d-none d-md-inline">{{ Auth::user()->name }}</span> --}}
            </a>
            <ul class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
                <li class="user-header bg-primary">
                    <img src="{{ Auth::user()->avatar ? route('my-profile.avatar') : asset('images/default-avatar.svg') }}" class="img-circle elevation-2" alt="User Image">
                    <p>
                        {{ Auth::user()->name }} - {{ implode(',', Auth::user()->getRoleNames()->toArray()) }}
                        <small>Last updated {{ date('d-m-Y H:i:s', strtotime(Auth::user()->updated_at)) }}</small>
                    </p>
                </li>
                <li class="user-footer">
                    <a href="{{ route('my-profile.edit') }}" class="btn btn-default"><i class="fas fa-user-edit mr-1"></i> My Profile</a>
                    <a href="#" data-toggle="modal" data-target="#modal-logout" data-backdrop="static"
                        data-keyboard="false" class="btn btn-danger float-right">Sign Out</a>
                </li>
            </ul>
        </li>
    </ul>
</nav>
