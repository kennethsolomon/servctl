import { Bell, CheckCheck, XCircle, Server, Database } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { getCsrfToken } from '@/lib/utils';

type Notification = {
    id: string;
    type: string;
    title: string;
    message: string;
    data: Record<string, unknown>;
    read: boolean;
    created_at: string;
};

function formatTimeAgo(dateString: string): string {
    const date = new Date(dateString);
    const now = new Date();
    const seconds = Math.floor((now.getTime() - date.getTime()) / 1000);

    if (seconds < 60) {
        return 'just now';
    }

    const minutes = Math.floor(seconds / 60);

    if (minutes < 60) {
        return `${minutes}m ago`;
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 24) {
        return `${hours}h ago`;
    }

    const days = Math.floor(hours / 24);

    return `${days}d ago`;
}

function notificationIcon(type: string) {
    switch (type) {
        case 'deploy_failed':
            return <XCircle className="h-4 w-4 text-red-400" />;
        case 'server_offline':
            return <Server className="h-4 w-4 text-amber-400" />;
        case 'backup_completed':
            return <Database className="h-4 w-4 text-green-400" />;
        default:
            return <Bell className="h-4 w-4 text-muted-foreground" />;
    }
}

export function NotificationBell() {
    const [notifications, setNotifications] = useState<Notification[]>([]);
    const [unreadCount, setUnreadCount] = useState(0);
    const [open, setOpen] = useState(false);

    const fetchNotifications = useCallback(async () => {
        try {
            const res = await fetch('/notifications', {
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                credentials: 'same-origin',
            });

            if (res.ok) {
                const data = await res.json();
                setNotifications(data.notifications ?? []);
                setUnreadCount(data.unread_count ?? 0);
            }
        } catch {
            // silent
        }
    }, []);

    useEffect(() => {
        let mounted = true;

        async function poll() {
            if (!mounted) {
                return;
            }

            await fetchNotifications();
        }

        poll();

        const interval = setInterval(poll, 30000);

        return () => {
            mounted = false;
            clearInterval(interval);
        };
    }, [fetchNotifications]);

    async function markAsRead(id: string) {
        await fetch(`/notifications/${id}/read`, {
            method: 'POST',
            headers: {
                'X-XSRF-TOKEN': getCsrfToken(),
            },
            credentials: 'same-origin',
        });
        fetchNotifications();
    }

    async function markAllAsRead() {
        await fetch('/notifications/read-all', {
            method: 'POST',
            headers: {
                'X-XSRF-TOKEN': getCsrfToken(),
            },
            credentials: 'same-origin',
        });
        fetchNotifications();
    }

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className="relative h-8 w-8 p-0"
                >
                    <Bell className="h-4 w-4" />
                    {unreadCount > 0 && (
                        <span className="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold text-white">
                            {unreadCount > 9 ? '9+' : unreadCount}
                        </span>
                    )}
                </Button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-80 p-0">
                <div className="flex items-center justify-between border-b border-border px-4 py-2">
                    <span className="text-sm font-medium">Notifications</span>
                    {unreadCount > 0 && (
                        <button
                            onClick={markAllAsRead}
                            className="flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                        >
                            <CheckCheck className="h-3 w-3" />
                            Mark all read
                        </button>
                    )}
                </div>
                <div className="max-h-80 overflow-y-auto">
                    {notifications.length === 0 && (
                        <div className="py-8 text-center text-xs text-muted-foreground">
                            No notifications
                        </div>
                    )}
                    {notifications.map((n) => (
                        <button
                            key={n.id}
                            onClick={() => {
                                if (!n.read) {
                                    markAsRead(n.id);
                                }
                            }}
                            className={`flex w-full items-start gap-3 px-4 py-3 text-left transition-colors hover:bg-muted/50 ${!n.read ? 'bg-muted/20' : ''}`}
                        >
                            <div className="mt-0.5 shrink-0">
                                {notificationIcon(n.type)}
                            </div>
                            <div className="min-w-0 flex-1">
                                <div className="flex items-baseline justify-between gap-2">
                                    <span
                                        className={`text-xs font-medium ${!n.read ? 'text-foreground' : 'text-muted-foreground'}`}
                                    >
                                        {n.title}
                                    </span>
                                    {!n.read && (
                                        <span className="h-1.5 w-1.5 shrink-0 rounded-full bg-blue-500" />
                                    )}
                                </div>
                                <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">
                                    {n.message}
                                </p>
                                <span className="mt-1 text-[10px] text-muted-foreground/50">
                                    {formatTimeAgo(n.created_at)}
                                </span>
                            </div>
                        </button>
                    ))}
                </div>
            </PopoverContent>
        </Popover>
    );
}
