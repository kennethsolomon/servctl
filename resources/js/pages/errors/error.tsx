import { Head, Link } from '@inertiajs/react';

const statusMessages: Record<number, { title: string; description: string }> = {
    403: {
        title: 'Forbidden',
        description: "You don't have permission to access this resource.",
    },
    404: {
        title: 'Not Found',
        description:
            "The page you're looking for doesn't exist or has been moved.",
    },
    500: {
        title: 'Server Error',
        description: 'Something went wrong on our end. Please try again later.',
    },
    503: {
        title: 'Service Unavailable',
        description:
            'We are performing maintenance. Please check back shortly.',
    },
};

export default function Error({ status }: { status: number }) {
    const { title, description } = statusMessages[status] ?? {
        title: 'Error',
        description: 'An unexpected error occurred.',
    };

    return (
        <>
            <Head title={`${status} — ${title}`} />
            <div className="flex min-h-screen flex-col items-center justify-center bg-background px-4">
                <div className="text-center">
                    <p
                        className="font-mono text-8xl font-bold"
                        style={{ color: 'var(--primary-bright)' }}
                    >
                        {status}
                    </p>
                    <h1 className="mt-4 text-xl font-bold tracking-tight text-foreground">
                        {title}
                    </h1>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {description}
                    </p>
                    <Link
                        href="/"
                        className="mt-6 inline-flex items-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                    >
                        Go to Dashboard
                    </Link>
                </div>
            </div>
        </>
    );
}
