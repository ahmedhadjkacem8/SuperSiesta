import { useEffect, useState, type ImgHTMLAttributes, type SyntheticEvent } from "react";
import { getImageUrl, getResponsiveImageSrcSet, getResponsiveImageUrl } from "@/utils/imageUtils";
import MissingImage from "@/components/MissingImage";

type ResponsiveImageProps = Omit<ImgHTMLAttributes<HTMLImageElement>, "src" | "srcSet"> & {
  imagePath: string | null | undefined;
  width: number;
  widths: number[];
  intrinsicWidth?: number;
  intrinsicHeight?: number;
};

export default function ResponsiveImage({
  imagePath,
  width,
  widths,
  intrinsicWidth,
  intrinsicHeight,
  fetchPriority,
  onError,
  ...imageProps
}: ResponsiveImageProps) {
  const [useOriginal, setUseOriginal] = useState(false);
  const [imageFailed, setImageFailed] = useState(false);
  const originalUrl = getImageUrl(imagePath);
  const optimizedUrl = getResponsiveImageUrl(imagePath, width);

  useEffect(() => {
    setUseOriginal(false);
    setImageFailed(false);
  }, [imagePath]);

  const handleError = (event: SyntheticEvent<HTMLImageElement>) => {
    onError?.(event);
    if (useOriginal || !imagePath || optimizedUrl === originalUrl) {
      setImageFailed(true);
      return;
    }

    event.currentTarget.closest("picture")
      ?.querySelectorAll("source")
      .forEach((source) => {
        source.removeAttribute("srcset");
        source.removeAttribute("sizes");
      });
    event.currentTarget.removeAttribute("srcset");
    setUseOriginal(true);
  };

  if (!imagePath || imageFailed) {
    return <MissingImage className={imageProps.className} style={imageProps.style} label={imageProps.alt || undefined} />;
  }

  return (
    <img
      {...imageProps}
      {...(fetchPriority ? { fetchpriority: fetchPriority } : {})}
      width={intrinsicWidth ?? width}
      height={intrinsicHeight ?? width}
      src={useOriginal ? originalUrl : optimizedUrl}
      srcSet={useOriginal ? undefined : getResponsiveImageSrcSet(imagePath, widths)}
      loading={imageProps.loading ?? "lazy"}
      decoding={imageProps.decoding ?? "async"}
      onError={handleError}
    />
  );
}
