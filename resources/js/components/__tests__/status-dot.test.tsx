import { render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { StatusDot } from '../status-dot';

describe('StatusDot', () => {
    describe('rendering', () => {
        it('renders without crashing for every status value', () => {
            const statuses = [
                'active',
                'online',
                'pending',
                'provisioning',
                'failed',
                'offline',
                'inactive',
            ] as const;

            for (const status of statuses) {
                const { unmount } = render(<StatusDot status={status} />);
                unmount();
            }
        });

        it('renders the inner dot element', () => {
            const { container } = render(<StatusDot status="active" />);
            // inner dot: small rounded-full element
            const dots = container.querySelectorAll('.rounded-full');
            expect(dots.length).toBeGreaterThanOrEqual(1);
        });

        it('renders the outer pulse ring for active status', () => {
            const { container } = render(<StatusDot status="active" />);
            // outer ring uses animate class
            const animatedEl = container.querySelector('[class*="animate"]');
            expect(animatedEl).toBeInTheDocument();
        });

        it('renders the outer pulse ring for online status', () => {
            const { container } = render(<StatusDot status="online" />);
            const animatedEl = container.querySelector('[class*="animate"]');
            expect(animatedEl).toBeInTheDocument();
        });

        it('does not render the pulse ring for inactive status', () => {
            const { container } = render(<StatusDot status="inactive" />);
            const animatedEl = container.querySelector('[class*="animate"]');
            expect(animatedEl).not.toBeInTheDocument();
        });

        it('does not render the pulse ring for failed status', () => {
            const { container } = render(<StatusDot status="failed" />);
            const animatedEl = container.querySelector('[class*="animate"]');
            expect(animatedEl).not.toBeInTheDocument();
        });

        it('does not render the pulse ring for offline status', () => {
            const { container } = render(<StatusDot status="offline" />);
            const animatedEl = container.querySelector('[class*="animate"]');
            expect(animatedEl).not.toBeInTheDocument();
        });

        it('does not render the pulse ring for pending status', () => {
            const { container } = render(<StatusDot status="pending" />);
            const animatedEl = container.querySelector('[class*="animate"]');
            expect(animatedEl).not.toBeInTheDocument();
        });
    });

    describe('accessible label', () => {
        it('renders an aria-label or title reflecting the status', () => {
            const { container } = render(<StatusDot status="active" />);
            const el = container.firstElementChild;
            const label =
                el?.getAttribute('aria-label') ?? el?.getAttribute('title');
            expect(label).toBeTruthy();
        });

        it('aria-label matches the status value', () => {
            const { container } = render(<StatusDot status="offline" />);
            const el = container.firstElementChild;
            const label =
                el?.getAttribute('aria-label') ??
                el?.getAttribute('title') ??
                '';
            expect(label.toLowerCase()).toContain('offline');
        });
    });
});
