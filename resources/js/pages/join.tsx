import { Link } from '@inertiajs/react';
import LandingLayout from '@/layouts/landing-layout';

interface Props {
    token: string;
}

export default function Join({ token }: Props) {
    return (
        <LandingLayout>
            <div className="flex min-h-[calc(100vh-72px)] items-center justify-center px-6">
                <div className="w-full max-w-md">
                    <div className="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-8 text-center">
                        {/* Icon */}
                        <div className="mx-auto mb-6 flex h-16 w-16 items-center justify-center rounded-full bg-[var(--primary)]/10">
                            <svg
                                className="h-8 w-8 text-[var(--primary-bright)]"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                strokeWidth={1.5}
                            >
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                                />
                            </svg>
                        </div>

                        <h1 className="font-display text-2xl font-bold text-[var(--foreground)]">
                            Your invite is ready
                        </h1>
                        <p className="mt-3 text-sm text-[var(--muted-foreground)]">
                            Create your account to get started with servctl.
                            This invite link expires in{' '}
                            <strong className="text-[var(--foreground)]">
                                7 days
                            </strong>
                            .
                        </p>

                        <div className="mt-8">
                            <Link
                                href={`/register?invite_token=${token}`}
                                className="block w-full rounded-lg bg-[var(--primary)] px-6 py-3 text-sm font-semibold text-white transition-all hover:-translate-y-px hover:shadow-[0_0_24px_oklch(0.58_0.22_220_/_0.45)]"
                            >
                                Create your account
                            </Link>
                        </div>

                        <p className="mt-6 text-xs text-[var(--muted-foreground)]">
                            Already have an account?{' '}
                            <Link
                                href="/login"
                                className="text-[var(--primary-bright)] hover:underline"
                            >
                                Sign in
                            </Link>
                        </p>
                    </div>
                </div>
            </div>
        </LandingLayout>
    );
}
