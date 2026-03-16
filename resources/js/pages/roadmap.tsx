import { Head } from '@inertiajs/react';
import { StatusDot } from '@/components/status-dot';
import LandingLayout from '@/layouts/landing-layout';

interface RoadmapItem {
    title: string;
    description: string;
}

interface RoadmapGroup {
    status: 'shipped' | 'in-progress' | 'coming-soon';
    label: string;
    items: RoadmapItem[];
}

interface Props {
    groups: RoadmapGroup[];
}

const STATUS_DOT: Record<
    RoadmapGroup['status'],
    'active' | 'pending' | 'inactive'
> = {
    shipped: 'active',
    'in-progress': 'pending',
    'coming-soon': 'inactive',
};

const STATUS_BADGE: Record<RoadmapGroup['status'], string> = {
    shipped:
        'bg-[var(--success)]/10 text-[var(--success)] border-[var(--success)]/20',
    'in-progress':
        'bg-[var(--primary)]/10 text-[var(--primary-bright)] border-[var(--primary)]/20',
    'coming-soon':
        'bg-[var(--surface-raised)] text-[var(--muted-foreground)] border-[var(--border)]',
};

export default function Roadmap({ groups }: Props) {
    return (
        <LandingLayout>
            <Head title="Roadmap — servctl" />

            <div className="mx-auto max-w-7xl px-6 py-24">
                {/* Header */}
                <div className="mb-16 text-center">
                    <h1 className="font-display text-5xl font-bold tracking-tight text-[var(--foreground)]">
                        Roadmap
                    </h1>
                    <p className="mt-4 text-lg text-[var(--muted-foreground)]">
                        What we've shipped and what's coming next.
                    </p>
                </div>

                {/* 3-column Kanban */}
                <div className="grid grid-cols-1 gap-8 md:grid-cols-3">
                    {groups.map((group) => (
                        <div key={group.status}>
                            {/* Column header */}
                            <div className="mb-6 flex items-center gap-3">
                                <span
                                    className={`inline-flex items-center rounded-full border px-3 py-1 text-xs font-semibold ${STATUS_BADGE[group.status]}`}
                                >
                                    {group.label}
                                </span>
                                <span className="text-xs text-[var(--muted-foreground)]">
                                    {group.items.length}
                                </span>
                            </div>

                            {/* Items */}
                            <ul className="space-y-3">
                                {group.items.map((item) => (
                                    <li
                                        key={item.title}
                                        className="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-4 transition-colors hover:border-[var(--border-active)]"
                                    >
                                        <div className="flex items-start gap-3">
                                            <div className="mt-1 shrink-0">
                                                <StatusDot
                                                    status={
                                                        STATUS_DOT[group.status]
                                                    }
                                                />
                                            </div>
                                            <div>
                                                <p className="text-sm font-medium text-[var(--foreground)]">
                                                    {item.title}
                                                </p>
                                                <p className="mt-1 text-xs text-[var(--muted-foreground)]">
                                                    {item.description}
                                                </p>
                                            </div>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
            </div>
        </LandingLayout>
    );
}
