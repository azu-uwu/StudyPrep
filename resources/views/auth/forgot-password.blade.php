<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Quên mật khẩu | StudyPrep</title>
    <meta name="description" content="Khôi phục và đặt lại mật khẩu tài khoản StudyPrep của bạn.">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=nunito:400,500,600,700,800">

    <style>
        :root {
            --sp-primary:      #0076FE;
            --sp-primary-dark: #0053BF;
            --sp-success:      #00B87A;
            --sp-bg-app:       #EEF2F7;
            --sp-bg-card:      #FFFFFF;
            --sp-text-main:    #111C2D;
            --sp-text-body:    #5B677A;
            --sp-text-muted:   #8A94A6;
            --sp-border:       #E2E8F0;
        }

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Nunito', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: var(--sp-bg-app);
            color: var(--sp-text-main);
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        .auth-page {
            width: 100%;
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 32px 16px;
        }

        .auth-card {
            width: 100%;
            max-width: 440px;
            background: var(--sp-bg-card);
            border-radius: 30px;
            box-shadow: 0 20px 48px -12px rgba(15, 23, 42, 0.08), 0 8px 24px -4px rgba(15, 23, 42, 0.04);
            padding: 44px 38px 38px;
            position: relative;
            box-sizing: border-box;
            transition: all 0.25s ease;
        }

        .auth-icon-wrapper {
            display: flex;
            justify-content: center;
            margin-bottom: 22px;
        }

        .auth-icon-circle {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            background-color: var(--sp-primary);
            box-shadow: 0 10px 24px -2px rgba(0, 118, 254, 0.42);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.25s ease, background-color 0.25s ease, box-shadow 0.25s ease;
        }

        .auth-icon-circle svg {
            width: 32px;
            height: 32px;
            stroke: #FFFFFF;
        }

        .auth-icon-circle--success {
            background-color: var(--sp-success);
            box-shadow: 0 10px 24px -2px rgba(0, 184, 122, 0.42);
        }

        .auth-title {
            font-size: 27px;
            font-weight: 800;
            color: var(--sp-text-main);
            text-align: center;
            margin-bottom: 10px;
            line-height: 1.25;
            letter-spacing: -0.015em;
        }

        .auth-desc {
            font-size: 14.5px;
            color: var(--sp-text-body);
            text-align: center;
            line-height: 1.55;
            margin: 0 auto 26px;
            max-width: 330px;
            font-weight: 500;
        }

        .auth-desc strong {
            color: var(--sp-text-main);
            font-weight: 700;
            word-break: break-all;
        }

        .auth-form {
            width: 100%;
        }

        .auth-inputs-wrap {
            margin-bottom: 20px;
        }

        .auth-inputs-wrap .sp-field {
            margin-bottom: 16px;
        }

        .auth-inputs-wrap .sp-field:last-child {
            margin-bottom: 0;
        }

        .auth-btn-wrap {
            margin-top: 22px;
            width: 100%;
        }

        .auth-btn-wrap .sp-btn {
            width: 100%;
            height: 48px;
            border-radius: 14px !important;
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 0.5px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .sp-loading-spinner {
            width: 18px;
            height: 18px;
            border: 2.5px solid rgba(255, 255, 255, 0.35);
            border-top-color: #FFFFFF;
            border-radius: 50%;
            animation: sp-spin 0.75s linear infinite;
        }

        @keyframes sp-spin {
            to { transform: rotate(360deg); }
        }

        .auth-nav {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            margin-top: 26px;
            font-size: 14px;
            font-weight: 600;
            color: #64748B;
        }

        .auth-nav-back {
            background: none;
            border: none;
            padding: 0;
            margin: 0;
            font-family: inherit;
            font-size: 14px;
            font-weight: 600;
            color: #64748B;
            cursor: pointer;
            transition: color 0.15s ease;
            text-decoration: none;
        }

        .auth-nav-back:hover {
            color: var(--sp-text-main);
            text-decoration: underline;
        }

        .auth-nav-link {
            color: var(--sp-primary);
            font-weight: 700;
            text-decoration: none;
            transition: color 0.15s ease;
        }

        .auth-nav-link:hover {
            color: var(--sp-primary-dark);
            text-decoration: underline;
        }

        .auth-nav-dot {
            color: #94A3B8;
            font-size: 12px;
            margin: 0 2px;
            user-select: none;
        }

        .auth-help {
            margin-top: 24px;
            font-size: 13.5px;
            font-weight: 600;
            color: var(--sp-text-muted);
            text-align: center;
            cursor: pointer;
            transition: color 0.15s ease;
            user-select: none;
        }

        .auth-help:hover {
            color: #475569;
        }

        .step-pane {
            display: none;
            animation: fadeIn 0.25s ease-out;
        }

        .step-pane.is-active {
            display: block;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(6px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 480px) {
            .auth-page {
                padding: 20px 14px;
            }

            .auth-card {
                padding: 36px 22px 28px;
                border-radius: 24px;
            }

            .auth-title {
                font-size: 24px;
            }

            .auth-desc {
                font-size: 14px;
                margin-bottom: 22px;
            }

            .auth-icon-circle {
                width: 64px;
                height: 64px;
            }

            .auth-icon-circle svg {
                width: 28px;
                height: 28px;
            }
        }
    </style>
</head>

<body>
    <div class="auth-page">
        <div class="auth-card" id="forgot-password-card">
            <div class="auth-icon-wrapper">
                <div class="auth-icon-circle" id="auth-main-icon">
                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="2.2"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         aria-hidden="true">
                        <rect width="20" height="16" x="2" y="4" rx="3"/>
                        <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>
                    </svg>
                </div>
            </div>

            <div class="step-pane is-active">
                <h1 class="auth-title">Quên mật khẩu?</h1>

                <p class="auth-desc">
                    Nhập email đã đăng ký StudyPrep để nhận mã đặt lại mật khẩu.
                </p>

                <form class="auth-form" method="POST" action="{{ route('password.email') }}">
                    @csrf

                    <div class="auth-inputs-wrap">
                        <x-input
                            id="email"
                            name="email"
                            type="email"
                            placeholder="Nhập email của bạn"
                            autocomplete="email"
                            aria-label="Email đã đăng ký"
                            :value="old('email')"
                            :error="$errors->first('email')"
                            maxlength="255"
                            required
                        />
                    </div>

                    <div class="auth-btn-wrap">
                        <x-button variant="primary" size="medium" type="submit">
                            GỬI MÃ XÁC NHẬN
                        </x-button>
                    </div>
                </form>

                <div class="auth-nav">
                    <a href="{{ route('login') }}" class="auth-nav-link">Đăng nhập</a>
                    <span class="auth-nav-dot">•</span>
                    <a href="{{ route('register') }}" class="auth-nav-link">Đăng ký</a>
                </div>
            </div>
        </div>

        <div class="auth-help"
             role="button"
             tabindex="0"
             onclick="alert('Nếu cần hỗ trợ thêm, vui lòng liên hệ bộ phận hỗ trợ StudyPrep qua email: support@studyprep.vn');">
            Cần thêm trợ giúp?
        </div>
    </div>

    @isset($studyOtp)
        @include('auth.email-otp')
    @endisset
</body>
</html>
