import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import ServerShow from '../show';

const { mockRouterPost, mockRouterVisit, mockRouterDelete, mockUsePage } =
    vi.hoisted(() => ({
        mockRouterPost: vi.fn(),
        mockRouterVisit: vi.fn(),
        mockRouterDelete: vi.fn(),
        mockUsePage: vi.fn(),
    }));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    router: {
        post: mockRouterPost,
        visit: mockRouterVisit,
        delete: mockRouterDelete,
        reload: vi.fn(),
    },
    usePage: mockUsePage,
}));

vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: React.ReactNode }) => (
        <div>{children}</div>
    ),
}));

vi.mock('laravel-echo', () => ({
    default: class {
        private() {
            return {
                listen: vi.fn().mockReturnThis(),
                stopListening: vi.fn(),
            };
        }
        leave() {}
        disconnect() {}
    },
}));

vi.mock('pusher-js', () => ({
    default: vi.fn(),
}));

function makeServer(overrides: Record<string, unknown> = {}) {
    return {
        id: 1,
        name: 'test-server',
        ip: '10.0.0.1',
        ssh_port: 22,
        ssh_user: 'root',
        status: 'active',
        bootstrap_log: null,
        os: 'Ubuntu 24.04',
        cpu: 2,
        ram: 2048,
        disk: 50,
        provider: null,
        region: null,
        cpu_usage: 25,
        ram_usage: 40,
        disk_usage: 30,
        uptime: '5 days',
        sites: [],
        services: [],
        ssh_key: null,
        ...overrides,
    };
}

beforeEach(() => {
    mockUsePage.mockReturnValue({
        props: { flash: { message: null } },
    });
});

afterEach(() => {
    vi.restoreAllMocks();
});

describe('ServerShow', () => {
    describe('reboot button', () => {
        it('renders the reboot button for active servers', () => {
            render(<ServerShow server={makeServer({ status: 'active' })} />);

            expect(
                screen.getByRole('button', { name: /reboot/i }),
            ).toBeInTheDocument();
        });

        it('disables the reboot button when server is offline', () => {
            render(<ServerShow server={makeServer({ status: 'offline' })} />);

            expect(
                screen.getByRole('button', { name: /reboot/i }),
            ).toBeDisabled();
        });

        it('shows confirmation modal when reboot is clicked', async () => {
            const user = userEvent.setup();
            render(<ServerShow server={makeServer({ status: 'active' })} />);

            await user.click(screen.getByRole('button', { name: /reboot/i }));

            expect(
                screen.getByText(/this will immediately reboot the server/i),
            ).toBeInTheDocument();
        });
    });

    describe('terminal button', () => {
        it('disables the terminal button when server is offline', () => {
            render(<ServerShow server={makeServer({ status: 'offline' })} />);

            expect(
                screen.getByRole('button', { name: /terminal/i }),
            ).toBeDisabled();
        });

        it('enables the terminal button when server is active', () => {
            render(<ServerShow server={makeServer({ status: 'active' })} />);

            expect(
                screen.getByRole('button', { name: /terminal/i }),
            ).not.toBeDisabled();
        });
    });

    describe('offline banner', () => {
        it('shows offline banner when server is offline', () => {
            render(<ServerShow server={makeServer({ status: 'offline' })} />);

            expect(screen.getByText(/server is offline/i)).toBeInTheDocument();
        });

        it('does not show offline banner when server is active', () => {
            render(<ServerShow server={makeServer({ status: 'active' })} />);

            expect(
                screen.queryByText(/server is offline/i),
            ).not.toBeInTheDocument();
        });
    });

    describe('sites list offline status', () => {
        it('shows site status dots as offline when server is offline', () => {
            const server = makeServer({
                status: 'offline',
                sites: [
                    { id: 1, domain: 'example.com', status: 'active' },
                    { id: 2, domain: 'test.com', status: 'active' },
                ],
            });

            render(<ServerShow server={server} />);

            // Sites should show as offline despite having active status in data
            const offlineDots = screen.getAllByRole('img', {
                name: /status: offline/i,
            });
            // 1 server dot + 2 site dots = 3 total offline dots
            expect(offlineDots.length).toBeGreaterThanOrEqual(3);
        });
    });

    describe('refresh services button', () => {
        it('keeps refresh services enabled when server is offline', () => {
            render(<ServerShow server={makeServer({ status: 'offline' })} />);

            expect(
                screen.getByRole('button', { name: /refresh/i }),
            ).not.toBeDisabled();
        });
    });

    describe('delete button', () => {
        it('keeps remove enabled when BYOV server is offline', () => {
            render(
                <ServerShow
                    server={makeServer({ status: 'offline', provider: null })}
                />,
            );

            expect(
                screen.getByRole('button', { name: /remove/i }),
            ).not.toBeDisabled();
        });

        it('shows Destroy for provider servers', () => {
            render(
                <ServerShow
                    server={makeServer({
                        status: 'active',
                        provider: 'digitalocean',
                    })}
                />,
            );

            expect(
                screen.getByRole('button', { name: /destroy/i }),
            ).toBeInTheDocument();
        });

        it('shows Remove for BYOV servers', () => {
            render(
                <ServerShow
                    server={makeServer({ status: 'active', provider: null })}
                />,
            );

            expect(
                screen.getByRole('button', { name: /remove/i }),
            ).toBeInTheDocument();
        });

        it('disables destroy button when server is deleting', () => {
            render(
                <ServerShow
                    server={makeServer({
                        status: 'deleting',
                        provider: 'digitalocean',
                    })}
                />,
            );

            expect(
                screen.getByRole('button', { name: /destroy/i }),
            ).toBeDisabled();
        });
    });

    describe('deleting banner', () => {
        it('shows deleting banner when server status is deleting', () => {
            render(
                <ServerShow
                    server={makeServer({
                        status: 'deleting',
                        provider: 'digitalocean',
                    })}
                />,
            );

            expect(
                screen.getByText(/server is being destroyed/i),
            ).toBeInTheDocument();
        });
    });

    describe('destroy_failed banner', () => {
        it('shows destroy failed banner with retry button', () => {
            render(
                <ServerShow
                    server={makeServer({
                        status: 'destroy_failed',
                        provider: 'digitalocean',
                    })}
                />,
            );

            expect(
                screen.getByText(/server destruction failed/i),
            ).toBeInTheDocument();
            expect(
                screen.getByRole('button', { name: /retry/i }),
            ).toBeInTheDocument();
        });
    });
});
