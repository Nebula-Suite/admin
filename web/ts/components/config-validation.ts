/**
 * Run the validation the System Configuration already declares.
 *
 * `system.xml` carries a `<validate>` per field, and the config form renders it
 * as Magento's class vocabulary — `validate-email`, `validate-digits`,
 * `digits-range-0-65535`. Core reads those classes with `mage/validation`,
 * which this theme strips, and Nebula's validator reads `data-validate`
 * attributes. So the rules were rendered and inert: every value went to the
 * server, and Magento answered with a section-level message naming neither the
 * field nor the group. The report that started this was
 * `The "" email address is incorrect.` for an empty Return-Path Email — a field
 * the admin never touched, in a collapsed group, three groups away from what
 * they were editing.
 *
 * This translates the classes into `data-validate` so the existing validator
 * does the work, which keeps one validator in the theme rather than two. The
 * rules Magento defines that Nebula did not have are registered here rather
 * than in `validate.ts`, so the core vocabulary stays the core vocabulary and
 * this stays the Magento-compatibility layer.
 *
 * Semantics are taken from `lib/web/mage/validation.js` so a field accepts
 * exactly what core accepted — including the part that is easy to get wrong:
 * **every rule below passes on an empty value.** Emptiness is `required-entry`'s
 * job alone, and a field that is merely optional must not start failing.
 *
 * Deliberately not translated, because they need context this layer does not
 * have and silently approximating them would be worse than leaving them to the
 * server: `validate-per-page-value-list`, `validate-per-page-value`,
 * `validate-default-grid-size`, `validate-google-map-style`, `validate-text`.
 */

import { t } from '../i18n';

const EMAIL_RE =
    /^([a-z0-9,!#$%&'*+/=?^_`{|}~-]|[ -퟿豈-﷏ﷰ-￯])+(\.([a-z0-9,!#$%&'*+/=?^_`{|}~-]|[ -퟿豈-﷏ﷰ-￯])+)*@([a-z0-9-]|[ -퟿豈-﷏ﷰ-￯])+(\.([a-z0-9-]|[ -퟿豈-﷏ﷰ-￯])+)*\.(([a-z]|[ -퟿豈-﷏ﷰ-￯]){2,})$/i;

const URL_RE =
    /^(http|https|ftp):\/\/(([A-Z0-9]([A-Z0-9_-]*[A-Z0-9]|))(\.[A-Z0-9]([A-Z0-9_-]*[A-Z0-9]|))*)(:(\d+))?(\/[A-Z0-9~](([A-Z0-9_~-]|\.)*[A-Z0-9~]|))*\/?(.*)?$/i;

const isEmpty = (value: unknown): boolean =>
    value === '' || value === null || value === undefined;

/** `A-B`, either end optional: `digits-range-20000-` has no upper bound. */
function withinRange(value: unknown, param: unknown): boolean {
    if (isEmpty(value)) return true;

    const num = parseFloat(String(value));
    if (isNaN(num)) return false;

    const match = /^(-?\d+(?:\.\d+)?)?-(-?\d+(?:\.\d+)?)?$/.exec(String(param ?? ''));
    if (!match) return false;

    const [, from, to] = match;
    if (from !== undefined && from !== '' && num < parseFloat(from)) return false;
    if (to !== undefined && to !== '' && num > parseFloat(to)) return false;

    return true;
}

/** Rule name -> [test, message]. Mirrors mage/validation.js. */
const MAGENTO_RULES: Record<string, [(v: unknown, p: unknown) => boolean, string]> = {
    digits: [
        (v) => isEmpty(v) || !/[^\d]/.test(String(v)),
        t('Please enter a valid number in this field.'),
    ],
    integer: [
        (v) => isEmpty(v) || /^-?\d+$/.test(String(v)),
        t('Please enter a positive or negative non-decimal number.'),
    ],
    zeroOrGreater: [
        (v) => isEmpty(v) || (!isNaN(parseFloat(String(v))) && parseFloat(String(v)) >= 0),
        t('Please enter a number 0 or greater in this field.'),
    ],
    greaterThanZero: [
        (v) => isEmpty(v) || (!isNaN(parseFloat(String(v))) && parseFloat(String(v)) > 0),
        t('Please enter a number greater than 0 in this field.'),
    ],
    emails: [
        (v) => isEmpty(v) || String(v).split(/[\s\n,]+/g).every((e) => e.trim() === '' || EMAIL_RE.test(e.trim())),
        t('Please enter valid email addresses, separated by commas.'),
    ],
    emailSender: [
        (v) => isEmpty(v) || /^(?!.*:)[\S ]+$/.test(String(v)),
        t('Please use only visible characters and spaces. The colon character is not allowed.'),
    ],
    url: [
        (v) => isEmpty(v) || URL_RE.test(String(v)),
        t('Please enter a valid URL. Protocol is required (http://, https:// or ftp://).'),
    ],
    noHtmlTags: [
        (v) => isEmpty(v) || !/<(\/)?\w+/.test(String(v)),
        t('HTML tags are not allowed.'),
    ],
    alphanum: [
        (v) => isEmpty(v) || /^[a-zA-Z0-9]+$/.test(String(v)),
        t('Please use only letters (a-z or A-Z) or numbers (0-9) in this field.'),
    ],
    alpha: [
        (v) => isEmpty(v) || /^[a-zA-Z]+$/.test(String(v)),
        t('Please use letters only (a-z or A-Z) in this field.'),
    ],
    trailingHyphen: [
        (v) => isEmpty(v) || !String(v).endsWith('-'),
        t('Please do not end the value with a hyphen.'),
    ],
    digitsRange: [withinRange, t('Please enter a number in the range {param}.')],
    numberRange: [withinRange, t('Please enter a number in the range {param}.')],
};

/** Magento's fixed class names -> Nebula rule strings. */
const CLASS_TO_RULE: Record<string, string> = {
    'required-entry': 'required',
    'required-number': 'required|number',
    'validate-number': 'number',
    'validate-digits': 'digits',
    'validate-email': 'email',
    'validate-emails': 'emails',
    'validate-emailSender': 'emailSender',
    'validate-url': 'url',
    'validate-no-html-tags': 'noHtmlTags',
    'validate-alphanum': 'alphanum',
    'validate-alpha': 'alpha',
    'validate-trailing-hyphen': 'trailingHyphen',
    'validate-zero-or-greater': 'zeroOrGreater',
    'validate-greater-than-zero': 'greaterThanZero',
    integer: 'integer',
};

/**
 * Classes that carry their bounds in the name. `validate-digits-range` and
 * `validate-number-range` are only companion markers — the range itself is in
 * `digits-range-A-B` / `number-range-A-B`, which is what these read.
 */
const DYNAMIC_CLASSES: Array<[RegExp, (m: RegExpExecArray) => string]> = [
    [/^digits-range-(-?\d*)-(-?\d*)$/, (m) => `digitsRange:${m[1]}-${m[2]}`],
    [/^number-range-(-?[\d.]*)-(-?[\d.]*)$/, (m) => `numberRange:${m[1]}-${m[2]}`],
    [/^maximum-length-(\d+)$/, (m) => `maxLength:${m[1]}`],
    [/^minimum-length-(\d+)$/, (m) => `minLength:${m[1]}`],
];

export function rulesFromClasses(className: string): string[] {
    const rules: string[] = [];

    for (const cls of className.split(/\s+/).filter(Boolean)) {
        const fixed = CLASS_TO_RULE[cls];
        if (fixed) {
            rules.push(...fixed.split('|'));
            continue;
        }

        for (const [pattern, build] of DYNAMIC_CLASSES) {
            const match = pattern.exec(cls);
            if (match) {
                rules.push(build(match));
                break;
            }
        }
    }

    // A field can carry the same rule twice (`validate-number` alongside
    // `validate-number-range`); running it twice would report it twice.
    return [...new Set(rules)];
}

/** The field's own label, so a message names the field rather than its POST name. */
function labelFor(field: HTMLElement): string {
    // `for` first: it is an exact link and does not care what the row markup
    // looks like. The config page and the EAV form build rows differently, and
    // matching on row classes quietly produced "This field" on one of them.
    const byFor = field.id
        ? document.querySelector<HTMLElement>(`label[for="${CSS.escape(field.id)}"]`)
        : null;
    const row = field.closest('.nebula-config-field, .nebula-form-row, tr');
    const text = (byFor ?? row?.querySelector('label'))?.textContent?.replace(/\s+/g, ' ').trim() ?? '';

    // Config labels often carry a scope hint ("Enable Backup [GLOBAL]").
    return text.replace(/\s*\[[A-Z]+\]\s*$/, '').replace(/\s*\*$/, '').trim() || t('This field');
}

/**
 * Add the rules Magento defines that Nebula's core vocabulary does not.
 * Separate from `applyConfigValidation` so the rules can be installed (and
 * tested) without walking a form.
 */
export function registerMagentoRules(): void {
    const nebula = window.Nebula;
    if (!nebula?.rule) return;

    for (const [name, [test, message]] of Object.entries(MAGENTO_RULES)) {
        // `{label}` is prepended by the shared message formatter for most
        // rules; Magento's wording is a whole sentence, so it is used as-is.
        nebula.rule(name, test, message);
    }
}

/**
 * Copy the declared rules onto `data-validate`, which is what the validator
 * reads.
 *
 * Merges rather than replaces. A field can be described from both ends at
 * once — an EAV attribute that is required *and* length-capped arrives with
 * `data-validate="required"` from the renderer and `maximum-length-64` in its
 * class list — and skipping either would drop half the rules. Where both name
 * the same rule the existing one wins, so a hand-authored `maxLength:10` is not
 * overwritten by a translated `maxLength:255`.
 *
 * Idempotent: running it twice adds nothing the second time.
 */
export function applyConfigValidation(root: ParentNode = document): number {
    let translated = 0;

    root.querySelectorAll<HTMLElement>('input, select, textarea').forEach((field) => {
        const fromClasses = rulesFromClasses(field.className);
        if (fromClasses.length === 0) return;

        const existing = (field.getAttribute('data-validate') ?? '')
            .split('|')
            .filter(Boolean);
        const named = new Set(existing.map((rule) => rule.split(':')[0]));
        const added = fromClasses.filter((rule) => !named.has(rule.split(':')[0]));

        if (added.length === 0) return;

        field.setAttribute('data-validate', [...existing, ...added].join('|'));
        if (!field.getAttribute('data-validate-label')) {
            field.setAttribute('data-validate-label', labelFor(field));
        }
        translated++;
    });

    return translated;
}

/**
 * The group holding an invalid field is very often collapsed — that is most of
 * why the server-side message was so hard to act on. `<details>` owns its own
 * open state, so opening every ancestor is enough, and the Alpine wrapper's
 * `@toggle` keeps Magento's `config_state` in step.
 */
function revealField(field: HTMLElement): void {
    let group = field.closest('details');

    while (group) {
        group.open = true;
        group = group.parentElement?.closest('details') ?? null;
    }
}

export function bootConfigValidation(): void {
    // Registered and translated on every admin page, not just the config one:
    // EAV attributes carry the same class vocabulary in `frontend_class`, and a
    // rule is useless if the page it lands on has not registered it.
    registerMagentoRules();
    applyConfigValidation(document);

    const form = document.querySelector<HTMLFormElement>('form[action*="system_config/save"]');
    if (!form) return;

    // The config form is core's and submits natively, so nothing was calling
    // the validator. Capture phase: block before anything else acts on it.
    form.addEventListener(
        'submit',
        (event) => {
            const validateForm = window.Nebula?.validateForm;
            if (typeof validateForm !== 'function') return;

            // Fields hidden by `depends` are disabled, and the validator skips
            // disabled fields — so a hidden field cannot block the save. That
            // is the same rule the POST follows, which is what makes it safe.
            if (validateForm(form)) return;

            event.preventDefault();
            event.stopPropagation();

            const invalid = form.querySelector<HTMLElement>('.nebula-field-error');
            if (invalid) {
                revealField(invalid);
                invalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                invalid.focus({ preventScroll: true });
            }
        },
        true,
    );
}
