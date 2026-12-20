<?php

namespace App\Http\Controllers;

use App\Services\StudyNotificationService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    // Hiển thị trang đăng ký
    public function showRegister()
    {
        return view('auth.register');
    }

    // Xử lý đăng ký
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email'
            ],
            'password' => ['required', Password::min(8)],
        ], [
            'name.required' => 'Vui lòng nhập họ tên.',
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không hợp lệ.',
            'email.unique' => 'Email đã được đăng ký.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
        ]);

        // 1. Tạo tài khoản
        $user = User::create([
            'user_name' => $data['email'],
            'full_name' => $data['name'],
            'email' => $data['email'],
            'password_hash' => Hash::make($data['password']),
            'role' => 'student',
            'status' => 'ACTIVE',
        ]);

        // 2. Gửi thông báo chào mừng
        try {
            app(StudyNotificationService::class)->send(
                userId: $user->user_id,
                category: 'account',
                eventKey: 'welcome',
                title: 'Chào mừng đến với StudyPrep!',
                message: 'Xin chào ' . $user->full_name
                    . '! Hãy bắt đầu hành trình chinh phục TOEIC cùng StudyPrep.',
                actionUrl: route('luyen-tap', [], false),
                dedupeKey: 'welcome'
            );
        } catch (\Throwable $e) {
            report($e);
        }

        // 3. Đăng nhập
        Auth::login($user);
        $request->session()->regenerate();

        // 4. Chuyển hướng
        return redirect('/luyen-tap')
            ->with('success', 'Đăng ký thành công!');
    }

    // Hiển thị trang đăng nhập
    public function showLogin()
    {
        return view('auth.login');
    }

    // Xử lý đăng nhập
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if (! $user || $user->isLocked()) {
            return back()
                ->withErrors([
                    'email' => 'Thông tin đăng nhập không hợp lệ hoặc tài khoản bị khóa.',
                ])
                ->onlyInput('email');
        }

        $remember = $request->boolean('remember');

        if (! Auth::attempt(['email' => $data['email'], 'password' => $data['password']], $remember)) {
            return back()
                ->withErrors([
                    'email' => 'Thông tin đăng nhập không hợp lệ hoặc tài khoản bị khóa.',
                ])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        return redirect()->intended('/luyen-tap');
    }

    // Xử lý đăng xuất
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')
            ->with('success', 'Đăng xuất thành công!');
    }
}
