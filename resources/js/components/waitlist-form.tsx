import { useForm } from '@inertiajs/react';

interface Props {
    submitLabel?: string;
}

export function WaitlistForm({ submitLabel = 'Request Early Access' }: Props) {
    const { data, setData, post, processing, errors, wasSuccessful } = useForm({
        email: '',
    });

    if (wasSuccessful) {
        return (
            <p className="text-sm text-[var(--success)]">
                You're on the list! We'll be in touch.
            </p>
        );
    }

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        post('/waitlist', { preserveScroll: true });
    }

    return (
        <form
            onSubmit={handleSubmit}
            aria-label="Waitlist signup form"
            role="form"
        >
            <div className="flex overflow-hidden rounded-lg border border-[var(--border)] bg-[var(--surface)] focus-within:border-[var(--primary)]">
                <label htmlFor="waitlist-email" className="sr-only">
                    Email
                </label>
                <input
                    id="waitlist-email"
                    type="email"
                    aria-label="Email"
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    placeholder="your@company.com"
                    className="flex-1 bg-transparent px-4 py-3 text-sm text-[var(--foreground)] placeholder-[var(--muted-foreground)] outline-none"
                    required
                />
                <button
                    type="submit"
                    disabled={processing}
                    className="bg-[var(--primary)] px-6 py-3 text-sm font-semibold text-white transition-all hover:bg-[var(--primary-bright)] disabled:opacity-60"
                >
                    {processing ? 'Sending…' : submitLabel}
                </button>
            </div>
            {errors.email && (
                <p className="mt-2 text-xs text-red-400">{errors.email}</p>
            )}
        </form>
    );
}
