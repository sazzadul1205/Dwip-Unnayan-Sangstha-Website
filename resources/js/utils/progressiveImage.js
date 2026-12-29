// resources/js/utils/progressiveImage.js

export const IMAGE_PREVIEW_STAGES = Object.freeze({
  TINY: 'tiny',
  LOW: 'low',
  MEDIUM: 'medium',
});

const SUPPORTED_RASTER_EXT = /\.(?:jpe?g|png|webp|bmp)$/i;

/**
 * Build a progressive preview URL (`/image-preview/...`) for a stored `/storage/...` raster image.
 * Returns null for non-storage URLs, data/blob URIs, SVGs, GIFs, or invalid inputs.
 */
export function getImagePreviewUrl(src, stage = IMAGE_PREVIEW_STAGES.LOW) {
  if (typeof src !== 'string' || !src.trim()) return null;

  const trimmed = src.trim();
  if (/^(?:data:|blob:)/i.test(trimmed)) return null;

  try {
    const isAbsolute = /^https?:\/\//i.test(trimmed);
    const url = new URL(trimmed, 'http://localhost');

    if (!url.pathname.startsWith('/storage/')) return null;
    if (!SUPPORTED_RASTER_EXT.test(url.pathname)) return null;

    url.pathname = url.pathname.replace(/^\/storage\//, '/image-preview/');

    if (stage === IMAGE_PREVIEW_STAGES.TINY || stage === IMAGE_PREVIEW_STAGES.MEDIUM) {
      url.searchParams.set('stage', stage);
    } else {
      url.searchParams.delete('stage');
    }

    return isAbsolute ? url.href : `${url.pathname}${url.search}${url.hash}`;
  } catch {
    return null;
  }
}

/**
 * Return progressive preview stage URLs alongside the original image URL.
 */
export function getProgressiveImageSources(src) {
  return {
    tiny: getImagePreviewUrl(src, IMAGE_PREVIEW_STAGES.TINY),
    low: getImagePreviewUrl(src, IMAGE_PREVIEW_STAGES.LOW),
    medium: getImagePreviewUrl(src, IMAGE_PREVIEW_STAGES.MEDIUM),
    original: src,
  };
}
