import assert from 'node:assert/strict';
import {
  IMAGE_PREVIEW_STAGES,
  getImagePreviewUrl,
  getProgressiveImageSources,
} from '../../resources/js/utils/progressiveImage.js';

let passed = 0;

function check(name, actual, expected) {
  assert.deepEqual(actual, expected, name);
  console.log(`PASS  ${name}`);
  passed += 1;
}

check(
  'relative storage path default (low) has no stage query param',
  getImagePreviewUrl('/storage/uploads/photo.jpg'),
  '/image-preview/uploads/photo.jpg',
);

check(
  'relative storage path tiny stage',
  getImagePreviewUrl('/storage/uploads/photo.jpg', IMAGE_PREVIEW_STAGES.TINY),
  '/image-preview/uploads/photo.jpg?stage=tiny',
);

check(
  'relative storage path medium stage',
  getImagePreviewUrl('/storage/uploads/photo.png', IMAGE_PREVIEW_STAGES.MEDIUM),
  '/image-preview/uploads/photo.png?stage=medium',
);

check(
  'relative storage path explicit low stage drops stage param',
  getImagePreviewUrl('/storage/uploads/photo.webp?v=2#hero', IMAGE_PREVIEW_STAGES.LOW),
  '/image-preview/uploads/photo.webp?v=2#hero',
);

check(
  'relative storage path preserves existing query and hash',
  getImagePreviewUrl('/storage/uploads/photo.jpeg?v=2#hero', IMAGE_PREVIEW_STAGES.TINY),
  '/image-preview/uploads/photo.jpeg?v=2&stage=tiny#hero',
);

check(
  'absolute storage URL preserves origin',
  getImagePreviewUrl('https://example.com/storage/blogs/banner.bmp', IMAGE_PREVIEW_STAGES.MEDIUM),
  'https://example.com/image-preview/blogs/banner.bmp?stage=medium',
);

check(
  'unknown stage falls back to clean low URL',
  getImagePreviewUrl('/storage/uploads/photo.jpg', 'huge'),
  '/image-preview/uploads/photo.jpg',
);

check('rejects data URI', getImagePreviewUrl('data:image/png;base64,abc'), null);
check('rejects blob URI', getImagePreviewUrl('blob:https://example.com/123'), null);
check('rejects external non-storage URL', getImagePreviewUrl('https://cdn.example.com/a.jpg'), null);
check('rejects public asset outside /storage/', getImagePreviewUrl('/images/logo.png'), null);
check('rejects SVG under /storage/', getImagePreviewUrl('/storage/icons/logo.svg'), null);
check('rejects GIF under /storage/', getImagePreviewUrl('/storage/media/anim.gif'), null);
check('rejects empty string', getImagePreviewUrl(''), null);
check('rejects null', getImagePreviewUrl(null), null);

check(
  'getProgressiveImageSources returns tiny, low, medium, and original',
  getProgressiveImageSources('/storage/uploads/hero.jpg'),
  {
    tiny: '/image-preview/uploads/hero.jpg?stage=tiny',
    low: '/image-preview/uploads/hero.jpg',
    medium: '/image-preview/uploads/hero.jpg?stage=medium',
    original: '/storage/uploads/hero.jpg',
  },
);

console.log(`\nALL ${passed} PROGRESSIVE IMAGE CHECKS PASSED`);
