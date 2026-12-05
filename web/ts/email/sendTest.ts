import type { PreviewRequest } from './types';

/** Response from `nebulaemail/preview/sendtest`. */
export interface SendTestResponse {
    ok?: boolean;
    message?: string;
    error?: string;
}

/** Request body sent to `nebulaemail/preview/sendtest`: the preview request plus recipient and subject. */
export interface SendTestRequest extends PreviewRequest {
    toEmail: string;
    subject: string;
}

/**
 * Cheap sanity check before a round trip. The server validates the address again.
 *
 * @param value The recipient as typed.
 * @returns Whether it looks like an email address.
 */
export function looksLikeEmail(value: string): boolean {
    return /^\S+@\S+\.\S+$/.test(value.trim());
}

/**
 * Builds the send-test body from the preview request, so the mail carries exactly the
 * draft the preview renders. The server resolves variables from sample data only.
 *
 * @param preview The editor's current preview request.
 * @param toEmail The recipient as typed.
 * @param subject The template subject.
 * @returns The request body.
 */
export function buildSendTestRequest(preview: PreviewRequest, toEmail: string, subject: string): SendTestRequest {
    return { ...preview, toEmail: toEmail.trim(), subject };
}
