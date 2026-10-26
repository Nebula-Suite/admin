// ts/__tests__/email-token-model.test.ts
import { describe, it, expect } from 'vitest';
import { parseEmailBody, tokenizeEmailBody, serializeEmailBody, renderTransInner, transText, EMAIL_TOKEN_CLASS } from '../fields/emailTokenModel';

describe('parseEmailBody', () => {
  it('splits text, trans (with text + bindings), var, block, and region markers', () => {
    const src =
      '<p>{{trans "Thank you from %store_name." store_name=$store.frontend_name}} hi {{var customer.name}}</p>' +
      '{{depend order.note}}<p>{{var order.note}}</p>{{/depend}}' +
      '{{layout handle="sales_email_order_items" order_id=$order_id}}';
    const segs = parseEmailBody(src);
    expect(segs.map((s) => s.kind)).toEqual(
      ['text','trans','text','token','text','open','text','token','text','close','block'],
    );
    const trans = segs[1];
    expect(trans).toMatchObject({
      kind: 'trans',
      text: 'Thank you from %store_name.',
      bindings: 'store_name=$store.frontend_name',
    });
    expect(segs.find((s) => s.kind === 'open')).toMatchObject({ region: 'depend', cond: 'order.note' });
    expect(segs.find((s) => s.kind === 'block')).toMatchObject({ kind: 'block' });
  });

  it('leaves an unknown/malformed directive as text', () => {
    expect(parseEmailBody('{{frobnicate x}}')).toEqual([{ kind: 'text', value: '{{frobnicate x}}' }]);
    expect(parseEmailBody('{{var unclosed')).toEqual([{ kind: 'text', value: '{{var unclosed' }]);
  });

  it('classifies if/for opens and else', () => {
    const segs = parseEmailBody('{{if a}}x{{else}}y{{/if}}{{for i in list}}z{{/for}}');
    expect(segs.map((s) => s.kind)).toEqual(['open','text','else','text','close','open','text','close']);
    expect(segs[0]).toMatchObject({ region: 'if', cond: 'a' });
    expect(segs[5]).toMatchObject({ region: 'for', cond: 'i in list' });
  });
});

it('renders typed data-token wrappers and carries data-src verbatim', () => {
  const html = tokenizeEmailBody('{{var customer.name}}{{trans "Hi %name" name=$c}}{{layout handle="h"}}');
  expect(html).toContain('data-token="var"');
  expect(html).toContain('data-src="{{var customer.name}}"');
  expect(html).toContain('data-token="trans"');
  expect(html).toContain('data-bindings="name=$c"');
  expect(html).toContain('data-token="ph"');          // %name placeholder marker
  expect(html).toContain('data-token="block"');
});

it('emits the Parchment-matching class per token type (clipboard-survival contract)', () => {
  // Quill matches a pasted element to its blot by CLASS, so each token type MUST carry
  // its registered class or paste collapses them all onto one blot.
  const html = tokenizeEmailBody(
    '{{var a}}{{trans "Hi %n" n=$c}}{{layout handle="h"}}{{depend x}}y{{else}}z{{/depend}}',
  );
  expect(html).toContain(`class="${EMAIL_TOKEN_CLASS.token}"`);
  expect(html).toContain(`class="${EMAIL_TOKEN_CLASS.trans}"`);
  expect(html).toContain(`class="${EMAIL_TOKEN_CLASS.ph}"`);
  expect(html).toContain(`class="${EMAIL_TOKEN_CLASS.block}"`);
  expect(html).toContain(`class="${EMAIL_TOKEN_CLASS['region-open']}"`);
  expect(html).toContain(`class="${EMAIL_TOKEN_CLASS['region-else']}"`);
  expect(html).toContain(`class="${EMAIL_TOKEN_CLASS['region-close']}"`);
  // trans still carries its editable text for the atomic embed to rebuild on paste.
  expect(html).toContain('data-text="Hi %n"');
});

function domFrom(html: string): HTMLElement {
  const d = document.createElement('div'); d.innerHTML = html; return d;
}
describe('round-trip', () => {
  const cases = [
    '<p>{{trans "Billing Info"}}</p>',
    '<p>{{trans "Hi %name" name=$c}} {{var customer.email}}</p>',
    '{{depend order.note}}<p>{{var order.note}}</p>{{/depend}}',
    '{{if a}}<p>x</p>{{else}}<p>y</p>{{/if}}',
    '{{layout handle="sales_email_order_items" order_id=$order_id}}',
    '{{trans "Say \\"hi\\"" name=$c}}',
    '<p>a</p><!--keep me--><p>b</p>',
    '<p>Terms &amp; Conditions</p>',
    '{{var a}}{{var b}}',
  ];
  for (const src of cases) {
    it(`serialize(tokenize(x)) === x for ${src.slice(0, 28)}`, () => {
      expect(serializeEmailBody(domFrom(tokenizeEmailBody(src)))).toBe(src);
    });
  }
  it('re-emits an edited trans string', () => {
    // Editing goes through the popup, which rewrites the box's `data-text`.
    const dom = domFrom(tokenizeEmailBody('{{trans "Hi %name" name=$c}}'));
    const span = dom.querySelector('[data-token="trans"]') as HTMLElement;
    span.dataset.text = 'Hello %name';
    expect(serializeEmailBody(dom)).toBe('{{trans "Hello %name" name=$c}}');
  });
  it('escapes a quote typed into an edited trans box', () => {
    const dom = domFrom(tokenizeEmailBody('{{trans "Hi"}}'));
    const span = dom.querySelector('[data-token="trans"]') as HTMLElement;
    span.dataset.text = 'Say "Hi"';
    expect(serializeEmailBody(dom)).toBe('{{trans "Say \\"Hi\\""}}');
  });
  // Single-quoted trans directives are canonically re-emitted as double-quoted — intentional.
  it('normalizes single-quoted trans to double-quoted', () => {
    expect(serializeEmailBody(domFrom(tokenizeEmailBody('{{trans \'Billing Info\'}}')))).toBe(
      '{{trans "Billing Info"}}',
    );
  });
});

describe('inline HTML inside a trans (render + round-trip)', () => {
  const host = (html: string): HTMLElement => {
    const d = document.createElement('div');
    d.innerHTML = html;
    return d;
  };

  it('renders an allowlisted <span>/<a> as REAL markup, %placeholders as chips (not escaped tags)', () => {
    const inner = renderTransInner('Your Order <span class="no-link">#%increment_id</span>');
    expect(inner).toContain('<span class="no-link">');        // real tag …
    expect(inner).not.toContain('&lt;span');                  // … not escaped text
    expect(inner).toContain(`class="${EMAIL_TOKEN_CLASS.ph}"`); // %increment_id → chip
    expect(inner).toContain('data-ph="%increment_id"');
  });

  it('drops a disallowed tag (and its attributes) but keeps its text (no arbitrary HTML)', () => {
    // A non-allowlisted element and any handler attribute are stripped; text survives.
    expect(renderTransInner('a <div class="x" onclick="e()">y</div> b')).toBe('a y b');
  });

  it('transText is the exact inverse of renderTransInner for allowlisted markup', () => {
    const src = 'Your Order <span class="no-link">#%increment_id</span>';
    expect(transText(host(renderTransInner(src)))).toBe(src);
  });

  it('an unedited trans with inline HTML round-trips through tokenize -> serialize', () => {
    const src = '{{trans \'Your Order <span class="no-link">#%increment_id</span>\' increment_id=$order.increment_id |raw}}';
    expect(serializeEmailBody(host(tokenizeEmailBody(src)))).toBe(
      '{{trans "Your Order <span class=\\"no-link\\">#%increment_id</span>" increment_id=$order.increment_id |raw}}',
    );
  });

  it('preserves inline HTML when the trans wording is EDITED (data-text refreshed from live DOM)', () => {
    const dom = host(tokenizeEmailBody('{{trans \'Your <span class="no-link">#%id</span>\' id=$x |raw}}'));
    const span = dom.querySelector('[data-token="trans"]') as HTMLElement;
    span.dataset.text = transText(span); // what the builder's refreshTransDataText does on commit
    expect(serializeEmailBody(dom)).toBe('{{trans "Your <span class=\\"no-link\\">#%id</span>" id=$x |raw}}');
  });

  it('ADDS |raw when a plain trans gains inline HTML (author bolds/italicises copy)', () => {
    // {{trans}} escapes by default, so without |raw the author's <i> would render
    // as a literal tag in the sent email. Formatting a word must add the modifier.
    const dom = host(tokenizeEmailBody('{{trans "Thank you %name" name=$c}}'));
    const span = dom.querySelector('[data-token="trans"]') as HTMLElement;
    span.dataset.text = 'Thank <i>you</i> %name';
    expect(serializeEmailBody(dom)).toBe('{{trans "Thank <i>you</i> %name" name=$c |raw}}');
  });

  it('ADDS |raw for inline HTML in a trans with no bindings', () => {
    const dom = host(tokenizeEmailBody('{{trans "plain"}}'));
    const span = dom.querySelector('[data-token="trans"]') as HTMLElement;
    span.dataset.text = '<b>Bold</b> hello';
    expect(serializeEmailBody(dom)).toBe('{{trans "<b>Bold</b> hello" |raw}}');
  });

  it('does NOT add |raw to a plain-text trans (default escaping kept for safety)', () => {
    // A literal "<" that is NOT a tag (e.g. "5 < 10") must stay escaped, not become raw.
    const dom = host(tokenizeEmailBody('{{trans "plain"}}'));
    const span = dom.querySelector('[data-token="trans"]') as HTMLElement;
    span.dataset.text = 'Only 5 < 10 items left, %name';
    expect(serializeEmailBody(dom)).toBe('{{trans "Only 5 < 10 items left, %name"}}');
  });
});
