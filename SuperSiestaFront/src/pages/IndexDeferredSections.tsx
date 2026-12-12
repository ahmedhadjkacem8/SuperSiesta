import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { ArrowRight, ChevronDown, ChevronRight, Star } from "lucide-react";
import { AnimatePresence, m } from "framer-motion";
import ResponsiveImage from "@/components/ResponsiveImage";
import HomeSeoPresentationTitle from "@/components/seo/HomeSeoPresentationTitle";
import { useBlogPosts } from "@/hooks/useBlog";
import { useLanguage } from "@/context/LanguageContext";
import { api } from "@/lib/apiClient";
import { normalizeExistingSlug } from "@/lib/slug";
import {
  shouldRenderHomepageFaqJsonLd,
} from "@/lib/siteMetadata";
import type { HomeSeoBlock, HomeSeoContent } from "@/hooks/useHomeSeoContent";
import type { Product } from "@/hooks/useProducts";

type SectionKind =
  | "presentation"
  | "brand"
  | "guide"
  | "prices"
  | "showrooms-faq"
  | "reviews"
  | "blog";

type SectionProps = {
  kind: SectionKind;
  content?: HomeSeoContent;
  contentLoading?: boolean;
  medicoProduct?: Product;
  faqJsonLdData?: unknown;
  faqMetaReady?: boolean;
};

type HomeReview = {
  id: number;
  name?: string | null;
  city?: string | null;
  message: string;
  rating: number;
};

const seoFadeInUp = {
  initial: { opacity: 0, y: 20 },
  whileInView: { opacity: 1, y: 0 },
  viewport: { once: true },
  transition: { duration: 0.6 },
};

const SEO_HEADING_CLASS = "break-words text-balance font-black leading-tight tracking-tight";
const SEO_CTA_CLASS =
  "inline-flex min-h-10 max-w-full items-center justify-center rounded-full border border-primary/50 px-4 py-2 text-sm font-bold text-primary transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2";
const SEO_ALLOWED_TAGS = new Set(["P", "BR", "STRONG", "EM", "UL", "OL", "LI", "A"]);
const SEO_SITE_URL_RE = /((?:www\.)?siestaofficiel\.com)/;

function escapeSeoHtml(value: string): string {
  return value
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}

function sanitizeSeoMarkup(value: string): string {
  const parsed = new DOMParser().parseFromString(value, "text/html");
  const serialize = (node: Node): string => {
    if (node.nodeType === Node.TEXT_NODE) return escapeSeoHtml(node.textContent || "");
    if (!(node instanceof Element)) return "";

    const children = Array.from(node.childNodes).map(serialize).join("");
    if (!SEO_ALLOWED_TAGS.has(node.tagName)) return children;
    if (node.tagName === "BR") return "<br>";
    if (node.tagName === "A") {
      const href = node.getAttribute("href") || "";
      if (!href.startsWith("/") || href.startsWith("//") || href.includes("\\")) return children;
      try {
        const url = new URL(href, window.location.origin);
        if (url.origin !== window.location.origin) return children;
      } catch {
        return children;
      }
      return `<a href="${escapeSeoHtml(href)}">${children}</a>`;
    }

    const tag = node.tagName.toLowerCase();
    return `<${tag}>${children}</${tag}>`;
  };

  return Array.from(parsed.body.childNodes).map(serialize).join("");
}

function seoMarkupToText(value: string): string {
  return new DOMParser().parseFromString(sanitizeSeoMarkup(value), "text/html").body.textContent || "";
}

function SeoBody({ text }: { text: string }) {
  const containsMarkup = /<\/?[a-z][^>]*>/i.test(text);
  const paragraphs = text
    .split(/\n{2,}/)
    .map((paragraph) => paragraph.trim())
    .filter(Boolean);

  return (
    <div className="w-full max-w-none space-y-1.5 break-words text-sm leading-relaxed text-foreground/80 md:text-sm lg:text-base">
      {containsMarkup
        ? <div dangerouslySetInnerHTML={{ __html: sanitizeSeoMarkup(text) }} />
        : paragraphs.map((paragraph, index) => <p key={index}>{paragraph}</p>)}
    </div>
  );
}

function SeoCta({ to, label }: { to: string; label: string }) {
  return <Link to={to} className={SEO_CTA_CLASS}>{label}</Link>;
}

function SeoIconBadge() {
  return (
    <span aria-hidden="true" className="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary ring-1 ring-primary/10 sm:h-11 sm:w-11">
      <Star className="h-5 w-5" />
    </span>
  );
}

function SeoFaqAnswer({ text }: { text: string }) {
  if (/<\/?[a-z][^>]*>/i.test(text)) {
    return <span dangerouslySetInnerHTML={{ __html: sanitizeSeoMarkup(text) }} />;
  }

  return (
    <>
      {text.split(SEO_SITE_URL_RE).map((part, index) =>
        index % 2 === 1 ? (
          <a
            key={index}
            href="https://www.siestaofficiel.com"
            className="font-bold text-primary underline-offset-4 hover:underline"
          >
            {part}
          </a>
        ) : (
          part
        )
      )}
    </>
  );
}

function SeoTextBlock({ block, variant }: { block: HomeSeoBlock; variant: "brand" | "guide" | "prices" | "showrooms" }) {
  const content = (
    <div className="relative z-10 min-w-0">
      <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
        <h2 className={`min-w-0 flex-1 ${SEO_HEADING_CLASS} text-lg sm:text-xl md:text-2xl`}>{block.title}</h2>
        <SeoCta to={block.cta_url} label={block.cta_label} />
      </div>
      <div className="mt-2"><SeoBody text={block.body} /></div>
    </div>
  );

  if (variant === "brand") {
    return (
      <m.section {...seoFadeInUp} className="min-h-[170px] bg-background py-2 md:min-h-[150px] md:py-3">
        <div className="mx-auto max-w-7xl px-4">
          <div className="relative isolate overflow-hidden rounded-3xl border border-primary/15 bg-gradient-to-br from-primary/15 via-card to-primary/5 p-4 shadow-lg shadow-primary/5 sm:p-5">
            <div aria-hidden="true" className="pointer-events-none absolute -top-16 h-36 w-36 rounded-full bg-primary/20 blur-3xl ltr:-right-10 rtl:-left-10" />
            {content}
          </div>
        </div>
      </m.section>
    );
  }

  if (variant === "guide") {
    return (
      <m.section {...seoFadeInUp} className="min-h-[170px] bg-muted/30 py-2 md:min-h-[150px] md:py-3">
        <div className="mx-auto max-w-7xl px-4">
          <div className="relative overflow-hidden rounded-2xl border border-primary/15 bg-card p-4 shadow-sm sm:p-5">
            <div aria-hidden="true" className="absolute inset-y-3 w-1 rounded-full bg-primary/50 ltr:left-0 rtl:right-0" />
            {content}
          </div>
        </div>
      </m.section>
    );
  }

  if (variant === "prices") {
    return (
      <m.section {...seoFadeInUp} className="min-h-[170px] bg-background py-2 md:min-h-[150px] md:py-3">
        <div className="mx-auto max-w-7xl px-4">
          <div className="relative overflow-hidden rounded-2xl border border-primary/20 bg-gradient-to-r from-primary/10 via-primary/5 to-card p-4 shadow-sm sm:p-5">
            <div aria-hidden="true" className="absolute inset-x-4 top-0 h-0.5 rounded-full bg-primary/40 sm:inset-x-5" />
            {content}
          </div>
        </div>
      </m.section>
    );
  }

  return (
    <m.section {...seoFadeInUp} className="min-h-[170px] bg-muted/30 py-2 md:min-h-[150px] md:py-3">
      <div className="mx-auto max-w-7xl px-4">
        <div className="rounded-2xl border border-dashed border-primary/30 bg-card p-4 shadow-sm sm:p-5">
          {content}
        </div>
      </div>
    </m.section>
  );
}

function PresentationSection({ content, contentLoading }: SectionProps) {
  return (
    <section className="min-h-[140px] bg-background py-2 md:min-h-[130px] md:py-3">
      <div className="mx-auto max-w-7xl px-4">
        <div className="relative overflow-hidden rounded-2xl border border-primary/15 bg-gradient-to-br from-card via-card to-primary/10 p-3 shadow-lg shadow-primary/5 sm:p-4 md:p-5">
          <div aria-hidden="true" className="pointer-events-none absolute -bottom-16 h-32 w-32 rounded-full bg-primary/10 blur-3xl ltr:-right-10 rtl:-left-10" />
          <div className="relative z-10 mx-auto max-w-4xl text-center">
            <HomeSeoPresentationTitle title={content?.blocks.presentation.title} />
            {content && (
              <div className="mt-1 flex justify-center text-center">
                <SeoBody text={content.blocks.presentation.body} />
              </div>
            )}
            {!content && contentLoading && (
              <div aria-hidden="true" className="mx-auto mt-3 max-w-3xl space-y-2">
                <div className="h-3 w-full animate-pulse rounded bg-muted" />
                <div className="h-3 w-5/6 animate-pulse rounded bg-muted" />
                <div className="h-3 w-2/3 animate-pulse rounded bg-muted" />
              </div>
            )}
          </div>
        </div>
      </div>
    </section>
  );
}

function SeoSection({ kind, content, contentLoading, medicoProduct, faqJsonLdData, faqMetaReady }: SectionProps) {
  if (!content) {
    if (kind === "showrooms-faq" && contentLoading) {
      return (
        <>
          <SeoPlaceholder variant="showrooms" />
          <FaqPlaceholder />
        </>
      );
    }
    if (contentLoading && (kind === "brand" || kind === "guide" || kind === "prices")) {
      return <SeoPlaceholder variant={kind} />;
    }
    return null;
  }

  if (kind === "brand" || kind === "guide") {
    return <SeoTextBlock block={content.blocks[kind]} variant={kind} />;
  }

  if (kind === "prices") {
    return (
      <>
        <SeoTextBlock block={content.blocks.prices} variant="prices" />
        {content.blocks.medico && (
          <m.section {...seoFadeInUp} className="min-h-[220px] bg-muted/30 py-2 md:min-h-[180px] md:py-3">
            <div className="mx-auto max-w-7xl px-4">
              <div className="relative grid grid-cols-1 items-center gap-2 md:grid-cols-12 md:gap-0">
                {medicoProduct?.image && (
                  <div className="relative mx-auto w-full max-w-[220px] md:col-span-4 md:max-w-none lg:col-span-3">
                    <ResponsiveImage
                      imagePath={medicoProduct.image}
                      width={768}
                      widths={[384, 768, 1200]}
                      sizes="(min-width: 1024px) 25vw, (min-width: 768px) 33vw, 220px"
                      intrinsicWidth={768}
                      intrinsicHeight={768}
                      alt={content.facts?.medico?.image_alt || content.blocks.medico.title}
                      loading="lazy"
                      className="aspect-square w-full rounded-xl object-cover shadow-lg shadow-primary/10 md:rounded-2xl"
                    />
                  </div>
                )}
                <div
                  className={`relative z-10 rounded-xl border border-primary/10 bg-gradient-to-br from-card via-card to-primary/5 p-3 shadow-xl shadow-primary/10 sm:p-4 md:rounded-2xl ${
                    medicoProduct?.image
                      ? "md:col-span-8 lg:col-span-9 ltr:md:-ml-5 rtl:md:-mr-5"
                      : "mx-auto md:col-span-12 md:max-w-3xl"
                  }`}
                >
                  <div className="min-w-0">
                    <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                      <h2 className={`min-w-0 flex-1 ${SEO_HEADING_CLASS} text-lg sm:text-xl md:text-2xl`}>{content.blocks.medico.title}</h2>
                      <SeoCta to={content.blocks.medico.cta_url} label={content.blocks.medico.cta_label} />
                    </div>
                    <div className="mt-2"><SeoBody text={content.blocks.medico.body} /></div>
                  </div>
                </div>
              </div>
            </div>
          </m.section>
        )}
      </>
    );
  }

  if (kind !== "showrooms-faq") return null;

  return (
    <>
      <SeoTextBlock block={content.blocks.showrooms} variant="showrooms" />
      <m.section {...seoFadeInUp} className="home-seo-faq-section min-h-[400px] bg-gradient-to-b from-primary/5 via-background to-background py-3 md:min-h-[360px] md:py-5 lg:min-h-[300px]">
        <div className="mx-auto grid max-w-7xl grid-cols-1 gap-3 px-4 lg:grid-cols-12 lg:gap-6">
          <div className="lg:col-span-4">
            <div className="rounded-2xl border border-primary/10 bg-gradient-to-br from-primary/10 to-card p-4 shadow-sm sm:p-5 lg:sticky lg:top-24">
              <SeoIconBadge />
              <h2 className={`${SEO_HEADING_CLASS} text-xl sm:text-2xl md:text-3xl`}>{content.blocks.faq_title}</h2>
            </div>
          </div>
          <div className="overflow-hidden rounded-2xl border border-border/80 bg-card/90 shadow-md shadow-primary/5 lg:col-span-8">
            <div className="divide-y divide-border/70">
              {content.faq.map(({ question, answer }) => (
                <details key={question} className="group px-3 transition-colors open:bg-primary/5 sm:px-5">
                  <summary className="flex min-h-10 cursor-pointer list-none items-center justify-between gap-3 py-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring [&::-webkit-details-marker]:hidden">
                    <h3 className="flex-1 text-sm font-bold leading-snug transition-colors group-hover:text-primary group-open:text-primary">{question}</h3>
                    <span
                      aria-hidden="true"
                      className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground transition-all group-hover:bg-primary/10 group-hover:text-primary group-open:rotate-180 group-open:bg-primary group-open:text-primary-foreground"
                    >
                      <ChevronDown className="h-4 w-4" />
                    </span>
                  </summary>
                  <p className="max-w-prose pb-3 text-sm leading-relaxed text-foreground/80"><SeoFaqAnswer text={answer} /></p>
                </details>
              ))}
            </div>
          </div>
        </div>
      </m.section>
      {shouldRenderHomepageFaqJsonLd(faqJsonLdData, Boolean(faqMetaReady)) && (
        <script
          type="application/ld+json"
          data-seo-jsonld-source="home-faq"
          dangerouslySetInnerHTML={{
            __html: JSON.stringify({
              "@context": "https://schema.org",
              "@type": "FAQPage",
              mainEntity: content.faq.map(({ question, answer }) => ({
                "@type": "Question",
                name: question,
                acceptedAnswer: {
                  "@type": "Answer",
                  text: seoMarkupToText(answer),
                },
              })),
            }).replace(/</g, "\\u003c"),
          }}
        />
      )}
    </>
  );
}

function SeoPlaceholder({ variant }: { variant: "brand" | "guide" | "prices" | "showrooms" }) {
  const sectionClassName = variant === "brand" || variant === "prices" ? "bg-background" : "bg-muted/30";
  return (
    <section aria-hidden="true" className={`${sectionClassName} min-h-[170px] py-2 md:min-h-[150px] md:py-3`}>
      <div className="mx-auto max-w-7xl px-4">
        <div className="min-h-[146px] rounded-2xl border border-primary/15 bg-card p-4 sm:p-5 md:min-h-[124px]">
          <div className="mb-4 h-6 w-2/3 animate-pulse rounded bg-muted" />
          <div className="space-y-2">
            <div className="h-3 w-full animate-pulse rounded bg-muted" />
            <div className="h-3 w-5/6 animate-pulse rounded bg-muted" />
            <div className="h-3 w-2/3 animate-pulse rounded bg-muted" />
          </div>
        </div>
      </div>
    </section>
  );
}

function FaqPlaceholder() {
  return (
    <section aria-hidden="true" className="min-h-[400px] bg-gradient-to-b from-primary/5 via-background to-background py-3 md:min-h-[360px] md:py-5 lg:min-h-[300px]">
      <div className="mx-auto grid max-w-7xl grid-cols-1 gap-3 px-4 lg:grid-cols-12 lg:gap-6">
        <div className="min-h-24 animate-pulse rounded-2xl bg-muted/50 p-4 lg:col-span-4" />
        <div className="space-y-2 rounded-2xl border border-border/80 bg-card/90 p-3 lg:col-span-8">
          {Array.from({ length: 6 }, (_, index) => <div key={index} className="h-10 animate-pulse rounded bg-muted/50" />)}
        </div>
      </div>
    </section>
  );
}

function ReviewsSection() {
  const { t } = useLanguage();
  const [reviewsPageIndex, setReviewsPageIndex] = useState(0);
  const [expandedReviews, setExpandedReviews] = useState<(string | number)[]>([]);
  const [reviews, setReviews] = useState<HomeReview[]>([]);
  const [reviewsLoading, setReviewsLoading] = useState(true);
  const [averageRating, setAverageRating] = useState<number | null>(null);
  const [windowWidth, setWindowWidth] = useState(window.innerWidth);
  const reviewsItemsPerPage = windowWidth < 768 ? 1 : 3;

  useEffect(() => {
    const handleResize = () => setWindowWidth(window.innerWidth);
    window.addEventListener("resize", handleResize);
    return () => window.removeEventListener("resize", handleResize);
  }, []);

  useEffect(() => {
    let active = true;
    const fetchReviews = async () => {
      try {
        const result = await api.get<{ reviews: HomeReview[]; average: number }>("/published-reviews");
        if (active && result) {
          setReviews(result.reviews || []);
          setAverageRating(typeof result.average === "number" ? result.average : null);
        }
      } catch (error) {
        console.error("Erreur reviews:", error);
      } finally {
        if (active) setReviewsLoading(false);
      }
    };

    void fetchReviews();
    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    if (reviews.length <= reviewsItemsPerPage) return;
    const interval = setInterval(() => {
      setReviewsPageIndex((prev) => (prev + 1) % Math.ceil(reviews.length / reviewsItemsPerPage));
    }, 10000);
    return () => clearInterval(interval);
  }, [reviews.length, reviewsItemsPerPage]);

  const fadeInUp = {
    initial: { opacity: 0, y: 20 },
    whileInView: { opacity: 1, y: 0 },
    viewport: { once: true },
    transition: { duration: 0.6 },
  };

  return (
    <section className="bg-muted/50 py-3 md:py-5">
      <div className="max-w-7xl mx-auto px-4">
        <m.div {...fadeInUp} className="text-center mb-16">
          <span className="text-xs font-bold text-primary uppercase tracking-widest">{t.home.testimonials}</span>
          <h2 className="text-4xl font-black mt-2">{t.home.clientsSay}</h2>
          <div className="mt-4 flex min-h-8 items-center justify-center gap-1.5">
            {averageRating !== null && (
              <>
                {[1, 2, 3, 4, 5].map((i) => <Star key={i} className={`w-6 h-6 ${i <= Math.round(averageRating) ? "fill-yellow-400 text-yellow-400" : "text-gray-200"}`} />)}
                <span className="text-lg font-black text-primary ml-3">{averageRating}/5</span>
              </>
            )}
          </div>
        </m.div>
        <div className="relative">
          <AnimatePresence mode="wait">
            <m.div
              key={reviewsPageIndex}
              initial={{ opacity: 0, x: 20 }}
              animate={{ opacity: 1, x: 0 }}
              exit={{ opacity: 0, x: -20 }}
              transition={{ duration: 0.5 }}
              className="grid min-h-[260px] grid-cols-1 md:grid-cols-3 gap-8"
            >
              {reviewsLoading
                ? Array.from({ length: reviewsItemsPerPage }, (_, index) => (
                  <div key={`review-placeholder-${index}`} aria-hidden="true" className="min-h-[260px] rounded-[2rem] border border-border bg-card p-8">
                    <div className="mb-5 h-4 w-28 animate-pulse rounded bg-muted" />
                    <div className="mb-2 h-4 w-full animate-pulse rounded bg-muted" />
                    <div className="mb-2 h-4 w-5/6 animate-pulse rounded bg-muted" />
                    <div className="h-4 w-2/3 animate-pulse rounded bg-muted" />
                  </div>
                ))
                : reviews.slice(reviewsPageIndex * reviewsItemsPerPage, (reviewsPageIndex + 1) * reviewsItemsPerPage).map((review, index) => (
                  <m.div
                    key={index}
                    variants={fadeInUp}
                    whileHover={{ y: -8 }}
                    className="min-h-[260px] bg-card rounded-[2rem] p-8 border border-border shadow-sm flex flex-col hover:shadow-xl transition-all"
                  >
                    <div className="flex items-center gap-1 mb-5">
                      {[1, 2, 3, 4, 5].map((star) => <Star key={star} className={`w-4 h-4 ${star <= review.rating ? "fill-yellow-400 text-yellow-400" : "text-gray-200"}`} />)}
                    </div>
                    <div className="flex-1">
                      <p className={`text-base text-foreground/80 mb-4 italic leading-relaxed ${expandedReviews.includes(review.id) ? "whitespace-pre-wrap" : "line-clamp-4"}`}>"{review.message}"</p>
                      {review.message.length > 180 && (
                        <button
                          type="button"
                          onClick={(event) => {
                            event.stopPropagation();
                            setExpandedReviews((prev) => prev.includes(review.id) ? prev.filter((id) => id !== review.id) : [...prev, review.id]);
                          }}
                          className="text-sm font-bold text-primary hover:underline"
                        >
                          {expandedReviews.includes(review.id) ? t.common.seeLess : t.common.seeMore}
                        </button>
                      )}
                    </div>
                    <div className="flex items-center gap-3 pt-4 border-t border-border/50">
                      {review.name && <div className="w-12 h-12 bg-primary/10 text-primary rounded-2xl flex items-center justify-center text-lg font-black shadow-inner">{review.name[0]}</div>}
                      <div>
                        {review.name && <p className="text-base font-black truncate">{review.name}</p>}
                        <p className="text-xs text-muted-foreground uppercase font-bold tracking-wider">{review.city || ""}</p>
                      </div>
                    </div>
                  </m.div>
                ))}
            </m.div>
          </AnimatePresence>

          {reviews.length > reviewsItemsPerPage && (
            <div className="flex justify-center gap-3 mt-12">
              {Array.from({ length: Math.ceil(reviews.length / reviewsItemsPerPage) }).map((_, index) => (
                <button
                  key={index}
                  onClick={() => setReviewsPageIndex(index)}
                  aria-label={`Afficher la page d’avis ${index + 1}`}
                  className={`h-2 rounded-full transition-all duration-500 ${reviewsPageIndex === index ? "w-12 bg-primary shadow-[0_0_15px_rgba(var(--primary),0.4)]" : "w-2 bg-primary/20 hover:bg-primary/40"}`}
                />
              ))}
            </div>
          )}

          {reviews.length === 0 && (
            <div className="py-12 text-center text-muted-foreground italic">{t.home.noArticles}</div>
          )}
        </div>
      </div>
    </section>
  );
}

function BlogSection() {
  const { t, isRTL } = useLanguage();
  const { data: blogPosts = [], isLoading: blogPostsLoading } = useBlogPosts({ per_page: 6 });
  const fadeInUp = {
    initial: { opacity: 0, y: 20 },
    whileInView: { opacity: 1, y: 0 },
    viewport: { once: true },
    transition: { duration: 0.6 },
  };
  const staggerContainer = {
    initial: { opacity: 0 },
    whileInView: { opacity: 1, transition: { staggerChildren: 0.1 } },
    viewport: { once: true },
  };

  if (!blogPostsLoading && blogPosts.length === 0) return null;

  return (
    <section className="max-w-7xl mx-auto px-4 py-12 md:py-20">
      <m.div {...fadeInUp} className="flex items-end justify-between mb-8 md:mb-12">
        <div>
          <span className="text-[10px] md:text-xs font-bold text-primary uppercase tracking-widest">{t.home.tipsAndSleep}</span>
          <h2 className="text-2xl md:text-4xl font-black mt-1">{t.home.latestArticles}</h2>
        </div>
        <Link to="/blog" className="flex items-center gap-1 text-xs md:text-sm font-bold text-primary hover:underline whitespace-nowrap">
          {t.home.allArticles}<ChevronRight className="w-4 h-4 rtl:rotate-180" />
        </Link>
      </m.div>

      <m.div
        variants={staggerContainer}
        initial="initial"
        whileInView="whileInView"
        viewport={{ once: true }}
        className="grid grid-cols-2 md:grid-cols-3 gap-4 md:gap-8"
      >
        {blogPostsLoading ? Array.from({ length: 6 }, (_, index) => (
          <div key={`blog-placeholder-${index}`} aria-hidden="true" className="overflow-hidden rounded-3xl border border-border bg-card">
            <div className="aspect-[4/3] animate-pulse bg-muted md:aspect-square" />
            <div className="min-h-[180px] space-y-3 p-4 md:min-h-[200px] md:p-8">
              <div className="h-4 w-5/6 animate-pulse rounded bg-muted" />
              <div className="h-3 w-full animate-pulse rounded bg-muted" />
              <div className="h-3 w-2/3 animate-pulse rounded bg-muted" />
            </div>
          </div>
        )) : blogPosts.map((post) => (
          <m.div key={post.id} variants={fadeInUp}>
            <Link
              to={`/blog/${normalizeExistingSlug(post.slug)}`}
              className={`group flex flex-col h-full overflow-hidden rounded-3xl bg-card border border-border shadow-sm hover:shadow-2xl hover:-translate-y-1 transition-all duration-300 ${isRTL ? "text-right" : "text-left"}`}
            >
              <div className="relative overflow-hidden">
                <div className="aspect-[4/3] md:aspect-square">
                  {post.image_url ? (
                    <ResponsiveImage
                      imagePath={post.image_url}
                      width={768}
                      widths={[384, 768, 1200]}
                      sizes="(min-width: 1024px) 33vw, 85vw"
                      alt=""
                      className="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105"
                      loading="lazy"
                    />
                  ) : (
                    <div className="w-full h-full bg-muted flex items-center justify-center">
                      <Star className="w-10 h-10 text-muted-foreground opacity-20" />
                    </div>
                  )}
                </div>
                <div className="absolute top-3 left-3 rtl:left-auto rtl:right-3">
                  <span className="rounded-full bg-white/95 backdrop-blur-md px-3 py-1 text-[9px] md:text-[10px] font-black uppercase text-primary shadow">{post.category}</span>
                </div>
              </div>
              <div className="flex min-h-[180px] flex-col flex-1 p-4 md:min-h-[200px] md:p-8">
                <h3 className="font-black text-sm md:text-xl leading-snug md:leading-tight break-words group-hover:text-primary transition-colors">{post.title}</h3>
                <p className="mt-3 text-[11px] md:text-sm leading-relaxed text-muted-foreground line-clamp-3">{post.excerpt}</p>
                <div className="mt-auto pt-5">
                  <div className="inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary/5 px-3 py-2 md:px-5 md:py-2.5 text-[11px] md:text-sm font-bold text-primary transition-all group-hover:bg-primary group-hover:text-white">
                    <span>{t.home.readArticle}</span>
                    <ArrowRight className="w-4 h-4 transition-transform group-hover:translate-x-1 rtl:group-hover:-translate-x-1 rtl:rotate-180" />
                  </div>
                </div>
              </div>
            </Link>
          </m.div>
        ))}
      </m.div>
    </section>
  );
}

export default function IndexDeferredSection(props: SectionProps) {
  if (props.kind === "presentation") return <PresentationSection {...props} />;
  if (props.kind === "reviews") return <ReviewsSection />;
  if (props.kind === "blog") return <BlogSection />;
  return <SeoSection {...props} />;
}
