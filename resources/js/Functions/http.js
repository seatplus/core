// Laravel accepts the XSRF-TOKEN cookie back in the X-XSRF-TOKEN header.
function xsrfToken() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function request(url, { method = 'GET', body, headers: extraHeaders } = {}) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...extraHeaders,
    };

    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
        headers['X-XSRF-TOKEN'] = xsrfToken();
    }

    const response = await fetch(url, {
        method,
        headers,
        credentials: 'same-origin',
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        throw new Error(`Request to ${url} failed with status ${response.status}`);
    }

    return response;
}

export async function getJson(url, headers) {
    const response = await request(url, { headers });
    const text = await response.text();

    // An empty body (e.g. a controller returning null) is valid "no content" — return null
    // instead of letting JSON.parse('') throw "unexpected end of data".
    return text.length ? JSON.parse(text) : null;
}

export function post(url, body = {}) {
    return request(url, { method: 'POST', body });
}
