/**
 * Is a rendered `{{css}}` response actually a STYLESHEET, or the preview
 * endpoint's HTML error/guidance card?
 *
 * Magento's `{{css}}` directive returns raw CSS, but the same endpoint answers a
 * failure with a rendered HTML card. Injecting that card as "css" would be
 * garbage, so the caller classifies before it scopes — and, since the whole
 * feature is deliberately silent on failure, a misclassification here is a
 * feature outage with no diagnostic signal. Hence: classify by what the payload
 * STARTS with, exactly like the established sibling guard in email-editor.ts
 * (`/^\s*</`), never by whether markup-ish text appears somewhere inside it.
 *
 * A real stylesheet can legitimately contain `<letter` anywhere in its body — a
 * raw inline-SVG data URI (`url("data:image/svg+xml,<svg …>")`), a comment that
 * mentions markup (`/* mirrors <!--[if mso]> *\/`) — and an unanchored test would
 * throw the entire sheet away for it.
 *
 * Whitespace-only (and empty) payloads are not css either: there is nothing to
 * inject, so the caller skips.
 */
export function isCssPayload(text: string): boolean {
    const trimmed = text.trim();
    return trimmed !== '' && !trimmed.startsWith('<');
}
