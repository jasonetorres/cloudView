export function readConfig() {
    const root = document.getElementById('cloudview-root');

    return {
        apiBase: root?.dataset.apiBase || '/api/cloudview',
        allowApplication: root?.dataset.allowApplication === '1',
        preset: root?.dataset.preset === '1',
        perPage: Number(root?.dataset.perPage || 25),
    };
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function buildUrl(path, query) {
    const base = readConfig().apiBase.replace(/\/$/, '');
    const url = new URL(`${base}${path}`, window.location.origin);

    Object.entries(query || {}).forEach(([key, value]) => {
        if (value === undefined || value === null || value === '') {
            return;
        }

        if (typeof value === 'object') {
            Object.entries(value).forEach(([child, childValue]) => {
                if (childValue !== undefined && childValue !== null && childValue !== '') {
                    url.searchParams.append(`${key}[${child}]`, String(childValue));
                }
            });
            return;
        }

        url.searchParams.append(key, String(value));
    });

    return url.toString();
}

export async function api(path, { method = 'GET', body, query } = {}) {
    const response = await fetch(buildUrl(path, query), {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    const text = await response.text();
    let payload = null;

    if (text) {
        try {
            payload = JSON.parse(text);
        } catch {
            payload = null;
        }
    }

    return {
        ok: response.ok,
        status: response.status,
        body: payload,
        message: payload?.message || (response.ok ? '' : `Request failed (${response.status}).`),
    };
}

export async function download(path, query, fallbackName) {
    const response = await fetch(buildUrl(path, query), {
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json, text/csv, application/pdf, application/octet-stream',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });
    const type = response.headers.get('Content-Type') || '';

    if (!response.ok || type.includes('application/json')) {
        const payload = await response.json().catch(() => ({}));
        throw new Error(payload.message || `Export failed (${response.status}).`);
    }

    const blob = await response.blob();
    const match = /filename="([^"]+)"/.exec(response.headers.get('Content-Disposition') || '');
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = match?.[1] || fallbackName;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}
