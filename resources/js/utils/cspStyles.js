// resources/js/utils/cspStyles.js

import { sanitizeCss, scopeCss } from './scopeCss';

/**
 * Read the per-request CSP nonce exposed by `app.blade.php` via `<meta name="csp-nonce">`.
 * Safe to call during SSR (returns `undefined` when `document` is unavailable).
 */
export function getCspNonce() {
  if (typeof document === 'undefined') return undefined;

  const content = document.querySelector('meta[name="csp-nonce"]')?.getAttribute('content');
  const trimmed = typeof content === 'string' ? content.trim() : '';

  return trimmed || undefined;
}

function decodeHtmlEntities(value) {
  return String(value)
    .replace(/&quot;/gi, '"')
    .replace(/&#39;|&#x27;|&apos;/gi, "'")
    .replace(/&lt;/gi, '<')
    .replace(/&gt;/gi, '>')
    .replace(/&amp;/gi, '&');
}

/**
 * Extract embedded `<style>` blocks and inline `style="..."` attributes from sanitized
 * HTML/SVG markup into a single nonce-authenticated stylesheet scoped to `[data-csp-scope="..."]`.
 *
 * Keeps strict production CSP (`style-src-elem 'nonce-...'`, no `'unsafe-inline'`) intact.
 */
export function extractCspSafeStyles(html, scopeId = 'cms') {
  if (typeof html !== 'string' || html === '') {
    return { html: '', css: '' };
  }

  const safeScope = String(scopeId || 'cms').replace(/[^a-zA-Z0-9_-]/g, '') || 'cms';
  const scopeSelector = `[data-csp-scope="${safeScope}"]`;
  const cssBlocks = [];

  // 1. Extract embedded <style>...</style> blocks and scope them to this container.
  let transformed = html.replace(/<style\b[^>]*>([\s\S]*?)<\/style>/gi, (_match, rawCss) => {
    const scoped = scopeCss(rawCss, scopeSelector);
    if (scoped) {
      cssBlocks.push(scoped);
    }
    return '';
  });

  // 2. Extract inline style="..." / style='...' attributes from opening HTML/SVG tags.
  let styleIndex = 0;
  transformed = transformed.replace(/<([a-zA-Z][\w:-]*)(\s[^>]*?)(\/?)>/g, (fullTag, tagName, attrs, selfClose) => {
    const styleAttrPattern = /\sstyle\s*=\s*(?:"([^"]*)"|'([^']*)')/i;
    const match = attrs.match(styleAttrPattern);
    if (!match) return fullTag;

    const rawDecl = match[1] ?? match[2] ?? '';
    const safeDecl = sanitizeCss(decodeHtmlEntities(rawDecl));

    if (!safeDecl) {
      const strippedAttrs = attrs.replace(styleAttrPattern, '');
      return `<${tagName}${strippedAttrs}${selfClose}>`;
    }

    const token = styleIndex;
    styleIndex += 1;

    cssBlocks.push(`${scopeSelector} [data-csp-s="${token}"]{${safeDecl}}`);
    const replacedAttrs = attrs.replace(styleAttrPattern, ` data-csp-s="${token}"`);

    return `<${tagName}${replacedAttrs}${selfClose}>`;
  });

  return {
    html: transformed,
    css: cssBlocks.join('\n').trim(),
  };
}
