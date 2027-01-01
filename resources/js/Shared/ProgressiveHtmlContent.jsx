import { useEffect, useId, useMemo, useRef } from 'react';
import DOMPurify from 'dompurify';
import { extractCspSafeStyles, getCspNonce } from '../utils/cspStyles';
import { getProgressiveImageSources } from '../utils/progressiveImage';

const ProgressiveHtmlContent = ({ html, className = '', style }) => {
  const contentRef = useRef(null);
  const reactId = useId();
  const scopeId = reactId.replace(/[^a-zA-Z0-9_-]/g, '') || 'cms';
  const cspNonce = getCspNonce();

  const { html: progressiveHtml, css: extractedCss } = useMemo(
    () => prepareProgressiveHtml(html, scopeId),
    [html, scopeId]
  );

  useEffect(() => {
    const images = contentRef.current?.querySelectorAll('img[data-progressive-src]');
    if (!images || images.length === 0) return undefined;

    let cancelled = false;
    const cleanupHandlers = [];

    // Load medium preview and full original immediately in parallel (no waterfall)
    images.forEach((image) => {
      const fullSrc = image.dataset.progressiveSrc;
      const mediumSrc = image.dataset.progressiveMedium;
      if (!fullSrc) return;

      let fullDone = false;

      const applyLoadedClasses = () => {
        image.classList.remove('progressive-img-tiny', 'progressive-img-medium');
        image.classList.add('progressive-img-loaded');
        image.removeAttribute('data-progressive-src');
        image.removeAttribute('data-progressive-medium');
      };

      let mediumImage = null;
      if (mediumSrc) {
        mediumImage = new Image();
        mediumImage.decoding = 'async';
        mediumImage.onload = () => {
          if (cancelled || fullDone) return;
          image.src = mediumSrc;
          image.classList.remove('progressive-img-tiny');
          image.classList.add('progressive-img-medium');
        };
        mediumImage.src = mediumSrc;
      }

      const fullImage = new Image();
      fullImage.decoding = 'async';
      fullImage.onload = () => {
        const swapToFull = () => {
          if (cancelled) return;
          fullDone = true;
          image.src = fullSrc;
          applyLoadedClasses();
        };

        if (typeof fullImage.decode === 'function') {
          fullImage
            .decode()
            .catch(() => {})
            .finally(swapToFull);
        } else {
          swapToFull();
        }
      };
      fullImage.onerror = () => {
        if (cancelled) return;
        fullDone = true;
        image.src = fullSrc;
        applyLoadedClasses();
      };
      fullImage.src = fullSrc;

      cleanupHandlers.push(() => {
        if (mediumImage) {
          mediumImage.onload = null;
          mediumImage.onerror = null;
        }
        fullImage.onload = null;
        fullImage.onerror = null;
      });
    });

    return () => {
      cancelled = true;
      cleanupHandlers.forEach((cleanup) => cleanup());
    };
  }, [progressiveHtml]);

  return (
    <>
      {extractedCss && (
        <style nonce={cspNonce} dangerouslySetInnerHTML={{ __html: extractedCss }} />
      )}
      <div
        ref={contentRef}
        data-csp-scope={scopeId}
        className={className}
        style={style}
        dangerouslySetInnerHTML={{ __html: progressiveHtml }}
      />
    </>
  );
};

function prepareProgressiveHtml(html, scopeId) {
  if (typeof html !== 'string' || html === '') {
    return { html: '', css: '' };
  }

  // Defense-in-depth sanitization before injecting via dangerouslySetInnerHTML
  const cleanHtml = DOMPurify.sanitize(html, {
    FORBID_TAGS: ['script', 'object', 'embed'],
    FORBID_ATTR: ['onerror', 'onload', 'onclick'],
  });

  // Move any embedded <style> blocks or inline style="..." attributes into a
  // single nonce-authenticated <style> block so strict production CSP permits them.
  const { html: styleSafeHtml, css } = extractCspSafeStyles(cleanHtml, scopeId);

  const progressiveHtml = styleSafeHtml.replace(/<img\b[^>]*>/gi, (tag) => {
    if (/\bsrcset\s*=/i.test(tag) || /\bdata-progressive-src\s*=/i.test(tag)) return tag;

    const sourceMatch = tag.match(/\bsrc\s*=\s*(["'])(.*?)\1/i);
    if (!sourceMatch) return tag;

    const originalSrc = sourceMatch[2];
    const { tiny, medium } = getProgressiveImageSources(originalSrc);
    if (!tiny) return tag;

    let updatedTag = tag.replace(sourceMatch[0], `src="${escapeAttribute(tiny)}"`);

    const classMatch = updatedTag.match(/\bclass\s*=\s*(["'])(.*?)\1/i);
    if (classMatch) {
      const existingClasses = classMatch[2].trim();
      const mergedClasses = existingClasses
        ? `${existingClasses} progressive-img progressive-img-tiny`
        : 'progressive-img progressive-img-tiny';
      updatedTag = updatedTag.replace(classMatch[0], `class="${escapeAttribute(mergedClasses)}"`);
    } else {
      updatedTag = updatedTag.replace(/(\/?>)$/, ' class="progressive-img progressive-img-tiny"$1');
    }

    const dataAttrs = [
      medium ? `data-progressive-medium="${escapeAttribute(medium)}"` : '',
      `data-progressive-src="${escapeAttribute(originalSrc)}"`,
    ]
      .filter(Boolean)
      .join(' ');

    return updatedTag.replace(/(\/?>)$/, ` ${dataAttrs}$1`);
  });

  return { html: progressiveHtml, css };
}

function escapeAttribute(value) {
  return value.replace(/&/g, '&amp;').replace(/"/g, '&quot;');
}

export default ProgressiveHtmlContent;
