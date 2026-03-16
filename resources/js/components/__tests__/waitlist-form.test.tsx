import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { WaitlistForm } from '../waitlist-form';

// vi.mock is hoisted — declare mocks with vi.hoisted() so they're available in the factory
const { mockPost, mockSetData, mockUseForm } = vi.hoisted(() => ({
    mockPost: vi.fn(),
    mockSetData: vi.fn(),
    mockUseForm: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    useForm: mockUseForm,
}));

// Mock wayfinder route helper
vi.mock('@/wayfinder', () => ({
    route: () => '/waitlist',
}));

function defaultFormState(overrides: Record<string, unknown> = {}) {
    return {
        data: { email: '' },
        setData: mockSetData,
        post: mockPost,
        processing: false,
        errors: {},
        wasSuccessful: false,
        ...overrides,
    };
}

beforeEach(() => {
    mockUseForm.mockReturnValue(defaultFormState());
});

describe('WaitlistForm', () => {
    describe('rendering', () => {
        it('renders an email input', () => {
            render(<WaitlistForm />);
            expect(
                screen.getByRole('textbox', { name: /email/i }),
            ).toBeInTheDocument();
        });

        it('renders the submit button with default label', () => {
            render(<WaitlistForm />);
            expect(
                screen.getByRole('button', { name: /request early access/i }),
            ).toBeInTheDocument();
        });

        it('renders a custom submit label when provided', () => {
            render(<WaitlistForm submitLabel="Get Early Access" />);
            expect(
                screen.getByRole('button', { name: /get early access/i }),
            ).toBeInTheDocument();
        });

        it('does not show success message initially', () => {
            render(<WaitlistForm />);
            expect(
                screen.queryByText(/you're on the list/i),
            ).not.toBeInTheDocument();
        });
    });

    describe('success state', () => {
        it('shows success message when wasSuccessful is true', () => {
            mockUseForm.mockReturnValue(
                defaultFormState({ wasSuccessful: true }),
            );

            render(<WaitlistForm />);
            expect(screen.getByText(/you're on the list/i)).toBeInTheDocument();
        });

        it('hides the form when wasSuccessful is true', () => {
            mockUseForm.mockReturnValue(
                defaultFormState({ wasSuccessful: true }),
            );

            render(<WaitlistForm />);
            expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
        });
    });

    describe('form interactions', () => {
        it('calls setData when email input changes', () => {
            render(<WaitlistForm />);
            const input = screen.getByRole('textbox', { name: /email/i });

            fireEvent.change(input, { target: { value: 'test@example.com' } });

            expect(mockSetData).toHaveBeenCalledWith(
                'email',
                'test@example.com',
            );
        });

        it('calls post on form submit', async () => {
            render(<WaitlistForm />);
            const form = screen.getByRole('form');

            fireEvent.submit(form);

            await waitFor(() => {
                expect(mockPost).toHaveBeenCalled();
            });
        });

        it('disables the submit button while processing', () => {
            mockUseForm.mockReturnValue(defaultFormState({ processing: true }));

            render(<WaitlistForm />);
            const button = screen.getByRole('button');
            expect(button).toBeDisabled();
        });
    });

    describe('error state', () => {
        it('shows email validation error when present', () => {
            mockUseForm.mockReturnValue(
                defaultFormState({
                    errors: { email: 'The email has already been taken.' },
                }),
            );

            render(<WaitlistForm />);
            expect(screen.getByText(/already been taken/i)).toBeInTheDocument();
        });
    });
});
