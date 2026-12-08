const PRODUCTION_SITE_URL = "https://siestaofficiel.com";
const PRODUCTION_HOSTS = new Set(["siestaofficiel.com", "www.siestaofficiel.com"]);
const HOME_OG_IMAGE_FALLBACK = "/images/super-siesta-og.png";
const ORGANIZATION_ID = `${PRODUCTION_SITE_URL}/#organization`;
const WEBSITE_ID = `${PRODUCTION_SITE_URL}/#website`;

export interface SchemaPageMetadata {
  name?: string;
  description?: string;
  image?: string;
  category?: string;
}

export function getProductionSiteUrl(
  configuredSiteUrl: string | undefined = import.meta.env.VITE_SITE_URL
): string {
  if (!configuredSiteUrl?.trim()) return PRODUCTION_SITE_URL;

  try {
    const url = new URL(configuredSiteUrl.trim());
    if (url.protocol === "https:" && PRODUCTION_HOSTS.has(url.hostname.toLowerCase())) {
      return PRODUCTION_SITE_URL;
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
  return new URL(parsedUrl.pathname, siteUrl).toString();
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

function getSchemaNodes(value: unknown): Record<string, unknown>[] {
  if (Array.isArray(value)) {
    return value.flatMap((item) => getSchemaNodes(item));
  }
  if (!value || typeof value !== "object") return [];
  const schema = value as Record<string, unknown>;
  if (Array.isArray(schema["@graph"])) {
    return schema["@graph"].flatMap((item) => getSchemaNodes(item));
  }
  return [schema];
}

function normalizeSchemaNode(value: Record<string, unknown>, siteUrl: string): Record<string, unknown> {
  const normalized: Record<string, unknown> = {};
  for (const [key, item] of Object.entries(value)) {
    if (Array.isArray(item)) {
      normalized[key] = item.map((entry) => (
        typeof entry === "string" && (key === "image" || key === "logo")
          ? toProductionAbsoluteUrl(entry, siteUrl)
          : entry && typeof entry === "object"
            ? normalizeSchemaNode(entry as Record<string, unknown>, siteUrl)
            : entry
      ));
    } else if (item && typeof item === "object") {
      normalized[key] = normalizeSchemaNode(item as Record<string, unknown>, siteUrl);
    } else if ((key === "image" || key === "logo") && typeof item === "string") {
      normalized[key] = toProductionAbsoluteUrl(item, siteUrl);
    } else if ((key === "url" || key === "@id") && typeof item === "string" && /^https?:\/\//i.test(item)) {
      try {
        const parsed = new URL(item);
        const host = parsed.hostname.toLowerCase();
        normalized[key] = PRODUCTION_HOSTS.has(host) || host.endsWith(".siestaofficiel.com")
          ? `${siteUrl}${parsed.pathname}${parsed.hash}`
          : item;
      } catch (error) {
        console.error("Unable to normalize a structured-data URL.", error);
        normalized[key] = item;
      }
    } else {
      normalized[key] = item;
    }
  }

  const typeValue = normalized["@type"];
  const types = Array.isArray(typeValue) ? typeValue : [typeValue];
  if (types.some((type) => ["Organization", "Brand", "WebSite"].includes(String(type)))) {
    normalized.name = "Super Siesta";
  }
  if (types.includes("Organization") || types.includes("ContactPoint")) {
    normalized.email = "contact@siestaofficiel.com";
  }
  if (types.includes("Product")) {
    delete normalized.aggregateRating;
    delete normalized.review;
    if (Array.isArray(normalized.offers)) {
      normalized.offers = normalized.offers.filter((offer) => (
        offer && typeof offer === "object"
          && Number((offer as Record<string, unknown>).price) > 0
      ));
      if (normalized.offers.length === 0) delete normalized.offers;
    } else if (normalized.offers && typeof normalized.offers === "object"
      && Number((normalized.offers as Record<string, unknown>).price) <= 0) {
      delete normalized.offers;
    }
  }
  if (types.includes("Offer")) {
    delete normalized.availability;
    delete normalized.priceValidUntil;
    if (Number(normalized.price) > 0) normalized.priceCurrency = "TND";
  }

  return normalized;
}

function normalizeSchema(value: unknown, siteUrl: string): Record<string, unknown>[] {
  return getSchemaNodes(value).map((node) => normalizeSchemaNode(node, siteUrl));
}

function isCurrentRouteSchema(node: Record<string, unknown>, canonicalUrl: string): boolean {
  const typeValue = node["@type"];
  const types = Array.isArray(typeValue) ? typeValue : [typeValue];
  if (types.some((type) => ["Organization", "WebSite"].includes(String(type)))) return true;

  const nodeUrl = typeof node.url === "string"
    ? node.url
    : typeof node["@id"] === "string"
      ? node["@id"]
      : "";
  if (!nodeUrl) return false;

  try {
    const nodePath = new URL(nodeUrl).pathname.replace(/\/+$/, "") || "/";
    const canonicalPath = new URL(canonicalUrl).pathname.replace(/\/+$/, "") || "/";
    return nodePath === canonicalPath;
  } catch (error) {
    console.error("Unable to compare structured-data URL with the current route.", error);
    return false;
  }
}

function withSiteSchemas(
  nodes: Record<string, unknown>[],
  siteUrl: string,
  includeBreadcrumbs: boolean,
  pathname = "/",
  canonicalUrl = `${siteUrl}/`,
  pageTitle = "Accueil"
): Record<string, unknown> {
  const organization: Record<string, unknown> = {
    "@type": "Organization",
    "@id": `${siteUrl}/#organization`,
    name: "Super Siesta",
    url: `${siteUrl}/`,
    email: "contact@siestaofficiel.com",
    logo: {
      "@type": "ImageObject",
      url: toProductionAbsoluteUrl("/images/logo.png", siteUrl),
    },
    contactPoint: {
      "@type": "ContactPoint",
      contactType: "customer service",
      email: "contact@siestaofficiel.com",
      availableLanguage: ["French", "Arabic"],
    },
  };
  const website: Record<string, unknown> = {
    "@type": "WebSite",
    "@id": `${siteUrl}/#website`,
    name: "Super Siesta",
    url: `${siteUrl}/`,
    publisher: { "@id": `${siteUrl}/#organization` },
  };
  const pageNodes = nodes.filter((node) => {
    const type = node["@type"];
    const types = Array.isArray(type) ? type : [type];
    return !types.some((item) => ["Organization", "WebSite", "BreadcrumbList"].includes(String(item)));
  });
  for (const type of ["Product", "Article", "CollectionPage", "WebPage"]) {
    const matching = pageNodes.filter((node) => {
      const nodeType = node["@type"];
      return (Array.isArray(nodeType) ? nodeType : [nodeType]).includes(type);
    });
    if (matching.length > 1) {
      const last = matching[matching.length - 1];
      for (let index = pageNodes.length - 1; index >= 0; index -= 1) {
        const nodeType = pageNodes[index]["@type"];
        if ((Array.isArray(nodeType) ? nodeType : [nodeType]).includes(type)) {
          pageNodes.splice(index, 1);
        }
      }
      pageNodes.push(last);
    }
  }
  const graph: Record<string, unknown>[] = [
    { ...organization, "@id": ORGANIZATION_ID },
    { ...website, "@id": WEBSITE_ID },
    ...pageNodes,
  ];

  if (includeBreadcrumbs) {
    const normalizedPath = pathname.split("?")[0].split("/").filter(Boolean);
    const entries: Array<{ name: string; url: string }> = [
      { name: "Accueil", url: `${siteUrl}/` },
    ];
    if (normalizedPath.length > 1) {
      const parentPath = `/${normalizedPath[0]}`;
      const parentLabels: Record<string, string> = {
        boutique: "Boutique",
        blog: "Blog",
        gamme: "Gammes",
      };
      entries.push({
        name: parentLabels[normalizedPath[0].toLowerCase()] || formatBreadcrumbLabel(normalizedPath[0]),
        url: `${siteUrl}${parentPath}`,
      });
    }
    if (normalizedPath.length > 0) {
      entries.push({ name: pageTitle, url: canonicalUrl });
    }
    graph.push({
      "@type": "BreadcrumbList",
      itemListElement: entries.map((entry, index) => ({
        "@type": "ListItem",
        position: index + 1,
        name: entry.name,
        item: entry.url,
      })),
    });
  }

  return { "@context": "https://schema.org", "@graph": graph };
}

function formatBreadcrumbLabel(value: string): string {
  return value
    .split(/[-_]+/)
    .filter(Boolean)
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join(" ");
}

export function getSchemaPageMetadata(value: unknown, configuredSiteUrl?: string): SchemaPageMetadata {
  const nodes = normalizeSchema(value, getProductionSiteUrl(configuredSiteUrl));
  const pageNode = nodes.find((node) => {
    const type = node["@type"];
    const types = Array.isArray(type) ? type : [type];
    return types.some((item) => ["Product", "Article", "CollectionPage", "WebPage"].includes(String(item)));
  });
  if (!pageNode) return {};

  const rawImage = pageNode.image;
  const image = typeof rawImage === "string"
    ? rawImage
    : Array.isArray(rawImage) && typeof rawImage[0] === "string"
      ? rawImage[0]
      : rawImage && typeof rawImage === "object" && typeof (rawImage as Record<string, unknown>).url === "string"
        ? String((rawImage as Record<string, unknown>).url)
        : undefined;

  return {
    name: String(pageNode.name || pageNode.headline || ""),
    description: String(pageNode.description || ""),
    image,
    category: typeof pageNode.category === "string" ? pageNode.category : undefined,
  };
}

export function shouldRenderHomepageFaqJsonLd(adminJsonLd: unknown, isReady: boolean): boolean {
  return isReady && !isJsonLdData(adminJsonLd);
}

export function getHomepageJsonLd(
  adminJsonLd: unknown,
  configuredSiteUrl?: string
): unknown {
  const siteUrl = getProductionSiteUrl(configuredSiteUrl);
  return withSiteSchemas(
    normalizeSchema(isJsonLdData(adminJsonLd) ? adminJsonLd : null, siteUrl),
    siteUrl,
    false
  );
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

export function syncRouteJsonLd(
  documentRef: Document,
  pageSchema: unknown,
  pathname: string,
  canonicalUrl: string,
  pageTitle: string,
  configuredSiteUrl?: string
): void {
  const siteUrl = getProductionSiteUrl(configuredSiteUrl);
  const currentScripts = Array.from(
    documentRef.querySelectorAll<HTMLScriptElement>("script[data-seo-jsonld-source]")
  );
  const currentSchemas: unknown[] = [];

  for (const script of currentScripts) {
    try {
      currentSchemas.push(JSON.parse(script.textContent || "null"));
    } catch (error) {
      console.error("Unable to parse existing structured data before route update.", error);
    }
  }

  const existingNodes = normalizeSchema(currentSchemas, siteUrl)
    .filter((node) => isCurrentRouteSchema(node, canonicalUrl));
  const nodes = [
    ...existingNodes,
    ...normalizeSchema(isJsonLdData(pageSchema) ? pageSchema : null, siteUrl),
  ];
  currentScripts.forEach((script) => script.remove());

  const script = documentRef.createElement("script");
  script.type = "application/ld+json";
  script.dataset.seoJsonldSource = "route-managed";
  script.textContent = JSON.stringify(
    withSiteSchemas(nodes, siteUrl, true, pathname, canonicalUrl, pageTitle)
  ).replace(/</g, "\\u003c");
  documentRef.head.appendChild(script);
}
