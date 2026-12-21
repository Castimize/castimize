<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ExactConnectionFailed extends Mailable
{
    public function __construct(
        public string $context,
        public string $error,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Exact Online connection failed');
    }

    public function content(): Content
    {
        return new Content(htmlString: nl2br(e(
            "The connection with Exact Online is broken: {$this->context}\n\n"
            ."{$this->error}\n\n"
            .'Reconnect via '.route('exact.connect').' and run castimize:sync-invoices-to-exact afterwards.'
        )));
    }
}
