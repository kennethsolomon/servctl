import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import { DeployResultCard } from '../deploy-result-card';

describe('DeployResultCard', () => {
    describe('success variant', () => {
        const successProps = {
            status: 'success' as const,
            siteUrl: 'https://myapp.com',
            commitHash: 'abc1234def567',
            duration: 42,
            healthStatus: 'healthy' as const,
        };

        it('renders a success message', () => {
            render(<DeployResultCard {...successProps} />);
            expect(screen.getByText(/successful/i)).toBeInTheDocument();
        });

        it('renders the site URL as a clickable link', () => {
            render(<DeployResultCard {...successProps} />);
            const link = screen.getByRole('link', { name: /myapp\.com/i });
            expect(link).toHaveAttribute('href', 'https://myapp.com');
        });

        it('renders only the first 7 characters of the commit hash', () => {
            render(<DeployResultCard {...successProps} />);
            expect(screen.getByText('abc1234')).toBeInTheDocument();
        });

        it('does not render the full commit hash', () => {
            render(<DeployResultCard {...successProps} />);
            expect(screen.queryByText('abc1234def567')).not.toBeInTheDocument();
        });

        it('renders the deployment duration in seconds', () => {
            render(<DeployResultCard {...successProps} />);
            expect(screen.getByText(/42s/i)).toBeInTheDocument();
        });

        it('renders healthy status indicator', () => {
            render(<DeployResultCard {...successProps} />);
            expect(screen.getByText(/healthy/i)).toBeInTheDocument();
        });

        it('renders site URL link with target blank', () => {
            render(<DeployResultCard {...successProps} />);
            const link = screen.getByRole('link', { name: /myapp\.com/i });
            expect(link).toHaveAttribute('target', '_blank');
        });
    });

    describe('failed variant', () => {
        const failedProps = {
            status: 'failed' as const,
            siteUrl: 'https://myapp.com',
            commitHash: 'abc1234def567',
            duration: 15,
            healthStatus: null,
        };

        it('renders a failed message', () => {
            render(<DeployResultCard {...failedProps} />);
            expect(screen.getByText(/failed/i)).toBeInTheDocument();
        });

        it('does not render a visit site link on failure', () => {
            render(<DeployResultCard {...failedProps} />);
            expect(screen.queryByRole('link')).not.toBeInTheDocument();
        });

        it('renders the duration even on failure', () => {
            render(<DeployResultCard {...failedProps} />);
            expect(screen.getByText(/15s/i)).toBeInTheDocument();
        });

        it('renders the short commit hash even on failure', () => {
            render(<DeployResultCard {...failedProps} />);
            expect(screen.getByText('abc1234')).toBeInTheDocument();
        });
    });

    describe('isSafeUrl guard', () => {
        it('does not render link when siteUrl is unsafe', () => {
            render(
                <DeployResultCard
                    status="success"
                    siteUrl="javascript:alert(1)"
                    commitHash="abc1234"
                    duration={10}
                    healthStatus="healthy"
                />,
            );
            expect(screen.queryByRole('link')).not.toBeInTheDocument();
        });

        it('renders success message even when siteUrl is unsafe', () => {
            render(
                <DeployResultCard
                    status="success"
                    siteUrl="javascript:alert(1)"
                    commitHash="abc1234"
                    duration={10}
                    healthStatus="healthy"
                />,
            );
            expect(screen.getByText(/successful/i)).toBeInTheDocument();
        });
    });

    describe('success with no health status', () => {
        it('does not render health status when healthStatus is null', () => {
            render(
                <DeployResultCard
                    status="success"
                    siteUrl="https://myapp.com"
                    commitHash="abc1234"
                    duration={10}
                    healthStatus={null}
                />,
            );
            expect(screen.queryByText(/healthy/i)).not.toBeInTheDocument();
        });
    });

    describe('edge cases', () => {
        it('handles null commit hash gracefully', () => {
            render(
                <DeployResultCard
                    status="success"
                    siteUrl="https://myapp.com"
                    commitHash={null}
                    duration={10}
                    healthStatus="healthy"
                />,
            );
            expect(screen.getByText(/successful/i)).toBeInTheDocument();
        });

        it('handles zero duration', () => {
            render(
                <DeployResultCard
                    status="success"
                    siteUrl="https://myapp.com"
                    commitHash="abc1234"
                    duration={0}
                    healthStatus="healthy"
                />,
            );
            expect(screen.getByText(/0s/i)).toBeInTheDocument();
        });
    });
});
