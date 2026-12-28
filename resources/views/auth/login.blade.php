<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in - {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ asset('css/fcc.css') }}?v={{ filemtime(public_path('css/fcc.css')) }}">
</head>
<body>
<div class="login-page">

    <div class="left-panel">
        <div class="lp-brand">
            <div class="lp-logo"><img src="{{ asset('images/fcc-logo.png') }}" alt="FCC"></div>
            <div class="lp-brand-text">
                <strong>Flow Control Commune</strong>
                <span>Enterprise Resource Planning</span>
            </div>
        </div>

        <div class="lp-main">
            <h2>One place for<br><span>every valve</span><br>from quote to despatch.</h2>
            <p>The FCC ERP on the web: sales, design, purchasing, stores, production and release, with the same live data in every department.</p>
            <div class="feature-list">
                @foreach ([
                    ['fa-solid fa-file-contract', 'Quotes, work orders and contract review'],
                    ['fa-solid fa-sitemap', 'Bill of materials, MRP and purchasing'],
                    ['fa-solid fa-warehouse', 'Stores, quality and machine shop'],
                    ['fa-solid fa-screwdriver-wrench', 'Assembly, test certificates and release'],
                    ['fa-solid fa-user-shield', 'Role-based access and a full audit trail'],
                ] as [$icon, $text])
                    <div class="feature-item">
                        <div class="feature-dot"><i class="{{ $icon }}"></i></div>
                        <span>{{ $text }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="lp-footer">&copy; {{ date('Y') }} Flow Control Commune Private Ltd.</div>
    </div>

    <div class="right-panel">
        <div class="login-box">
            <img class="login-logo" src="{{ asset('images/fcc-logo.png') }}" alt="FCC">
            <h1>Welcome back</h1>
            <p class="subtitle">Sign in with your ERP username to continue.</p>

            @if ($errors->any())
                <div class="error-box"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('login.attempt') }}" id="login-form">
                @csrf
                <div class="form-group">
                    <label class="form-label" for="username">Username</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-user input-icon"></i>
                        <input class="form-control" type="text" id="username" name="username" value="{{ old('username') }}"
                               required autofocus autocomplete="username" placeholder="Your ERP username">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-lock input-icon"></i>
                        <input class="form-control" type="password" id="password" name="password"
                               required autocomplete="current-password" placeholder="••••••••">
                        <button type="button" class="pw-toggle" id="pw-toggle" aria-label="Show password" title="Show password"><i class="fa-solid fa-eye"></i></button>
                    </div>
                    <div class="caps-warn" id="caps-warn" hidden><i class="fa-solid fa-triangle-exclamation"></i> Caps Lock is on</div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="unit">Unit</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-industry input-icon"></i>
                        <select class="form-control" id="unit" name="unit" required>
                            @foreach ($units as $id => $name)
                                <option value="{{ $id }}" @selected(old('unit', 1) == $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-check"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
                </div>

                <button type="submit" class="btn-login" id="login-btn"><i class="fa-solid fa-right-to-bracket"></i> <span>Sign in</span></button>
            </form>
            <p class="login-help"><i class="fa-solid fa-circle-info"></i> Forgot your password or locked out? Ask the ERP administrator to reset it.</p>
        </div>
    </div>

</div>
<script>
    (() => {
        const pw = document.getElementById('password'), toggle = document.getElementById('pw-toggle'), caps = document.getElementById('caps-warn');
        toggle.addEventListener('click', () => {
            const show = pw.type === 'password';
            pw.type = show ? 'text' : 'password';
            toggle.innerHTML = `<i class="fa-solid fa-eye${show ? '-slash' : ''}"></i>`;
            toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            toggle.title = toggle.getAttribute('aria-label');
            pw.focus();
        });
        const capsCheck = (e) => { if (e.getModifierState) caps.hidden = ! e.getModifierState('CapsLock'); };
        pw.addEventListener('keydown', capsCheck);
        pw.addEventListener('keyup', capsCheck);
        pw.addEventListener('blur', () => caps.hidden = true);
        document.getElementById('login-form').addEventListener('submit', () => {
            const btn = document.getElementById('login-btn');
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> <span>Signing in…</span>';
        });
    })();
</script>
</body>
</html>
