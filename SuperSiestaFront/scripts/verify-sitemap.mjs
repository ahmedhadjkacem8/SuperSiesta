const sitemapUrl = process.argv[2] ?? "https://siestaofficiel.com/sitemap.xml";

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
for (const url of urls) {
  const issues = [];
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

    const canonicals = [...html.matchAll(/<link\b[^>]*>/gi)]
      .map((match) => match[0])
      .filter((tag) => (getAttribute(tag, "rel") ?? "").toLowerCase().split(/\s+/).includes("canonical"))
      .map((tag) => getAttribute(tag, "href"))
      .filter(Boolean);
    if (canonicals.length !== 1) {
      issues.push(`Expected one canonical, found ${canonicals.length}`);
    } else if (new URL(canonicals[0], response.url).href !== new URL(url).href) {
      issues.push(`Canonical mismatch: ${canonicals[0]}`);
    }
  } catch (error) {
    issues.push(error.message);
  }

  if (issues.length > 0) {
    failures.push(`${url}: ${issues.join("; ")}`);
    console.error(`FAIL ${url}: ${issues.join("; ")}`);
  } else {
    console.log(`PASS ${url}: 200, indexable, self-canonical`);
  }
}

if (failures.length > 0) {
  console.error(`\n${failures.length} request(s) failed validation.`);
  process.exitCode = 1;
} else {
  console.log(`\nAll ${urls.length} sitemap URL(s) passed for Googlebot.`);
}
