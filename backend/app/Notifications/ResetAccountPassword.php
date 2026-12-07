<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetAccountPassword extends Notification
{
    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // A configured frontend URL prevents Host-header injection. Fragments stay out of HTTP logs/referrers.
        $url = rtrim(config('auth.frontend_url'), '/').'/reset-password#'.http_build_query([
            'token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        return (new MailMessage)->subject('Đặt lại mật khẩu MedSi')->greeting('Xin chào!')
            ->line('Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản MedSi của bạn.')
            ->action('Đặt mật khẩu mới', $url)
            ->line('Liên kết có hiệu lực trong '.config('auth.passwords.users.expire').' phút và chỉ dùng được một lần.')
            ->line('Nếu bạn không yêu cầu, hãy bỏ qua email này. Mật khẩu hiện tại vẫn được giữ nguyên.')
            ->salutation('MedSi');
    }
}
