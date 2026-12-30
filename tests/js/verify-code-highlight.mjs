import assert from 'node:assert/strict';
import { highlight } from '../../resources/js/Shared/SectionEditor/codeHighlight.js';

let passed = 0;

function check(name, fn) {
  fn();
  console.log(`PASS  ${name}`);
  passed += 1;
}

check('HTML highlight emits zero inline style attributes', () => {
  const html = '<!-- note --><div class="card" data-x="1">Hello &amp; <a href="/go">Go</a></div>';
  const out = highlight(html, 'html');
  assert.ok(!/\bstyle\s*=/i.test(out), 'highlight output must not contain inline style=');
  assert.ok(out.includes('class="code-tok-comment"'));
  assert.ok(out.includes('class="code-tok-tag"'));
  assert.ok(out.includes('class="code-tok-attr"'));
  assert.ok(out.includes('class="code-tok-string"'));
  assert.ok(out.includes('class="code-tok-entity"'));
});

check('HTML highlight escapes raw angle brackets and ampersands safely', () => {
  const out = highlight('<p>2 < 3 & 4 > 1</p>', 'html');
  assert.ok(out.includes('&lt;'));
  assert.ok(out.includes('&gt;'));
  assert.ok(out.includes('&amp;'));
});

check('nested CSS highlight emits zero inline style attributes and colors every token type', () => {
  const css = `@media (max-width: 768px) {
  .card:hover {
    background: linear-gradient(135deg, #0f172a, #1e3a8a);
    padding: 12px !important;
    --gap: 1rem;
  }
}`;
  const out = highlight(css, 'css');
  assert.ok(!/\bstyle\s*=/i.test(out), 'highlight output must not contain inline style=');
  assert.ok(out.includes('class="code-tok-atrule"'), 'should highlight @media as atrule');
  assert.ok(out.includes('class="code-tok-selector"'), 'should highlight .card as selector inside @media');
  assert.ok(out.includes('class="code-tok-pseudo"'), 'should highlight :hover as pseudo');
  assert.ok(out.includes('class="code-tok-property"'), 'should highlight CSS properties');
  assert.ok(out.includes('class="code-tok-function"'), 'should highlight linear-gradient as function');
  assert.ok(out.includes('class="code-tok-hex"'), 'should highlight hex colors');
  assert.ok(out.includes('class="code-tok-number"'), 'should highlight numeric values with units');
  assert.ok(out.includes('class="code-tok-keyword"'), 'should highlight !important as keyword');
  assert.ok(out.includes('class="code-tok-variable"'), 'should highlight custom properties as variable');
});

check('empty input returns empty string', () => {
  assert.equal(highlight('', 'html'), '');
  assert.equal(highlight('', 'css'), '');
});

check('handles unclosed HTML tags and comments gracefully with zero inline styles', () => {
  const tagOut = highlight('<div class="open"', 'html');
  assert.ok(!/\bstyle\s*=/i.test(tagOut));
  assert.ok(tagOut.includes('&lt;div'));

  const commentOut = highlight('<!-- unclosed comment', 'html');
  assert.ok(!/\bstyle\s*=/i.test(commentOut));
  assert.ok(commentOut.includes('class="code-tok-comment"'));
});

check('handles @keyframes, ::before pseudo-element, comments, and escaped quotes in CSS', () => {
  const css = `/* hero animation */
@keyframes fadeIn {
  0% { opacity: 0; }
  100% { opacity: 1; }
}
.btn::before {
  content: "say \\"hi\\"";
}`;
  const out = highlight(css, 'css');
  assert.ok(!/\bstyle\s*=/i.test(out));
  assert.ok(out.includes('class="code-tok-comment"'));
  assert.ok(out.includes('class="code-tok-atrule"'));
  assert.ok(out.includes('class="code-tok-pseudo"'));
  assert.ok(out.includes('class="code-tok-property"'));
  assert.ok(out.includes('class="code-tok-string"'));
  assert.ok(out.includes('class="code-tok-number"'));
});

console.log(`\nALL ${passed} CODE HIGHLIGHT CHECKS PASSED`);
