<?php

namespace App\Http\Controllers;

use App\Models\User;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class GoogleAuthController extends Controller
{
    private const PURPOSE = 'studyprep.google.purpose';

    private const LINK_USER = 'studyprep.google.link_user';

    public function redirect(Request $request): RedirectResponse
    {
        return $this->redirectToGoogle($request, 'login');
    }

    public function startRegistration(Request $request): RedirectResponse
    {
        return $this->redirectToGoogle($request, 'register');
    }

    public function link(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string', 'current_password:web'],
        ], [
            'password.required' => 'Vui lòng nhập mật khẩu StudyPrep hiện tại.',
            'password.current_password' => 'Mật khẩu StudyPrep hiện tại không đúng.',
        ]);

        $request->session()->put(
            self::LINK_USER,
            (string) $request->user()->getKey(),
        );

        return $this->redirectToGoogle($request, 'link');
    }

    public function callback(Request $request, EmailOtpController $otp): RedirectResponse
    {
        $purpose = $request->session()->get(self::PURPOSE);
        $currentUser = $request->user();

        $returnRoute = match ($purpose) {
            'register' => 'register',
            'link' => $currentUser ? 'ho-so' : 'login',
            default => 'login',
        };

        if (!in_array($purpose, ['register', 'login', 'link'], true)) {
            return $this->error($returnRoute, 'Hãy bắt đầu lại từ nút Google của StudyPrep.');
        }

        if ($request->query('error') !== null) {
            $request->session()->forget([self::PURPOSE, self::LINK_USER]);

            return $this->error($returnRoute, 'Bạn đã hủy chọn tài khoản Google.');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (InvalidStateException | GuzzleException) {
            return $this->error(
                $returnRoute,
                'Phiên Google không hợp lệ hoặc đã hết hạn. Hãy thử lại.',
            );
        }

        $request->session()->forget(self::PURPOSE);
        $linkUser = $request->session()->pull(self::LINK_USER);

        $googleId = (string) $google->getId();
        $email = Str::lower(trim((string) $google->getEmail()));
        $claims = $google->getRaw();
        $verified = ($claims['email_verified'] ?? $claims['verified_email'] ?? false) === true;

        if ($googleId === '' || strlen($googleId) > 255
            || !$verified || strlen($email) > 255
            || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->error(
                $returnRoute,
                'Vui lòng chọn tài khoản Google có email đã được xác minh.',
            );
        }

        if ($purpose === 'link') {
            if ($currentUser === null || $linkUser !== (string) $currentUser->getKey()) {
                return $this->error($returnRoute, 'Hãy bắt đầu liên kết lại từ Hồ sơ.');
            }

            return $this->finishLink($currentUser, $googleId, $email);
        }

        if ($currentUser !== null) {
            return redirect('/');
        }

        if ($purpose === 'register') {
            return $otp->startGoogleRegistration(
                $request,
                $googleId,
                $email,
                (string) $google->getName(),
            );
        }

        return $otp->startGoogleLogin($request, $googleId, $email);
    }

    private function redirectToGoogle(Request $request, string $purpose): RedirectResponse
    {
        $request->session()->forget([
            'studyprep.email_otp.register',
            'studyprep.email_otp.login',
        ]);

        if ($purpose !== 'link') {
            $request->session()->forget(self::LINK_USER);
        }

        $request->session()->put(self::PURPOSE, $purpose);

        return Socialite::driver('google')
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    private function finishLink(User $currentUser, string $googleId, string $email): RedirectResponse
    {
        try {
            $linked = $currentUser->getConnection()->transaction(
                function () use ($currentUser, $googleId, $email): bool {
                    $user = User::query()->lockForUpdate()->find($currentUser->getKey());

                    if ($user === null
                        || $user->status !== 'ACTIVE'
                        || $user->isLocked()
                        || Str::lower((string) $user->email) !== $email
                        || ($user->google_id !== null && $user->google_id !== $googleId)) {
                        return false;
                    }

                    return $user->forceFill(['google_id' => $googleId])->save();
                },
            );
        } catch (UniqueConstraintViolationException) {
            $linked = false;
        }

        if (!$linked) {
            return $this->error(
                'ho-so',
                'Không thể liên kết. Hãy chọn tài khoản Google trùng email trong Hồ sơ.',
            );
        }

        return redirect()->route('ho-so')
            ->with('google_status', 'Đã liên kết tài khoản Google.');
    }

    private function error(string $route, string $message): RedirectResponse
    {
        return redirect()->route($route)->withErrors(['google' => $message]);
    }
}
