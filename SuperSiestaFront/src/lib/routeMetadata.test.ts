import { describe, expect, it } from "vitest";
import { getRouteMetadata } from "./routeMetadata";
import { normalizeExistingSlug } from "./slug";

describe("getRouteMetadata", () => {
  it("uses the homepage SEO metadata", () => {
    const metadata = getRouteMetadata("/", "");

    expect(metadata.title).toBe("Matelas et literie en Tunisie : modèles | Super Siesta");
    expect(metadata.description).toContain("Super Siesta");
    expect(metadata.title.length).toBeGreaterThanOrEqual(50);
    expect(metadata.title.length).toBeLessThanOrEqual(60);
    expect(metadata.description.length).toBeGreaterThanOrEqual(120);
    expect(metadata.description.length).toBeLessThanOrEqual(155);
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

  it("uses the real product name, type, and description when schema data is available", () => {
    const metadata = getRouteMetadata("/produit/relax-plus", "", {
      name: "Matelas Relax+",
      category: "Orthopédique",
      description: "Découvrez le matelas Relax+ et ses caractéristiques disponibles dans cette fiche produit.",
    });

    expect(metadata.title).toContain("Relax+ | Matelas Orthopédique en Tunisie");
    expect(metadata.description).toContain("matelas Relax+");
    expect(metadata.title.length).toBeGreaterThanOrEqual(50);
    expect(metadata.title.length).toBeLessThanOrEqual(60);
    expect(metadata.description.length).toBeGreaterThanOrEqual(120);
    expect(metadata.description.length).toBeLessThanOrEqual(155);
  });

  it("does not repeat a generic Matelas category in product titles", () => {
    const metadata = getRouteMetadata("/produit/matelas-ortho-test", "", {
      name: "Matelas Ortho Test",
      category: "Matelas",
    });

    expect(metadata.title).toBe("Matelas Ortho Test | Matelas en Tunisie | Super Siesta");
  });

  it("uses the category query when navigating within the boutique", () => {
    const metadata = getRouteMetadata("/boutique", "?categorie=orthopedique");

    expect(metadata.title).toContain("Orthopedique");
    expect(metadata.description).toContain("orthopedique");
  });

  it("uses the category slug for clean boutique URLs", () => {
    const metadata = getRouteMetadata("/boutique/orthopedique", "");

    expect(metadata.title).toContain("Orthopedique");
    expect(metadata.description).toContain("orthopedique");
  });

  it("keeps every route fallback title and description within SEO length targets", () => {
    const routes = [
      ["/", ""],
      ["/boutique", ""],
      ["/boutique", "?categorie=orthopedique"],
      ["/boutique/orthopedique", ""],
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
      expect(metadata.description.length, `${pathname} description`).toBeGreaterThanOrEqual(120);
      expect(metadata.description.length, `${pathname} description`).toBeLessThanOrEqual(155);
    }
  });

  it("keeps canonical template titles distinct", () => {
    const routes = [
      ["/", ""],
      ["/boutique", ""],
      ["/boutique/orthopedique", ""],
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
    ];
    const titles = routes.map(([pathname, search]) => getRouteMetadata(pathname, search).title);

    expect(new Set(titles).size).toBe(titles.length);
  });
});
