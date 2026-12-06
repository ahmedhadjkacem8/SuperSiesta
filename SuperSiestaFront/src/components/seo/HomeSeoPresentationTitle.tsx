import { HOME_SEO_H1 } from "@/lib/routeMetadata";

export default function HomeSeoPresentationTitle({ title }: { title?: string }) {
  return (
    <h1 className="text-balance font-black leading-tight tracking-tight text-2xl sm:text-3xl md:text-4xl">
      {title || HOME_SEO_H1}
    </h1>
  );
}
