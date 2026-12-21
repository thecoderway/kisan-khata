<?php

namespace App\\Notifications\\Auth;

use Illuminate\\Auth\\Notifications\\ResetPassword;
use Illuminate\\Notifications\\Messages\\MailMessage;

class BrandedResetPasswordNotification extends ResetPassword
{
    public function toMail(object $notifiable): MailMessage
    {
        $resetUrl = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $broker = config('auth.defaults.passwords');

        return (new MailMessage)
            ->subject('पासवर्ड रीसेट करें · Kisan Khata')
            ->view('emails.auth.password-reset', [
                'resetUrl' => $resetUrl,
                'expireMinutes' => config("auth.passwords.{$broker}.expire", 60),
                'userName' => $notifiable->name ?? 'नमस्कार',
            ]);
    }
}
