import { AlertTriangle } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface ConfirmModalProps {
    title: string;
    description?: string;
    confirmText?: string;
    confirmLabel?: string;
    variant?: 'destructive' | 'default';
    trigger: React.ReactNode;
    onConfirm: () => void;
    onClose?: () => void;
    children?: React.ReactNode;
}

export function ConfirmModal({
    title,
    description,
    confirmText,
    confirmLabel,
    variant = 'destructive',
    trigger,
    onConfirm,
    onClose,
    children,
}: ConfirmModalProps) {
    const [open, setOpen] = useState<boolean>(false);
    const [inputValue, setInputValue] = useState<string>('');

    const isDestructive = variant === 'destructive';
    const isConfirmed = confirmText
        ? inputValue === confirmText
        : !isDestructive;

    const borderColor = isDestructive
        ? 'border-[var(--destructive)]'
        : 'border-[var(--warning)]';
    const iconColor = isDestructive
        ? 'text-[var(--destructive)]'
        : 'text-[var(--warning)]';
    const focusRing = isDestructive
        ? 'focus-visible:ring-[var(--destructive)]'
        : undefined;

    function handleOpenChange(next: boolean) {
        if (!next) {
            setInputValue('');
            onClose?.();
        }

        setOpen(next);
    }

    function handleConfirm() {
        onConfirm();
        setOpen(false);
        setInputValue('');
        onClose?.();
    }

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="overflow-hidden bg-[var(--surface)] p-0">
                <div className={`border-t-2 ${borderColor} p-6`}>
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <AlertTriangle size={16} className={iconColor} />
                            {title}
                        </DialogTitle>
                        {description && (
                            <DialogDescription className="mt-1 text-sm text-muted-foreground">
                                {description}
                            </DialogDescription>
                        )}
                    </DialogHeader>

                    {confirmText && (
                        <div className="mt-4 space-y-1.5">
                            <Label htmlFor="confirm-input">
                                Type{' '}
                                <span className="font-mono font-semibold">
                                    {confirmText}
                                </span>{' '}
                                to confirm
                            </Label>
                            <Input
                                id="confirm-input"
                                value={inputValue}
                                onChange={(e) => setInputValue(e.target.value)}
                                className={`border-[var(--border)] bg-[var(--surface)] font-mono text-sm${focusRing ? ` ${focusRing}` : ''}`}
                            />
                        </div>
                    )}

                    {children && (
                        <div className="mt-3 rounded-md border border-border p-3">
                            {children}
                        </div>
                    )}

                    <DialogFooter className="mt-5">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => handleOpenChange(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            variant={isDestructive ? 'destructive' : 'default'}
                            disabled={!isConfirmed}
                            onClick={handleConfirm}
                        >
                            {confirmLabel ?? 'Confirm'}
                        </Button>
                    </DialogFooter>
                </div>
            </DialogContent>
        </Dialog>
    );
}
