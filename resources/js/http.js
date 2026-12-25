export const csrf = () => document.querySelector('meta[name=csrf-token]').content;

/** The most helpful message for the user, given a Laravel error response. */
export function errorMessage(status, body) {
    if (status === 413) return 'This file is too large for the server.';
    if (status === 419) return 'This page has been open too long. Reload it and try again.';
    if (status === 429) return 'Too many requests. Wait a minute and try again.';
    if (status === 503 && body?.message) return body.message;
    if (status === 422 && body?.errors) return Object.values(body.errors)[0][0];
    return 'Something went wrong. Try again in a moment.';
}

export async function send(method, url, data) {
    let response;
    try {
        response = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: data ? JSON.stringify(data) : undefined,
        });
    } catch {
        throw new Error('Can’t reach the server. Check your connection.');
    }
    const body = await response.json().catch(() => null);
    if (!response.ok) throw new Error(errorMessage(response.status, body));
    return body;
}
