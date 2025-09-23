<?php

declare(strict_types=1);

namespace WebMonks\Laravel2FA\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use WebMonks\Laravel2FA\Contracts\TwoFactorAuthenticatable;

class TwoFactorCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public string $code,
        public TwoFactorAuthenticatable $user
    ) {
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $appName = config('app.name', 'Laravel');

        return new Envelope(
            subject: __('two-factor::mail.subject', ['app' => $appName]),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'two-factor::emails.code',
            text: 'two-factor::emails.code-text',
            with: [
                'code' => $this->code,
                'user' => $this->user,
                'appName' => config('app.name', 'Laravel'),
                'expireMinutes' => config('two-factor.email.expire_minutes', 10),
            ],
        );
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        return [];
    }
}