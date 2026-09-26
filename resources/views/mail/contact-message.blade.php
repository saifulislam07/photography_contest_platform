<x-mail::message>
# {{ $contactMessage->subject }}

**From:** {{ $contactMessage->name }} &lt;{{ $contactMessage->email }}&gt;
@if ($contactMessage->user_id)
(registered user #{{ $contactMessage->user_id }})
@endif

<x-mail::panel>
{{ $contactMessage->message }}
</x-mail::panel>

Reply to this email to answer the sender.

<x-mail::button :url="$adminUrl">
Open in admin
</x-mail::button>
</x-mail::message>
