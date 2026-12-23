<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

use function Illuminate\Support\defer;

class EmailOtpController extends Controller
{
    private const CODE_SECONDS = 180;
    private const RESEND_SECONDS = 60;
    private const SESSION_MINUTES = 15;
    private const MAX_ATTEMPTS = 5;

    public function startEmailRegistration(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'name.required' => 'Vui lòng nhập họ tên.',
            'name.max' => 'Họ tên không được vượt quá 100 ký tự.',
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Địa chỉ email không hợp lệ.',
        ]);

        $email = Str::lower(trim($data['email']));

        if ($this->accountExists($email)) {
            return back()->withInput($request->only('name', 'email'))
                ->withErrors(['email' => 'Email này đã được đăng ký. Hãy chuyển sang Đăng nhập.']);
        }

        return $this->issue($request, 'register', $email, [
            'full_name' => trim($data['name']),
        ]);
    }

    public function startEmailLogin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:4096'],
        ], [
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Địa chỉ email không hợp lệ.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
        ]);

        $email = Str::lower(trim($data['email']));
        $user = User::query()->where('email', $email)->first();

        if ($user === null || !$this->canSignIn($user)
            || !Hash::check($data['password'], $user->getAuthPassword())) {
            return back()->withInput($request->only('email', 'remember'))
                ->withErrors([
                    'email' => 'Email hoặc mật khẩu không đúng, hoặc tài khoản không thể đăng nhập.',
                ]);
        }

        return $this->issue($request, 'login', $email, [
            'user_id' => $user->getKey(),
            'password_fingerprint' => $this->passwordFingerprint($user),
            'remember' => $request->boolean('remember'),
        ]);
    }

    public function startGoogleRegistration(
        Request $request,
        string $googleId,
        string $email,
        string $name,
    ): RedirectResponse {
        if ($this->accountExists($email, $googleId)) {
            return $this->restart(
                'register',
                'Email hoặc tài khoản Google này đã đăng ký StudyPrep. Hãy chuyển sang Đăng nhập.',
            );
        }

        return $this->issue($request, 'register', $email, [
            'google_id' => $googleId,
            'full_name' => trim($name) ?: Str::before($email, '@'),
        ]);
    }

    public function startGoogleLogin(
        Request $request,
        string $googleId,
        string $email,
    ): RedirectResponse {
        $linkedUser = User::query()->where('google_id', $googleId)->first();
        $user = $linkedUser ?? User::query()->where('email', $email)->first();

        if ($user === null) {
            return $this->restart(
                'login',
                'Email Google vừa chọn chưa có tài khoản StudyPrep. Hãy chọn đúng email đã đăng ký.',
            );
        }

        if (!$this->canSignIn($user)) {
            return $this->restart('login', 'Tài khoản hiện không thể đăng nhập.');
        }

        if ($linkedUser === null && $user->google_id !== null) {
            return $this->restart(
                'login',
                'Tài khoản StudyPrep này đã liên kết với một tài khoản Google khác.',
            );
        }

        return $this->issue($request, 'login', $email, [
            'user_id' => $user->getKey(),
            'google_id' => $googleId,
        ]);
    }

    public function sendResetCode(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => 'Vui lòng nhập email đã đăng ký.',
            'email.email' => 'Địa chỉ email không hợp lệ.',
        ]);

        $email = Str::lower(trim($data['email']));
        $user = User::query()->where('email', $email)->first();

        return $this->issue($request, 'reset', $email, [
            'user_id' => $user?->getKey(),
            'password_fingerprint' => $user === null ? null : $this->passwordFingerprint($user),
        ]);
    }

    public function form(Request $request, string $flow): Response|RedirectResponse
    {
        $pending = $this->pending($request, $flow);

        if ($pending === null) {
            return $this->restart($flow, 'Phiên xác nhận đã hết hạn. Hãy yêu cầu mã mới.');
        }

        $page = match ($flow) {
            'login' => 'auth.login',
            'register' => 'auth.register',
            'reset' => 'auth.forgot-password',
        };

        return response()->view($page, [
            'studyOtp' => [
                'flow' => $flow,
                'email' => $pending['email'],
                'id' => $pending['id'],
                'verified' => $pending['verified'],
                'codeSeconds' => max(0, ($pending['code_expires_at'] ?? 0) - now()->timestamp),
                'resendSeconds' => max(0, $pending['sent_at'] + self::RESEND_SECONDS - now()->timestamp),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function verify(Request $request, string $flow): RedirectResponse
    {
        $pending = $this->pending($request, $flow);

        if ($pending === null || !$this->matchesChallenge($request, $pending)) {
            return $this->staleForm($flow, $pending);
        }

        if ($pending['verified']) {
            return $this->goToForm($flow);
        }

        if ($pending['code_expires_at'] <= now()->timestamp) {
            return $this->goToForm($flow)
                ->withErrors(['code' => 'Mã đã hết hạn. Hãy chọn Gửi lại mã.']);
        }

        $code = $request->input('code');

        if (!is_string($code) || preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
            return $this->goToForm($flow)
                ->withErrors(['code' => 'Vui lòng nhập đủ 6 chữ số.']);
        }

        $matches = hash_equals(
            $pending['code_hash'],
            $this->hashCode($pending['id'], $code),
        );

        if (!$matches || ($flow === 'reset' && $pending['identity']['user_id'] === null)) {
            return $this->rejectAttempt(
                $request,
                $flow,
                $pending,
                'code',
                'Mã xác nhận không đúng.',
            );
        }

        if ($flow === 'login') {
            return $this->finishLogin($request, $pending);
        }

        unset($pending['code_hash'], $pending['code_expires_at']);
        $pending['verified'] = true;
        $pending['expires_at'] = now()->addMinutes(self::SESSION_MINUTES)->timestamp;

        $request->session()->put($this->key($flow), $pending);

        return $this->goToForm($flow);
    }

    public function resend(Request $request, string $flow): RedirectResponse
    {
        $pending = $this->pending($request, $flow);

        if ($pending === null || !$this->matchesChallenge($request, $pending)) {
            return $this->staleForm($flow, $pending);
        }

        if ($pending['verified'] || $pending['sent_at'] + self::RESEND_SECONDS > now()->timestamp) {
            return $this->goToForm($flow);
        }

        return $this->issue($request, $flow, $pending['email'], $pending['identity'], $pending);
    }

    public function completeRegistration(Request $request): RedirectResponse
    {
        $pending = $this->pending($request, 'register');

        if ($pending === null || !$this->matchesChallenge($request, $pending)) {
            return $this->staleForm('register', $pending);
        }

        if (!$pending['verified']) {
            return $this->goToForm('register')
                ->withErrors(['code' => 'Bạn cần xác nhận mã trước khi đặt mật khẩu.']);
        }

        $validation = $this->passwordValidator($request);

        if ($validation->fails()) {
            return $this->goToForm('register')->withErrors($validation);
        }

        $identity = $pending['identity'];
        $googleId = $identity['google_id'] ?? null;

        if ($this->accountExists($pending['email'], $googleId)) {
            $request->session()->forget($this->key('register'));

            return $this->restart('register', 'Tài khoản đã tồn tại. Hãy chuyển sang Đăng nhập.');
        }

        $user = new User();

        try {
            $saved = $user->forceFill([
                'user_name' => ($googleId === null ? 'sp_' : 'gg_').Str::lower(Str::random(16)),
                'full_name' => Str::substr($identity['full_name'], 0, 100),
                'email' => $pending['email'],
                'email_verified_at' => now(),
                'google_id' => $googleId,
                'password_hash' => Hash::make($validation->validated()['password']),
                'role' => 'student',
                'status' => 'ACTIVE',
                'created_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            if ($this->accountExists($pending['email'], $googleId)) {
                $request->session()->forget($this->key('register'));

                return $this->restart('register', 'Tài khoản đã tồn tại. Hãy chuyển sang Đăng nhập.');
            }

            $saved = false;
        }

        if (!$saved) {
            return $this->goToForm('register')
                ->withErrors(['password' => 'Chưa tạo được tài khoản. Vui lòng thử lại.']);
        }

        return $this->loginUser($request, $user);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $pending = $this->pending($request, 'reset');

        if ($pending === null || !$this->matchesChallenge($request, $pending)) {
            return $this->staleForm('reset', $pending);
        }

        if (!$pending['verified'] || $pending['identity']['user_id'] === null) {
            return $this->goToForm('reset')
                ->withErrors(['code' => 'Bạn cần xác nhận mã trước khi đặt mật khẩu mới.']);
        }

        $validation = $this->passwordValidator($request);

        if ($validation->fails()) {
            return $this->goToForm('reset')->withErrors($validation);
        }

        $password = $validation->validated()['password'];
        $identity = $pending['identity'];

        $user = (new User())->getConnection()->transaction(
            function () use ($pending, $identity, $password): ?User {
                $user = User::query()->lockForUpdate()->find($identity['user_id']);

                if ($user === null
                    || Str::lower((string) $user->email) !== $pending['email']
                    || !hash_equals(
                        $identity['password_fingerprint'],
                        $this->passwordFingerprint($user),
                    )) {
                    return null;
                }

                $user->password_hash = Hash::make($password);
                $user->password_changed_at = now();
                $user->setRememberToken(Str::random(60));

                // Cập nhật trạng thái xác thực email sau khi xác thực OTP
                if ($user->email_verified_at === null) {
                    $user->email_verified_at = now();
                }

                return $user->save() ? $user : null;
            },
        );

        $request->session()->forget($this->key('reset'));

        if ($user === null) {
            return $this->restart('reset', 'Yêu cầu đã hết hiệu lực. Hãy yêu cầu mã mới.');
        }

        event(new PasswordReset($user));

        return redirect()->route('login')
            ->with('status', 'Đặt lại mật khẩu thành công. Hãy đăng nhập bằng mật khẩu mới.');
    }

    private function finishLogin(Request $request, array $pending): RedirectResponse
    {
        $identity = $pending['identity'];

        try {
            $user = (new User())->getConnection()->transaction(
                function () use ($pending, $identity): ?User {
                    $user = User::query()
                        ->lockForUpdate()
                        ->find($identity['user_id']);

                    if ($user === null || !$this->canSignIn($user)) {
                        return null;
                    }

                    $sameEmail = Str::lower((string) $user->email)
                        === $pending['email'];

                    $googleId = $identity['google_id'] ?? null;

                    // 1. Đăng nhập bằng email và mật khẩu
                    if ($googleId === null) {
                        if (!$sameEmail || !hash_equals(
                            $identity['password_fingerprint'],
                            $this->passwordFingerprint($user),
                        )) {
                            return null;
                        }

                        // OTP thành công: xác thực email
                        if ($user->email_verified_at === null) {
                            $user->email_verified_at = now();

                            return $user->save() ? $user : null;
                        }

                        return $user;
                    }

                    // 2. Đăng nhập bằng Google đã liên kết
                    if ($user->google_id === $googleId) {

                        // Chỉ xác thực nếu email nhận OTP
                        // trùng với email hiện tại của tài khoản
                        if ($sameEmail && $user->email_verified_at === null) {
                            $user->email_verified_at = now();

                            return $user->save() ? $user : null;
                        }

                        return $user;
                    }

                    // 3. Lần đầu liên kết Google
                    if ($user->google_id !== null || !$sameEmail) {
                        return null;
                    }

                    $user->google_id = $googleId;

                    // Cập nhật trạng thái xác thực email
                    if ($user->email_verified_at === null) {
                        $user->email_verified_at = now();
                    }

                    return $user->save() ? $user : null;
                },
            );
        } catch (UniqueConstraintViolationException) {
            $user = null;
        }

        if ($user === null) {
            $request->session()->forget($this->key('login'));

            return $this->restart(
                'login',
                'Thông tin tài khoản đã thay đổi hoặc tài khoản không thể đăng nhập. Hãy thử lại.',
            );
        }

        return $this->loginUser(
            $request,
            $user,
            $identity['remember'] ?? false
        );
    }

    private function rejectAttempt(
        Request $request,
        string $flow,
        array $pending,
        string $field,
        string $message,
    ): RedirectResponse {
        $pending['attempts']++;

        if ($pending['attempts'] >= self::MAX_ATTEMPTS) {
            $pending['code_expires_at'] = now()->timestamp;
            $message = 'Bạn đã nhập sai 5 lần. Hãy chọn Gửi lại mã.';
            $field = 'code';
        }

        $request->session()->put($this->key($flow), $pending);

        return $this->goToForm($flow)->withErrors([$field => $message]);
    }

    private function issue(
        Request $request,
        string $flow,
        string $email,
        array $identity,
        ?array $resending = null,
    ): RedirectResponse {
        $previous = $this->pending($request, $flow);

        if ($resending === null && $previous !== null
            && $previous['email'] === $email
            && $previous['identity'] === $identity
            && $previous['sent_at'] + self::RESEND_SECONDS > now()->timestamp) {
            return $this->goToForm($flow);
        }

        $emailLock = Cache::lock(
            'studyprep-otp-mail:'.$flow.':'.hash('sha256', $email),
            self::RESEND_SECONDS,
        );

        if (!$emailLock->get()) {
            $message = 'Vui lòng đợi 60 giây giữa các lần yêu cầu mã.';

            return $resending === null
                ? $this->restart($flow, $message)
                : $this->goToForm($flow)->withErrors(['resend' => $message]);
        }

        do {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (
            isset($previous['code_hash'])
            && $previous['email'] === $email
            && hash_equals($previous['code_hash'], $this->hashCode($previous['id'], $code))
        );

        $id = Str::random(32);

        if ($flow !== 'reset' && !$this->sendCode($flow, $email, $code)) {
            $emailLock->release();
            $message = 'Chưa gửi được mã xác nhận. Vui lòng thử lại.';

            return $resending === null
                ? $this->restart($flow, $message)
                : $this->goToForm($flow)->withErrors(['resend' => $message]);
        }

        $sentAt = now();

        $request->session()->put($this->key($flow), [
            'identity' => $identity,
            'email' => $email,
            'id' => $id,
            'code_hash' => $this->hashCode($id, $code),
            'attempts' => 0,
            'verified' => false,
            'sent_at' => $sentAt->timestamp,
            'code_expires_at' => $sentAt->timestamp + self::CODE_SECONDS,
            'expires_at' => $sentAt->timestamp + self::SESSION_MINUTES * 60,
        ]);

        if ($flow === 'reset') {
            defer(function () use ($identity, $email, $code): void {
                if ($identity['user_id'] !== null) {
                    $this->sendCode('reset', $email, $code);
                }
            });
        }

        return $this->goToForm($flow);
    }

    private function sendCode(string $flow, string $email, string $code): bool
    {
        $subject = match ($flow) {
            'register' => 'Mã xác nhận đăng ký StudyPrep',
            'login' => 'Mã xác nhận đăng nhập StudyPrep',
            'reset' => 'Mã đặt lại mật khẩu StudyPrep',
        };

        try {
            $sent = Mail::mailer('smtp')->raw(
                "Mã xác nhận của bạn là: {$code}\n\nMã có hiệu lực trong 3 phút.",
                fn ($mail) => $mail->to($email)->subject($subject),
            );
        } catch (TransportExceptionInterface $exception) {
            Log::warning('StudyPrep không gửi được mã xác nhận.', [
                'flow' => $flow,
                'smtp_code' => $exception->getCode(),
                'exception' => $exception::class,
            ]);

            return false;
        }

        return $sent !== null;
    }

    private function passwordValidator(Request $request): ValidatorContract
    {
        return Validator::make($request->only('password', 'password_confirmation'), [
            'password' => [
                'bail',
                'required',
                'string',
                'confirmed',
                Password::min(8)->mixedCase()->numbers(),
                'regex:/[\p{P}\p{S}]/u',
                'not_regex:/\x00/',
                function (string $attribute, string $value, \Closure $fail): void {
                    if (strlen($value) > 72) {
                        $fail('Mật khẩu không được vượt quá 72 byte.');
                    }
                },
            ],
        ], [
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.confirmed' => 'Hai mật khẩu không khớp.',
            'password.min' => 'Mật khẩu cần ít nhất 8 ký tự.',
            'password.mixed' => 'Mật khẩu cần có cả chữ hoa và chữ thường.',
            'password.numbers' => 'Mật khẩu cần có ít nhất một chữ số.',
            'password.regex' => 'Mật khẩu cần có ít nhất một ký tự đặc biệt, ví dụ @ hoặc !.',
            'password.not_regex' => 'Mật khẩu chứa ký tự không hợp lệ.',
        ]);
    }

    private function loginUser(Request $request, User $user, bool $remember = false): RedirectResponse
    {
        $request->session()->forget([
            $this->key('register'),
            $this->key('login'),
            $this->key('reset'),
            'url.intended',
        ]);

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        return $user->isAdmin()
            ? redirect()->route('admin.dashboard')
            : redirect('/');
    }

    private function accountExists(string $email, ?string $googleId = null): bool
    {
        $query = User::query()->where('email', $email);

        if ($googleId !== null) {
            $query->orWhere('google_id', $googleId);
        }

        return $query->exists();
    }

    private function canSignIn(User $user): bool
    {
        return $user->status === 'ACTIVE' && !$user->isLocked();
    }

    private function passwordFingerprint(User $user): string
    {
        return hash('sha256', $user->getAuthPassword());
    }

    private function hashCode(string $id, string $code): string
    {
        return hash_hmac('sha256', $id.':'.$code, (string) config('app.key'));
    }

    private function pending(Request $request, string $flow): ?array
    {
        $pending = $request->session()->get($this->key($flow));

        if (!is_array($pending) || !isset($pending['id'], $pending['identity'])
            || ($pending['expires_at'] ?? 0) <= now()->timestamp) {
            $request->session()->forget($this->key($flow));

            return null;
        }

        return $pending;
    }

    private function key(string $flow): string
    {
        return 'studyprep.email_otp.'.$flow;
    }

    private function goToForm(string $flow): RedirectResponse
    {
        return redirect()->route('auth.otp.form', ['flow' => $flow]);
    }

    private function matchesChallenge(Request $request, array $pending): bool
    {
        $challenge = $request->input('challenge');

        return is_string($challenge) && hash_equals($pending['id'], $challenge);
    }

    private function staleForm(string $flow, ?array $pending): RedirectResponse
    {
        if ($pending === null) {
            return $this->restart($flow, 'Phiên xác nhận đã hết hạn. Hãy bắt đầu lại.');
        }

        return $this->goToForm($flow)->withErrors([
            'challenge' => 'Phiên xác nhận đã thay đổi. Hãy tiếp tục ở bước đang hiển thị.',
        ]);
    }

    private function restart(string $flow, string $message): RedirectResponse
    {
        return match ($flow) {
            'register' => redirect()->route('register')->withErrors(['otp' => $message]),
            'login' => redirect()->route('login')->withErrors(['otp' => $message]),
            'reset' => redirect()->route('password.request')->withErrors(['email' => $message]),
        };
    }
}
