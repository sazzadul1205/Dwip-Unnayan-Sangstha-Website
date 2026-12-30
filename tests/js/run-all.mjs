import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const rootDir = path.resolve(__dirname, '../..');
const resolver = './tests/js/esm-extensionless-resolve.mjs';

const suites = [
  'tests/js/verify-pro-mode.mjs',
  'tests/js/verify-scope-css.mjs',
  'tests/js/verify-csp-styles.mjs',
  'tests/js/verify-code-highlight.mjs',
  'tests/js/verify-format-code.mjs',
  'tests/js/verify-utils.mjs',
  'tests/js/verify-progressive-image.mjs',
  'tests/js/verify-section-registry.mjs',
];

let failedSuites = 0;

for (const suite of suites) {
  console.log(`\n=== Running ${suite} ===`);
  const result = spawnSync(process.execPath, ['--import', resolver, suite], {
    cwd: rootDir,
    stdio: 'inherit',
  });

  if (result.status !== 0) {
    failedSuites += 1;
  }
}

console.log('\n====================================');
if (failedSuites === 0) {
  console.log(`ALL ${suites.length} JS TEST SUITES PASSED`);
  process.exit(0);
} else {
  console.error(`${failedSuites}/${suites.length} JS TEST SUITE(S) FAILED`);
  process.exit(1);
}
