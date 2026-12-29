import { sanitizeCss, scopeCss } from '../../resources/js/utils/scopeCss.js';

let failures = 0;
const check = (label, actual, expected) => {
  const ok = actual === expected;
  if (!ok) failures += 1;
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${label}`);
  if (!ok) console.log(`        expected ${JSON.stringify(expected)}, got ${JSON.stringify(actual)}`);
};

const checkMatch = (label, actual, matcher, description) => {
  const ok = Boolean(matcher(actual));
  if (!ok) failures += 1;
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${label}`);
  if (!ok) console.log(`        expected ${description}, got ${JSON.stringify(actual)}`);
};

const scope = '.dus-html-test';

check('prefixes simple selector', scopeCss('h1 { color: red; }', scope), '.dus-html-test h1 { color: red; }');
check('prefixes descendant selector', scopeCss('.card > p { margin: 0; }', scope), '.dus-html-test .card > p { margin: 0; }');
check('prefixes comma-separated list', scopeCss('h1, h2 { color: blue; }', scope), '.dus-html-test h1, .dus-html-test h2 { color: blue; }');
check('preserves commas inside :is()', scopeCss(':is(h1, h2) { margin: 0; }', scope), '.dus-html-test :is(h1, h2) { margin: 0; }');
check('maps :root, html, body onto scope', scopeCss(':root { --a: 1; } body.dark { color: #fff; }', scope), '.dus-html-test { --a: 1; }.dus-html-test.dark { color: #fff; }');
check('does not double-prefix already scoped selector', scopeCss('.dus-html-test .box { padding: 4px; }', scope), '.dus-html-test .box { padding: 4px; }');

check(
  'recurses into @media',
  scopeCss('@media (min-width: 768px) { .grid { display: grid; } }', scope),
  '@media (min-width: 768px) {.dus-html-test .grid { display: grid; }}',
);
check(
  'leaves @keyframes global',
  scopeCss('@keyframes spin { from { opacity: 0; } to { opacity: 1; } }', scope),
  '@keyframes spin { from { opacity: 0; } to { opacity: 1; } }',
);

check('strips comments and empty blocks', scopeCss('/* only comment */', scope), '');
check('empty input returns empty string', scopeCss('', scope), '');

// Security sanitization
const dirty = `
  </style><script>alert(1)</script><style>
  @import url("https://evil.test/steal.css");
  .x {
    background: url(javascript:alert(1));
    color: expression(alert(2));
    behavior: url(evil.htc);
    -moz-binding: url(x.xml);
    font-size: 14px;
  }
  .y { background: vbscript:msgbox(1); }
`;

const sanitized = sanitizeCss(dirty);
checkMatch('strips </style> breakout', sanitized, (s) => !/<\/?\s*style/i.test(s), 'no <style> tags');
checkMatch('strips @import', sanitized, (s) => !/@import/i.test(s), 'no @import');
checkMatch('strips javascript:', sanitized, (s) => !/javascript:/i.test(s), 'no javascript:');
checkMatch('strips vbscript:', sanitized, (s) => !/vbscript:/i.test(s), 'no vbscript:');
checkMatch('strips expression(', sanitized, (s) => !/expression\s*\(/i.test(s), 'no expression(');
checkMatch('strips behavior:', sanitized, (s) => !/behavior\s*:/i.test(s), 'no behavior:');
checkMatch('strips -moz-binding:', sanitized, (s) => !/-moz-binding\s*:/i.test(s), 'no -moz-binding:');
checkMatch('keeps safe CSS declarations', sanitized, (s) => s.includes('font-size: 14px'), 'safe font-size preserved');

console.log(failures === 0 ? '\nALL SCOPE CSS CHECKS PASSED' : `\n${failures} SCOPE CSS CHECK(S) FAILED`);
process.exit(failures === 0 ? 0 : 1);
