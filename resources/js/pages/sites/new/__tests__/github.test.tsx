import { render, screen, waitFor } from '@testing-library/react';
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
});
