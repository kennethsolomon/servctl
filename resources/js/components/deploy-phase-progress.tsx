import {
    GitBranch,
    Cpu,
    Package,
    Zap,
    Database,
    Server,
    HeartPulse,
} from 'lucide-react';

import { cn } from '@/lib/utils';

type PhaseStatus = 'waiting' | 'running' | 'done' | 'failed';

interface DeployPhaseProgressProps {
    currentPhase: string | null;
    phaseStatuses: Partial<Record<string, PhaseStatus>>;
}

const PHASES = [
    { key: 'clone', label: 'Clone Repository', icon: GitBranch },
    { key: 'runtimes', label: 'Detect Runtimes', icon: Cpu },
    { key: 'build', label: 'Build', icon: Package },
    { key: 'activate', label: 'Activate Release', icon: Zap },
    { key: 'migrate', label: 'Migrate Database', icon: Database },
    { key: 'services', label: 'Start Services', icon: Server },
    { key: 'health', label: 'Health Check', icon: HeartPulse },
] as const;

const iconColorMap: Record<PhaseStatus, string> = {
    waiting: 'text-muted-foreground',
    running: 'text-primary',
    done: 'text-green-500',
    failed: 'text-destructive',
};

const labelColorMap: Record<PhaseStatus, string> = {
    waiting: 'text-muted-foreground',
    running: 'text-foreground font-medium',
    done: 'text-green-500',
    failed: 'text-destructive',
};

export function DeployPhaseProgress({
    currentPhase,
    phaseStatuses,
}: DeployPhaseProgressProps) {
    return (
        <div className="flex flex-col gap-2">
            {PHASES.map((phase) => {
                const status: PhaseStatus =
                    phaseStatuses[phase.key] ??
                    (phase.key === currentPhase ? 'running' : 'waiting');

                const Icon = phase.icon;

                return (
                    <div
                        key={phase.key}
                        data-status={status}
                        className="flex items-center gap-3 rounded-md px-2 py-1.5"
                    >
                        <span
                            className={cn(
                                iconColorMap[status],
                                status === 'running' && 'animate-spin',
                            )}
                        >
                            <Icon className="h-4 w-4" />
                        </span>
                        <span className={cn('text-sm', labelColorMap[status])}>
                            {phase.label}
                        </span>
                    </div>
                );
            })}
        </div>
    );
}
