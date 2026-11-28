<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StudyPrepResetPassword extends Notification
{
    public function __construct(private readonly string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $path = route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false);

        $url = rtrim((string) config('app.url'), '/').$path;
        $broker = config('auth.defaults.passwords');
        $minutes = config("auth.passwords.{$broker}.expire", 60);

        return (new MailMessage())
            ->subject('Đặt lại mật khẩu StudyPrep')
            ->greeting('Chào bạn!')
            ->line('StudyPrep đã nhận được yêu cầu đặt lại mật khẩu cho tài khoản của bạn.')
            ->action('Đặt lại mật khẩu', $url)
            ->line("Liên kết có hiệu lực trong {$minutes} phút.")
            ->line('Nếu bạn không gửi yêu cầu này, bạn có thể bỏ qua email.')
            ->salutation('StudyPrep');
    }
}
