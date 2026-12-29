import resolveImageUrl from '../../resources/js/utils/resolveImageUrl.js';
import {
  DATA_TABLES,
  extractArray,
  getDataTableLabel,
  getImageSrc,
  getPlaceholderIcon,
  getPlaceholderImage,
  hasValue,
  normalizeData,
} from '../../resources/js/utils/sectionHelpers.js';

let failures = 0;
const check = (label, actual, expected) => {
  const ok = JSON.stringify(actual) === JSON.stringify(expected);
  if (!ok) failures += 1;
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${label}`);
  if (!ok) console.log(`        expected ${JSON.stringify(expected)}, got ${JSON.stringify(actual)}`);
};

const checkTrue = (label, value) => {
  if (!value) failures += 1;
  console.log(`${value ? 'PASS' : 'FAIL'}  ${label}`);
};

// resolveImageUrl
check('resolveImageUrl null -> null', resolveImageUrl(null), null);
check('resolveImageUrl blank -> null', resolveImageUrl('   '), null);
check('resolveImageUrl https unchanged', resolveImageUrl('https://cdn.example.com/a.webp'), 'https://cdn.example.com/a.webp');
check('resolveImageUrl data URI unchanged', resolveImageUrl('data:image/png;base64,AAA'), 'data:image/png;base64,AAA');
check('resolveImageUrl protocol-relative unchanged', resolveImageUrl('//cdn.example.com/a.png'), '//cdn.example.com/a.png');
check('resolveImageUrl public asset unchanged', resolveImageUrl('/images/logo.png'), '/images/logo.png');
check('resolveImageUrl /storage/ default root', resolveImageUrl('/storage/cms/hero.webp'), '/storage/cms/hero.webp');
check('resolveImageUrl storage/ normalized', resolveImageUrl('storage/cms/hero.webp'), '/storage/cms/hero.webp');
check('resolveImageUrl bare path gets /storage/', resolveImageUrl('cms/hero.webp'), '/storage/cms/hero.webp');
check('resolveImageUrl custom storageUrl strips trailing slash', resolveImageUrl('/storage/cms/hero.webp', 'https://files.dus.org.bd/'), 'https://files.dus.org.bd/cms/hero.webp');

// hasValue
check('hasValue undefined false', hasValue(undefined), false);
check('hasValue whitespace false', hasValue('   '), false);
check('hasValue empty array false', hasValue([]), false);
check('hasValue empty object false', hasValue({}), false);
check('hasValue non-empty string true', hasValue('hello'), true);
check('hasValue number 0 true', hasValue(0), true);
check('hasValue array with item true', hasValue([1]), true);

// normalizeData
check('normalizeData null -> null', normalizeData(null), null);
check('normalizeData unwraps nested data objects', normalizeData({ data: { data: { title: 'Hi' } } }), { title: 'Hi' });
check('normalizeData flat object unchanged', normalizeData({ title: 'Flat' }), { title: 'Flat' });

// extractArray
check('extractArray returns array directly', extractArray([1, 2]), [1, 2]);
check('extractArray finds items key', extractArray({ items: ['a', 'b'] }), ['a', 'b']);
check('extractArray finds fallback array property', extractArray({ cards: [10, 20] }), [10, 20]);
check('extractArray empty object -> []', extractArray({ title: 'none' }), []);

// Placeholders & escaping
const placeholder = getPlaceholderImage(400, 300, 'A & <B> "C"');
checkTrue('getPlaceholderImage returns inline SVG data URI', placeholder.startsWith('data:image/svg+xml;charset=UTF-8,'));
checkTrue('getPlaceholderImage escapes XML entities', decodeURIComponent(placeholder).includes('A &amp; &lt;B&gt;'));
const icon = getPlaceholderIcon('DUSTEST');
checkTrue('getPlaceholderIcon truncates to 3 chars', decodeURIComponent(icon).includes('>DUS<'));
check('getImageSrc returns object src', getImageSrc({ src: '/images/x.png' }), '/images/x.png');
checkTrue('getImageSrc falls back to placeholder when missing', getImageSrc(null).startsWith('data:image/svg+xml'));

// DATA_TABLES labels
check('DATA_TABLES custom_section_data label', getDataTableLabel(DATA_TABLES.CUSTOM_SECTION_DATA), 'Custom Data');
check('DATA_TABLES legacy blog alias label', getDataTableLabel(DATA_TABLES.BLOG), 'Blogs');
check('DATA_TABLES missing label -> None', getDataTableLabel(null), 'None');

console.log(failures === 0 ? '\nALL UTILS CHECKS PASSED' : `\n${failures} UTILS CHECK(S) FAILED`);
process.exit(failures === 0 ? 0 : 1);
