import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import GithubPage from '../github';

// Hoist mocks so they are available inside vi.mock factory functions
const { mockPost, mockSetData, mockUseForm, mockRouterVisit } = vi.hoisted(
    () => ({
        mockPost: vi.fn(),
        mockSetData: vi.fn(),
        mockUseForm: vi.fn(),
        mockRouterVisit: vi.fn(),
    }),
);

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    router: { visit: mockRouterVisit },
    useForm: mockUseForm,
}));

vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: React.ReactNode }) => (
        <div>{children}</div>
    ),
}));

vi.mock('@/routes/projects/sites', () => ({
    newMethod: { url: (id: number) => `/projects/${id}/sites/new` },
}));

vi.mock('@/routes/projects/sites/github', () => ({
    scan: { url: (id: number) => `/projects/${id}/sites/github/scan` },
}));

const project = { id: 1, name: 'Test Project' };
const servers = [{ id: 10, name: 'prod-server', ip: '1.2.3.4' }];
const sourceProvider = {
    id: 42,
    provider: 'github' as const,
    name: 'John Doe',
    nickname: 'johndoe',
};

function makeFormState(overrides: Record<string, unknown> = {}) {
    return {
        data: {
            server_id: '',
            source_provider_id: String(sourceProvider.id),
            repository: '',
            branch: '',
            domain: '',
        },
        setData: mockSetData,
        post: mockPost,
        processing: false,
        errors: {},
        ...overrides,
    };
}

beforeEach(() => {
    mockUseForm.mockReturnValue(makeFormState());
    vi.stubGlobal(
        'fetch',
        vi.fn().mockResolvedValue({
            ok: true,
            json: async () => [
                {
                    id: 1,
                    full_name: 'johndoe/my-repo',
                    clone_url: 'https://github.com/johndoe/my-repo.git',
                    default_branch: 'main',
                    private: false,
                },
            ],
        }),
    );
});

describe('GithubPage — no provider connected', () => {
    it('shows a connect GitHub account prompt when no providers', () => {
        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[]}
            />,
        );

        expect(
            screen.getByText(/connect.*github/i),
        ).toBeInTheDocument();
    });

    it('does not show repo picker when no providers', () => {
        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[]}
            />,
        );

        expect(
            screen.queryByText(/repository url/i),
        ).not.toBeInTheDocument();
    });

    it('does not fetch repos when no providers', () => {
        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[]}
            />,
        );

        expect(fetch).not.toHaveBeenCalled();
    });
});

describe('GithubPage — provider connected', () => {
    it('shows connected account indicator with nickname', async () => {
        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        await waitFor(() => {
            expect(screen.getByText(/@johndoe/i)).toBeInTheDocument();
        });
    });

    it('falls back to name when nickname is null', () => {
        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[{ ...sourceProvider, nickname: null }]}
            />,
        );

        expect(screen.getByText(/@John Doe/)).toBeInTheDocument();
    });

    it('shows Private badge for private repositories', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue({
                ok: true,
                json: async () => [
                    {
                        id: 2,
                        full_name: 'johndoe/private-repo',
                        clone_url: 'https://github.com/johndoe/private-repo.git',
                        default_branch: 'main',
                        private: true,
                    },
                ],
            }),
        );

        const user = userEvent.setup();

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        await waitFor(() => {
            expect(fetch).toHaveBeenCalled();
        });

        // Open combobox to see repo list
        const comboboxes = screen.getAllByRole('combobox');
        await user.click(comboboxes[comboboxes.length - 1]);

        await waitFor(() => {
            expect(screen.getByText('Private')).toBeInTheDocument();
        });
    });

    it('fetches repositories from API on mount', async () => {
        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        await waitFor(() => {
            expect(fetch).toHaveBeenCalledWith(
                expect.stringContaining('/source-providers/42/repositories'),
            );
        });
    });

    it('shows repo selection UI when providers are connected', () => {
        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        // Should show a repo selection element (combobox or similar)
        expect(
            screen.getByText(/select.*repo|repository/i),
        ).toBeInTheDocument();
    });

    it('submit button is disabled when no repository is selected', () => {
        mockUseForm.mockReturnValue(
            makeFormState({ data: { ...makeFormState().data, repository: '' } }),
        );

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        const submitButton = screen.getByRole('button', {
            name: /scan.*continue/i,
        });
        expect(submitButton).toBeDisabled();
    });

    it('submit button is enabled when all required fields are filled', () => {
        mockUseForm.mockReturnValue(
            makeFormState({
                data: {
                    server_id: '10',
                    source_provider_id: String(sourceProvider.id),
                    repository: 'johndoe/my-repo',
                    branch: 'main',
                    domain: '',
                },
            }),
        );

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        const submitButton = screen.getByRole('button', {
            name: /scan.*continue/i,
        });
        expect(submitButton).not.toBeDisabled();
    });

    it('calls post when form is submitted', async () => {
        const user = userEvent.setup();
        mockUseForm.mockReturnValue(
            makeFormState({
                data: {
                    server_id: '10',
                    source_provider_id: String(sourceProvider.id),
                    repository: 'johndoe/my-repo',
                    branch: 'main',
                    domain: '',
                },
            }),
        );

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        const submitButton = screen.getByRole('button', {
            name: /scan.*continue/i,
        });
        await user.click(submitButton);

        expect(mockPost).toHaveBeenCalledWith(
            expect.stringContaining('/github/scan'),
        );
    });

    it('calls router.visit when back button is clicked', async () => {
        const user = userEvent.setup();

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        const backButton = screen.getByRole('button', { name: /^back$/i });
        await user.click(backButton);

        expect(mockRouterVisit).toHaveBeenCalledWith(
            expect.stringContaining('/sites/new'),
        );
    });

    it('calls setData when domain input changes', async () => {
        const user = userEvent.setup();

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        const domainInput = screen.getByPlaceholderText('myapp.com');
        await user.type(domainInput, 'test.com');

        expect(mockSetData).toHaveBeenCalledWith(
            'domain',
            expect.any(String),
        );
    });

    it('shows error state when repository fetch fails', async () => {
        const user = userEvent.setup();
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue({ ok: false }),
        );

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        // Wait for fetch to fail
        await waitFor(() => {
            expect(fetch).toHaveBeenCalled();
        });

        // Open the popover to reveal the error message inside the command list
        const comboboxes = screen.getAllByRole('combobox');
        const repoTrigger = comboboxes[comboboxes.length - 1];
        await user.click(repoTrigger);

        await waitFor(() => {
            expect(
                screen.getByText(/failed to load repositories/i),
            ).toBeInTheDocument();
        });
    });

    it('opens combobox and calls setData on repo selection and fetches branches', async () => {
        const user = userEvent.setup();

        vi.stubGlobal(
            'fetch',
            vi.fn()
                .mockResolvedValueOnce({
                    ok: true,
                    json: async () => [
                        {
                            id: 1,
                            full_name: 'johndoe/my-repo',
                            clone_url: 'https://github.com/johndoe/my-repo.git',
                            default_branch: 'main',
                            private: false,
                        },
                    ],
                })
                .mockResolvedValueOnce({
                    ok: true,
                    json: async () => [{ name: 'main' }, { name: 'develop' }],
                }),
        );

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        // Wait for repos to load
        await waitFor(() => {
            expect(fetch).toHaveBeenCalledWith(
                expect.stringContaining('/repositories'),
            );
        });

        // Open the repo popover (last combobox in DOM — server Select is first)
        const comboboxes = screen.getAllByRole('combobox');
        const repoTrigger = comboboxes[comboboxes.length - 1];
        await user.click(repoTrigger);

        // Select a repo from the command list
        const repoItem = await screen.findByText('johndoe/my-repo');
        await user.click(repoItem);

        expect(mockSetData).toHaveBeenCalledWith(
            'repository',
            'johndoe/my-repo',
        );

        // Verify branches were fetched and default branch was set
        await waitFor(() => {
            expect(fetch).toHaveBeenCalledWith(
                expect.stringContaining(
                    '/repos/johndoe/my-repo/branches',
                ),
            );
        });

        await waitFor(() => {
            expect(mockSetData).toHaveBeenCalledWith('branch', 'main');
        });
    });

    it('handles branch fetch error gracefully', async () => {
        const user = userEvent.setup();

        vi.stubGlobal(
            'fetch',
            vi.fn()
                .mockResolvedValueOnce({
                    ok: true,
                    json: async () => [
                        {
                            id: 1,
                            full_name: 'johndoe/my-repo',
                            clone_url: 'https://github.com/johndoe/my-repo.git',
                            default_branch: 'main',
                            private: false,
                        },
                    ],
                })
                .mockResolvedValueOnce({ ok: false }),
        );

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        await waitFor(() => {
            expect(fetch).toHaveBeenCalledWith(
                expect.stringContaining('/repositories'),
            );
        });

        const comboboxes = screen.getAllByRole('combobox');
        await user.click(comboboxes[comboboxes.length - 1]);

        const repoItem = await screen.findByText('johndoe/my-repo');
        await user.click(repoItem);

        // Wait for branch fetch to fail — component should not crash
        await waitFor(() => {
            expect(fetch).toHaveBeenCalledWith(
                expect.stringContaining('/branches'),
            );
        });

        // After catch runs, the branch selector should still be present (selectedRepo is set)
        await waitFor(() => {
            expect(screen.getByText('johndoe/my-repo')).toBeInTheDocument();
        });
    });

    it('calls setData when server select value changes', async () => {
        const user = userEvent.setup();

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        // Open the server Select (first combobox)
        const comboboxes = screen.getAllByRole('combobox');
        await user.click(comboboxes[0]);

        // Select the server option
        const option = await screen.findByRole('option', {
            name: /prod-server/i,
        });
        await user.click(option);

        expect(mockSetData).toHaveBeenCalledWith('server_id', '10');
    });

    it('calls setData when branch select value changes', async () => {
        const user = userEvent.setup();

        vi.stubGlobal(
            'fetch',
            vi.fn()
                .mockResolvedValueOnce({
                    ok: true,
                    json: async () => [
                        {
                            id: 1,
                            full_name: 'johndoe/my-repo',
                            clone_url: 'https://github.com/johndoe/my-repo.git',
                            default_branch: 'main',
                            private: false,
                        },
                    ],
                })
                .mockResolvedValueOnce({
                    ok: true,
                    json: async () => [{ name: 'main' }, { name: 'develop' }],
                }),
        );

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[sourceProvider]}
            />,
        );

        await waitFor(() => {
            expect(fetch).toHaveBeenCalledWith(
                expect.stringContaining('/repositories'),
            );
        });

        // Select a repo to make branch Select appear
        const comboboxes = screen.getAllByRole('combobox');
        await user.click(comboboxes[comboboxes.length - 1]);
        const repoItem = await screen.findByText('johndoe/my-repo');
        await user.click(repoItem);

        // Wait for branches to load and default branch to be set
        await waitFor(() => {
            expect(mockSetData).toHaveBeenCalledWith('branch', 'main');
        });

        // Now interact with the branch Select (it should now be visible)
        // Re-query comboboxes since branch Select appeared
        const allComboboxes = screen.getAllByRole('combobox');

        // branch Select is the last one (after server + repo comboboxes)
        const branchCombobox = allComboboxes[allComboboxes.length - 1];
        await user.click(branchCombobox);

        const branchOption = await screen.findByRole('option', {
            name: 'develop',
        });
        await user.click(branchOption);

        expect(mockSetData).toHaveBeenCalledWith('branch', 'develop');
    });
});

describe('GithubPage — no provider, navigation', () => {
    it('calls router.visit when "Use a template instead" is clicked', async () => {
        const user = userEvent.setup();

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[]}
            />,
        );

        const btn = screen.getByRole('button', {
            name: /use a template instead/i,
        });
        await user.click(btn);

        expect(mockRouterVisit).toHaveBeenCalledWith(
            expect.stringContaining('/sites/new'),
        );
    });

    it('calls router.visit when "Upload ZIP instead" is clicked', async () => {
        const user = userEvent.setup();

        render(
            <GithubPage
                project={project}
                servers={servers}
                sourceProviders={[]}
            />,
        );

        const btn = screen.getByRole('button', {
            name: /upload zip instead/i,
        });
        await user.click(btn);

        expect(mockRouterVisit).toHaveBeenCalledWith(
            expect.stringContaining('/sites/new'),
        );
    });
});
