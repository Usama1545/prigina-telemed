{{--
    Shared layout for the 403 and 404 pages. Standalone on purpose: it must
    render even when the request never reached the app's middleware (an
    unknown URL) or Firestore is down, so it uses no layout, no current_user()
    and no Firestore.
--}}
@php
    $locale = app()->getLocale();
    // On admin URLs the admin login counts; elsewhere the site login.
    $onAdmin = request()->is('admin', 'admin/*');
    $loggedIn = $onAdmin ? (bool) session('admin_uid') : check();
    $dashboard = match (true) {
        ! $loggedIn => null,
        $onAdmin => url('/admin/index'),
        default => route('dashboard'),
    };
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>{{ $title }} | PriGina Global Telemed</title>
    <link rel="icon" href="{{ asset('build/img/favicon.png') }}">

    <style>
        :root {
            --primary: #003a8b;
            --accent: #1c9486;
            --text: #1f2937;
            --muted: #6b7280;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 32px;
            padding: 24px;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
            background: linear-gradient(180deg, #f5f8fc 0%, #eef3f9 100%);
            color: var(--text);
        }

        .logo img {
            height: 44px;
            width: auto;
        }

        .card {
            width: 100%;
            max-width: 560px;
            padding: 48px 40px;
            text-align: center;
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 12px 40px rgba(15, 43, 92, 0.08);
        }

        .code {
            margin: 0 0 8px;
            font-size: 88px;
            font-weight: 800;
            line-height: 1;
            letter-spacing: -2px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .label {
            margin: 0 0 20px;
            font-size: 13px;
            font-weight: 600;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: var(--accent);
        }

        h1 {
            margin: 0 0 12px;
            font-size: 26px;
            line-height: 1.3;
        }

        p {
            margin: 0 auto 32px;
            max-width: 440px;
            font-size: 16px;
            line-height: 1.7;
            color: var(--muted);
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 12px;
        }

        .btn {
            display: inline-block;
            padding: 12px 24px;
            border-radius: 50px;
            font-size: 15px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid var(--primary);
            transition: opacity .15s ease;
        }

        .btn:hover {
            opacity: .88;
        }

        .btn-primary {
            background: var(--primary);
            color: #fff;
        }

        .btn-outline {
            background: transparent;
            color: var(--primary);
        }

        @media (max-width: 480px) {
            .card {
                padding: 36px 24px;
            }

            .code {
                font-size: 68px;
            }
        }
    </style>
</head>

<body>
    <a href="{{ url('/') }}" class="logo">
        <img src="{{ asset('build/img/logo.webp') }}" alt="PriGina Global Telemed">
    </a>

    <main class="card">
        <div class="code">{{ $code }}</div>
        <div class="label">{{ __('app.error_pages.error') }} {{ $code }}</div>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>

        <div class="actions">
            @if ($dashboard)
                <a href="{{ $dashboard }}" class="btn btn-primary">{{ __('app.error_pages.dashboard') }}</a>
            @else
                <a href="{{ url('/') }}" class="btn btn-primary">{{ __('app.error_pages.home') }}</a>
            @endif

            @if ($code == 403 && ! $loggedIn)
                <a href="{{ route('login') }}" class="btn btn-outline">{{ __('app.error_pages.login') }}</a>
            @else
                <a href="{{ url('/') }}" class="btn btn-outline" id="back-btn">{{ __('app.error_pages.back') }}</a>
            @endif
        </div>
    </main>

    <script>
        // "Go back" uses the browser history when there is a page to go back to;
        // otherwise its link (the homepage) is followed.
        document.getElementById('back-btn')?.addEventListener('click', function(e) {
            if (document.referrer && window.history.length > 1) {
                e.preventDefault();
                window.history.back();
            }
        });
    </script>
</body>

</html>
