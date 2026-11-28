<?php

namespace App\Http\Controllers;

use App\Models\User;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class GoogleRegistrationController extends Controller
{
    public const INTENT = 'studyprep.google.registration_started';

    private const PENDING = 'studyprep.google.pending_registration';
    private const CODE_MINUTES = 10;
    private const MAX_ATTEMPTS = 5;

    public function start(Request $request): RedirectResponse
    {
        $request->session()->forget([
            self::PENDING,
            'studyprep.google.link_user',
            'studyprep.google.pending_login',
        ]);

        $request->session()->put(self::INTENT, true);

        return Socialite::driver('google')
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    public function fromGoogle(Request $request): RedirectResponse
    {
        $request->session()->forget(self::INTENT);

        if ($request->user() !== null) {
            return redirect('/');
        }

        if ($request->query('error') !== null) {
            return $this->registrationError('Bạn đã hủy chọn tài khoản Google.');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (InvalidStateException | GuzzleException) {
            return $this->registrationError(
                'Phiên Google không hợp lệ hoặc đã hết hạn. Hãy bắt đầu lại.',
            );
        }

        $googleId = (string) $google->getId();
        $email = Str::lower(trim((string) $google->getEmail()));
        $claims = $google->getRaw();
        $verified = ($claims['email_verified'] ?? $claims['verified_email'] ?? false) === true;

        if ($googleId === '' || strlen($googleId) > 255
            || !$verified || strlen($email) > 255
            || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->registrationError(
                'Vui lòng chọn tài khoản Google có địa chỉ email đã được xác minh.',
            );
        }

        if ($this->accountExists($email, $googleId)) {
            return $this->registrationError(
                'Tài khoản này đã có trong StudyPrep. Bạn hãy chuyển sang trang Đăng nhập.',
            );
        }

        $sendLock = Cache::lock(
            'studyprep-google-register-mail:'.hash('sha256', $googleId),
            60,
        );

        if (!$sendLock->get()) {
            return $this->registrationError('Vui lòng đợi tối đa 60 giây rồi thử lại.');
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        try {
            $sent = Mail::mailer('smtp')->raw(
                "Mã xác nhận đăng ký StudyPrep của bạn là: {$code}\n\n"
                    .'Mã có hiệu lực trong 10 phút.',
                fn ($mail) => $mail->to($email)->subject('Mã xác nhận đăng ký StudyPrep'),
            );
        } catch (TransportExceptionInterface) {
            $sendLock->release();

            return $this->registrationError(
                'StudyPrep chưa gửi được mã. Hãy kiểm tra Gmail gửi thư và mật khẩu ứng dụng trong cấu hình SMTP.',
            );
        }

        if ($sent === null) {
            $sendLock->release();

            return $this->registrationError('Chưa gửi được mã xác nhận. Vui lòng thử lại.');
        }

        $request->session()->put(self::PENDING, [
            'google_id' => $googleId,
            'email' => $email,
            'full_name' => trim((string) $google->getName()) ?: Str::before($email, '@'),
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'verified' => false,
            'expires_at' => now()->addMinutes(self::CODE_MINUTES)->timestamp,
        ]);

        return redirect()->route('google.register.form');
    }

    public function form(Request $request): Response|RedirectResponse
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return $this->registrationError('Phiên đăng ký đã hết hạn. Vui lòng bắt đầu lại.');
        }

        return response()->view('auth.studyprep.google-register', [
            'email' => $pending['email'],
            'verified' => $pending['verified'],
        ])->header('Cache-Control', 'no-store');
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return $this->registrationError('Mã xác nhận đã hết hạn. Vui lòng đăng ký lại.');
        }

        if ($pending['verified']) {
            return redirect()->route('google.register.form');
        }

        $code = $request->input('code');

        if (!is_string($code) || preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
            return redirect()->route('google.register.form')
                ->withErrors(['code' => 'Vui lòng nhập đủ 6 chữ số.']);
        }

        if (!Hash::check($code, $pending['code_hash'])) {
            $pending['attempts']++;

            if ($pending['attempts'] >= self::MAX_ATTEMPTS) {
                $request->session()->forget(self::PENDING);

                return $this->registrationError(
                    'Bạn đã nhập sai mã 5 lần. Hãy bắt đầu lại để nhận mã mới.',
                );
            }

            $request->session()->put(self::PENDING, $pending);

            return redirect()->route('google.register.form')
                ->withErrors(['code' => 'Mã xác nhận không đúng.']);
        }

        unset($pending['code_hash']);
        $pending['verified'] = true;
        $pending['expires_at'] = now()->addMinutes(self::CODE_MINUTES)->timestamp;

        $request->session()->put(self::PENDING, $pending);

        return redirect()->route('google.register.form');
    }

    public function setPassword(Request $request): RedirectResponse
    {
        $pending = $this->pending($request);

        if ($pending === null) {
            return $this->registrationError('Phiên đăng ký đã hết hạn. Vui lòng bắt đầu lại.');
        }

        if (!$pending['verified']) {
            return redirect()->route('google.register.form')
                ->withErrors(['code' => 'Bạn cần xác nhận mã trước khi đặt mật khẩu.']);
        }

        $data = $request->validate([
            'password' => [
                'bail',
                'required',
                'string',
                'confirmed',
                Password::min(12)->mixedCase()->numbers()->symbols(),
                function (string $attribute, string $value, \Closure $fail): void {
                    if (strlen($value) > 72) {
                        $fail('Mật khẩu không được vượt quá 72 byte.');
                    }
                },
            ],
        ], [
            'password.required' => 'Vui lòng nhập mật khẩu StudyPrep.',
            'password.confirmed' => 'Hai mật khẩu không khớp.',
        ]);

        if ($this->accountExists($pending['email'], $pending['google_id'])) {
            $request->session()->forget(self::PENDING);

            return $this->registrationError('Tài khoản đã tồn tại. Bạn hãy chuyển sang Đăng nhập.');
        }

        $user = new User();

        try {
            $saved = $user->forceFill([
                'user_name' => 'gg_'.Str::lower(Str::random(16)),
                'full_name' => Str::substr($pending['full_name'], 0, 100),
                'email' => $pending['email'],
                'email_verified_at' => now(),
                'google_id' => $pending['google_id'],
                'password_hash' => Hash::make($data['password']),
                'role' => 'student',
                'status' => 'ACTIVE',
                'created_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            if ($this->accountExists($pending['email'], $pending['google_id'])) {
                $request->session()->forget(self::PENDING);

                return $this->registrationError('Tài khoản đã tồn tại. Bạn hãy chuyển sang Đăng nhập.');
            }

            $saved = false;
        }

        if (!$saved) {
            return redirect()->route('google.register.form')
                ->withErrors(['password' => 'StudyPrep chưa tạo được tài khoản. Vui lòng thử lại.']);
        }

        $request->session()->forget([self::PENDING, 'url.intended']);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect('/');
    }

    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING);

        if (!is_array($pending) || ($pending['expires_at'] ?? 0) <= now()->timestamp) {
            $request->session()->forget(self::PENDING);

            return null;
        }

        return $pending;
    }

    private function accountExists(string $email, string $googleId): bool
    {
        return User::query()
            ->where('email', $email)
            ->orWhere('google_id', $googleId)
            ->exists();
    }

    private function registrationError(string $message): RedirectResponse
    {
        return redirect()->route('register')->withErrors(['google' => $message]);
    }
}
