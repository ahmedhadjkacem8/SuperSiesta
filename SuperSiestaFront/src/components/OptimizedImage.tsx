import { useState, useEffect } from 'react'
import { getImageUrl, getResponsiveImageSrcSet, getResponsiveImageUrl } from '@/utils/imageUtils'
import MissingImage from '@/components/MissingImage'

interface OptimizedImageProps {
  src: string | null | undefined
  alt: string
  width?: number
  height?: number
  widths?: number[]
  className?: string
  containerClass?: string
  sizes?: string
  priority?: boolean
  onLoad?: () => void
  onError?: () => void
}

/**
 * Optimized image component with:
 * - /api/media/...?width=XXX WebP responsive srcset
 * - Explicit width & height attributes (CLS = 0)
 * - Lazy loading + async decoding by default (eager + fetchPriority=high when priority=true)
 */
export default function OptimizedImage({
  src,
  alt,
  width = 768,
  height = 768,
  widths = [384, 768, 1200],
  className = 'w-full h-auto',
  containerClass = '',
  sizes = '(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw',
  priority = false,
  onLoad,
  onError,
}: OptimizedImageProps) {
  const [useOriginal, setUseOriginal] = useState(false)
  const [hasError, setHasError] = useState(false)

  useEffect(() => {
    setUseOriginal(false)
    setHasError(false)
  }, [src])

  const originalUrl = getImageUrl(src)
  const optimizedUrl = getResponsiveImageUrl(src, width)
  const srcSet = useOriginal ? undefined : getResponsiveImageSrcSet(src, widths)

  if (!src || !originalUrl || hasError) {
    return (
      <div className={containerClass}>
        <MissingImage className={className} label={alt || undefined} />
      </div>
    )
  }

  return (
    <div className={containerClass}>
      <img
        src={useOriginal ? originalUrl : optimizedUrl}
        srcSet={srcSet}
        sizes={sizes}
        width={width}
        height={height}
        alt={alt}
        className={className}
        loading={priority ? 'eager' : 'lazy'}
        decoding="async"
        {...(priority ? { fetchpriority: 'high' } : {})}
        onLoad={() => onLoad?.()}
        onError={() => {
          if (!useOriginal && optimizedUrl !== originalUrl) {
            setUseOriginal(true)
            return
          }
          setHasError(true)
          onError?.()
        }}
      />
    </div>
  )
}
