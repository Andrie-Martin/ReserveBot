<?php

namespace App\Notifications;

use App\Models\AccountChangeRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Asks an Admin to agree to a change another Admin wants to make to their account. Two buttons, Approve and Decline:
 * each opens a page that answers only when its button is pressed, so link checkers in email apps can't answer.
 */
class AccountChangeAsked extends Notification
{
    public function __construct(private AccountChangeRequest $request) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $admin): MailMessage
    {
        $request = $this->request;
        $by = $request->requester;

        return (new MailMessage)
            ->subject($by->name.' asks to change your ReserveBot account')
            ->markdown('mail.account_request', [
                'name' => $admin->name,
                'heading' => 'Do you agree to this change?',
                'intro' => $by->name.', an Admin of the '.$by->department->name.', asks to make this change to your Admin account:',
                'lines' => $request->lines(),
                'buttons' => [
                    ['url' => $request->emailUrl('approve'), 'color' => 'success', 'label' => 'Approve'],
                    ['url' => $request->emailUrl('decline'), 'color' => 'error', 'label' => 'Decline'],
                ],
                'outro' => 'Nothing changes unless you approve. You can also answer on your ReserveBot home page. If nobody answers by '
                    .$request->expires_at->format('F j, g:i A').', the request ends and nothing changes.',
            ]);
    }
}
