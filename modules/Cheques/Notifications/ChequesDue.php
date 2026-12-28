<?php

namespace Modules\Cheques\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ChequesDue extends Notification
{
    use Queueable;

    public function __construct(public $cheques, public int $days)
    {
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $message = (new MailMessage)
            ->subject(trans('cheques::general.reminder.subject', ['count' => $this->cheques->count()]))
            ->line(trans('cheques::general.reminder.intro', ['days' => $this->days]));

        foreach ($this->cheques as $cheque) {
            $message->line(trans('cheques::general.reminder.line', [
                'direction' => trans('cheques::general.directions.' . $cheque->direction),
                'number' => $cheque->number,
                'amount' => money($cheque->amount, $cheque->currency_code)->format(),
                'date' => company_date($cheque->due_at),
                'contact' => $cheque->contact->name,
            ]));
        }

        return $message->action(trans_choice('cheques::general.cheques', 2), route('cheques.cheques.index'));
    }
}
