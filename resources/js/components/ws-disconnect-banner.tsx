import { WifiOff } from 'lucide-react';

export function WsDisconnectBanner({
    disconnected,
}: {
    disconnected: boolean;
}) {
    if (!disconnected) {
        return null;
    }

    return (
        <div className="flex items-center gap-2 rounded-md border border-amber-500/30 bg-amber-500/10 px-4 py-2 text-sm text-amber-400">
            <WifiOff className="h-4 w-4 shrink-0" />
            <span>
                Real-time updates disconnected — refreshing automatically
            </span>
        </div>
    );
}
