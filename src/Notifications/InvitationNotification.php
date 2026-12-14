<?php

namespace AdminPhp\Notifications;

use AdminPhp\AdminPhp;
use AdminPhp\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invites a new admin user to choose their password.
 */
class InvitationNotification extends Notification
{
    public function __construct(public string $token, public ?string $invitedBy = null) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $days = intdiv((int) config('adminphp.passwords.invitation_expire', 10080), 1440);
        $appName = (string) config('app.name');

        $adminPhp = app(AdminPhp::class);

        return (new MailMessage)
            ->subject($adminPhp->trans('notifications.invitation.subject', ['app' => $appName]))
            ->greeting($adminPhp->trans('notifications.greeting', ['name' => $notifiable->name]))
            ->line($this->invitedBy !== null
                ? $adminPhp->trans('notifications.invitation.invited_by', ['inviter' => $this->invitedBy, 'app' => $appName])
                : $adminPhp->trans('notifications.invitation.invited', ['app' => $appName]))
            ->action($adminPhp->trans('notifications.invitation.action'), route('adminphp.spa', [
                'view' => "invitation/{$this->token}",
                'email' => $notifiable->email,
            ]))
            ->line($adminPhp->trans('notifications.invitation.expires', ['days' => $days]));
    }
}
