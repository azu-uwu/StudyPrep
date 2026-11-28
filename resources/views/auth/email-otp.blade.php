@php
    $flow = $studyOtp['flow'];
    $verified = $studyOtp['verified'];
    $codeSeconds = $studyOtp['codeSeconds'];
    $resendSeconds = $studyOtp['resendSeconds'];

    $returnUrl = route(match ($flow) {
        'login' => 'login',
        'register' => 'register',
        'reset' => 'password.request',
    });

    $title = match (true) {
        $verified && $flow === 'reset' => 'Đặt lại mật khẩu',
        $verified => 'Đặt mật khẩu',
        default => 'Nhập mã xác nhận',
    };
@endphp

<style>
    .study-otp {
        position: fixed;
        inset: 0;
        width: min(440px, calc(100% - 32px));
        max-height: calc(100% - 32px);
        margin: auto;
        padding: 26px;
        border: 1px solid #dce4ee;
        border-radius: 20px;
        background: #fff;
        color: #111827;
        box-shadow: 0 18px 56px #142f6040, 0 0 0 100vmax #101c33a6;
        overflow: auto;
    }

    .study-otp:modal { box-shadow: 0 18px 56px #142f6040; }
    .study-otp::backdrop { background: #101c33a6; }
    .study-otp h2 { margin: 0 28px 6px 0; font-size: 24px; font-weight: 800; }
    .study-otp p { margin: 0 0 14px; color: #425168; font-size: 14px; overflow-wrap: anywhere; }
    .study-otp label { display: block; margin-bottom: 6px; font-weight: 800; }
    .study-otp-field { margin-bottom: 14px; }

    .study-otp input {
        box-sizing: border-box;
        width: 100%;
        padding: 10px 12px;
        border: 1px solid #b6c3d4;
        border-radius: 10px;
        font: inherit;
    }

    .study-otp input:focus-visible,
    .study-otp a:focus-visible,
    .study-otp button:focus-visible {
        outline: 3px solid #81baff;
        outline-offset: 2px;
    }

    .study-otp input[name="code"] {
        font-size: 21px;
        font-variant-numeric: tabular-nums;
        letter-spacing: .3em;
    }

    .study-otp button {
        padding: 10px 14px;
        border: 0;
        border-radius: 10px;
        font: inherit;
        font-weight: 800;
        cursor: pointer;
    }

    .study-otp-primary { width: 100%; color: #fff; background: #005cc7; }
    .study-otp-primary:hover { background: #004fae; }
    .study-otp-secondary { color: #0053bf; background: #eaf3ff; }
    .study-otp button:disabled { opacity: .6; cursor: default; }
    .study-otp-resend { margin-top: 14px; }
    .study-otp .study-otp-error { color: #b42318; margin: 8px 0; }
    .study-otp-clock { font-variant-numeric: tabular-nums; }

    .study-otp-close {
        position: absolute;
        display: grid;
        place-items: center;
        width: 36px;
        height: 36px;
        top: 16px;
        right: 16px;
        border-radius: 8px;
        color: #344054;
        text-decoration: none;
        font-size: 24px;
    }

    .study-otp-close:hover { background: #eef2f7; }

    @media (max-width: 480px) {
        .study-otp { padding: 20px; }
        .study-otp h2 { font-size: 22px; }
    }
</style>

<dialog id="study-otp-dialog" class="study-otp" open
        aria-labelledby="study-otp-title" aria-describedby="study-otp-description">
    <a class="study-otp-close" href="{{ $returnUrl }}" aria-label="Đóng popup">×</a>
    <h2 id="study-otp-title">{{ $title }}</h2>

    @error('challenge')
        <p class="study-otp-error" role="alert">{{ $message }}</p>
    @enderror

    @if ($verified)
        <p id="study-otp-description">
            Tối thiểu 8 ký tự, gồm chữ hoa, chữ thường, chữ số và ký tự đặc biệt như @ hoặc !.
        </p>

        <form method="POST"
              action="{{ route($flow === 'reset' ? 'password.update' : 'auth.otp.register.password') }}">
            @csrf
            <input type="hidden" name="challenge" value="{{ $studyOtp['id'] }}">

            <div class="study-otp-field">
                <label for="study-otp-new-password">
                    {{ $flow === 'reset' ? 'Mật khẩu mới' : 'Mật khẩu' }}
                </label>
                <input id="study-otp-new-password" name="password" type="password"
                       autocomplete="new-password" minlength="8" required autofocus
                       @error('password') aria-invalid="true" aria-describedby="study-otp-password-error" @enderror>

                @error('password')
                    <p id="study-otp-password-error" class="study-otp-error" role="alert">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            <div class="study-otp-field">
                <label for="study-otp-confirm-password">
                    {{ $flow === 'reset' ? 'Nhập lại mật khẩu mới' : 'Nhập lại mật khẩu' }}
                </label>
                <input id="study-otp-confirm-password" name="password_confirmation" type="password"
                       autocomplete="new-password" minlength="8" required>
            </div>

            <button class="study-otp-primary" type="submit">
                {{ $flow === 'reset' ? 'Lưu mật khẩu mới' : 'Hoàn tất đăng ký' }}
            </button>
        </form>
    @else
        <p id="study-otp-description">
            @if ($flow === 'reset')
                Nếu email <strong>{{ $studyOtp['email'] }}</strong> đã đăng ký,
                bạn sẽ nhận được mã gồm 6 chữ số.
            @else
                StudyPrep đã gửi mã gồm 6 chữ số đến <strong>{{ $studyOtp['email'] }}</strong>.
            @endif
        </p>

        @error('code')
            <p id="study-otp-code-error" class="study-otp-error" role="alert">{{ $message }}</p>
        @enderror

        @if ($codeSeconds > 0)
            <p>
                Mã còn hiệu lực
                <strong class="study-otp-clock" data-otp-remaining="{{ $codeSeconds }}">
                    {{ gmdate('i:s', $codeSeconds) }}
                </strong>.
            </p>

            <p id="study-otp-expired" class="study-otp-error" role="status" hidden>
                Mã đã hết hạn. Hãy chọn Gửi lại mã.
            </p>

            <form method="POST" action="{{ route('auth.otp.verify', ['flow' => $flow]) }}"
                  id="study-otp-verify">
                @csrf
                <input type="hidden" name="challenge" value="{{ $studyOtp['id'] }}">

                <div class="study-otp-field">
                    <label for="study-otp-code">Mã xác nhận</label>
                    <input id="study-otp-code" name="code" type="text" inputmode="numeric"
                           pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required autofocus
                           @error('code') aria-invalid="true" aria-describedby="study-otp-code-error" @enderror>
                </div>

                <button class="study-otp-primary" type="submit">Xác nhận mã</button>
            </form>
        @elseif (!$errors->has('code'))
            <p class="study-otp-error" role="status">Mã đã hết hạn. Hãy chọn Gửi lại mã.</p>
        @endif

        <form class="study-otp-resend" method="POST"
              action="{{ route('auth.otp.resend', ['flow' => $flow]) }}">
            @csrf
            <input type="hidden" name="challenge" value="{{ $studyOtp['id'] }}">

            <button class="study-otp-secondary" type="submit" data-otp-resend="{{ $resendSeconds }}">
                Gửi lại mã
            </button>

            @error('resend')
                <p class="study-otp-error" role="alert">{{ $message }}</p>
            @enderror
        </form>
    @endif
</dialog>

<script>
    (() => {
        const dialog = document.getElementById('study-otp-dialog');

        if (typeof dialog.showModal === 'function') {
            dialog.removeAttribute('open');
            dialog.showModal();

            dialog.addEventListener('cancel', (event) => {
                event.preventDefault();
                window.location.assign(dialog.querySelector('.study-otp-close').href);
            });
        }

        const clock = dialog.querySelector('[data-otp-remaining]');
        const resend = dialog.querySelector('[data-otp-resend]');
        if (!resend) return;

        const startedAt = performance.now();
        const codeSeconds = Number(clock?.dataset.otpRemaining ?? 0);
        const resendSeconds = Number(resend.dataset.otpResend);
        const verify = dialog.querySelector('#study-otp-verify');
        const expired = dialog.querySelector('#study-otp-expired');

        function tick() {
            const elapsed = Math.floor((performance.now() - startedAt) / 1000);
            const remaining = Math.max(0, codeSeconds - elapsed);
            const wait = Math.max(0, resendSeconds - elapsed);

            resend.disabled = wait > 0;
            resend.textContent = wait > 0 ? `Gửi lại mã sau ${wait}s` : 'Gửi lại mã';

            if (clock) {
                const minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
                const seconds = String(remaining % 60).padStart(2, '0');
                clock.textContent = `${minutes}:${seconds}`;

                if (remaining === 0) {
                    verify.hidden = true;
                    expired.hidden = false;
                }
            }

            if (remaining > 0 || wait > 0) {
                window.setTimeout(tick, 250);
            }
        }

        tick();
    })();
</script>
