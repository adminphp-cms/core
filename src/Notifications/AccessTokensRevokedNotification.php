<?php

namespace AdminPhp\Notifications;

use AdminPhp\AdminPhp;
use AdminPhp\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an admin user that choosing a new password after forgetting it disconnected their AI clients.
 */
class AccessTokensRevokedNotification extends Notification
{
    /**
     * @param  array<int, string>  $names  Names of the access tokens which still worked.
     */
    public function __construct(public array $names) {}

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
            ->subject($adminPhp->trans('notifications.tokens_revoked.subject'))
            ->greeting($adminPhp->trans('notifications.greeting', ['name' => $notifiable->name]))
            ->line($adminPhp->trans('notifications.tokens_revoked.intro', ['app' => (string) config('app.name')]))
            ->line($adminPhp->trans('notifications.tokens_revoked.names', ['names' => implode(', ', $this->names)]))
            ->line($adminPhp->trans('notifications.tokens_revoked.next'));
    }
}
