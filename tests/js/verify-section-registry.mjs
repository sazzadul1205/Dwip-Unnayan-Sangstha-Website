import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const registryPath = path.resolve(__dirname, '../../resources/js/Sections/_runtime/sectionRegistry.js');
const registryDir = path.dirname(registryPath);
const source = fs.readFileSync(registryPath, 'utf8');

let failures = 0;
const fail = (msg) => {
  failures += 1;
  console.log(`FAIL  ${msg}`);
};
const pass = (msg) => {
  console.log(`PASS  ${msg}`);
};

const componentsBlock = source.match(/export const SECTION_COMPONENTS = \{([\s\S]*?)\n\};/);
const configsBlock = source.match(/export const SECTION_CONFIGS = \{([\s\S]*?)\n\};/);

if (!componentsBlock || !configsBlock) {
  console.error('Could not parse SECTION_COMPONENTS or SECTION_CONFIGS in sectionRegistry.js');
  process.exit(1);
}

const componentEntries = [
  ...componentsBlock[1].matchAll(/^\s*([A-Za-z0-9_]+)\s*:\s*lazy\(\(\)\s*=>\s*import\(['"]([^'"]+)['"]\)\)/gm),
];
const configKeys = [...configsBlock[1].matchAll(/^\s*([A-Za-z0-9_]+)\s*:\s*\{/gm)].map((m) => m[1]);

const componentKeys = componentEntries.map((m) => m[1]);
const componentSet = new Set(componentKeys);
const configSet = new Set(configKeys);

if (componentKeys.length > 0) {
  pass(`Parsed ${componentKeys.length} registered section components`);
} else {
  fail('No registered section components found');
}

// 1-to-1 parity check
for (const key of componentKeys) {
  if (!configSet.has(key)) fail(`Component "${key}" missing from SECTION_CONFIGS`);
}
for (const key of configKeys) {
  if (!componentSet.has(key)) fail(`Config "${key}" missing from SECTION_COMPONENTS`);
}
if (failures === 0) {
  pass('SECTION_COMPONENTS and SECTION_CONFIGS keys are in 1-to-1 parity');
}

// File resolution check
const extensions = ['', '.jsx', '.tsx', '.js', '.ts'];
let resolvedCount = 0;
for (const [, name, relImport] of componentEntries) {
  const basePath = path.resolve(registryDir, relImport);
  const exists = extensions.some((ext) => {
    const candidate = `${basePath}${ext}`;
    return fs.existsSync(candidate) && fs.statSync(candidate).isFile();
  });

  if (exists) {
    resolvedCount += 1;
  } else {
    fail(`Import for "${name}" (${relImport}) does not resolve to a file on disk`);
  }
}

if (resolvedCount === componentEntries.length) {
  pass(`All ${resolvedCount} lazy section imports resolve to existing files`);
}

console.log(failures === 0 ? '\nALL SECTION REGISTRY CHECKS PASSED' : `\n${failures} SECTION REGISTRY CHECK(S) FAILED`);
process.exit(failures === 0 ? 0 : 1);
