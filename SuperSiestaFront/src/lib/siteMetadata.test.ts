import { afterEach, describe, expect, it } from "vitest";
import {
  getHomepageJsonLd,
  getHomepageOgImage,
  getProductionSiteUrl,
  shouldRenderHomepageFaqJsonLd,
  syncHomepageJsonLd,
} from "./siteMetadata";

describe("production site metadata", () => {
  afterEach(() => {
    document.head.innerHTML = "";
  });

  it("uses only the configured production domain", () => {
    expect(getProductionSiteUrl("https://siestaofficiel.com/shop")).toBe("https://siestaofficiel.com");
    expect(getProductionSiteUrl("http://localhost:5173")).toBe("https://www.siestaofficiel.com");
    expect(getProductionSiteUrl("https://demo.siestaofficiel.com")).toBe("https://www.siestaofficiel.com");
  });

  it("uses the admin OG image when present and the production fallback when empty", () => {
    expect(getHomepageOgImage("http://localhost:8000/storage/admin.jpg"))
      .toBe("https://www.siestaofficiel.com/storage/admin.jpg");
    expect(getHomepageOgImage("  "))
      .toBe("https://www.siestaofficiel.com/images/TopRelax-1.jpg");
  });

  it("prefers admin JSON-LD over the Organization/WebSite fallback", () => {
    const adminJsonLd = { "@type": "CustomSchema", name: "Réglage administrateur" };

    expect(getHomepageJsonLd(adminJsonLd)).toBe(adminJsonLd);
    expect(getHomepageJsonLd(null)).toMatchObject({
      "@graph": [
        { "@type": "Organization" },
        { "@type": "WebSite" },
      ],
    });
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
