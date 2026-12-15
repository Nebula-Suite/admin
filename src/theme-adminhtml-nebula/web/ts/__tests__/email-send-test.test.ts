import { describe, it, expect } from 'vitest';
import { buildSendTestRequest, looksLikeEmail } from '../email/sendTest';
import type { PreviewRequest } from '../email/types';

const preview: PreviewRequest = {
    mode: 'template',
    templateId: 7,
    type: 'html',
    text: '<p>Hi {{var customer_name}}</p>',
    styles: '',
    storeId: 1,
    forceThemeId: null,
    cssMode: 'theme',
    customCss: '',
    varsMode: 'record',
    recordId: '42',
    form_key: 'abc',
};

describe('looksLikeEmail', () => {
    it('accepts an address with surrounding spaces', () => {
        expect(looksLikeEmail('  you@example.test ')).toBe(true);
    });

    it.each(['', 'you', 'you@', 'you@example', 'a b@example.test'])('rejects %j', (value) => {
        expect(looksLikeEmail(value)).toBe(false);
    });
});

describe('buildSendTestRequest', () => {
    it('carries the preview draft plus the trimmed recipient and the subject', () => {
        const body = buildSendTestRequest(preview, ' you@example.test ', 'Order {{var increment_id}}');

        expect(body).toMatchObject({ ...preview, toEmail: 'you@example.test', subject: 'Order {{var increment_id}}' });
    });

    it('does not mutate the preview request', () => {
        buildSendTestRequest(preview, 'you@example.test', 'S');

        expect(preview).not.toHaveProperty('toEmail');
    });
});
