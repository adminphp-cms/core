<?php

namespace AdminPhp\Notifications;

use AdminPhp\AdminPhp;
use AdminPhp\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The link an admin user follows to choose a new password.
 */
class ResetPasswordNotification extends Notification
{
    public function __construct(public string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $adminPhp = app(AdminPhp::class);
        $minutes = (int) config('adminphp.passwords.reset_expire', 60);

        return (new MailMessage)
            ->subject($adminPhp->trans('notifications.reset_password.subject'))
            ->greeting($adminPhp->trans('notifications.greeting', ['name' => $notifiable->name]))
            ->line($adminPhp->trans('notifications.reset_password.intro'))
            ->action($adminPhp->trans('notifications.reset_password.action'), route('adminphp.spa', [
                'view' => "reset-password/{$this->token}",
                'email' => $notifiable->email,
            ]))
            ->line($adminPhp->trans('notifications.reset_password.expires', ['minutes' => $minutes]))
            ->line($adminPhp->trans('notifications.reset_password.ignore'));
    }
}
