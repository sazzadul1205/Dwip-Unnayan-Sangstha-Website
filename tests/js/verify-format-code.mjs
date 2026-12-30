import assert from 'node:assert/strict';
import { formatCode } from '../../resources/js/Shared/SectionEditor/formatCode.js';

let passed = 0;

async function check(name, fn) {
  await fn();
  console.log(`PASS  ${name}`);
  passed += 1;
}

await check('formats minified HTML into indented multi-line markup', async () => {
  const input = '<div class="card"><h2>Title</h2><p>Hello world</p></div>';
  const out = await formatCode(input, 'html');
  assert.ok(out.includes('\n'), 'formatted HTML should span multiple lines');
  assert.ok(out.includes('  <h2>Title</h2>'), 'nested tags should use 2-space indentation');
});

await check('formats minified CSS with 2-space indentation', async () => {
  const input = '.card{color:red;padding:8px;margin:0;}';
  const out = await formatCode(input, 'css');
  assert.ok(out.includes('.card {\n'), 'opening brace should be spaced and followed by newline');
  assert.ok(out.includes('  color: red;'), 'declarations should use 2-space indentation');
  assert.ok(out.includes('  padding: 8px;'));
});

await check('returns empty and whitespace strings unchanged', async () => {
  assert.equal(await formatCode('', 'html'), '');
  assert.equal(await formatCode('   \n  ', 'css'), '   \n  ');
});

await check('rejects malformed CSS so the editor can surface a syntax error', async () => {
  await assert.rejects(() => formatCode('.broken { color: red;', 'css'));
});

console.log(`\nALL ${passed} FORMAT CODE CHECKS PASSED`);
