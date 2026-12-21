<?php

namespace App\Notifications\Auth;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

class BrandedVerifyEmailNotification extends VerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('ईमेल पता सत्यापित करें · Kisan Khata')
            ->view('emails.auth.verify-email', [
                'verificationUrl' => $this->verificationUrl($notifiable),
                'userName' => $notifiable->name ?? 'नमस्कार',
            ]);
    }
}
