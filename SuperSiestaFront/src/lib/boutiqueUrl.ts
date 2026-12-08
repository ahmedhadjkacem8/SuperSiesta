import { normalizeExistingSlug } from "./slug";

export function buildBoutiqueUrl(categorySlugs: string[], filters: URLSearchParams): string {
  const slugs = categorySlugs.map(normalizeExistingSlug);
  const params = new URLSearchParams(filters);
  params.delete("categorie");

  if (slugs.length === 1 && params.size === 0) {
    return `/boutique/${slugs[0]}`;
  }

  if (slugs.length > 0) {
    params.set("categorie", slugs.join(","));
  }

  const query = params.toString();
  return `/boutique${query ? `?${query}` : ""}`;
}
