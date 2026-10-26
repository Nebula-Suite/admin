import { beforeEach, describe, expect, it } from 'vitest';
import {
    applyConfigValidation,
    registerMagentoRules,
    rulesFromClasses,
} from '../components/config-validation';
import { installValidate, __testables } from '../validate';

/**
 * The translation from Magento's class vocabulary to Nebula's rules. The rules
 * themselves mirror `lib/web/mage/validation.js`, and the property that matters
 * most is that all of them pass on an empty value — emptiness is
 * `required-entry`'s job, and an optional field must not start failing.
 */
describe('rulesFromClasses', () => {
    it('translates the fixed class names', () => {
        expect(rulesFromClasses('validate-email input-text')).toEqual(['email']);
        expect(rulesFromClasses('required-entry')).toEqual(['required']);
        expect(rulesFromClasses('validate-digits')).toEqual(['digits']);
        expect(rulesFromClasses('validate-zero-or-greater')).toEqual(['zeroOrGreater']);
    });

    it('expands a class that means two rules', () => {
        expect(rulesFromClasses('required-number')).toEqual(['required', 'number']);
    });

    it('reads bounds out of the class name', () => {
        expect(rulesFromClasses('validate-digits-range digits-range-0-65535')).toEqual(['digitsRange:0-65535']);
        expect(rulesFromClasses('maximum-length-22')).toEqual(['maxLength:22']);
    });

    /** `digits-range-20000-` is real, in core's system.xml. */
    it('keeps an open-ended range open', () => {
        expect(rulesFromClasses('digits-range-20000-')).toEqual(['digitsRange:20000-']);
        expect(rulesFromClasses('digits-range--10')).toEqual(['digitsRange:-10']);
    });

    it('collapses a rule declared twice rather than reporting it twice', () => {
        expect(rulesFromClasses('validate-number validate-number number-range-1-9')).toEqual([
            'number',
            'numberRange:1-9',
        ]);
    });

    it('translates the six values the attribute Input Validation dropdown offers', () => {
        // Product/category attributes carry these in `frontend_class`; the EAV
        // renderer maps the same set server-side, so the two must agree.
        expect(rulesFromClasses('validate-number')).toEqual(['number']);
        expect(rulesFromClasses('validate-digits')).toEqual(['digits']);
        expect(rulesFromClasses('validate-email')).toEqual(['email']);
        expect(rulesFromClasses('validate-url')).toEqual(['url']);
        expect(rulesFromClasses('validate-alpha')).toEqual(['alpha']);
        expect(rulesFromClasses('validate-alphanum')).toEqual(['alphanum']);
    });

    it('translates the length rule core puts on name and sku', () => {
        expect(rulesFromClasses('validate-length maximum-length-255')).toEqual(['maxLength:255']);
    });

    it('ignores classes that are not rules, and the ones left to the server', () => {
        expect(rulesFromClasses('admin__control-text input-text')).toEqual([]);
        expect(rulesFromClasses('validate-per-page-value-list')).toEqual([]);
    });
});

describe('the registered Magento rules', () => {
    beforeEach(() => {
        (window as unknown as { __nebulaValidateInstalled?: boolean }).__nebulaValidateInstalled = false;
        installValidate();
        registerMagentoRules();
    });

    const check = (rule: string, value: string, param: string | null = null): boolean => {
        const fn = __testables.RULES[rule];
        if (!fn) throw new Error(`rule ${rule} is not registered`);
        return fn(value, param) as boolean;
    };

    it('accepts an empty value for every rule, because that is required-entry\'s job', () => {
        for (const rule of ['digits', 'integer', 'zeroOrGreater', 'greaterThanZero', 'emails', 'url', 'alphanum']) {
            expect(check(rule, ''), `${rule} should pass on empty`).toBe(true);
        }
    });

    it('digits rejects anything that is not all digits', () => {
        expect(check('digits', '123')).toBe(true);
        expect(check('digits', '12.3')).toBe(false);
        expect(check('digits', '-1')).toBe(false);
    });

    it('zeroOrGreater and greaterThanZero differ only at zero', () => {
        expect(check('zeroOrGreater', '0')).toBe(true);
        expect(check('greaterThanZero', '0')).toBe(false);
        expect(check('zeroOrGreater', '-1')).toBe(false);
        expect(check('greaterThanZero', '0.5')).toBe(true);
    });

    it('emails takes a comma-separated list', () => {
        expect(check('emails', 'a@b.com, c@d.org')).toBe(true);
        expect(check('emails', 'a@b.com, nope')).toBe(false);
    });

    it('url wants a protocol, as core does', () => {
        expect(check('url', 'https://example.com')).toBe(true);
        expect(check('url', 'example.com')).toBe(false);
    });

    it('digitsRange honours both bounds and an open end', () => {
        expect(check('digitsRange', '80', '0-65535')).toBe(true);
        expect(check('digitsRange', '70000', '0-65535')).toBe(false);
        expect(check('digitsRange', '999999', '20000-')).toBe(true);
        expect(check('digitsRange', '19999', '20000-')).toBe(false);
    });

    it('alpha and trailingHyphen match core', () => {
        expect(check('alpha', 'abcDEF')).toBe(true);
        expect(check('alpha', 'abc1')).toBe(false);
        expect(check('trailingHyphen', 'my-url-key')).toBe(true);
        expect(check('trailingHyphen', 'my-url-key-')).toBe(false);
    });

    it('noHtmlTags rejects markup', () => {
        expect(check('noHtmlTags', 'plain text')).toBe(true);
        expect(check('noHtmlTags', 'hello <b>world</b>')).toBe(false);
    });
});

describe('applyConfigValidation', () => {
    const field = (className: string, label = 'Return-Path Email'): HTMLElement => {
        const row = document.createElement('div');
        row.className = 'nebula-config-field';
        row.innerHTML = `<label>${label} [GLOBAL]</label><input class="${className}">`;
        document.body.appendChild(row);
        return row.querySelector('input') as HTMLElement;
    };

    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('copies the declared rules onto data-validate', () => {
        const input = field('validate-email input-text');

        expect(applyConfigValidation(document.body)).toBe(1);
        expect(input.getAttribute('data-validate')).toBe('email');
    });

    it('labels the message with the field name, without the scope hint', () => {
        const input = field('validate-email');
        applyConfigValidation(document.body);

        expect(input.getAttribute('data-validate-label')).toBe('Return-Path Email');
    });

    /**
     * A field can be described from both ends at once: the EAV renderer writes
     * `required` from the attribute, and the length cap arrives in the class
     * list. Replacing either would drop half the rules.
     */
    it('merges with rules the renderer already wrote', () => {
        const input = field('validate-length maximum-length-64');
        input.setAttribute('data-validate', 'required');

        applyConfigValidation(document.body);

        expect(input.getAttribute('data-validate')).toBe('required|maxLength:64');
    });

    it('lets the existing rule win when both name the same one', () => {
        const input = field('validate-length maximum-length-255');
        input.setAttribute('data-validate', 'maxLength:10');

        applyConfigValidation(document.body);

        expect(input.getAttribute('data-validate')).toBe('maxLength:10');
    });

    it('adds nothing on a second run', () => {
        const input = field('validate-email');

        applyConfigValidation(document.body);
        expect(applyConfigValidation(document.body)).toBe(0);
        expect(input.getAttribute('data-validate')).toBe('email');
    });

    it('names the field from its label `for`, whatever the row markup is', () => {
        const stray = document.createElement('div');
        stray.innerHTML = '<label for="odd-row">URL Key</label><input id="odd-row" class="validate-email">';
        document.body.appendChild(stray);

        applyConfigValidation(document.body);

        expect(document.getElementById('odd-row')?.getAttribute('data-validate-label')).toBe('URL Key');
    });

    it('touches nothing when no class is a rule', () => {
        field('admin__control-text');

        expect(applyConfigValidation(document.body)).toBe(0);
    });
});
