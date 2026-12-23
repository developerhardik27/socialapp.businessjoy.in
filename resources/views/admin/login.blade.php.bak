<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css"
        integrity="sha512-z3gLpd7yknf1YoNbCzqRKc4qyor8gaKU1qmn+CShxbuBusANI9QpRohGBreCFkKxLhei6S9CQXFEbbKuqLg0DA=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="{{ asset('admin/css/bootstrap.min.css') }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ config('app.name') }} - login</title>
    <link href="{{ asset('landing/img/favicon.png') }}" rel="icon">
    <link rel="stylesheet" href="{{ asset('admin/css/login.css') }}">
    <style>
        .loader-container {
            /* display: none; */
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            opacity: 0.5;
            z-index: 9999;
            /* Semi-transparent background */

        }

        .loader-img {
            position: absolute;
            top: 50%;
            left: 50%;
            width: 100px;
            transform: translate(-50%, -50%);
            /* Add any additional styling for your loader image */
        }

        .blurred-content {
            filter: blur(5px);
            /* Adjust the blur value according to your preference */
            /* Add any additional styling for your content */
        }

        .remove-blur {
            filter: none;
            /* Remove the blur effect */
        }

        .grecaptcha-badge {
            visibility: hidden !important;
        }

        .google-divider {
            display: flex;
            align-items: center;
            width: 50%;
            margin: 18px 0 12px;
            color: #888;
            font-size: 12px;
        }

        .google-divider::before,
        .google-divider::after {
            content: '';
            flex: 1;
            border-bottom: 1px solid #ddd;
        }

        .google-divider span {
            padding: 0 10px;
        }

        .container a.google-login-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 50%;
            padding: 10px 15px;
            border: 1px solid #dadce0;
            border-radius: 8px;
            background: #fff;
            color: #3c4043;
            font-size: 13px;
            font-weight: 500;
            text-decoration: none;
            margin: 0;
            box-sizing: border-box;
            transition: box-shadow 0.15s ease;
        }

        .container a.google-login-btn:hover {
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.2);
        }

        @media only screen and (max-width: 479px) {
            .google-divider,
            .container a.google-login-btn {
                width: 100%;
            }
        }
    </style>
    <script src="https://www.google.com/recaptcha/api.js?render={{ env('RECAPTCHA_SITE_KEY') }}"></script>
</head>

<body>
    <div class="container" id="container">
        <div id="loader-container" class="loader-container">
            <img id="loader" class="loader-img" src="{{ asset('admin/images/BusinessJoyLoader.gif') }}"
                alt="Loader">
        </div>

        <div class="form-container sign-in wrapper blurred-content">
            <form id="loginform">
                @csrf
                <img src="{{ asset('admin/images/bjlogo3.png') }}" width="230px" alt="logo">
                <h2>Sign In</h2>

                <span class="error-msg" id="unauthorized" style="color: red">
                    <b>{{ Session::get('unauthorized') }}</b>
                </span>

                <input type="email" name="email" placeholder="email" required>
                <span style="color: red" class="error-msg" id="error-email"></span>
                <input type="password" id="password" name="password" placeholder="password" required>
                <span style="color: red" class="error-msg" id="error-password"></span>

                <span id="error" class="error-msg" style="color: red"><b> {{ Session::get('error') }}</b></span>

                <a href="{{ route('admin.forgot') }}">Forgot Your Password?</a>
                <button>Sign In</button>

                <div class="google-divider"><span>or</span></div>

                <a href="{{ route('google.redirect') }}" class="google-login-btn">
                    <svg width="18" height="18" viewBox="0 0 18 18" xmlns="http://www.w3.org/2000/svg">
                        <path fill="#4285F4" d="M17.64 9.2c0-.64-.06-1.25-.16-1.84H9v3.48h4.84a4.14 4.14 0 0 1-1.8 2.72v2.26h2.92c1.7-1.57 2.68-3.88 2.68-6.62z"/>
                        <path fill="#34A853" d="M9 18c2.43 0 4.47-.8 5.96-2.18l-2.92-2.26c-.8.54-1.84.86-3.04.86-2.34 0-4.32-1.58-5.03-3.7H.96v2.33A9 9 0 0 0 9 18z"/>
                        <path fill="#FBBC05" d="M3.97 10.72A5.41 5.41 0 0 1 3.68 9c0-.6.1-1.18.28-1.72V4.95H.96A9 9 0 0 0 0 9c0 1.45.35 2.82.96 4.05l3.01-2.33z"/>
                        <path fill="#EA4335" d="M9 3.58c1.32 0 2.5.45 3.44 1.35l2.58-2.59C13.47.9 11.43 0 9 0A9 9 0 0 0 .96 4.95l3.01 2.33C4.68 5.16 6.66 3.58 9 3.58z"/>
                    </svg>
                    Sign in with Google
                </a>
            </form>
        </div>
    </div>

    <script src="{{ asset('admin/js/jquery.min.js') }} "></script>
    <script>
        function loadershow() {
            $(".wrapper").addClass("blurred-content").removeClass("remove-blur");
            $("#loader-container").show();
        }

        function loaderhide() {
            $("#loader-container").hide();
            $(".wrapper").removeClass("blurred-content").addClass("remove-blur");
        }

        $('document').ready(function() {
            loaderhide();
            $('#loginform').submit(function(event) {
                loadershow();
                event.preventDefault();
                $('.error-msg').text('');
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
                                    // Handle the response from the server
                                    if (response.status == 200) {
                                        window.location = response
                                            .redirectUrl; // after succesfully data submit redirect on list page
                                    } else {
                                        $('#error').text(response.message);
                                    }
                                    loaderhide();
                                },
                                error: function(xhr, status, error) {
                                    loaderhide();
                                    console.log(xhr.responseText); // Full response for debugging

                                    if (xhr.status === 422) {
                                        var errors = xhr.responseJSON.errors;
                                        $.each(errors, function(key, value) {
                                            $('#error-' + key).text(value[0]);
                                        });
                                    } else if (xhr.responseJSON && xhr.responseJSON.message) {
                                        // Use the message from JSON response
                                        $('#error').text(xhr.responseJSON.message);
                                    } else {
                                        // Fallback error message
                                        $('#error').text('An unexpected error occurred');
                                    }
                                }
                            })
                        })
                        .catch(function(error) {
                            console.error('reCAPTCHA execution error:', error);
                            toastr.error("Failed to verify reCAPTCHA, please try again.");
                        });
                });
            });
        });
    </script>
</body>

</html>
