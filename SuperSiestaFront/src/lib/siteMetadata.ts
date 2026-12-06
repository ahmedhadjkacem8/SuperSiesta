const PRODUCTION_SITE_URL = "https://www.siestaofficiel.com";
const PRODUCTION_HOSTS = new Set(["siestaofficiel.com", "www.siestaofficiel.com"]);
const HOME_OG_IMAGE_FALLBACK = "/images/TopRelax-1.jpg";

export function getProductionSiteUrl(
  configuredSiteUrl: string | undefined = import.meta.env.VITE_SITE_URL
): string {
  if (!configuredSiteUrl?.trim()) return PRODUCTION_SITE_URL;

  try {
    const url = new URL(configuredSiteUrl.trim());
    if (url.protocol === "https:" && PRODUCTION_HOSTS.has(url.hostname.toLowerCase())) {
      return url.origin;
    }
  } catch {
    return PRODUCTION_SITE_URL;
  }

  return PRODUCTION_SITE_URL;
}

export function toProductionAbsoluteUrl(
  path: string,
  configuredSiteUrl?: string
): string {
  const siteUrl = getProductionSiteUrl(configuredSiteUrl);
  const parsedUrl = new URL(path, siteUrl);
  return new URL(`${parsedUrl.pathname}${parsedUrl.search}${parsedUrl.hash}`, siteUrl).toString();
}

export function getHomepageOgImage(
  adminOgImage: string | null | undefined,
  configuredSiteUrl?: string
): string {
  const image = adminOgImage?.trim() || HOME_OG_IMAGE_FALLBACK;
  return toProductionAbsoluteUrl(image, configuredSiteUrl);
}

export function isJsonLdData(value: unknown): value is Record<string, unknown> | unknown[] {
  return Array.isArray(value)
    ? value.length > 0
    : typeof value === "object" && value !== null && Object.keys(value).length > 0;
}

export function shouldRenderHomepageFaqJsonLd(adminJsonLd: unknown, isReady: boolean): boolean {
  return isReady && !isJsonLdData(adminJsonLd);
}

export function getHomepageJsonLd(
  adminJsonLd: unknown,
  configuredSiteUrl?: string
): unknown {
  if (isJsonLdData(adminJsonLd)) return adminJsonLd;

  const siteUrl = getProductionSiteUrl(configuredSiteUrl);
  const organizationId = `${siteUrl}/#organization`;

  return {
    "@context": "https://schema.org",
    "@graph": [
      {
        "@type": "Organization",
        "@id": organizationId,
        name: "Super Siesta",
        url: `${siteUrl}/`,
        logo: {
          "@type": "ImageObject",
          url: toProductionAbsoluteUrl("/images/logo.png", siteUrl),
        },
      },
      {
        "@type": "WebSite",
        "@id": `${siteUrl}/#website`,
        name: "Super Siesta",
        url: `${siteUrl}/`,
        publisher: { "@id": organizationId },
      },
    ],
  };
}

export function syncHomepageJsonLd(
  documentRef: Document,
  adminJsonLd: unknown,
  isReady: boolean,
  configuredSiteUrl?: string
): void {
  const markedScripts = Array.from(
    documentRef.querySelectorAll<HTMLScriptElement>("script[data-seo-jsonld-source]")
  );
  const serverAdminScripts = markedScripts.filter(
    (script) => script.dataset.seoJsonldSource === "seo-meta"
      && script.dataset.homeSeoManaged !== "true"
  );
  const serverFallbackScripts = markedScripts.filter(
    (script) => script.dataset.seoJsonldSource === "homepage-fallback"
      && script.dataset.homeSeoManaged !== "true"
  );
  const clientScripts = Array.from(
    documentRef.querySelectorAll<HTMLScriptElement>('script[data-home-seo-managed="true"]')
  );

  if (serverAdminScripts.length > 0) {
    [...serverAdminScripts.slice(1), ...serverFallbackScripts, ...clientScripts]
      .forEach((script) => script.remove());
    return;
  }

  if (!isReady) return;

  const hasAdminJsonLd = isJsonLdData(adminJsonLd);
  if (serverFallbackScripts.length > 0 && !hasAdminJsonLd) {
    [...serverFallbackScripts.slice(1), ...clientScripts].forEach((script) => script.remove());
    return;
  }

  [...serverFallbackScripts, ...clientScripts].forEach((script) => script.remove());

  const source = hasAdminJsonLd ? "seo-meta" : "homepage-fallback";
  const script = documentRef.createElement("script");
  script.type = "application/ld+json";
  script.dataset.seoJsonldSource = source;
  script.dataset.homeSeoManaged = "true";
  script.textContent = JSON.stringify(getHomepageJsonLd(adminJsonLd, configuredSiteUrl))
    .replace(/</g, "\\u003c");
  documentRef.head.appendChild(script);
}
