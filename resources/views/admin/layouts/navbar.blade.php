<nav class="main-header navbar navbar-expand navbar-dark">
    <!-- Left navbar links -->
    <ul class="navbar-nav">
        <li class="nav-item">
            <a class="nav-link" href="{{ route('dashboard') }}" role="button" aria-label="Go to Dashboard" title="Dashboard"><i class="fas fa-home"></i></a>
        </li>
        <li class="nav-item d-none d-sm-inline-block">
            @php
                $navbarProjectId = (int) getSelectedTown();
                $navbarProjectName = $navbarProjectId > 0
                    ? \App\Models\Project::query()->whereKey($navbarProjectId)->value('project')
                    : null;
            @endphp
            <a href="{{ route('dashboard') }}" class="nav-link text-truncate" style="max-width:210px" title="{{ $navbarProjectName ?: 'ERP System' }}">
                {{ $navbarProjectName ?: 'ERP System' }}
            </a>
        </li>
    </ul>

    {{-- Menu categories are constructed from the existing permission-filtered sidebar. --}}
    <div id="bm-capsule-tabs" class="bm-capsule-tabs" role="toolbar" aria-label="ERP module navigation"></div>

    <!-- Right navbar links -->
    <ul class="navbar-nav ml-auto">
        @canany(['can project shift'])
            <li class="nav-item">
                @php
                    $id = getSelectedTown();
                @endphp
                <select id="actionDropdown" class="form-control" aria-label="Selected project" style="max-width:min(260px,34vw)">
                    @foreach (getProjects() as $v)
                        <option value="{{ $v->id }}" {{ $id == $v->id ? 'selected' : '' }}>{{ $v->project }}
                        </option>
                    @endforeach
                </select>
            </li>
        @endcanany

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

        @php($taskNotifications = \Illuminate\Support\Facades\Schema::hasTable('notifications') ? Auth::user()->unreadNotifications()->latest()->limit(5)->get() : collect())
        <li class="nav-item dropdown">
            <a class="nav-link" data-toggle="dropdown" href="#" aria-expanded="false">
                <i class="far fa-bell"></i>
                @if($taskNotifications->isNotEmpty())<span class="badge badge-warning navbar-badge">{{ $taskNotifications->count() }}</span>@endif
            </a>
            <div class="dropdown-menu dropdown-menu-lg dropdown-menu-right" style="left: inherit; right: 0px;">
                <span class="dropdown-item dropdown-header">{{ $taskNotifications->count() }} Notifications</span>
                @forelse($taskNotifications as $notification)<div class="dropdown-divider"></div><form method="POST" action="{{ route('employee-tasks.notifications.read',$notification->id) }}">@csrf @method('PATCH')<button class="dropdown-item text-left"><i class="fas fa-tasks mr-2"></i>{{ \Illuminate\Support\Str::limit($notification->data['message'] ?? 'Task updated',35) }}<span class="float-right text-muted text-sm">{{ $notification->created_at->diffForHumans() }}</span></button></form>@empty<div class="dropdown-divider"></div><span class="dropdown-item text-muted">No new notifications</span>@endforelse
                <div class="dropdown-divider"></div><a href="{{ route('employee-tasks.index') }}" class="dropdown-item dropdown-footer">See Employee Tasks</a>
            </div>
        </li>

        <li class="nav-item dropdown user-menu">
            <a href="#" class="nav-link dropdown-toggle" data-toggle="dropdown">
                <img src="{{ Auth::user()->avatar ? route('my-profile.avatar') : asset('images/default-avatar.png') }}" class="user-image img-circle elevation-2" alt="profile">
                {{-- <span class="d-none d-md-inline">{{ Auth::user()->name }}</span> --}}
            </a>
            <ul class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
                <li class="user-header bg-primary">
                    <img src="{{ Auth::user()->avatar ? route('my-profile.avatar') : asset('images/default-avatar.png') }}" class="img-circle elevation-2" alt="User Image">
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
