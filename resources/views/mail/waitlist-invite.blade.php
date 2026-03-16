@component('mail::message')
# Your invite is ready

Hey{{ $waitlist->name ? ' ' . $waitlist->name : '' }},

Your early access invite to **servctl** is ready. This link expires in **7 days**.

@component('mail::button', ['url' => $joinUrl])
Accept your invite
@endcomponent

Once you accept, you'll be able to create your account and get started immediately.

Thanks,
The servctl team
@endcomponent
