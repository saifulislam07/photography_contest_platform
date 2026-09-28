<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Forwards a contact form message to the support address. Reply-To is the sender.
 */
class ContactMessageReceived extends TemplateMailable
{
    public function __construct(public ContactMessage $contactMessage)
    {
        parent::__construct();
    }

    public function templateKey(): string
    {
        return 'contact.received';
    }

    public function variables(): array
    {
        $message = $this->contactMessage;

        return [
            'sender_name' => $message->name.($message->user_id ? " (user #{$message->user_id})" : ''),
            'sender_email' => $message->email,
            'message_subject' => $message->subject,
            'message' => $message->message,
            'admin_url' => route('admin.contact-messages.show', $message),
        ];
    }

    public function envelope(): Envelope
    {
        return parent::envelope()->replyTo($this->contactMessage->email, $this->contactMessage->name);
    }
}
