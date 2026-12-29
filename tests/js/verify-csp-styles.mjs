import assert from 'node:assert/strict';
import { extractCspSafeStyles, getCspNonce } from '../../resources/js/utils/cspStyles.js';

let passed = 0;

function check(name, fn) {
  fn();
  console.log(`PASS  ${name}`);
  passed += 1;
}

check('getCspNonce returns undefined safely during SSR', () => {
  assert.equal(getCspNonce(), undefined);
});

check('leaves HTML without inline styles or style tags untouched', () => {
  const input = '<div class="card"><p>Hello <strong>world</strong></p></div>';
  const result = extractCspSafeStyles(input, 'sec1');
  assert.equal(result.html, input);
  assert.equal(result.css, '');
});

check('extracts double-quoted and single-quoted inline style attributes', () => {
  const input = `<div style="color: red; padding: 8px"><span style='font-weight: 700'>Hi</span></div>`;
  const result = extractCspSafeStyles(input, 'hero');
  assert.ok(!result.html.includes('style='), 'style attributes should be removed');
  assert.ok(result.html.includes('data-csp-s="0"'));
  assert.ok(result.html.includes('data-csp-s="1"'));
  assert.ok(result.css.includes('[data-csp-scope="hero"] [data-csp-s="0"]{color: red; padding: 8px}'));
  assert.ok(result.css.includes('[data-csp-scope="hero"] [data-csp-s="1"]{font-weight: 700}'));
});

check('extracts embedded <style> blocks and scopes them to data-csp-scope', () => {
  const input = '<style>.box { background: blue; }</style><div class="box">Test</div>';
  const result = extractCspSafeStyles(input, 'ad_1');
  assert.equal(result.html, '<div class="box">Test</div>');
  assert.ok(result.css.includes('[data-csp-scope="ad_1"] .box'));
  assert.ok(result.css.includes('background: blue;'));
});

check('decodes HTML entities inside inline style attributes', () => {
  const input = `<p style="font-family: &quot;Noto Sans&quot;, &#39;Arial&#39;; --a: 1&amp;2">Text</p>`;
  const result = extractCspSafeStyles(input, 'ent');
  assert.ok(result.css.includes('font-family: "Noto Sans", \'Arial\';'));
  assert.ok(result.css.includes('--a: 1&2'));
});

check('strips dangerous CSS constructs during extraction', () => {
  const input = '<style>@import url(evil.css); .x { width: expression(alert(1)); background: url(javascript:alert(1)); color: green; }</style><div style="background: expression(1); color: red">Hi</div>';
  const result = extractCspSafeStyles(input, 'safe');
  assert.ok(!/@import/i.test(result.css));
  assert.ok(!/expression\s*\(/i.test(result.css));
  assert.ok(!/javascript:/i.test(result.css));
  assert.ok(result.css.includes('color: green;'));
  assert.ok(result.css.includes('color: red'));
});

check('handles self-closing SVG tags with inline style attributes', () => {
  const input = '<svg viewBox="0 0 10 10"><path d="M0 0h10v10z" style="fill: #0ea5e9;" /></svg>';
  const result = extractCspSafeStyles(input, 'map');
  assert.equal(result.html, '<svg viewBox="0 0 10 10"><path d="M0 0h10v10z" data-csp-s="0" /></svg>');
  assert.ok(result.css.includes('[data-csp-scope="map"] [data-csp-s="0"]{fill: #0ea5e9;}'));
});

check('strips empty style attributes after sanitization', () => {
  const input = '<div style="expression(">Hi</div>';
  const result = extractCspSafeStyles(input, 'empty');
  assert.equal(result.html, '<div>Hi</div>');
  assert.equal(result.css, '');
});

console.log(`\nALL ${passed} CSP STYLES CHECKS PASSED`);
