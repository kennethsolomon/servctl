import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

interface Props {
    children: ReactNode;
}

export default function LandingLayout({ children }: Props) {
    return (
        <div className="min-h-screen bg-[var(--background)] text-[var(--foreground)]">
            {/* Fixed Nav */}
            <header className="fixed top-0 right-0 left-0 z-50 border-b border-[var(--border)] bg-[var(--background)]/90 backdrop-blur-md">
                <nav className="mx-auto flex max-w-7xl items-center justify-between px-6 py-4">
                    {/* Logo */}
                    <Link href="/" className="flex items-center gap-2.5">
                        <img
                            src="/images/servctl-logo.png"
                            alt="servctl"
                            className="h-8 w-8"
                        />
                        <span className="font-mono text-sm font-semibold text-[var(--foreground)]">
                            servctl
                        </span>
                    </Link>

                    {/* Nav links */}
                    <div className="hidden items-center gap-8 md:flex">
                        <Link
                            href="/roadmap"
                            className="text-sm text-[var(--muted-foreground)] transition-colors hover:text-[var(--foreground)]"
                        >
                            Roadmap
                        </Link>
                        <a
                            href="#pricing"
                            className="text-sm text-[var(--muted-foreground)] transition-colors hover:text-[var(--foreground)]"
                        >
                            Pricing
                        </a>
                    </div>

                    {/* Actions */}
                    <div className="flex items-center gap-3">
                        <Link
                            href="/login"
                            className="rounded-md border border-[var(--border)] px-4 py-2 text-sm text-[var(--muted-foreground)] transition-colors hover:border-[var(--primary)] hover:text-[var(--foreground)]"
                        >
                            Sign in
                        </Link>
                        <Link
                            href="/register"
                            className="rounded-md bg-[var(--primary)] px-4 py-2 text-sm font-semibold text-white transition-all hover:-translate-y-px hover:shadow-[0_0_24px_oklch(0.58_0.22_220_/_0.45)]"
                        >
                            Get started
                        </Link>
                    </div>
                </nav>
            </header>

            {/* Page content */}
            <main className="pt-[72px]">{children}</main>

            {/* Footer */}
            <footer className="border-t border-[var(--border)] bg-[var(--background)]">
                <div className="mx-auto max-w-7xl px-6 py-16">
                    <div className="grid grid-cols-1 gap-12 md:grid-cols-4">
                        {/* Brand */}
                        <div className="col-span-1">
                            <Link
                                href="/"
                                className="flex items-center gap-2.5"
                            >
                                <img
                                    src="/images/servctl-logo.png"
                                    alt="servctl"
                                    className="h-8 w-8"
                                />
                                <span className="font-mono text-sm font-semibold">
                                    servctl
                                </span>
                            </Link>
                            <p className="mt-3 text-sm text-[var(--muted-foreground)]">
                                Mission control for your servers.
                            </p>
                        </div>

                        {/* Product */}
                        <div>
                            <p className="mb-4 text-xs font-semibold tracking-widest text-[var(--muted-foreground)] uppercase">
                                Product
                            </p>
                            <ul className="space-y-3">
                                {[
                                    'Features',
                                    'Pricing',
                                    'Roadmap',
                                    'Changelog',
                                ].map((item) => (
                                    <li key={item}>
                                        <a
                                            href="#"
                                            className="text-sm text-[var(--muted-foreground)] transition-colors hover:text-[var(--foreground)]"
                                        >
                                            {item}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>

                        {/* Resources */}
                        <div>
                            <p className="mb-4 text-xs font-semibold tracking-widest text-[var(--muted-foreground)] uppercase">
                                Resources
                            </p>
                            <ul className="space-y-3">
                                {['Documentation', 'Status', 'Support'].map(
                                    (item) => (
                                        <li key={item}>
                                            <a
                                                href="#"
                                                className="text-sm text-[var(--muted-foreground)] transition-colors hover:text-[var(--foreground)]"
                                            >
                                                {item}
                                            </a>
                                        </li>
                                    ),
                                )}
                            </ul>
                        </div>

                        {/* Legal */}
                        <div>
                            <p className="mb-4 text-xs font-semibold tracking-widest text-[var(--muted-foreground)] uppercase">
                                Legal
                            </p>
                            <ul className="space-y-3">
                                {['Privacy Policy', 'Terms of Service'].map(
                                    (item) => (
                                        <li key={item}>
                                            <a
                                                href="#"
                                                className="text-sm text-[var(--muted-foreground)] transition-colors hover:text-[var(--foreground)]"
                                            >
                                                {item}
                                            </a>
                                        </li>
                                    ),
                                )}
                            </ul>
                        </div>
                    </div>

                    <div className="mt-12 flex items-center justify-between border-t border-[var(--border)] pt-8">
                        <p className="text-sm text-[var(--muted-foreground)]">
                            © {new Date().getFullYear()} servctl. All rights
                            reserved.
                        </p>
                    </div>
                </div>
            </footer>
        </div>
    );
}
