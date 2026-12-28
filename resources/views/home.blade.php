<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Home - {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/fcc.css') }}?v={{ filemtime(public_path('css/fcc.css')) }}">
</head>
<body class="home-page">
@php
    $user = auth()->user();
    $initial = strtoupper(mb_substr($user->name, 0, 1));
@endphp
<header class="hp-hero">
    <div class="hp-bar">
        <a href="{{ route('home') }}" class="hp-logo"><img src="{{ asset('images/fcc-logo.png') }}" alt="FCC"></a>
        <div class="hp-welcome">
            <h1>{{ $greeting }}, {{ \Illuminate\Support\Str::before($user->name, ' ') ?: $user->name }}</h1>
            <p class="hp-sub">{{ now()->format('l, d F Y') }} &middot; choose a module to start</p>
        </div>
        @if ($groups !== [])
            <div class="hp-search" role="search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="hp-find" placeholder="Find a screen…" autocomplete="off" aria-label="Find a screen" aria-controls="hp-results">
                <kbd>Ctrl K</kbd>
                <ul id="hp-results" class="hp-results" role="listbox" hidden></ul>
            </div>
        @endif
        <div class="hp-actions">
            <span class="hp-chip"><i class="fa-solid fa-industry"></i> {{ $unitName }}</span>
            <span class="hp-user">
                <span class="hp-avatar">{{ $initial }}</span>
                <span class="hp-user-text"><strong>{{ $user->name }}</strong><small>{{ $user->getRoleNames()->join(', ') ?: 'No role' }}</small></span>
            </span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="hp-signout" title="Sign out" aria-label="Sign out"><i class="fa-solid fa-right-from-bracket"></i></button>
            </form>
        </div>
    </div>
</header>

<main class="hp-main">
    @if (session('error'))
        <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif

    @if ($groups === [])
        <div class="hp-empty">
            <i class="fa-solid fa-lock"></i>
            <h2>You do not have access to any screens yet</h2>
            <p>Ask the ERP administrator to give you a role.</p>
        </div>
    @else
        <div class="hp-groups">
            @foreach ($groups as $group => $cards)
                <section class="hp-section" style="--n: {{ count($cards) }}">
                    <h2 class="hp-group">{{ $group }}</h2>
                    <div class="hp-grid">
                        @foreach ($cards as $card)
                            <article class="hp-card" style="--c: {{ $card['color'] }}">
                                <a href="{{ $card['url'] }}" class="hp-card-main" title="Open {{ $card['title'] }}">
                                    <span class="hp-card-head">
                                        <span class="hp-icon"><i class="{{ $card['icon'] }}"></i></span>
                                        <span class="hp-card-title">{{ $card['title'] }}</span>
                                        <i class="fa-solid fa-arrow-right hp-go"></i>
                                    </span>
                                    @if ($card['description'])
                                        <span class="hp-desc">{{ $card['description'] }}</span>
                                    @endif
                                    @if ($card['stat'])
                                        <span class="hp-stat"><strong>{{ number_format($card['stat']['value']) }}</strong> <span>{{ $card['stat']['label'] }}</span></span>
                                    @endif
                                </a>
                                @if ($card['links'] !== [])
                                    <ul class="hp-links" aria-label="{{ $card['title'] }} screens">
                                        @foreach ($card['links'] as $link)
                                            <li><a href="{{ $link['url'] }}"><span>{{ $link['label'] }}</span><i class="fa-solid fa-chevron-right"></i></a></li>
                                        @endforeach
                                    </ul>
                                    @if (count($card['links']) > 6)
                                        <span class="hp-count">{{ count($card['links']) }} screens &middot; scroll for more</span>
                                    @endif
                                @endif
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</main>
@if ($groups !== [])
    @php
        $screens = collect($groups)->flatten(1)->flatMap(fn ($card) => collect($card['links'])->map(fn ($l) => ['label' => $l['label'], 'module' => $card['title'], 'url' => $l['url']])
            ->prepend(['label' => $card['title'], 'module' => 'Module', 'url' => $card['url']]))->unique(fn ($x) => $x['label'].'|'.$x['url'])->values();
    @endphp
    <script>
        (() => {
            const screens = @json($screens);
            const input = document.getElementById('hp-find'), list = document.getElementById('hp-results');
            let active = 0, shown = [];
            const esc = (t) => t.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
            const render = () => {
                const q = input.value.trim().toLowerCase();
                shown = q === '' ? [] : screens.filter((s) => (s.label + ' ' + s.module).toLowerCase().includes(q)).slice(0, 8);
                active = Math.min(active, Math.max(shown.length - 1, 0));
                list.innerHTML = shown.length ? shown.map((s, i) => `<li role="option" aria-selected="${i === active}" class="${i === active ? 'on' : ''}"><a href="${s.url}"><span>${esc(s.label)}</span><small>${esc(s.module)}</small></a></li>`).join('')
                    : (q ? '<li class="none">No screen matches</li>' : '');
                list.hidden = q === '';
            };
            input.addEventListener('input', () => { active = 0; render(); });
            input.addEventListener('keydown', (e) => {
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); active = (active + (e.key === 'ArrowDown' ? 1 : -1) + shown.length) % Math.max(shown.length, 1); render(); }
                if (e.key === 'Enter' && shown[active]) { window.location = shown[active].url; }
                if (e.key === 'Escape') { input.value = ''; render(); input.blur(); }
            });
            document.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); input.focus(); input.select(); } });
            document.addEventListener('click', (e) => { if (! e.target.closest('.hp-search')) list.hidden = true; });
        })();
    </script>
@endif
</body>
</html>
