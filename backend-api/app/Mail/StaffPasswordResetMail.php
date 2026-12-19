<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class StaffPasswordResetMail extends Mailable
{
    public function __construct(public string $resetUrl) {}
    public function envelope(): Envelope { return new Envelope(subject:'IntelliRide | Reset your password'); }
    public function content(): Content { return new Content(view:'communications.password-reset',text:'communications.password-reset-text'); }
}
