<?php

namespace AdminPhp\Notifications;

use AdminPhp\AdminPhp;
use AdminPhp\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an admin user what just happened to their two-factor authentication, in case it was not them.
 */
class TwoFactorNotification extends Notification
{
    /**
     * @param  'enabled'|'replaced'|'disabled'|'reset'|'recovery_code_used'  $event
     */
    public function __construct(public string $event) {}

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

        return (new MailMessage)
            ->subject($adminPhp->trans("notifications.two_factor.{$this->event}.subject"))
            ->greeting($adminPhp->trans('notifications.greeting', ['name' => $notifiable->name]))
            ->line($adminPhp->trans("notifications.two_factor.{$this->event}.intro", ['app' => (string) config('app.name')]))
            ->line($adminPhp->trans('notifications.two_factor.not_you'));
    }
}
