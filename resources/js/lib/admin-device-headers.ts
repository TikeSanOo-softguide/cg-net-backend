import { http } from '@inertiajs/react';

const storageKey = 'cg-admin-device-id';

function createDeviceId(): string {
    const bytes = new Uint8Array(16);
    const cryptoApi = globalThis.crypto;

    if (cryptoApi && typeof cryptoApi.getRandomValues === 'function') {
        cryptoApi.getRandomValues(bytes);

        return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    }

    return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}-${Math.random().toString(36).slice(2)}`;
}

function deviceId(): string {
    try {
        const existing = localStorage.getItem(storageKey)?.trim() ?? '';
        if (/^[A-Za-z0-9-]{8,64}$/.test(existing)) {
            return existing;
        }
    } catch {
        // Continue with an in-memory ID when browser storage is unavailable.
    }

    const created = createDeviceId();

    try {
        localStorage.setItem(storageKey, created);
    } catch {
        // Keep the generated ID for this page load when browser storage is unavailable.
    }

    return created;
}

function deviceHeaders(): Record<string, string> {
    return {
        'X-Device-Id': deviceId(),
        'X-Device-Name': 'Web',
        'X-Platform': 'web',
    };
}

function sameOrigin(url: string): boolean {
    return url.startsWith('/') || url.startsWith(window.location.origin);
}

export function installAdminDeviceHeaders(): void {
    const headers = deviceHeaders();

    http.onRequest((config) => {
        config.headers = {
            ...headers,
            ...config.headers,
        };

        return config;
    });

    const originalFetch = window.fetch.bind(window);

    window.fetch = (input, init) => {
        const url = typeof input === 'string' ? input : input instanceof URL ? input.toString() : input.url;

        if (!sameOrigin(url)) {
            return originalFetch(input, init);
        }

        const nextHeaders = new Headers(init?.headers);
        Object.entries(headers).forEach(([key, value]) => {
            if (!nextHeaders.has(key)) {
                nextHeaders.set(key, value);
            }
        });

        return originalFetch(input, { ...init, headers: nextHeaders });
    };
}
