<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the Admin who asked for a change to another Admin's account what the answer was */
class AccountChangeAnswered extends Notification
{
    /** @param  list<string>  $lines  what was asked (third person) */
    public function __construct(
        private string $targetName,
        private bool $approved,
        private array $lines,
        private ?string $outcome,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $admin): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->targetName.($this->approved ? ' approved' : ' declined').' your request in ReserveBot')
            ->greeting('Hi '.$admin->name.',')
            ->line($this->targetName.($this->approved ? ' approved' : ' declined').' your request to change their account:');
        foreach ($this->lines as $line) {
            $mail->line('• '.$line);
        }
        if (filled($this->outcome)) {
            $mail->line($this->outcome);
        }

        return $mail
            ->line($this->approved ? 'The change is done.' : 'Nothing was changed.')
            ->action('Open ReserveBot', route('login'));
    }
}
