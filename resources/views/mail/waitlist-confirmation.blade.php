@component('mail::message')
# You're on the list!

You're **#{{ $waitlist->position }}** in line for servctl early access.

We'll send your invite when a spot opens up. In the meantime, share your referral link to move up the queue:

@component('mail::button', ['url' => url('/') . '?ref=' . $waitlist->referral_token])
Share your referral link
@endcomponent

Thanks,
The servctl team
@endcomponent
