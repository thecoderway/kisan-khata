<?php

namespace App\Notifications\Admin;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PlatformAdminLoginOtpNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $code,
        private readonly int $expiresInMinutes = 5,
    ) {}

    public function code(): string\n    {\n        return $this->code;\n    }\n\n    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Platform Admin Login OTP · Kisan Khata')
            ->view('emails.admin.login-otp', [
                'code' => $this->code,
                'userName' => $notifiable->name ?? 'Administrator',
                'expiresInMinutes' => $this->expiresInMinutes,
            ]);
    }
}
