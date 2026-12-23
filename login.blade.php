<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in - Shree Sokhda Nagrik Mandal</title>
    <link href="{{ asset('admin/images/sokhda-logo.png') }}" rel="icon" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;600;700&display=swap" rel="stylesheet">
    {{-- Same design as the mobile app's login page. login.css and bootstrap are not used here on purpose. --}}
    <style>
        :root {
            --orange: #E8780A;
            --text: #1F1B16;
            --muted: #4F5B57;
            --line: #C9D6D0;
            --red: #C62828;
        }

        *, *::before, *::after { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 24px;
            background: #2C7669 linear-gradient(180deg, #1F5A50, #2C7669) no-repeat;
            color: var(--text);
            font-family: Roboto, system-ui, -apple-system, "Segoe UI", sans-serif;
            font-size: 14px;
            line-height: 20px;
        }

        .page { width: 100%; max-width: 480px; margin: auto; }

        .brand { text-align: center; color: #fff; }
        .brand img { display: block; margin: 0 auto 8px; width: clamp(80px, 15vh, 150px); height: auto; aspect-ratio: 1; }
        .brand h1 { margin: 0; font-size: 22px; line-height: 28px; font-weight: 700; }
        .brand p { margin: 0; color: rgba(255, 255, 255, .85); letter-spacing: .25px; }

        .card {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin: 16px 0 0;
            padding: 20px;
            background: #fff;
            border-radius: 24px;
        }
        .card h2 { margin: 0; font-size: 22px; line-height: 28px; font-weight: 700; }
        .hint { margin: 0 0 8px; color: var(--muted); letter-spacing: .25px; }

        .field { margin-bottom: 8px; }
        .box { position: relative; display: flex; align-items: center; height: 56px; color: var(--muted); }
        .box svg { width: 24px; height: 24px; fill: currentColor; display: block; }
        .box > svg { position: absolute; left: 12px; pointer-events: none; }
        .box input {
            width: 100%;
            height: 100%;
            padding: 0 16px 0 51px;
            border: 1px solid var(--line);
            border-radius: 4px;
            outline: 0;
            background: #fff;
            color: var(--text);
            caret-color: var(--orange);
            font-size: 16px;
            font-family: inherit;
            letter-spacing: .5px;
        }
        .box.has-eye input { padding-right: 56px; }
        .box input::-ms-reveal { display: none; }
        .box label {
            position: absolute;
            left: 52px;
            top: 16px;
            font-size: 16px;
            line-height: 24px;
            letter-spacing: .5px;
            pointer-events: none;
            transition: top .12s, left .12s, font-size .12s;
        }
        .box input:focus ~ label,
        .box input:not(:placeholder-shown) ~ label {
            top: -8px; left: 10px; padding: 0 4px; background: #fff; font-size: 12px; line-height: 16px; letter-spacing: .4px;
        }
        .box input:-webkit-autofill ~ label {
            top: -8px; left: 10px; padding: 0 4px; background: #fff; font-size: 12px; line-height: 16px; letter-spacing: .4px;
        }
        .box input:-webkit-autofill { -webkit-box-shadow: 0 0 0 40px #fff inset; -webkit-text-fill-color: var(--text); }
        .box input:focus { border: 2px solid var(--orange); padding-left: 50px; }
        .box input:focus ~ label { color: var(--orange); }
        .box input[aria-invalid="true"] { border: 2px solid var(--red); padding-left: 50px; }
        .box input[aria-invalid="true"] ~ label,
        .box input[aria-invalid="true"] ~ svg { color: var(--red); }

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
        }
        .eye:hover { background: #E7F0EC; }
        .eye .hide, .eye[aria-pressed="true"] .show { display: none; }
        .eye[aria-pressed="true"] .hide { display: block; }

        .error-msg { display: block; color: var(--red); }
        .error-msg:empty { display: none; }
        .field .error-msg { margin: 4px 0 0 16px; font-size: 12px; line-height: 16px; }

        .login-btn {
            display: grid;
            place-items: center;
            width: 100%;
            height: 52px;
            border: 0;
            border-radius: 26px;
            background: var(--orange);
            color: #fff;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }
        .login-btn:hover { background: #D26B06; }
        .login-btn:disabled { cursor: default; background: var(--orange); }
        .spinner { display: none; width: 20px; height: 20px; border: 2px solid #fff; border-right-color: transparent; border-radius: 50%; animation: spin .8s linear infinite; }
        .is-loading .spinner { display: block; }
        .is-loading .login-text { display: none; }
        @keyframes spin { to { transform: rotate(360deg); } }

        .forgot { align-self: center; padding: 12px; color: var(--orange); font-weight: 600; text-decoration: none; }
        .forgot:hover { text-decoration: underline; }

        .google { display: flex; align-items: center; justify-content: center; gap: 12px; color: var(--muted); }
        .google a { display: flex; align-items: center; gap: 6px; padding: 8px 6px; color: var(--text); font-weight: 700; text-decoration: none; }
        .google a:hover { text-decoration: underline; }
        .google svg { width: 20px; height: 20px; }

        .login-btn:focus-visible, .eye:focus-visible, .forgot:focus-visible, .google a:focus-visible { outline: 3px solid #1F5A50; outline-offset: 2px; }

        .grecaptcha-badge { visibility: hidden !important; }
        @media (prefers-reduced-motion: reduce) { .box label { transition: none; } .spinner { animation-duration: 3s; } }
    </style>
    <script src="https://www.google.com/recaptcha/api.js?render={{ env('RECAPTCHA_SITE_KEY') }}"></script>
</head>

<body>
    <main class="page">
        <header class="brand">
            <img src="{{ asset('admin/images/sokhda-logo.png') }}" alt="Shree Sokhda Nagrik Mandal logo">
            <h1>Shree Sokhda<br>Nagrik Mandal</h1>
            <p>Our samaj, connected</p>
        </header>

        <form id="loginform" class="card" novalidate>
            @csrf
            <h2>Sign in</h2>
            <p class="hint">Use the login provided by your Mandal admin.</p>

            <span class="error-msg" id="unauthorized" role="alert">{{ Session::get('unauthorized') }}</span>

            <div class="field">
                <div class="box">
                    <input type="email" id="email" name="email" placeholder=" " autocomplete="username"
                        autocapitalize="none" spellcheck="false" aria-describedby="error-email" required>
                    <label for="email">Email</label>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M22 6c0-1.1-.9-2-2-2H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6zm-2 0-8 5-8-5h16zm0 12H4V8l8 5 8-5v10z"/></svg>
                </div>
                <span class="error-msg" id="error-email" role="alert"></span>
            </div>

            <div class="field">
                <div class="box has-eye">
                    <input type="password" id="password" name="password" placeholder=" "
                        autocomplete="current-password" aria-describedby="error-password" required>
                    <label for="password">Password</label>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zM9 6c0-1.66 1.34-3 3-3s3 1.34 3 3v2H9V6zm9 14H6V10h12v10zm-6-3c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2z"/></svg>
                    <button type="button" class="eye" id="toggle-password" aria-label="Show password" aria-pressed="false">
                        <svg class="show" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6c3.79 0 7.17 2.13 8.82 5.5C19.17 14.87 15.79 17 12 17s-7.17-2.13-8.82-5.5C4.83 8.13 8.21 6 12 6m0-2C7 4 2.73 7.11 1 11.5 2.73 15.89 7 19 12 19s9.27-3.11 11-7.5C21.27 7.11 17 4 12 4zm0 5c1.38 0 2.5 1.12 2.5 2.5S13.38 14 12 14s-2.5-1.12-2.5-2.5S10.62 9 12 9m0-2c-2.48 0-4.5 2.02-4.5 4.5S9.52 16 12 16s4.5-2.02 4.5-4.5S14.48 7 12 7z"/></svg>
                        <svg class="hide" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6c3.79 0 7.17 2.13 8.82 5.5C19.17 14.87 15.79 17 12 17s-7.17-2.13-8.82-5.5C4.83 8.13 8.21 6 12 6m0-2C7 4 2.73 7.11 1 11.5 2.73 15.89 7 19 12 19s9.27-3.11 11-7.5C21.27 7.11 17 4 12 4zm0 5c1.38 0 2.5 1.12 2.5 2.5S13.38 14 12 14s-2.5-1.12-2.5-2.5S10.62 9 12 9m0-2c-2.48 0-4.5 2.02-4.5 4.5S9.52 16 12 16s4.5-2.02 4.5-4.5S14.48 7 12 7z"/><path d="M3.4 2 2 3.4 20.6 22l1.4-1.4z"/></svg>
                    </button>
                </div>
                <span class="error-msg" id="error-password" role="alert"></span>
            </div>

            <span class="error-msg" id="error" role="alert">{{ Session::get('error') }}</span>

            <button type="submit" class="login-btn" id="login-btn">
                <span class="login-text">Login</span>
                <span class="spinner" role="status" aria-label="Logging in"></span>
            </button>

            <a class="forgot" href="{{ route('admin.forgot') }}">Forgot password?</a>

            <div class="google">
                <span>Or login with</span>
                <a href="{{ route('google.redirect') }}" aria-label="Login with Google">
                    <svg viewBox="0 0 18 18" aria-hidden="true">
                        <path fill="#4285F4" d="M17.64 9.2c0-.64-.06-1.25-.16-1.84H9v3.48h4.84a4.14 4.14 0 0 1-1.8 2.72v2.26h2.92c1.7-1.57 2.68-3.88 2.68-6.62z"/>
                        <path fill="#34A853" d="M9 18c2.43 0 4.47-.8 5.96-2.18l-2.92-2.26c-.8.54-1.84.86-3.04.86-2.34 0-4.32-1.58-5.03-3.7H.96v2.33A9 9 0 0 0 9 18z"/>
                        <path fill="#FBBC05" d="M3.97 10.72A5.41 5.41 0 0 1 3.68 9c0-.6.1-1.18.28-1.72V4.95H.96A9 9 0 0 0 0 9c0 1.45.35 2.82.96 4.05l3.01-2.33z"/>
                        <path fill="#EA4335" d="M9 3.58c1.32 0 2.5.45 3.44 1.35l2.58-2.59C13.47.9 11.43 0 9 0A9 9 0 0 0 .96 4.95l3.01 2.33C4.68 5.16 6.66 3.58 9 3.58z"/>
                    </svg>
                    Google
                </a>
            </div>
        </form>
    </main>

    <script src="{{ asset('admin/js/jquery.min.js') }}"></script>
    <script>
        function loadershow() {
            $('#login-btn').addClass('is-loading').prop('disabled', true);
        }

        function loaderhide() {
            $('#login-btn').removeClass('is-loading').prop('disabled', false);
        }

        // Shows a message under Email or Password; an empty message clears it.
        function fieldError(name, message) {
            $('#error-' + name).text(message);
            $('#' + name).attr('aria-invalid', message ? 'true' : 'false');
        }

        $(document).ready(function() {
            loaderhide();
            // Coming back with the browser's Back button must not leave the button loading.
            $(window).on('pageshow', loaderhide);

            $('#email, #password').on('input', function() {
                fieldError(this.id, '');
            });

            $('#toggle-password').on('click', function() {
                const show = $('#password').attr('type') === 'password';
                $('#password').attr('type', show ? 'text' : 'password');
                $(this).attr({
                    'aria-pressed': String(show),
                    'aria-label': show ? 'Hide password' : 'Show password'
                });
            });

            $('#loginform').submit(function(event) {
                event.preventDefault();
                if ($('#login-btn').prop('disabled')) return;
                $('.error-msg').text('');

                const email = $('#email').val().trim();
                $('#email').val(email);
                fieldError('email', !email ? 'Enter your email' :
                    !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) ? 'Enter a valid email' : '');
                fieldError('password', !$('#password').val() ? 'Enter your password' : '');
                const wrong = $('#loginform [aria-invalid="true"]').first();
                if (wrong.length) {
                    wrong.trigger('focus');
                    return;
                }

                if (typeof grecaptcha === 'undefined') {
                    $('#error').text('Could not load the security check. Check your internet and refresh the page.');
                    return;
                }

                loadershow();
                const formData = new FormData(this);
                grecaptcha.ready(function() {
                    var recaptchaSiteKey = "{{ env('RECAPTCHA_SITE_KEY') }}";
                    grecaptcha.execute(recaptchaSiteKey, {
                            action: 'submit'
                        })
                        .then(function(token) {
                            // Append reCAPTCHA response token to formData
                            formData.append('g-recaptcha-response', token);

                            $.ajax({
                                type: 'POST',
                                url: "{{ route('admin.authenticate') }}",
                                data: formData,
                                processData: false,
                                contentType: false,
                                success: function(response) {
                                    if (response.status == 200) {
                                        // The button keeps loading until the next page opens.
                                        window.location = response.redirectUrl;
                                    } else {
                                        $('#error').text(response.message);
                                        loaderhide();
                                    }
                                },
                                error: function(xhr) {
                                    loaderhide();
                                    if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                                        $.each(xhr.responseJSON.errors, function(key, value) {
                                            if (key === 'email' || key === 'password') fieldError(key, value[0]);
                                            else $('#error').text(value[0]);
                                        });
                                    } else if (xhr.responseJSON && xhr.responseJSON.message) {
                                        $('#error').text(xhr.responseJSON.message);
                                    } else {
                                        $('#error').text('An unexpected error occurred');
                                    }
                                }
                            });
                        })
                        .catch(function(error) {
                            console.error('reCAPTCHA execution error:', error);
                            loaderhide();
                            $('#error').text('Failed to verify reCAPTCHA, please try again.');
                        });
                });
            });
        });
    </script>
</body>

</html>
