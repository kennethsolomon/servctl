import { usePage } from '@inertiajs/react';
import { CheckCircle, Info, X, XCircle, AlertTriangle } from 'lucide-react';
import { useEffect, useState } from 'react';

type ToastVariant = 'success' | 'error' | 'warning' | 'info';

type ToastItem = {
    id: number;
    message: string;
    variant: ToastVariant;
};

const variantStyles: Record<
    ToastVariant,
    { bg: string; icon: typeof CheckCircle }
> = {
    success: {
        bg: 'border-green-500/30 bg-green-500/10 text-green-700 dark:text-green-400',
        icon: CheckCircle,
    },
    error: {
        bg: 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400',
        icon: XCircle,
    },
    warning: {
        bg: 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-400',
        icon: AlertTriangle,
    },
    info: {
        bg: 'border-blue-500/30 bg-blue-500/10 text-blue-700 dark:text-blue-400',
        icon: Info,
    },
};

let toastId = 0;

export function Toaster() {
    const { flash } = usePage<{ flash: { message?: string } }>().props;
    const [toasts, setToasts] = useState<ToastItem[]>([]);

    useEffect(() => {
        if (flash?.message) {
            const id = ++toastId;
            const variant: ToastVariant =
                flash.message.toLowerCase().includes('error') ||
                flash.message.toLowerCase().includes('failed')
                    ? 'error'
                    : flash.message.toLowerCase().includes('warning')
                      ? 'warning'
                      : 'success';

            setToasts((prev) => [
                ...prev,
                { id, message: flash.message!, variant },
            ]);

            setTimeout(() => {
                setToasts((prev) => prev.filter((t) => t.id !== id));
            }, 5000);
        }
    }, [flash?.message]);

    const dismiss = (id: number) => {
        setToasts((prev) => prev.filter((t) => t.id !== id));
    };

    if (toasts.length === 0) {
        return null;
    }

    return (
        <div className="fixed right-4 bottom-4 z-50 flex flex-col gap-2">
            {toasts.map((toast) => {
                const style = variantStyles[toast.variant];
                const Icon = style.icon;

                return (
                    <div
                        key={toast.id}
                        className={`flex animate-in items-center gap-2 rounded-md border px-4 py-3 text-sm shadow-lg slide-in-from-bottom-2 ${style.bg}`}
                    >
                        <Icon className="h-4 w-4 shrink-0" />
                        <span className="flex-1">{toast.message}</span>
                        <button
                            onClick={() => dismiss(toast.id)}
                            className="shrink-0 opacity-60 hover:opacity-100"
                        >
                            <X className="h-3.5 w-3.5" />
                        </button>
                    </div>
                );
            })}
        </div>
    );
}
