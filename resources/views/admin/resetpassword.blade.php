<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset password - Shree Sokhda Nagrik Mandal</title>
    <link href="{{ asset('admin/images/sokhda-logo.png') }}" rel="icon" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --orange: #E8780A;
            --text: #1F1B16;
            --muted: #4F5B57;
            --line: #C9D6D0;
            --red: #C62828;
            --green: #2E7D32;
        }

        *, *::before, *::after { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            padding: 32px;
            background: #2C7669 linear-gradient(180deg, #1F5A50, #2C7669) no-repeat;
            color: var(--text);
            font-family: Roboto, system-ui, -apple-system, "Segoe UI", sans-serif;
            font-size: 14px;
            line-height: 20px;
        }

        .page {
            display: grid;
            grid-template-columns: 1.1fr 1fr;
            width: 100%;
            max-width: 1040px;
            min-height: 620px;
            overflow: hidden;
            background: #fff;
            border-radius: 24px;
            box-shadow: 0 30px 70px rgba(0, 0, 0, .3);
            animation: page-in .6s ease both;
        }

        .brand {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 48px 32px;
            text-align: center;
            color: #fff;
            background: linear-gradient(160deg, #1F5A50, #2C7669);
        }
        .brand::before, .brand::after {
            content: "";
            position: absolute;
            z-index: -1;
            border-radius: 50%;
            border: 40px solid rgba(255, 255, 255, .07);
            animation: float 9s ease-in-out infinite alternate;
        }
        .brand::before { width: 320px; height: 320px; top: -110px; left: -110px; }
        .brand::after { width: 260px; height: 260px; right: -90px; bottom: -80px; border-color: rgba(232, 120, 10, .35); animation-delay: -4s; }
        .brand img {
            width: 180px;
            height: auto;
            aspect-ratio: 1;
            margin-bottom: 24px;
            border-radius: 50%;
            animation: logo-in .8s .2s cubic-bezier(.2, 1.4, .4, 1) backwards;
            transition: transform .35s, filter .35s;
        }
        .brand img:hover { transform: scale(1.08) rotate(-4deg); filter: drop-shadow(0 12px 20px rgba(0, 0, 0, .35)); }
        .brand h1 { margin: 0 0 8px; font-size: 34px; line-height: 42px; font-weight: 700; animation: rise .5s .3s ease backwards; }
        .brand p { margin: 0; font-size: 16px; color: rgba(255, 255, 255, .85); letter-spacing: .25px; animation: rise .5s .4s ease backwards; }

        .card {
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 8px;
            width: 100%;
            max-width: 440px;
            margin: 0 auto;
            padding: 48px 40px;
        }
        .card > * { animation: rise .45s ease backwards; }
        .card > :nth-child(3) { animation-delay: .1s; }
        .card > :nth-child(n+4) { animation-delay: .18s; }
        .card > :nth-child(n+6) { animation-delay: .26s; }
        .card h2 { margin: 0; font-size: 28px; line-height: 36px; font-weight: 700; }
        .hint { margin: 0 0 16px; color: var(--muted); letter-spacing: .25px; }

        .field { margin-bottom: 8px; }
        .box { position: relative; display: flex; align-items: center; height: 56px; color: var(--muted); }
        .box svg { width: 24px; height: 24px; fill: currentColor; display: block; }
        .box > svg { position: absolute; left: 12px; pointer-events: none; transition: color .2s, transform .2s; }
        .box:focus-within > svg { color: var(--orange); transform: scale(1.1); }
        .box input {
            width: 100%;
            height: 100%;
            padding: 0 16px 0 51px;
            border: 1px solid var(--line);
            border-radius: 8px;
            outline: 0;
            background: #fff;
            color: var(--text);
            caret-color: var(--orange);
            font-size: 16px;
            font-family: inherit;
            letter-spacing: .5px;
            transition: border-color .2s, box-shadow .2s;
        }
        .box.has-eye input { padding-right: 56px; }
        .box input::-ms-reveal { display: none; }
        .box input:hover { border-color: #2C7669; box-shadow: 0 4px 14px rgba(44, 118, 105, .15); }
        .box label {
            position: absolute;
            left: 52px;
            top: 16px;
            font-size: 16px;
            line-height: 24px;
            letter-spacing: .5px;
            pointer-events: none;
            transition: top .12s, left .12s, font-size .12s, color .12s;
        }
        .box input:focus ~ label,
        .box input:not(:placeholder-shown) ~ label {
            top: -8px; left: 10px; padding: 0 4px; background: #fff; font-size: 12px; line-height: 16px; letter-spacing: .4px;
        }
        .box input:focus { border: 2px solid var(--orange); padding-left: 50px; box-shadow: 0 0 0 4px rgba(232, 120, 10, .15); }
        .box input:focus ~ label { color: var(--orange); }

        .eye {
            position: absolute;
            right: 4px;
            width: 48px;
            height: 48px;
            display: grid;
            place-items: center;
            padding: 0;
            border: 0;
            border-radius: 50%;
            background: none;
            color: var(--muted);
            cursor: pointer;
            transition: background .2s, color .2s, transform .2s;
        }
        .eye:hover { background: #E7F0EC; color: #1F5A50; transform: scale(1.08); }
        .eye .hide, .eye[aria-pressed="true"] .show { display: none; }
        .eye[aria-pressed="true"] .hide { display: block; }

        .error-msg { display: block; color: var(--red); font-weight: 600; }
        .error-msg:empty { display: none; }
        .success-msg { display: block; color: var(--green); font-weight: 600; }
        .success-msg:empty { display: none; }

        .login-btn {
            position: relative;
            overflow: hidden;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            width: 100%;
            height: 52px;
            border: 0;
            border-radius: 26px;
            background: var(--orange);
            color: #fff;
            font: inherit;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background .2s, transform .2s, box-shadow .2s;
        }
        .login-btn::after {
            content: "";
            position: absolute;
            top: 0;
            bottom: 0;
            left: -60%;
            width: 40%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .4), transparent);
            transform: skewX(-20deg);
        }
        .login-btn:hover:not(:disabled) { background: #D26B06; transform: translateY(-2px); box-shadow: 0 12px 24px rgba(232, 120, 10, .4); }
        .login-btn:hover:not(:disabled)::after { left: 130%; transition: left .7s; }
        .login-btn:active:not(:disabled) { transform: translateY(0); box-shadow: none; }
        .login-btn:disabled { cursor: default; }

        .forgot {
            align-self: center;
            margin: 8px 0;
            padding: 4px 0;
            color: var(--orange);
            font-weight: 600;
            text-decoration: none;
            background: linear-gradient(currentColor, currentColor) left bottom / 0 2px no-repeat;
            transition: background-size .3s;
        }
        .forgot:hover { background-size: 100% 2px; }

        .login-btn:focus-visible, .eye:focus-visible, .forgot:focus-visible { outline: 3px solid #1F5A50; outline-offset: 2px; }

        @keyframes page-in { from { opacity: 0; transform: translateY(24px) scale(.98); } }
        @keyframes rise { from { opacity: 0; transform: translateY(14px); } }
        @keyframes logo-in { from { opacity: 0; transform: scale(.5); } }
        @keyframes float { to { transform: translate(30px, 24px) scale(1.08); } }

        @media (max-width: 800px) {
            body { padding: 16px; }
            .page { grid-template-columns: 1fr; max-width: 480px; min-height: 0; }
            .brand { padding: 28px 20px; }
            .brand img { width: 96px; margin-bottom: 12px; }
            .brand h1 { font-size: 22px; line-height: 28px; }
            .card { padding: 28px 20px; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation: none !important; transition: none !important; }
        }
    </style>
</head>

<body>
    <main class="page">
        <header class="brand">
            <img src="{{ asset('admin/images/sokhda-logo.png') }}" alt="Shree Sokhda Nagrik Mandal logo">
            <h1>Shree Sokhda<br>Nagrik Mandal</h1>
            <p>Our samaj, connected</p>
        </header>

        <form action="" method="post" class="card">
            @csrf
            <h2>Reset password</h2>
            <p class="hint">Enter your new password below.</p>

            @if (Session::has('success'))
                <span class="success-msg" role="status">&#10003; {{ Session::get('success') }}</span>
            @endif
            @if (Session::has('error'))
                <span class="error-msg" role="alert">&#9888; {{ Session::get('error') }}</span>
            @endif

            <div class="field">
                <div class="box has-eye">
                    <input type="password" id="password" name="password" placeholder=" "
                        autocomplete="new-password" required>
                    <label for="password">New password</label>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zM9 6c0-1.66 1.34-3 3-3s3 1.34 3 3v2H9V6zm9 14H6V10h12v10zm-6-3c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2z"/></svg>
                    <button type="button" class="eye" data-target="password" aria-label="Show password" aria-pressed="false">
                        <svg class="show" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6c3.79 0 7.17 2.13 8.82 5.5C19.17 14.87 15.79 17 12 17s-7.17-2.13-8.82-5.5C4.83 8.13 8.21 6 12 6m0-2C7 4 2.73 7.11 1 11.5 2.73 15.89 7 19 12 19s9.27-3.11 11-7.5C21.27 7.11 17 4 12 4zm0 5c1.38 0 2.5 1.12 2.5 2.5S13.38 14 12 14s-2.5-1.12-2.5-2.5S10.62 9 12 9m0-2c-2.48 0-4.5 2.02-4.5 4.5S9.52 16 12 16s4.5-2.02 4.5-4.5S14.48 7 12 7z"/></svg>
                        <svg class="hide" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6c3.79 0 7.17 2.13 8.82 5.5C19.17 14.87 15.79 17 12 17s-7.17-2.13-8.82-5.5C4.83 8.13 8.21 6 12 6m0-2C7 4 2.73 7.11 1 11.5 2.73 15.89 7 19 12 19s9.27-3.11 11-7.5C21.27 7.11 17 4 12 4zm0 5c1.38 0 2.5 1.12 2.5 2.5S13.38 14 12 14s-2.5-1.12-2.5-2.5S10.62 9 12 9m0-2c-2.48 0-4.5 2.02-4.5 4.5S9.52 16 12 16s4.5-2.02 4.5-4.5S14.48 7 12 7z"/><path d="M3.4 2 2 3.4 20.6 22l1.4-1.4z"/></svg>
                    </button>
                </div>
            </div>

            <div class="field">
                <div class="box has-eye">
                    <input type="password" id="cpassword" name="cpassword" placeholder=" "
                        autocomplete="new-password" required>
                    <label for="cpassword">Confirm password</label>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zM9 6c0-1.66 1.34-3 3-3s3 1.34 3 3v2H9V6zm9 14H6V10h12v10zm-6-3c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2z"/></svg>
                    <button type="button" class="eye" data-target="cpassword" aria-label="Show password" aria-pressed="false">
                        <svg class="show" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6c3.79 0 7.17 2.13 8.82 5.5C19.17 14.87 15.79 17 12 17s-7.17-2.13-8.82-5.5C4.83 8.13 8.21 6 12 6m0-2C7 4 2.73 7.11 1 11.5 2.73 15.89 7 19 12 19s9.27-3.11 11-7.5C21.27 7.11 17 4 12 4zm0 5c1.38 0 2.5 1.12 2.5 2.5S13.38 14 12 14s-2.5-1.12-2.5-2.5S10.62 9 12 9m0-2c-2.48 0-4.5 2.02-4.5 4.5S9.52 16 12 16s4.5-2.02 4.5-4.5S14.48 7 12 7z"/></svg>
                        <svg class="hide" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6c3.79 0 7.17 2.13 8.82 5.5C19.17 14.87 15.79 17 12 17s-7.17-2.13-8.82-5.5C4.83 8.13 8.21 6 12 6m0-2C7 4 2.73 7.11 1 11.5 2.73 15.89 7 19 12 19s9.27-3.11 11-7.5C21.27 7.11 17 4 12 4zm0 5c1.38 0 2.5 1.12 2.5 2.5S13.38 14 12 14s-2.5-1.12-2.5-2.5S10.62 9 12 9m0-2c-2.48 0-4.5 2.02-4.5 4.5S9.52 16 12 16s4.5-2.02 4.5-4.5S14.48 7 12 7z"/><path d="M3.4 2 2 3.4 20.6 22l1.4-1.4z"/></svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="login-btn">
                <span class="login-text">Reset</span>
            </button>

            <a class="forgot" href="{{ route('admin.login') }}">&larr; Back to login</a>
        </form>
    </main>

    <script>
        document.querySelectorAll('.eye').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var input = document.getElementById(btn.dataset.target);
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.setAttribute('aria-pressed', show ? 'true' : 'false');
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            });
        });
    </script>
</body>

</html>
