<?php

namespace App\Mail;

use App\Services\CustomerCommunicationData;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class CustomerTransactionMail extends Mailable
{
    public function __construct(public array $data,public string $verificationUrl,public string $accessUrl,public ?string $pdfPath,public bool $accessOnly=false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->accessOnly ? 'Your secure IntelliRide access link' : 'IntelliRide | '.$this->data['title'].' · '.$this->data['reference']);
    }

    public function content(): Content
    {
        return new Content(view:'communications.email',text:'communications.email-text');
    }

    public function attachments(): array
    {
        return $this->pdfPath ? [Attachment::fromStorageDisk(config('communications.disk'),$this->pdfPath)
            ->as('IntelliRide-'.str_replace('_','-',$this->data['kind'] ?? 'Document').'-'.$this->data['reference'].'.pdf')->withMime('application/pdf')] : [];
    }
}
