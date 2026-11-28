<?php

namespace App\Http\Controllers;

use App\Models\StudyPrepProfile;
use App\Models\User;
use App\Notifications\StudyPrepResetPassword;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class StudyPasswordResetController extends Controller
{
    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['email' => ['required', 'string', 'email', 'max:255']],
            [
                'email.required' => 'Vui lòng nhập email đã đăng ký.',
                'email.email' => 'Địa chỉ email không hợp lệ.',
            ],
        );

        $email = $this->accountEmail($data['email']);

        try {
            $this->lock($email)->get(function () use ($email): void {
                Password::sendResetLink(
                    ['email' => $email],
                    function (User $user, string $token): string {
                        $user->notify(new StudyPrepResetPassword($token));

                        return Password::RESET_LINK_SENT;
                    },
                );
            });
        } catch (TransportExceptionInterface) {
            Log::error('StudyPrep: không gửi được email đặt lại mật khẩu. Kiểm tra SMTP.');
        }

        return back()->with(
            'status',
            'Nếu email đã được đăng ký, StudyPrep sẽ gửi liên kết đặt lại mật khẩu. Hãy kiểm tra Hộp thư đến và Thư rác.',
        );
    }

    public function show(Request $request, string $token): Response
    {
        $email = $request->query('email');

        return response()->view('auth.studyprep.reset-password', [
            'token' => $token,
            'email' => is_string($email) ? $email : '',
        ])->header('Referrer-Policy', 'no-referrer')
          ->header('Cache-Control', 'no-store');
    }

    public function reset(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => ['required', 'string', 'size:64'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => [
                'bail',
                'required',
                'string',
                'confirmed',
                PasswordRule::min(12)->mixedCase()->numbers()->symbols(),
                function (string $attribute, string $value, \Closure $fail): void {
                    if (strlen($value) > 72) {
                        $fail('Mật khẩu không được vượt quá 72 byte.');
                    }
                },
            ],
        ], [
            'token.required' => 'Liên kết đặt lại mật khẩu không hợp lệ.',
            'token.size' => 'Liên kết đặt lại mật khẩu không hợp lệ.',
            'email.required' => 'Email trong liên kết bị thiếu.',
            'email.email' => 'Email trong liên kết không hợp lệ.',
            'password.required' => 'Vui lòng nhập mật khẩu mới.',
            'password.confirmed' => 'Hai mật khẩu không khớp.',
            'password.min' => 'Mật khẩu phải có ít nhất 12 ký tự.',
            'password.mixed' => 'Mật khẩu cần có chữ hoa và chữ thường.',
            'password.numbers' => 'Mật khẩu cần có ít nhất một chữ số.',
            'password.symbols' => 'Mật khẩu cần có ít nhất một ký tự đặc biệt.',
        ]);

        if ($validator->fails()) {
            if ($validator->errors()->hasAny(['token', 'email'])) {
                return redirect()->route('password.request')->withErrors($validator);
            }

            return $this->resetForm($request->only('token', 'email'))->withErrors($validator);
        }

        $data = $validator->validated();
        $link = $request->only('token', 'email');
        $data['email'] = $this->accountEmail($data['email']);
        $updated = null;

        $status = $this->lock($data['email'])->get(function () use ($data, &$updated): string {
            return (new User())->getConnection()->transaction(
                function () use ($data, &$updated): string {
                    return Password::reset($data, function (User $user, string $password) use (&$updated): void {
                        $this->savePassword($user, $password);
                        $updated = $user;
                    });
                },
            );
        });

        if ($status !== Password::PASSWORD_RESET) {
            $message = $status === false
                ? 'Yêu cầu đang được xử lý. Vui lòng thử lại sau ít giây.'
                : 'Liên kết đã hết hạn, đã được sử dụng hoặc không hợp lệ. Hãy yêu cầu liên kết mới.';

            return $this->resetForm($link)->withErrors(['reset' => $message]);
        }

        event(new PasswordReset($updated));

        return redirect()->route('login')->with(
            'status',
            'Đặt lại mật khẩu thành công. Bạn có thể đăng nhập bằng mật khẩu mới.',
        );
    }

    private function savePassword(User $user, string $password): void
    {
        $schema = $user->getConnection()->getSchemaBuilder();
        $changedAt = now();

        $user->password_hash = Hash::make($password);
        $user->setRememberToken(Str::random(60));

        $profile = new StudyPrepProfile();
        $useProfile = $schema->hasColumn($profile->getTable(), 'password_changed_at');

        if (!$useProfile && $schema->hasColumn($user->getTable(), 'password_changed_at')) {
            $user->password_changed_at = $changedAt;
        }

        $user->save();

        if ($useProfile) {
            $profile->newQuery()->updateOrCreate(
                ['user_id' => $user->getKey()],
                ['password_changed_at' => $changedAt],
            );
        }
    }

    private function accountEmail(string $email): string
    {
        return User::query()->where('email', $email)->value('email') ?? $email;
    }

    private function resetForm(array $link): RedirectResponse
    {
        return redirect()->route('password.reset', [
            'token' => $link['token'],
            'email' => $link['email'],
        ]);
    }

    private function lock(string $email): Lock
    {
        return Cache::lock('studyprep-reset:'.hash('sha256', Str::lower(trim($email))), 120);
    }
}
