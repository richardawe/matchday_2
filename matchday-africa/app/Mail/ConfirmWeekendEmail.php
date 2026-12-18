<?php

namespace App\Mail;

use App\Models\EmailSubscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Confirm your address" for the footer's weekend fixtures + results email. Plain text only. */
class ConfirmWeekendEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public EmailSubscriber $subscriber)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Confirm your Matchday Africa email');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.text.confirm-weekend', with: [
            'confirmUrl' => route('subscribe.confirm', $this->subscriber->confirmation_token),
        ]);
    }
}
