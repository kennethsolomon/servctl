import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}

export function isSafeUrl(url: string): boolean {
    return url.startsWith('https://') || url.startsWith('http://');
}

export function getCsrfToken(): string {
    const row = document.cookie
        .split('; ')
        .find((r) => r.startsWith('XSRF-TOKEN='));

    if (!row) {
        return '';
    }

    return decodeURIComponent(row.split('=').slice(1).join('='));
}
