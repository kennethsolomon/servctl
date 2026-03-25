import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

import { ConfirmModal } from '../confirm-modal';

function renderModal(
    props: Partial<React.ComponentProps<typeof ConfirmModal>> = {},
) {
    const defaultProps = {
        title: 'Delete item',
        description: 'This action cannot be undone.',
        confirmLabel: 'Delete',
        variant: 'destructive' as const,
        trigger: <button>Open</button>,
        onConfirm: vi.fn(),
        ...props,
    };

    return {
        ...render(<ConfirmModal {...defaultProps} />),
        onConfirm: defaultProps.onConfirm,
    };
}

describe('ConfirmModal', () => {
    describe('rendering', () => {
        it('renders the trigger button', () => {
            renderModal();
            expect(
                screen.getByRole('button', { name: /open/i }),
            ).toBeInTheDocument();
        });

        it('shows modal content when trigger is clicked', () => {
            renderModal();
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            expect(screen.getByText('Delete item')).toBeInTheDocument();
            expect(
                screen.getByText('This action cannot be undone.'),
            ).toBeInTheDocument();
        });

        it('shows confirm and cancel buttons in the modal', () => {
            renderModal();
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            expect(
                screen.getByRole('button', { name: /delete/i }),
            ).toBeInTheDocument();
            expect(
                screen.getByRole('button', { name: /cancel/i }),
            ).toBeInTheDocument();
        });
    });

    describe('without confirmText (simple confirm)', () => {
        it('enables the confirm button immediately', () => {
            renderModal();
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            const confirmBtn = screen.getByRole('button', { name: /delete/i });
            expect(confirmBtn).not.toBeDisabled();
        });

        it('calls onConfirm when confirm button is clicked', () => {
            const { onConfirm } = renderModal();
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            fireEvent.click(screen.getByRole('button', { name: /delete/i }));
            expect(onConfirm).toHaveBeenCalledOnce();
        });

        it('does not show the type-to-confirm input', () => {
            renderModal();
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
        });
    });

    describe('with confirmText (type-to-confirm)', () => {
        it('shows the type-to-confirm input', () => {
            renderModal({ confirmText: 'example.com' });
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            expect(screen.getByRole('textbox')).toBeInTheDocument();
            expect(screen.getByText('example.com')).toBeInTheDocument();
        });

        it('disables confirm button until text matches', () => {
            renderModal({ confirmText: 'example.com' });
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            const confirmBtn = screen.getByRole('button', { name: /delete/i });
            expect(confirmBtn).toBeDisabled();
        });

        it('enables confirm button when text matches', () => {
            renderModal({ confirmText: 'example.com' });
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            fireEvent.change(screen.getByRole('textbox'), {
                target: { value: 'example.com' },
            });
            const confirmBtn = screen.getByRole('button', { name: /delete/i });
            expect(confirmBtn).not.toBeDisabled();
        });

        it('keeps confirm disabled when text partially matches', () => {
            renderModal({ confirmText: 'example.com' });
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            fireEvent.change(screen.getByRole('textbox'), {
                target: { value: 'example' },
            });
            const confirmBtn = screen.getByRole('button', { name: /delete/i });
            expect(confirmBtn).toBeDisabled();
        });

        it('calls onConfirm after typing correct text and clicking confirm', () => {
            const { onConfirm } = renderModal({ confirmText: 'example.com' });
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            fireEvent.change(screen.getByRole('textbox'), {
                target: { value: 'example.com' },
            });
            fireEvent.click(screen.getByRole('button', { name: /delete/i }));
            expect(onConfirm).toHaveBeenCalledOnce();
        });
    });

    describe('children content', () => {
        it('renders children inside the modal', () => {
            renderModal({
                children: <span>Extra content here</span>,
            });
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            expect(screen.getByText('Extra content here')).toBeInTheDocument();
        });
    });

    describe('close behavior', () => {
        it('calls onClose when cancel is clicked', () => {
            const onClose = vi.fn();
            renderModal({ onClose });
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            fireEvent.click(screen.getByRole('button', { name: /cancel/i }));
            expect(onClose).toHaveBeenCalledOnce();
        });
    });

    describe('variant styling', () => {
        it('uses destructive variant for the confirm button', () => {
            renderModal({ variant: 'destructive' });
            fireEvent.click(screen.getByRole('button', { name: /open/i }));
            const confirmBtn = screen.getByRole('button', { name: /delete/i });
            expect(confirmBtn.className).toMatch(/destructive/);
        });
    });
});
