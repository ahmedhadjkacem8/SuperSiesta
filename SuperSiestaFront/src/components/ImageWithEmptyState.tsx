import { useEffect, useState, type ImgHTMLAttributes, type SyntheticEvent } from "react";
import MissingImage from "@/components/MissingImage";

type ImageWithEmptyStateProps = Omit<ImgHTMLAttributes<HTMLImageElement>, "src"> & {
  src: string | null | undefined;
};

export default function ImageWithEmptyState({
  src,
  alt,
  className,
  onError,
  ...imageProps
}: ImageWithEmptyStateProps) {
  const [hasError, setHasError] = useState(false);

  useEffect(() => {
    setHasError(false);
  }, [src]);

  if (!src || hasError) {
    return <MissingImage className={className} label={alt || undefined} style={imageProps.style} />;
  }

  const handleError = (event: SyntheticEvent<HTMLImageElement>) => {
    setHasError(true);
    onError?.(event);
  };

  return <img {...imageProps} src={src} alt={alt} className={className} onError={handleError} />;
}
