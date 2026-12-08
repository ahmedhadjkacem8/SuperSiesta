const sitemapUrl = process.argv[2] ?? "https://siestaofficiel.com/sitemap.xml";
const canonicalSiteUrl = new URL(process.argv[3] ?? new URL(sitemapUrl).origin).origin;

function decodeEntities(value) {
  return value.replace(/&(#x[\da-f]+|#\d+|amp|lt|gt|quot|apos);/gi, (entity, code) => {
    if (code[0] !== "#") {
      return {
        amp: "&",
        lt: "<",
        gt: ">",
        quot: '"',
        apos: "'",
      }[code.toLowerCase()];
    }

    const number = code[1].toLowerCase() === "x"
      ? Number.parseInt(code.slice(2), 16)
      : Number.parseInt(code.slice(1), 10);
    try {
      return String.fromCodePoint(number);
    } catch {
      return entity;
    }
  });
}

function getAttribute(tag, name) {
  const escapedName = name.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
  const match = tag.match(new RegExp(`\\b${escapedName}\\s*=\\s*(?:"([^"]*)"|'([^']*)'|([^\\s>]+))`, "i"));
  return match ? decodeEntities(match[1] ?? match[2] ?? match[3]) : null;
}

const sitemapResponse = await fetch(sitemapUrl, {
  headers: { "User-Agent": "Googlebot" },
});
if (!sitemapResponse.ok) {
  throw new Error(`Sitemap returned HTTP ${sitemapResponse.status}: ${sitemapUrl}`);
}
if (!(sitemapResponse.headers.get("content-type") ?? "").toLowerCase().includes("xml")) {
  throw new Error(`Sitemap Content-Type is not XML: ${sitemapResponse.headers.get("content-type")}`);
}

const sitemapXml = await sitemapResponse.text();
const urls = [...sitemapXml.matchAll(/<loc\b[^>]*>([\s\S]*?)<\/loc>/gi)]
  .map((match) => decodeEntities(match[1].trim()));
if (urls.length === 0) {
  throw new Error(`No <loc> URLs found in sitemap: ${sitemapUrl}`);
}

const failures = [];
const uniqueUrls = new Set(urls);
if (uniqueUrls.size !== urls.length) {
  failures.push("Sitemap contains duplicate URLs.");
  console.error("FAIL Sitemap contains duplicate URLs.");
}
for (const url of urls) {
  try {
    if (new URL(url).search) {
      failures.push(`Sitemap URL contains a query string: ${url}`);
      console.error(`FAIL Sitemap URL contains a query string: ${url}`);
    }
  } catch (error) {
    failures.push(`Invalid sitemap URL ${url}: ${error.message}`);
    console.error(`FAIL Invalid sitemap URL ${url}: ${error.message}`);
  }
}

function getCanonical(html, responseUrl) {
  const canonicals = [...html.matchAll(/<link\b[^>]*>/gi)]
    .map((match) => match[0])
    .filter((tag) => (getAttribute(tag, "rel") ?? "").toLowerCase().split(/\s+/).includes("canonical"))
    .map((tag) => getAttribute(tag, "href"))
    .filter(Boolean);
  return canonicals.length === 1 ? new URL(canonicals[0], responseUrl).href : null;
}

for (const url of urls) {
  const issues = [];
  const isCategoryUrl = /^\/boutique\/[^/]+\/?$/.test(new URL(url).pathname);
  try {
    const response = await fetch(url, {
      headers: { "User-Agent": "Googlebot" },
      redirect: "manual",
    });
    const html = await response.text();

    if (response.status !== 200) {
      issues.push(`HTTP ${response.status}`);
    }
    if (!(response.headers.get("content-type") ?? "").toLowerCase().includes("text/html")) {
      issues.push("Content-Type is not HTML");
    }
    if (/\bnoindex\b/i.test(response.headers.get("x-robots-tag") ?? "")) {
      issues.push("X-Robots-Tag contains noindex");
    }

    const metaTags = [...html.matchAll(/<meta\b[^>]*>/gi)].map((match) => match[0]);
    if (metaTags.some((tag) => {
      const name = (getAttribute(tag, "name") ?? "").toLowerCase();
      const content = getAttribute(tag, "content") ?? "";
      return ["robots", "googlebot"].includes(name) && /\bnoindex\b/i.test(content);
    })) {
      issues.push("robots meta contains noindex");
    }

    const canonical = getCanonical(html, response.url);
    if (canonical === null) {
      issues.push("Expected exactly one canonical URL");
    } else {
      const sitemapLocation = new URL(url);
      const expectedCanonical = new URL(
        `${sitemapLocation.pathname}${sitemapLocation.search}`,
        canonicalSiteUrl
      ).href;
      if (canonical !== expectedCanonical) {
        issues.push(`Canonical mismatch: ${canonical}`);
      }
    }

    if (isCategoryUrl) {
      const h1Tags = [...html.matchAll(/<h1\b[^>]*>([\s\S]*?)<\/h1>/gi)];
      const h1Text = h1Tags[0]?.[1].replace(/<[^>]*>/g, "").trim() ?? "";
      if (h1Tags.length !== 1 || !h1Text) {
        issues.push("Expected exactly one non-empty category H1");
      }

      const jsonLdScripts = [...html.matchAll(/<script\b[^>]*>[\s\S]*?<\/script>/gi)]
        .filter((match) => (getAttribute(match[0].slice(0, match[0].indexOf(">") + 1), "type") ?? "").toLowerCase() === "application/ld+json");
      const hasValidJsonLd = jsonLdScripts.some((match) => {
        const content = match[0].slice(match[0].indexOf(">") + 1, match[0].lastIndexOf("</script>")).trim();
        try {
          JSON.parse(content);
          return true;
        } catch {
          return false;
        }
      });
      if (!hasValidJsonLd) {
        issues.push("Expected valid application/ld+json structured data");
      }
    }
  } catch (error) {
    issues.push(error.message);
  }

  if (issues.length > 0) {
    failures.push(`${url}: ${issues.join("; ")}`);
    console.error(`FAIL ${url}: ${issues.join("; ")}`);
  } else {
    const categoryChecks = isCategoryUrl ? ", one H1, valid JSON-LD" : "";
    console.log(`PASS ${url}: 200, indexable, self-canonical${categoryChecks}`);
  }
}

const sitemapOrigin = new URL(sitemapUrl).origin;
const categorySlugs = urls
  .map((url) => new URL(url))
  .filter((url) => /^\/boutique\/[^/]+\/?$/.test(url.pathname))
  .map((url) => decodeURIComponent(url.pathname.split("/").filter(Boolean)[1]));

for (const slug of categorySlugs) {
  const legacyUrl = new URL("/boutique", sitemapOrigin);
  legacyUrl.searchParams.set("categorie", slug);
  try {
    const redirectResponse = await fetch(legacyUrl, {
      headers: { "User-Agent": "Googlebot" },
      redirect: "manual",
    });
    const location = redirectResponse.headers.get("location");
    const expectedUrl = new URL(`/boutique/${slug}`, sitemapOrigin).href;
    if (redirectResponse.status !== 301 || !location || new URL(location, legacyUrl).href !== expectedUrl) {
      failures.push(`${legacyUrl}: expected one 301 redirect to ${expectedUrl}`);
      console.error(`FAIL ${legacyUrl}: expected one 301 redirect to ${expectedUrl}`);
      continue;
    }

    const targetResponse = await fetch(expectedUrl, {
      headers: { "User-Agent": "Googlebot" },
      redirect: "manual",
    });
    if (targetResponse.status !== 200) {
      failures.push(`${expectedUrl}: redirect target returned HTTP ${targetResponse.status}`);
      console.error(`FAIL ${expectedUrl}: redirect target returned HTTP ${targetResponse.status}`);
    } else {
      console.log(`PASS ${legacyUrl}: one 301 to a 200 canonical URL`);
    }
  } catch (error) {
    failures.push(`${legacyUrl}: ${error.message}`);
    console.error(`FAIL ${legacyUrl}: ${error.message}`);
  }
}

const unknownUrl = new URL("/boutique", sitemapOrigin);
unknownUrl.searchParams.set("categorie", `__unknown-category-${Date.now()}__`);
try {
  const response = await fetch(unknownUrl, {
    headers: { "User-Agent": "Googlebot" },
    redirect: "manual",
  });
  if (response.status !== 404) {
    failures.push(`${unknownUrl}: expected HTTP 404, got ${response.status}`);
    console.error(`FAIL ${unknownUrl}: expected HTTP 404, got ${response.status}`);
  } else {
    console.log(`PASS ${unknownUrl}: unknown category returns 404`);
  }
} catch (error) {
  failures.push(`${unknownUrl}: ${error.message}`);
  console.error(`FAIL ${unknownUrl}: ${error.message}`);
}

if (categorySlugs.length >= 2) {
  const multiCategoryUrl = new URL("/boutique", sitemapOrigin);
  multiCategoryUrl.searchParams.set("categorie", `${categorySlugs[0]},${categorySlugs[1]}`);
  const filterUrls = [
    multiCategoryUrl,
    new URL("/boutique?tri=prix", sitemapOrigin),
    new URL(`/boutique?categorie=${encodeURIComponent(categorySlugs[0])}&tri=prix`, sitemapOrigin),
  ];

  for (const filterUrl of filterUrls) {
    try {
      const response = await fetch(filterUrl, {
        headers: { "User-Agent": "Googlebot" },
        redirect: "manual",
      });
      const html = await response.text();
      const canonical = getCanonical(html, response.url || filterUrl.href);
      const expectedCanonical = new URL("/boutique", canonicalSiteUrl).href;
      if (response.status !== 200 || canonical !== expectedCanonical) {
        failures.push(`${filterUrl}: expected HTTP 200 and canonical ${expectedCanonical}`);
        console.error(`FAIL ${filterUrl}: expected HTTP 200 and canonical ${expectedCanonical}`);
      } else {
        console.log(`PASS ${filterUrl}: filter remains functional with /boutique canonical`);
      }
    } catch (error) {
      failures.push(`${filterUrl}: ${error.message}`);
      console.error(`FAIL ${filterUrl}: ${error.message}`);
    }
  }
}

if (failures.length > 0) {
  console.error(`\n${failures.length} request(s) failed validation.`);
  process.exitCode = 1;
} else {
  console.log(`\nAll ${urls.length} sitemap URL(s) passed for Googlebot.`);
}
