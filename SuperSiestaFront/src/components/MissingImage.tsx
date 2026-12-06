import type { CSSProperties } from "react";
import { ImageOff } from "lucide-react";

interface MissingImageProps {
  className?: string;
  label?: string;
  style?: CSSProperties;
}

export default function MissingImage({
  className = "",
  label = "Image indisponible",
  style,
}: MissingImageProps) {
  return (
    <div
      role="img"
      aria-label={label}
      className={`flex items-center justify-center bg-muted text-muted-foreground ${className}`}
      style={style}
    >
      <ImageOff className="h-6 w-6" aria-hidden="true" />
    </div>
  );
}
