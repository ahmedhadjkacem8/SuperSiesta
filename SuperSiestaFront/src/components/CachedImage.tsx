import { useState, useEffect, useCallback } from 'react'
import { getImageUrl, getResponsiveImageSrcSet, getResponsiveImageUrl } from '@/utils/imageUtils'

interface CachedImageProps {
  src: string
  alt: string
  className?: string
  fallback?: string
  width?: number
  height?: number
  onLoad?: () => void
  onError?: () => void
  loading?: "lazy" | "eager"
  fetchPriority?: "high" | "low" | "auto"
  noCache?: boolean
}

export default function CachedImage({
  src,
  alt,
  className,
  fallback,
  width = 768,
  height = 768,
  onLoad,
  onError,
  loading = "lazy",
  fetchPriority = "auto",
  noCache = false,
}: CachedImageProps) {
  const [useOriginal, setUseOriginal] = useState(false)
  const [hasError, setHasError] = useState(false)

  useEffect(() => {
    setUseOriginal(false)
    setHasError(false)
  }, [src])

  const originalUrl = getImageUrl(src)
  let resolvedUrl = useOriginal ? originalUrl : getResponsiveImageUrl(src, width)
  if (noCache && resolvedUrl) {
    const sep = resolvedUrl.includes('?') ? '&' : '?'
    resolvedUrl = `${resolvedUrl}${sep}_=${Date.now()}`
  }

  const srcSet = !useOriginal && !noCache ? getResponsiveImageSrcSet(src, [384, 768, 1200]) : undefined

  const handleLoad = useCallback(() => {
    onLoad?.()
  }, [onLoad])

  const handleError = useCallback(() => {
    if (!useOriginal && resolvedUrl !== originalUrl) {
      setUseOriginal(true)
      return
    }
    setHasError(true)
    onError?.()
  }, [useOriginal, resolvedUrl, originalUrl, onError])

  return (
    <img
      src={hasError ? (fallback || '') : (resolvedUrl || fallback || '')}
      srcSet={hasError ? undefined : srcSet}
      width={width}
      height={height}
      alt={alt}
      className={className}
      onLoad={handleLoad}
      onError={handleError}
      loading={loading}
      referrerPolicy="no-referrer"
      {...({ fetchpriority: fetchPriority } as any)}
      decoding="async"
    />
  )
}
