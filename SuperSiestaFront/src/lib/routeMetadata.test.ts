import { describe, expect, it } from "vitest";
import { getRouteMetadata } from "./routeMetadata";
import { normalizeExistingSlug } from "./slug";

describe("getRouteMetadata", () => {
  it("uses the homepage SEO metadata", () => {
    const metadata = getRouteMetadata("/", "");

    expect(metadata.title).toBe("Matelas et literie haut de gamme en Tunisie | Super Siesta");
    expect(metadata.description).toContain("Super Siesta");
    expect(metadata.title.length).toBeGreaterThanOrEqual(50);
    expect(metadata.title.length).toBeLessThanOrEqual(60);
    expect(metadata.description.length).toBeGreaterThanOrEqual(140);
    expect(metadata.description.length).toBeLessThanOrEqual(160);
  });

  describe("normalizeExistingSlug", () => {
    it.each([
      ["Oreiller Orthopédique Relax Pillow", "oreiller-orthopedique-relax-pillow"],
      ["oreiller-orthop-dique-relax-pillow", "oreiller-orthopedique-relax-pillow"],
      ["top-relax-matelas-visco-lastique", "top-relax-matelas-viscoelastique"],
      ["MATELAS-TENDRESSE+", "matelas-tendresse-plus"],
      ["guide-choisir-matelas", "guide-choisir-matelas"],
    ])("normalizes %s to %s", (slug, expected) => {
      expect(normalizeExistingSlug(slug)).toBe(expected);
    });
  });

  it("returns metadata for a product route using its slug", () => {
    const metadata = getRouteMetadata("/produit/matelas-confort", "");

    expect(metadata.title).toContain("Matelas Confort");
    expect(metadata.description).toContain("Matelas Confort");
  });

  it("uses the category query when navigating within the boutique", () => {
    const metadata = getRouteMetadata("/boutique", "?categorie=orthopedie-medicale");

    expect(metadata.title).toContain("Orthopedie Medicale");
    expect(metadata.description).toContain("orthopedie medicale");
  });

  it("uses the category slug for clean boutique URLs", () => {
    const metadata = getRouteMetadata("/boutique/orthopedie-medicale", "");

    expect(metadata.title).toContain("Orthopedie Medicale");
    expect(metadata.description).toContain("orthopedie medicale");
  });

  it("keeps every route fallback title and description within SEO length targets", () => {
    const routes = [
      ["/", ""],
      ["/boutique", ""],
      ["/boutique", "?categorie=orthopedie-medicale"],
      ["/boutique/orthopedie-medicale", ""],
      ["/commander", ""],
      ["/connexion", ""],
      ["/register", ""],
      ["/mon-compte", ""],
      ["/a-propos", ""],
      ["/contact", ""],
      ["/mentions-legales", ""],
      ["/blog", ""],
      ["/showrooms", ""],
      ["/produit/matelas-confort", ""],
      ["/blog/conseils-sommeil", ""],
      ["/gamme/confort", ""],
      ["/admin/seo", ""],
      ["/inconnue", ""],
    ];

    for (const [pathname, search] of routes) {
      const metadata = getRouteMetadata(pathname, search);

      expect(metadata.title.length, `${pathname} title`).toBeGreaterThanOrEqual(50);
      expect(metadata.title.length, `${pathname} title`).toBeLessThanOrEqual(60);
      expect(metadata.description.length, `${pathname} description`).toBeGreaterThanOrEqual(140);
      expect(metadata.description.length, `${pathname} description`).toBeLessThanOrEqual(160);
    }
  });
});
