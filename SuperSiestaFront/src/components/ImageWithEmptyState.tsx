import { useEffect, useState, type ImgHTMLAttributes, type SyntheticEvent } from "react";
import MissingImage from "@/components/MissingImage";
import { getImageUrl, getResponsiveImageSrcSet, getResponsiveImageUrl } from "@/utils/imageUtils";

type ImageWithEmptyStateProps = Omit<ImgHTMLAttributes<HTMLImageElement>, "src"> & {
  src: string | null | undefined;
  responsiveWidth?: number;
  widths?: number[];
};

export default function ImageWithEmptyState({
  src,
  alt,
  className,
  onError,
  responsiveWidth = 768,
  widths = [384, 768, 1200],
  width = 800,
  height = 600,
  loading = "lazy",
  decoding = "async",
  ...imageProps
}: ImageWithEmptyStateProps) {
  const [useOriginal, setUseOriginal] = useState(false);
  const [hasError, setHasError] = useState(false);

  useEffect(() => {
    setUseOriginal(false);
    setHasError(false);
  }, [src]);

  const originalUrl = getImageUrl(src);
  const optimizedUrl = getResponsiveImageUrl(src, responsiveWidth);
  const srcSet = useOriginal ? undefined : getResponsiveImageSrcSet(src, widths);

  if (!src || !originalUrl || hasError) {
    return <MissingImage className={className} label={alt || undefined} style={imageProps.style} />;
  }

  const handleError = (event: SyntheticEvent<HTMLImageElement>) => {
    if (!useOriginal && optimizedUrl !== originalUrl) {
      setUseOriginal(true);
      return;
    }
    setHasError(true);
    onError?.(event);
  };

  return (
    <img
      {...imageProps}
      src={useOriginal ? originalUrl : optimizedUrl}
      srcSet={srcSet}
      width={width}
      height={height}
      loading={loading}
      decoding={decoding}
      alt={alt}
      className={className}
      onError={handleError}
    />
  );
}
