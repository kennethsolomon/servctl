import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { DeployPhaseProgress } from '../deploy-phase-progress';

describe('DeployPhaseProgress', () => {
    describe('rendering all 7 phases', () => {
        it('renders the Clone phase label', () => {
            render(
                <DeployPhaseProgress currentPhase={null} phaseStatuses={{}} />,
            );
            expect(screen.getByText(/clone/i)).toBeInTheDocument();
        });

        it('renders the Runtimes phase label', () => {
            render(
                <DeployPhaseProgress currentPhase={null} phaseStatuses={{}} />,
            );
            expect(screen.getByText(/runtime/i)).toBeInTheDocument();
        });

        it('renders the Build phase label', () => {
            render(
                <DeployPhaseProgress currentPhase={null} phaseStatuses={{}} />,
            );
            expect(screen.getByText(/build/i)).toBeInTheDocument();
        });

        it('renders the Activate phase label', () => {
            render(
                <DeployPhaseProgress currentPhase={null} phaseStatuses={{}} />,
            );
            expect(screen.getByText(/activat/i)).toBeInTheDocument();
        });

        it('renders the Migrate phase label', () => {
            render(
                <DeployPhaseProgress currentPhase={null} phaseStatuses={{}} />,
            );
            expect(screen.getByText(/migrat/i)).toBeInTheDocument();
        });

        it('renders the Services phase label', () => {
            render(
                <DeployPhaseProgress currentPhase={null} phaseStatuses={{}} />,
            );
            expect(screen.getByText(/service/i)).toBeInTheDocument();
        });

        it('renders the Health Check phase label', () => {
            render(
                <DeployPhaseProgress currentPhase={null} phaseStatuses={{}} />,
            );
            expect(screen.getByText(/health/i)).toBeInTheDocument();
        });
    });

    describe('phase status display', () => {
        it('shows waiting status for all phases when no current phase and no statuses', () => {
            const { container } = render(
                <DeployPhaseProgress currentPhase={null} phaseStatuses={{}} />,
            );
            const waitingEls = container.querySelectorAll(
                '[data-status="waiting"]',
            );
            expect(waitingEls.length).toBe(7);
        });

        it('shows running status for the current phase', () => {
            const { container } = render(
                <DeployPhaseProgress currentPhase="build" phaseStatuses={{}} />,
            );
            const runningEl = container.querySelector(
                '[data-status="running"]',
            );
            expect(runningEl).toBeInTheDocument();
        });

        it('shows done status for completed phases', () => {
            const { container } = render(
                <DeployPhaseProgress
                    currentPhase="build"
                    phaseStatuses={{ clone: 'done', runtimes: 'done' }}
                />,
            );
            const doneEls = container.querySelectorAll('[data-status="done"]');
            expect(doneEls.length).toBe(2);
        });

        it('shows failed status for a failed phase', () => {
            const { container } = render(
                <DeployPhaseProgress
                    currentPhase={null}
                    phaseStatuses={{ clone: 'done', runtimes: 'failed' }}
                />,
            );
            const failedEl = container.querySelector('[data-status="failed"]');
            expect(failedEl).toBeInTheDocument();
        });

        it('phases after a failed phase remain waiting', () => {
            const { container } = render(
                <DeployPhaseProgress
                    currentPhase={null}
                    phaseStatuses={{ clone: 'failed' }}
                />,
            );
            const waitingEls = container.querySelectorAll(
                '[data-status="waiting"]',
            );
            expect(waitingEls.length).toBe(6);
        });
    });

    describe('animation', () => {
        it('applies animation class to the running phase icon', () => {
            const { container } = render(
                <DeployPhaseProgress
                    currentPhase="migrate"
                    phaseStatuses={{}}
                />,
            );
            const animatedEl = container.querySelector('[class*="animate"]');
            expect(animatedEl).toBeInTheDocument();
        });

        it('does not apply animation when no phase is running', () => {
            const { container } = render(
                <DeployPhaseProgress currentPhase={null} phaseStatuses={{}} />,
            );
            const animatedEl = container.querySelector('[class*="animate"]');
            expect(animatedEl).not.toBeInTheDocument();
        });

        it('does not apply animation to completed phases', () => {
            const { container } = render(
                <DeployPhaseProgress
                    currentPhase="build"
                    phaseStatuses={{ clone: 'done', runtimes: 'done' }}
                />,
            );
            // Only the current phase (build) should animate — done phases should not
            const animatedEls =
                container.querySelectorAll('[class*="animate"]');
            expect(animatedEls.length).toBe(1);
        });
    });
});
