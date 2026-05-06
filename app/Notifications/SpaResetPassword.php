<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;

class SpaResetPassword extends ResetPassword
{
    /**
     * @param  mixed  $notifiable
     */
    protected function resetUrl($notifiable): string
    {
        $base = rtrim((string) config('app.frontend_url'), '/');
        $email = $notifiable->getEmailForPasswordReset();

        return $base.'/reset-password?token='.urlencode($this->token).'&email='.urlencode($email);
    }
}
