const KNOWN_BROKEN_SLUGS: Record<string, string> = {
  "m-dico-pillow": "medico-pillow",
  "top-relax-matelas-visco-lastique": "top-relax-matelas-viscoelastique",
  "oreiller-orthop-dique-relax-pillow": "oreiller-orthopedique-relax-pillow",
};

export function normalizeExistingSlug(slug: string): string {
  const lowercaseSlug = slug.toLowerCase();
  const knownSlug = KNOWN_BROKEN_SLUGS[lowercaseSlug];
  if (knownSlug) return knownSlug;

  return slug
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .replace(/[œŒ]/g, (ligature) => ligature === "Œ" ? "Oe" : "oe")
    .replace(/[æÆ]/g, (ligature) => ligature === "Æ" ? "Ae" : "ae")
    .toLowerCase()
    .replace(/\+/g, "-plus-")
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "")
    .slice(0, 60)
    .replace(/-+$/g, "");
}
