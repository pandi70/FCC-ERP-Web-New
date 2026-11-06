<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} - {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/fcc.css') }}?v={{ filemtime(public_path('css/fcc.css')) }}">
    @livewireStyles
</head>
<body>
<script>
    // Remember a collapsed sidebar between pages (desktop only).
    try { if (localStorage.getItem('fcc.sidebar') === 'collapsed' && innerWidth > 768) document.body.classList.add('sidebar-collapsed'); } catch (e) {}
</script>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="sidebar" id="sidebar">
    <a href="{{ route('home') }}" class="sidebar-brand">
        <div class="brand-icon">FCC</div>
        <div class="brand-text">
            <strong>FCC ERP</strong>
            <small>{{ $unitName }}</small>
        </div>
    </a>

    <nav class="sidebar-nav">
        <a href="{{ route('home') }}" class="nav-item">
            <span class="nav-icon"><i class="fa-solid fa-house"></i></span> Home (all modules)
        </a>

        @foreach ($menu as $group)
            <div class="nav-label">{{ $group['title'] }}</div>
            @foreach ($group['items'] as $item)
                <a href="{{ $item['url'] }}" @class(['nav-item', 'active' => $item['active']])>
                    <span class="nav-icon"><i class="{{ $item['icon'] }}"></i></span> {{ $item['label'] }}
                    <i class="fa-solid fa-chevron-right nav-arrow"></i>
                </a>
            @endforeach
        @endforeach
    </nav>
</aside>

<div class="main-wrap">
    <header class="topbar">
        <div class="topbar-left">
            <button type="button" class="topbar-hamburger" id="menuToggle" aria-label="Show or hide menu"><i class="fa-solid fa-bars"></i></button>
            <div class="topbar-titles">
                <span class="topbar-crumb"><a href="{{ route('home') }}">Home</a>@if ($moduleName)<i class="fa-solid fa-chevron-right"></i>{{ $moduleName }}@endif</span>
                <span class="topbar-title">{{ $title ?? 'Dashboard' }}</span>
            </div>
        </div>
        <div class="topbar-right">
            <div class="unit-chip" title="Working unit"><i class="fa-solid fa-industry"></i> <span>{{ $unitName }}</span></div>
            <div class="topbar-divider"></div>
            <div class="user-dropdown-wrap">
                @php($user = auth()->user())
                @php($initial = strtoupper(mb_substr($user->name, 0, 1)))
                <button type="button" class="topbar-user" id="userBtn" aria-haspopup="true">
                    <span class="t-avatar">{{ $initial }}</span>
                    <span class="t-name">{{ $user->name }}</span>
                    <i class="fa-solid fa-chevron-down t-chevron"></i>
                </button>
                <div class="user-dropdown" id="userDropdown">
                    <div class="ud-header">
                        <div class="ud-avatar">{{ $initial }}</div>
                        <div>
                            <span class="ud-name">{{ $user->name }}</span>
                            <span class="ud-role">{{ $user->getRoleNames()->join(', ') ?: 'No role' }}{{ $user->empcode ? ' · '.$user->empcode : '' }}</span>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="ud-item logout"><i class="fa-solid fa-right-from-bracket"></i> Sign out</button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    <main class="content">
        @if (session('status'))
            <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}</div>
        @endif

        @yield('content')
    </main>
</div>

<script>
    (function () {
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const isMobile = () => window.innerWidth <= 768;

        document.getElementById('menuToggle').addEventListener('click', () => {
            if (isMobile()) {
                const open = !sidebar.classList.contains('open');
                sidebar.classList.toggle('open', open);
                overlay.classList.toggle('open', open);
            } else {
                const collapsed = document.body.classList.toggle('sidebar-collapsed');
                try { localStorage.setItem('fcc.sidebar', collapsed ? 'collapsed' : 'open'); } catch (e) {}
            }
        });
        overlay.addEventListener('click', () => { sidebar.classList.remove('open'); overlay.classList.remove('open'); });
        window.addEventListener('resize', () => { if (!isMobile()) { sidebar.classList.remove('open'); overlay.classList.remove('open'); } });

        const userBtn = document.getElementById('userBtn');
        const userDropdown = document.getElementById('userDropdown');
        userBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            userBtn.classList.toggle('open');
            userDropdown.classList.toggle('open');
        });
        document.addEventListener('click', (e) => {
            if (!userDropdown.contains(e.target)) { userBtn.classList.remove('open'); userDropdown.classList.remove('open'); }
        });
    })();
</script>
<script src="{{ asset('js/fcc.js') }}?v={{ @filemtime(public_path('js/fcc.js')) }}"></script>
@livewireScripts
</body>
</html>
