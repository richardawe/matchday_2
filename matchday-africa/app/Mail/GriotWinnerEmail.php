<?php

namespace App\Mail;

use App\Models\GriotChallengeWinner;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "You won" for a drawn Beat the Griot winner, with the link to claim the prize. Plain text only. */
class GriotWinnerEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public GriotChallengeWinner $winner, public ?int $points = null)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You beat the Griot: claim your '.config('griot_challenge.prize'));
    }

    public function content(): Content
    {
        $challenge = $this->winner->challenge;

        return new Content(text: 'emails.text.griot-winner', with: [
            'round' => $challenge->id,
            'dates' => $challenge->datesLabel(),
            'points' => $this->points,
            'griotPoints' => (int) $challenge->griot_points,
            'code' => $this->winner->code,
            'prize' => config('griot_challenge.prize'),
            'claimUrl' => route('griot.claim', $this->winner->code),
            'networks' => implode(', ', config('griot_challenge.networks')),
            'country' => config('griot_challenge.country'),
        ]);
    }
}
