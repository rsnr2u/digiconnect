<?php

namespace App\Notifications;

use App\Enums\OrganizationRole;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrganizationInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $organizationName,
        private readonly string $inviterName,
        private readonly OrganizationRole $role,
        private readonly string $token,
        private readonly CarbonInterface $expiresAt,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim(config('app.frontend_url'), '/')."/invitations/{$this->token}";

        return (new MailMessage)
            ->subject("You've been invited to join {$this->organizationName} on DIGICONNECT")
            ->line("{$this->inviterName} invited you to join \"{$this->organizationName}\" on DIGICONNECT as {$this->role->label()}.")
            ->action('Accept invitation', $url)
            ->line("This invitation expires on {$this->expiresAt->toFormattedDateString()}.")
            ->line('If you were not expecting this invitation, you can safely ignore this email.');
    }
}
