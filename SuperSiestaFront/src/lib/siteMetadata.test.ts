import { afterEach, describe, expect, it } from "vitest";
import {
  getHomepageJsonLd,
  getHomepageOgImage,
  getProductionSiteUrl,
  getSchemaPageMetadata,
  shouldRenderHomepageFaqJsonLd,
  syncHomepageJsonLd,
  syncRouteJsonLd,
} from "./siteMetadata";

describe("production site metadata", () => {
  afterEach(() => {
    document.head.innerHTML = "";
  });

  it("uses only the configured production domain", () => {
    expect(getProductionSiteUrl("https://siestaofficiel.com/shop")).toBe("https://siestaofficiel.com");
    expect(getProductionSiteUrl("http://localhost:5173")).toBe("https://siestaofficiel.com");
    expect(getProductionSiteUrl("https://demo.siestaofficiel.com")).toBe("https://siestaofficiel.com");
  });

  it("uses the admin OG image when present and the production fallback when empty", () => {
    expect(getHomepageOgImage("http://localhost:8000/storage/admin.jpg"))
      .toBe("https://siestaofficiel.com/storage/admin.jpg");
    expect(getHomepageOgImage("  "))
      .toBe("https://siestaofficiel.com/images/super-siesta-og.png");
  });

  it("normalizes the brand and appends missing Organization and WebSite schemas", () => {
    const adminJsonLd = { "@type": "CustomSchema", name: "Réglage administrateur" };
    const result = getHomepageJsonLd(adminJsonLd) as { "@graph": Array<Record<string, unknown>> };

    expect(result["@graph"]).toEqual(expect.arrayContaining([
      expect.objectContaining({ "@type": "CustomSchema", name: "Réglage administrateur" }),
      expect.objectContaining({
        "@type": "Organization",
        name: "Super Siesta",
        email: "contact@siestaofficiel.com",
        contactPoint: expect.objectContaining({ email: "contact@siestaofficiel.com" }),
      }),
      expect.objectContaining({ "@type": "WebSite", name: "Super Siesta" }),
    ]));
    expect(getHomepageJsonLd(null)).toMatchObject({
      "@graph": [
        { "@type": "Organization" },
        { "@type": "WebSite" },
      ],
    });
  });

  it("removes invented product availability and review aggregates", () => {
    const result = getHomepageJsonLd({
      "@type": "Product",
      name: "Matelas test",
      aggregateRating: { ratingValue: "5", reviewCount: "4" },
      review: [{ "@type": "Review" }],
      offers: {
        "@type": "Offer",
        price: "500",
        priceCurrency: "TND",
        availability: "https://schema.org/InStock",
        priceValidUntil: "2099-01-01",
      },
    }) as { "@graph": Array<Record<string, unknown>> };
    const product = result["@graph"].find((node) => node["@type"] === "Product");
    const offer = product?.offers as Record<string, unknown>;

    expect(product).not.toHaveProperty("aggregateRating");
    expect(product).not.toHaveProperty("review");
    expect(offer).not.toHaveProperty("availability");
    expect(offer).not.toHaveProperty("priceValidUntil");
    expect(offer.priceCurrency).toBe("TND");
  });

  it("normalizes legacy Organization branding and enforces the canonical contact email", () => {
    const result = getHomepageJsonLd({
      "@type": "Organization",
      name: "Super Siesta Best",
      email: "contact@example.com",
      contactPoint: { "@type": "ContactPoint", email: "contact@example.com" },
    }) as { "@graph": Array<Record<string, unknown>> };
    const organization = result["@graph"].find((node) => node["@type"] === "Organization");

    expect(organization?.name).toBe("Super Siesta");
    expect(organization?.email).toBe("contact@siestaofficiel.com");
    expect(organization?.contactPoint).toMatchObject({ email: "contact@siestaofficiel.com" });
  });

  it("extracts product metadata and creates route breadcrumbs", () => {
    const product = {
      "@type": "Product",
      name: "Relax Plus",
      description: "Description produit réelle.",
      category: "Orthopédique",
      image: "http://localhost:8000/storage/relax.jpg",
    };

    expect(getSchemaPageMetadata(product)).toEqual({
      name: "Relax Plus",
      description: "Description produit réelle.",
      category: "Orthopédique",
      image: "https://siestaofficiel.com/storage/relax.jpg",
    });

    syncRouteJsonLd(document, product, "/produit/relax-plus", "https://siestaofficiel.com/produit/relax-plus", "Relax Plus");
    const graph = JSON.parse(document.querySelector('script[data-seo-jsonld-source="route-managed"]')?.textContent || "{}")["@graph"];
    expect(graph).toEqual(expect.arrayContaining([
      expect.objectContaining({ "@type": "Organization", name: "Super Siesta" }),
      expect.objectContaining({ "@type": "WebSite", name: "Super Siesta" }),
      expect.objectContaining({ "@type": "Product", name: "Relax Plus" }),
      expect.objectContaining({
        "@type": "BreadcrumbList",
        itemListElement: expect.arrayContaining([
          expect.objectContaining({ position: 3, name: "Relax Plus" }),
        ]),
      }),
    ]));
  });

  it("does not preserve an entity schema from the previous route", () => {
    const oldProduct = document.createElement("script");
    oldProduct.type = "application/ld+json";
    oldProduct.dataset.seoJsonldSource = "route-managed";
    oldProduct.textContent = JSON.stringify({
      "@type": "Product",
      name: "Old product",
      url: "https://siestaofficiel.com/produit/old",
    });
    document.head.appendChild(oldProduct);

    syncRouteJsonLd(
      document,
      { "@type": "CollectionPage", name: "Matelas orthopédiques", url: "https://siestaofficiel.com/boutique/orthopedique" },
      "/boutique/orthopedique",
      "https://siestaofficiel.com/boutique/orthopedique",
      "Matelas orthopédiques"
    );
    const graph = JSON.parse(document.querySelector('script[data-seo-jsonld-source="route-managed"]')?.textContent || "{}")["@graph"];

    expect(graph).toEqual(expect.arrayContaining([
      expect.objectContaining({ "@type": "CollectionPage", name: "Matelas orthopédiques" }),
    ]));
    expect(graph).not.toEqual(expect.arrayContaining([
      expect.objectContaining({ "@type": "Product", name: "Old product" }),
    ]));
  });

  it("uses FAQ JSON-LD only after confirming admin JSON-LD is absent", () => {
    expect(shouldRenderHomepageFaqJsonLd(undefined, false)).toBe(false);
    expect(shouldRenderHomepageFaqJsonLd(undefined, true)).toBe(true);
    expect(shouldRenderHomepageFaqJsonLd({ "@type": "FAQPage" }, true)).toBe(false);
  });

  it("keeps a Laravel admin schema instead of adding a duplicate", () => {
    const adminScript = document.createElement("script");
    adminScript.type = "application/ld+json";
    adminScript.dataset.seoJsonldSource = "seo-meta";
    adminScript.textContent = '{"@type":"CustomSchema"}';
    document.head.appendChild(adminScript);

    syncHomepageJsonLd(document, { "@type": "CustomSchema", name: "Client" }, true);

    expect(document.querySelectorAll('script[type="application/ld+json"]')).toHaveLength(1);
    expect(adminScript.textContent).toBe('{"@type":"CustomSchema"}');
  });

  it("adds the fallback only once and replaces it when admin JSON-LD becomes available", () => {
    syncHomepageJsonLd(document, null, true);
    syncHomepageJsonLd(document, null, true);

    expect(document.querySelectorAll('script[data-seo-jsonld-source="homepage-fallback"]')).toHaveLength(1);

    syncHomepageJsonLd(document, { "@type": "CustomSchema" }, true);

    expect(document.querySelectorAll('script[type="application/ld+json"]')).toHaveLength(1);
    expect(document.querySelector('script[data-seo-jsonld-source="seo-meta"]')?.textContent)
      .toContain("CustomSchema");
  });
});
