// resources/js/Shared/ImagePreloader.jsx

import React, { useState, useEffect, useRef, useMemo, memo } from 'react';
import { Skeleton } from './Skeletons/SkeletonPrimitives';
import { getProgressiveImageSources } from '../utils/progressiveImage';

const FADE_OUT_MS = 550;

/**
 * <ImagePreloader />
 * ------------------------------------------------------------------
 * Drop-in replacement for <img> with multi-stage progressive blur-up
 * loading (tiny LQIP -> medium preview -> crisp original) in parallel.
 *
 * Notes:
 *   - Passes `alt` through to the <img> (and to the error box as aria-label)
 *   - If `aspectRatio` is provided, wrapper reserves space (no CLS)
 *   - `priority` -> eager + fetchPriority="high", uses tiny -> full (skips medium for fast LCP)
 *   - `progressive` -> toggles progressive blur-up previews (default: true)
 *   - `fallbackSrc` is tried once before showing the error box
 */
const ImagePreloader = ({
  src,
  alt = '',
  className = '',
  wrapperClassName = '',
  skeletonClassName = '',
  aspectRatio,
  objectFit = 'cover',
  eager = false,
  priority = false,
  progressive = true,
  fallbackSrc,
  onLoad,
  onError,
  style,
  ...rest
}) => {
  const [isLoaded, setIsLoaded] = useState(false);
  const [fadeComplete, setFadeComplete] = useState(false);
  const [hasError, setHasError] = useState(false);
  const [tinyLoaded, setTinyLoaded] = useState(false);
  const [mediumLoaded, setMediumLoaded] = useState(false);
  const [currentSrc, setCurrentSrc] = useState(src);
  const imgRef = useRef(null);
  const activeSrcRef = useRef(src);
  const fadeTimerRef = useRef(null);

  // Don't show skeleton or previews for data: URIs (placeholders) — they load instantly
  const isDataUri = typeof currentSrc === 'string' && currentSrc.startsWith('data:');

  const sources = useMemo(() => {
    if (!progressive || isDataUri) {
      return { tiny: null, medium: null };
    }
    return getProgressiveImageSources(currentSrc);
  }, [currentSrc, progressive, isDataUri]);

  const tinySrc = sources.tiny;
  const mediumSrc = priority ? null : sources.medium;
  const resolvedObjectFit = style?.objectFit || objectFit;

  const clearFadeTimer = () => {
    if (fadeTimerRef.current !== null) {
      clearTimeout(fadeTimerRef.current);
      fadeTimerRef.current = null;
    }
  };

  // Reset when `src` changes
  useEffect(() => {
    clearFadeTimer();
    activeSrcRef.current = src;

    if (!src) {
      setCurrentSrc(src);
      setHasError(false);
      setIsLoaded(false);
      setFadeComplete(false);
      setTinyLoaded(false);
      setMediumLoaded(false);
      return undefined;
    }

    setCurrentSrc(src);
    setHasError(false);
    setTinyLoaded(false);
    setMediumLoaded(false);

    // If cached, `onLoad` may not fire — check synchronously
    const img = imgRef.current;
    if (img && img.getAttribute('src') === src && img.complete && img.naturalHeight !== 0) {
      setIsLoaded(true);
      setFadeComplete(true);
    } else {
      setIsLoaded(false);
      setFadeComplete(false);
    }

    return clearFadeTimer;
  }, [src]);

  // Clear fade timer on unmount
  useEffect(() => clearFadeTimer, []);

  const handleLoad = (e) => {
    const img = e.currentTarget;
    const loadedSrc = currentSrc;
    activeSrcRef.current = loadedSrc;

    const finalize = () => {
      if (activeSrcRef.current !== loadedSrc) return;
      setIsLoaded(true);
      clearFadeTimer();
      fadeTimerRef.current = setTimeout(() => {
        if (activeSrcRef.current === loadedSrc) {
          setFadeComplete(true);
        }
      }, FADE_OUT_MS);
      onLoad?.(e);
    };

    if (typeof img?.decode === 'function') {
      img
        .decode()
        .catch(() => {})
        .finally(finalize);
    } else {
      finalize();
    }
  };

  const handleError = (e) => {
    clearFadeTimer();
    if (fallbackSrc && currentSrc !== fallbackSrc) {
      activeSrcRef.current = fallbackSrc;
      setCurrentSrc(fallbackSrc);
      setIsLoaded(false);
      setFadeComplete(false);
      setTinyLoaded(false);
      setMediumLoaded(false);
      return;
    }
    setHasError(true);
    onError?.(e);
  };

  const handleTinyLoad = () => {
    setTinyLoaded(true);
  };

  const handleMediumLoad = () => {
    if (!isLoaded) {
      setMediumLoaded(true);
    }
  };

  const showSkeleton = !tinyLoaded && !mediumLoaded && !isLoaded && !hasError && !isDataUri;
  const showTinyLayer = Boolean(tinySrc) && !fadeComplete && !hasError;
  const showMediumLayer = Boolean(mediumSrc) && !fadeComplete && !hasError && (mediumLoaded || !isLoaded);
  const fullVisibilityClass = tinySrc
    ? isLoaded || isDataUri
      ? 'opacity-100'
      : 'opacity-0'
    : isLoaded || isDataUri
      ? 'opacity-100 blur-0'
      : 'opacity-0 blur-sm';

  return (
    <div
      className={`relative overflow-hidden ${wrapperClassName}`}
      style={aspectRatio ? { aspectRatio } : undefined}
    >
      {showSkeleton && (
        <Skeleton
          className={`absolute inset-0 w-full h-full ${skeletonClassName}`}
          rounded="rounded-none"
          aria-hidden="true"
        />
      )}

      {showTinyLayer && (
        <img
          src={tinySrc}
          alt=""
          aria-hidden="true"
          loading={eager || priority ? 'eager' : 'lazy'}
          fetchPriority={priority ? 'high' : 'auto'}
          decoding="async"
          onLoad={handleTinyLoad}
          className={`absolute inset-0 h-full w-full pointer-events-none select-none blur-lg scale-105 transition-opacity duration-300 ease-out motion-reduce:transition-none ${
            tinyLoaded ? 'opacity-100' : 'opacity-0'
          }`}
          style={{ objectFit: resolvedObjectFit }}
        />
      )}

      {showMediumLayer && (
        <img
          src={mediumSrc}
          alt=""
          aria-hidden="true"
          loading={eager ? 'eager' : 'lazy'}
          decoding="async"
          onLoad={handleMediumLoad}
          className={`absolute inset-0 h-full w-full pointer-events-none select-none blur-[2px] scale-[1.01] transition-opacity duration-400 ease-out motion-reduce:transition-none ${
            mediumLoaded ? 'opacity-100' : 'opacity-0'
          }`}
          style={{ objectFit: resolvedObjectFit }}
        />
      )}

      {!hasError && currentSrc && (
        <img
          ref={imgRef}
          src={currentSrc}
          alt={alt}
          loading={eager || priority ? 'eager' : 'lazy'}
          fetchPriority={priority ? 'high' : 'auto'}
          decoding="async"
          onLoad={handleLoad}
          onError={handleError}
          className={`${className} transition-[opacity,transform,filter] duration-500 ease-out motion-reduce:transition-none ${fullVisibilityClass}`}
          style={{ objectFit, ...style }}
          {...rest}
        />
      )}

      {hasError && (
        <div
          className="absolute inset-0 flex items-center justify-center bg-gray-100 text-gray-400 text-xs sm:text-sm"
          role="img"
          aria-label={alt || 'Image unavailable'}
        >
          <span>Image unavailable</span>
        </div>
      )}
    </div>
  );
};

export default memo(ImagePreloader);
