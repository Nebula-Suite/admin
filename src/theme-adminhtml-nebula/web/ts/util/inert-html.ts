/**
 * Parse untrusted HTML without running any of it.
 *
 * `div.innerHTML = html` on a *detached* element is not inert. An
 * `<img src=x onerror=…>` fires its handler the moment the fetch fails,
 * detached or not, and `<iframe srcdoc>`, `<object>` and `<embed>` start
 * loading. So a "scratch" element built that way from stored or server-sent
 * markup is a stored-XSS sink even though nothing is ever attached to the page.
 *
 * `DOMParser` produces a document with scripting disabled: nothing executes,
 * nothing loads, and the result can be queried and serialised exactly like the
 * scratch element could. The `<body>` is returned because that is where
 * `text/html` parsing puts fragment content.
 */
export function inertBody(html: string): HTMLElement {
    return new DOMParser().parseFromString(html, 'text/html').body;
}

/**
 * Plain text of an untrusted HTML string — for server messages that arrive as
 * markup and are shown through APIs that take text (a toast).
 */
export function inertText(html: string): string {
    return (inertBody(html).textContent ?? '').trim();
}
