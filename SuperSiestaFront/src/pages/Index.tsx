import { lazy, Suspense, useState, useEffect, useRef } from "react";
import { Link, useNavigate } from "react-router-dom";
import {
  Star, Clock,
  ChevronRight, Loader2, ArrowRight, ChevronDown, Send,
  ChevronLeft
} from "lucide-react";
import { toast } from "sonner";
import { motion, AnimatePresence } from "framer-motion";
import { useProducts, useCategories, Product } from "@/hooks/useProducts";
import ProductCard from "@/components/ProductCard";
import OrderModal, { OrderSizeGroup } from "@/components/OrderModal";
import HeroSlider from "@/components/HeroSlider";
import { api } from "@/lib/apiClient";

import { useHeroSlides } from "@/hooks/useHeroSlides";
import ResponsiveImage from "@/components/ResponsiveImage";
import { useSettings } from "@/hooks/useSettings";
import { useNewsletters } from "@/hooks/useNewsletters";
import { trackSubscribe } from "@/services/metaPixel";
import { trackGASubscribe, trackGAContactClick } from "@/services/analytics";
import { useSocialNetworks } from "@/hooks/useSocialNetworks";
import LucideIcon from "@/components/common/LucideIcon";
import { useBlogPosts } from "@/hooks/useBlog";
import { useLanguage } from "@/context/LanguageContext";
import { useDimensions } from "@/hooks/useDimensions";
import { HomeSeoBlock, useHomeSeoContent } from "@/hooks/useHomeSeoContent";
import { useHomeSeoMeta } from "@/hooks/useHomeSeoMeta";
import HomeSeoPresentationTitle from "@/components/seo/HomeSeoPresentationTitle";
import { findHomeSeoProductBySlug } from "@/lib/homeSeoProduct";
import { normalizeExistingSlug } from "@/lib/slug";
import {
  getProductionSiteUrl,
  shouldRenderHomepageFaqJsonLd,
  syncHomepageJsonLd,
} from "@/lib/siteMetadata";

interface BlogPreview {
  id: string;
  title: string;
  slug: string;
  excerpt: string | null;
  image_url: string | null;
  category: string;
  published_at: string | null;
}

const ThreeDShowcase = lazy(() => import("@/components/ThreeDShowcase"));

function LazyThreeDShowcase({
  features,
}: {
  features: Array<{ icon: string; title: string; sub: string }>;
}) {
  const ref = useRef<HTMLDivElement>(null);
  const [shouldLoad, setShouldLoad] = useState(false);

  useEffect(() => {
    const element = ref.current;
    if (!element) return;
    if (typeof IntersectionObserver === "undefined") {
      setShouldLoad(true);
      return;
    }

    const observer = new IntersectionObserver(
      ([entry]) => {
        if (entry.isIntersecting) {
          setShouldLoad(true);
          observer.disconnect();
        }
      },
      { rootMargin: "400px" }
    );
    observer.observe(element);
    return () => observer.disconnect();
  }, []);

  return (
    <div ref={ref} className="min-h-[640px] md:min-h-[620px]">
      {shouldLoad && (
        <Suspense fallback={<div className="min-h-[640px] md:min-h-[620px]" aria-hidden="true" />}>
          <ThreeDShowcase features={features} />
        </Suspense>
      )}
    </div>
  );
}

/* -------------------------------------------------------------------------- */
/*  BLOCS SEO — présentations propres à chaque intention                      */
/*  - couleurs et composants partagés pour garder la cohérence du site        */
/*  - mise en page responsive et textes tolérants aux contenus longs           */
/*  - CTA accessibles, avec variantes RTL                                     */
/* -------------------------------------------------------------------------- */

const seoFadeInUp = {
  initial: { opacity: 0, y: 20 },
  whileInView: { opacity: 1, y: 0 },
  viewport: { once: true },
  transition: { duration: 0.6 },
};

const SEO_HEADING_CLASS = "break-words text-balance font-black leading-tight tracking-tight";

const SEO_CTA_CLASS =
  "inline-flex min-h-10 max-w-full items-center justify-center rounded-full border border-primary/50 px-4 py-2 text-sm font-bold text-primary transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2";

function SeoIconBadge({ icon: Icon = Star }: { icon?: React.ComponentType<{ className?: string }> }) {
  return (
    <span aria-hidden="true" className="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary ring-1 ring-primary/10 sm:h-11 sm:w-11">
      <Icon className="h-5 w-5" />
    </span>
  );
}

function SeoBody({ text }: { text: string }) {
  const containsMarkup = /<\/?[a-z][^>]*>/i.test(text);
  const paragraphs = text
    .split(/\n{2,}/)
    .map((paragraph) => paragraph.trim())
    .filter(Boolean);

  return (
    <div
      className="w-full max-w-none space-y-1.5 break-words text-sm leading-relaxed text-foreground/80 md:text-sm lg:text-base"
    >
      {containsMarkup
        ? <div dangerouslySetInnerHTML={{ __html: sanitizeSeoMarkup(text) }} />
        : paragraphs.map((paragraph, index) => <p key={index}>{paragraph}</p>)}
    </div>
  );
}

const SEO_ALLOWED_TAGS = new Set(["P", "BR", "STRONG", "EM", "UL", "OL", "LI", "A"]);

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

function SeoCta({ to, label }: { to: string; label: string }) {
  return <Link to={to} className={SEO_CTA_CLASS}>{label}</Link>;
}

const SEO_SITE_URL_RE = /((?:www\.)?siestaofficiel\.com)/;

/** Réponse FAQ : le nom de domaine devient un lien, le texte brut reste identique pour le JSON-LD. */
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

type HomeSeoTextBlockVariant = "brand" | "guide" | "prices" | "showrooms";

function HomeSeoTextBlock({ block, variant }: { block: HomeSeoBlock; variant: HomeSeoTextBlockVariant }) {
  const content = (
    <div className="relative z-10 min-w-0">
      <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
        <h2 className={`min-w-0 flex-1 ${SEO_HEADING_CLASS} text-lg sm:text-xl md:text-2xl`}>{block.title}</h2>
        <SeoCta to={block.cta_url} label={block.cta_label} />
      </div>
      <div className="mt-2">
        <SeoBody text={block.body} />
      </div>
    </div>
  );

  if (variant === "brand") {
    return (
      <motion.section {...seoFadeInUp} className="bg-background py-2 md:py-3">
        <div className="mx-auto max-w-7xl px-4">
          <div className="relative isolate overflow-hidden rounded-3xl border border-primary/15 bg-gradient-to-br from-primary/15 via-card to-primary/5 p-4 shadow-lg shadow-primary/5 sm:p-5">
            <div aria-hidden="true" className="pointer-events-none absolute -top-16 h-36 w-36 rounded-full bg-primary/20 blur-3xl ltr:-right-10 rtl:-left-10" />
            {content}
          </div>
        </div>
      </motion.section>
    );
  }

  if (variant === "guide") {
    return (
      <motion.section {...seoFadeInUp} className="bg-muted/30 py-2 md:py-3">
        <div className="mx-auto max-w-7xl px-4">
          <div className="relative overflow-hidden rounded-2xl border border-primary/15 bg-card p-4 shadow-sm sm:p-5">
            <div aria-hidden="true" className="absolute inset-y-3 w-1 rounded-full bg-primary/50 ltr:left-0 rtl:right-0" />
            {content}
          </div>
        </div>
      </motion.section>
    );
  }

  if (variant === "prices") {
    return (
      <motion.section {...seoFadeInUp} className="bg-background py-2 md:py-3">
        <div className="mx-auto max-w-7xl px-4">
          <div className="relative overflow-hidden rounded-2xl border border-primary/20 bg-gradient-to-r from-primary/10 via-primary/5 to-card p-4 shadow-sm sm:p-5">
            <div aria-hidden="true" className="absolute inset-x-4 top-0 h-0.5 rounded-full bg-primary/40 sm:inset-x-5" />
            {content}
          </div>
        </div>
      </motion.section>
    );
  }

  return (
    <motion.section {...seoFadeInUp} className="bg-muted/30 py-2 md:py-3">
      <div className="mx-auto max-w-7xl px-4">
        <div className="rounded-2xl border border-dashed border-primary/30 bg-card p-4 shadow-sm sm:p-5">
          {content}
        </div>
      </div>
    </motion.section>
  );
}

export default function Index() {
  const navigate = useNavigate();
  const { t, isRTL } = useLanguage();
  const { data: products, isLoading: productsLoading } = useProducts();
  const { allDimensions } = useCategories(products);
  const dbDimensions = useDimensions();
  const allProducts = (products || []).filter(p => p.sizes && p.sizes.length > 0).slice(0, 6);
  const { data: seoHomeContent } = useHomeSeoContent();
  const homeSeoMetaQuery = useHomeSeoMeta();
  const siteUrl = getProductionSiteUrl();
  const medicoProduct = findHomeSeoProductBySlug(products, seoHomeContent?.facts?.medico?.slug);

  useEffect(() => {
    if (typeof document !== "undefined") {
      syncHomepageJsonLd(
        document,
        homeSeoMetaQuery.data?.json_ld_data,
        homeSeoMetaQuery.isFetched && !homeSeoMetaQuery.isError,
        siteUrl
      );
    }
  }, [
    homeSeoMetaQuery.data?.json_ld_data,
    homeSeoMetaQuery.isFetched,
    homeSeoMetaQuery.isError,
    siteUrl,
  ]);

  const [showAllDimensions, setShowAllDimensions] = useState(false);
  const { settings } = useSettings();

  // ÉTATS DYNAMIQUES VIA REACT QUERY
  const { data: heroSlides = [], isLoading: slidesLoading } = useHeroSlides(true);

  // ÉTATS POUR LES GAMMES ET DIMENSIONS
  const [blogPageIndex, setBlogPageIndex] = useState(0);
  const [reviewsPageIndex, setReviewsPageIndex] = useState(0);
  const [expandedReviews, setExpandedReviews] = useState<number[]>([]);
  const [gammes, setGammes] = useState<any[]>([]);
  const [categories, setCategories] = useState<{ id: string, label: string, slug?: string | null, image: string | null, description: string | null, color: string | null, text_color: string | null }[]>([]);
  const [dynamicReviews, setDynamicReviews] = useState<any[]>([]);
  const [averageRating, setAverageRating] = useState<number | null>(null);
  const [newsletterEmail, setNewsletterEmail] = useState("");
  const { subscribe, isSubscribing } = useNewsletters();
  const { socials } = useSocialNetworks();

  const { data: blogPosts = [] } = useBlogPosts({ per_page: 6 });
  const { data: favoritePosts = [] } = useBlogPosts({ is_favorite: true });
  const withDisplayGamme = (product: Product): Product => {
    const displayName = product.gamme ? seoHomeContent?.range_names?.[product.gamme] : undefined;
    return displayName ? { ...product, gamme: displayName } : product;
  };

  const [promoIndex, setPromoIndex] = useState(0);
  const [modalOpen, setModalOpen] = useState(false);
  const [modalProduct, setModalProduct] = useState<Product | null>(null);
  const [modalGroup, setModalGroup] = useState<OrderSizeGroup>("1 Place");

  const normalizeDimensionLabel = (label: string | undefined | null) => {
    if (!label) return "";
    return label.toString().replace(/\s*[x×]\s*/gi, "×").trim();
  };

  const getBestGroupForProduct = (product: Product): OrderSizeGroup => {
    const labels = product.sizes.map((size) => normalizeDimensionLabel(size.label));
    if (labels.some((label) => ["90×190", "100×190"].includes(label))) return "1 Place";
    if (labels.some((label) => ["120×190", "140×190"].includes(label))) return "1 Place et Demi";
    return "2 Places";
  };

  let promoCardsList: any[] = [];
  try {
    promoCardsList = JSON.parse(settings?.promo_cards || "[]");
  } catch(e) {}
  if (!Array.isArray(promoCardsList) || promoCardsList.length === 0) {
    promoCardsList = [{
      id: 'default',
      badge: 'OFFRE LIMITÉE',
      title: "Jusqu'à -20% sur les top modèles",
      description: "Profitez de nos offres du moment sur les matelas disponibles.",
      link_text: "Profiter de l'offre",
      link_url: "/boutique",
      image: "/images/TopRelax-1.jpg"
    }];
  }

  // Helper: traduit les valeurs par défaut françaises pour les cartes promo dynamiques.
  // Si l'admin a saisi une valeur personnalisée, elle reste telle quelle.
  // Pour les textes par défaut connus, on utilise les clés de traduction.
  const translatePromoField = (field: string | undefined, type: 'badge' | 'title' | 'description' | 'link_text'): string => {
    if (!field) return '';
    const defaults: Record<string, Record<string, string>> = {
      badge: {
        "OFFRE LIMITÉE": t.home.limitedOffer,
        "OFFRE": t.home.limitedOffer,
      },
      title: {
        "Jusqu'à -20% sur les top modèles": t.home.promoTitle,
      },
      description: {},
      link_text: {
        "Profiter de l'offre": t.home.promoBtn.replace(" →", "").replace(" ←", ""),
        "Profiter de l'offre →": t.home.promoBtn,
      },
    };
    return defaults[type]?.[field] ?? field;
  };

  // Autoplay pour le carrousel promo
  useEffect(() => {
    if (promoCardsList.length <= 1) return;
    const interval = setInterval(() => {
      setPromoIndex((prev) => (prev + 1) % promoCardsList.length);
    }, 6000);
    return () => clearInterval(interval);
  }, [promoCardsList.length]);

  const [windowWidth, setWindowWidth] = useState(typeof window !== "undefined" ? window.innerWidth : 1200);

  useEffect(() => {
    const handleResize = () => setWindowWidth(window.innerWidth);
    window.addEventListener("resize", handleResize);
    return () => window.removeEventListener("resize", handleResize);
  }, []);

  const blogItemsPerPage = 3;
  const reviewsItemsPerPage = windowWidth < 768 ? 1 : 3;

  // CHARGEMENT DES AUTRES DONNÉES
  useEffect(() => {
    const fetchGammes = async () => {
      try {
        const data = await api.get<any[]>("/gammes?per_page=20");
        const sorted = (data || []).sort((a: any, b: any) => a.sort_order - b.sort_order);
        setGammes(sorted);
      } catch (err) {
        console.error("Erreur gammes:", err);
      }
    };
    const fetchCategories = async () => {
      try {
        const data = await api.get<any[]>("/categories");
        const sorted = (data || []).sort((a: any, b: any) => (a.sort_order || 0) - (b.sort_order || 0));
        setCategories(sorted);
      } catch (err) {
        console.error("Erreur categories:", err);
      }
    };
    const fetchReviews = async () => {
      try {
        const res = await api.get<{ reviews: any[], average: number }>("/published-reviews");
        if (res) {
          setDynamicReviews(res.reviews || []);
          setAverageRating(typeof res.average === "number" ? res.average : null);
        }
      } catch (err) {
        console.error("Erreur reviews:", err);
      }
    };

    fetchGammes();
    fetchCategories();
    fetchReviews();
  }, []);

  const reviewsList = dynamicReviews;

  // Autoplay pour le carrousel des blogs favoris
  useEffect(() => {
    if (favoritePosts.length <= blogItemsPerPage) return;
    const interval = setInterval(() => {
      setBlogPageIndex((prev) => (prev + 1) % Math.ceil(favoritePosts.length / blogItemsPerPage));
    }, 8000); 
    return () => clearInterval(interval);
  }, [favoritePosts.length, blogItemsPerPage]);

  // Autoplay pour le carrousel des avis
  useEffect(() => {
    if (reviewsList.length <= reviewsItemsPerPage) return;
    const interval = setInterval(() => {
      setReviewsPageIndex((prev) => (prev + 1) % Math.ceil(reviewsList.length / reviewsItemsPerPage));
    }, 10000);
    return () => clearInterval(interval);
  }, [reviewsList.length, reviewsItemsPerPage]);

  const standardDimensionLabels = dbDimensions.filter(d => d.is_standard).map(d => d.label);
  const allApiDimensions = dbDimensions.map(d => d.label);

  const finalStandard = standardDimensionLabels.length > 0 ? standardDimensionLabels : allApiDimensions.slice(0, 3);
  const finalExtra = allApiDimensions.filter(d => !finalStandard.includes(d));

  const visibleDimensions = showAllDimensions ? [...finalStandard, ...finalExtra] : finalStandard;

  const fadeInUp = {
    initial: { opacity: 0, y: 20 },
    whileInView: { opacity: 1, y: 0 },
    viewport: { once: true },
    transition: { duration: 0.6 }
  };

  const staggerContainer = {
    initial: { opacity: 0 },
    whileInView: {
      opacity: 1,
      transition: {
        staggerChildren: 0.1
      }
    },
    viewport: { once: true }
  };

  let trustBadges: any[] = [];
  try {
    const parsedBadges = JSON.parse(settings.trust_badges || "[]");
    trustBadges = Array.isArray(parsedBadges) ? parsedBadges : [];
  } catch {
    trustBadges = [];
  }

  const collectionsRef = useRef<HTMLDivElement>(null);
  const [activeCollectionDot, setActiveCollectionDot] = useState(0);

  const handleCollectionsScroll = () => {
    if (collectionsRef.current && categories.length > 5) {
      const scrollLeft = collectionsRef.current.scrollLeft;
      // Largeur moyenne d'un item + gap pour le calcul du point actif
      const itemWidth = 280; 
      const index = Math.round(scrollLeft / itemWidth);
      setActiveCollectionDot(index);
    }
  };

  const scrollToCollection = (targetIdx: number) => {
    if (collectionsRef.current) {
      const itemWidth = 280;
      collectionsRef.current.scrollTo({
        left: targetIdx * itemWidth,
        behavior: 'smooth'
      });
    }
  };

  const handleNewsletterSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newsletterEmail) return;

    try {
      await subscribe(newsletterEmail);
      // Track Meta Pixel & GA4 Subscribe
      trackSubscribe(newsletterEmail);
      trackGASubscribe("newsletter", newsletterEmail);
      toast.success("Succès !", {
        description: "Vous êtes maintenant inscrit à notre newsletter."
      });
      setNewsletterEmail("");
    } catch (err: any) {
      const message = err.response?.data?.message || "Une erreur est survenue lors de l'inscription.";
      toast.error("Erreur", {
        description: message
      });
    }
  };

const [carouselIndex, setCarouselIndex] = useState(0);
const [isPaused, setIsPaused] = useState(false);
const [hasUserScrolled, setHasUserScrolled] = useState(false);

useEffect(() => {
  const pauseCarouselOnScroll = () => setHasUserScrolled(true);
  window.addEventListener("scroll", pauseCarouselOnScroll, { once: true, passive: true });
  return () => window.removeEventListener("scroll", pauseCarouselOnScroll);
}, []);

useEffect(() => {
  const handleResize = () => setWindowWidth(window.innerWidth);
  window.addEventListener('resize', handleResize);
  return () => window.removeEventListener('resize', handleResize);
}, []);

useEffect(() => {
  setCarouselIndex(0);
}, [windowWidth < 640, windowWidth < 1024]);

// Défilement automatique, un item à la fois
useEffect(() => {
  if (gammes.length <= 1 || isPaused || hasUserScrolled) return;

  const timer = setInterval(() => {
    setCarouselIndex((prev) => (prev + 1) % gammes.length);
  }, 3500);

  return () => clearInterval(timer);
}, [gammes.length, hasUserScrolled, isPaused]);




  return (
    <main className="overflow-hidden">
      <div className="relative">
        {/* HERO SLIDER FULL WIDTH */}
        <motion.section
          initial={{ opacity: 0 }}
          animate={{ opacity: 1 }}
          transition={{ duration: 1 }}
          className="relative overflow-hidden"
        >
          <div className="relative min-h-[400px] md:min-h-[600px] bg-muted/20">
            {slidesLoading ? (
              <div className="absolute inset-0 flex items-center justify-center">
                <Loader2 className="w-8 h-8 animate-spin text-primary" />
              </div>
            ) : (
              <HeroSlider slides={heroSlides} />
            )}
          </div>
        </motion.section>

        {/* FLOAT CARD FAVORITES OVER HERO */}
{favoritePosts.length > 0 && (() => {
  const itemsPerView = Math.min(windowWidth < 640 ? 1 : 3, favoritePosts.length);

  // Fenêtre glissante circulaire (comme le carrousel des gammes)
  const currentPosts = Array.from({ length: itemsPerView }, (_, i) =>
    favoritePosts[(blogPageIndex + i) % favoritePosts.length]
  );

  const isActiveThumb = (idx: number) => {
    for (let i = 0; i < itemsPerView; i++) {
      if ((blogPageIndex + i) % favoritePosts.length === idx) return true;
    }
    return false;
  };

  return (
    <div className="relative z-20 mx-auto -mt-6 max-w-9xl px-2 pb-4 md:absolute md:inset-x-0 md:bottom-8 md:mt-0 md:px-2 md:pb-0 md:pointer-events-none">
      <div className="flex justify-center pr-0 md:justify-end md:pr-10">
      <motion.div
            initial={{ opacity: 0, y: 50 }}
            whileInView={{ opacity: 1, y: 0 }}
            transition={{ delay: 0.3, duration: 0.8 }}
            className="w-full max-w-[400px] bg-background border border-border rounded-2xl p-5 shadow-[0_25px_80px_-15px_rgba(0,0,0,0.2)] pointer-events-auto"
          >
            {/* Header */}
            <div className="flex items-center justify-between mb-4">
              <h2 className="font-black text-xs uppercase tracking-wider text-muted-foreground">
                {t.home.ourTips}
              </h2>
              <span className="text-[10px] font-bold text-muted-foreground tabular-nums">
                {Math.floor(blogPageIndex / itemsPerView) + 1}/{Math.ceil(favoritePosts.length / itemsPerView)}
              </span>
            </div>
            {/* Articles actifs (fenêtre de 1 sur mobile, 3 sur desktop) */}
            <AnimatePresence mode="wait">
              <motion.div
                key={blogPageIndex}
                initial={{ opacity: 0 }}
                animate={{ opacity: 1 }}
                exit={{ opacity: 0 }}
                transition={{ duration: 0.25 }}
                className="divide-y divide-border/60 mb-4"
              >
                {currentPosts.map((post) => (
                  <Link
                    key={post.id}
                    to={`/blog/${normalizeExistingSlug(post.slug)}`}
                    className="group flex gap-3 items-center py-2.5 first:pt-0 last:pb-0"
                  >
                    <div className="w-12 h-12 rounded-xl overflow-hidden shrink-0 bg-muted/50">
                      {post.image_url ? (
                        <ResponsiveImage
                          imagePath={post.image_url}
                          width={96}
                          widths={[96, 192, 384]}
                          sizes="48px"
                          alt=""
                          className="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500"
                          loading="lazy"
                        />
                      ) : (
                        <div aria-hidden="true" className="w-full h-full flex items-center justify-center text-muted-foreground/30 font-black text-sm">★</div>
                      )}
                    </div>

                    <div className="flex-1 min-w-0">
                      {post.category && (
                        <span className={`inline-block text-[8px] font-black uppercase px-1.5 py-0.5 rounded mb-1 ${post.category === 'conseil' ? 'bg-amber-100 text-amber-700' : 'bg-blue-100 text-blue-700'
                          }`}>
                          {post.category}
                        </span>
                      )}
                      <h3 className="font-bold text-xs leading-snug group-hover:text-primary transition-colors line-clamp-2 tracking-tight">
                        {post.title}
                      </h3>
                    </div>

                    <ArrowRight className="w-3.5 h-3.5 text-muted-foreground/40 group-hover:text-primary group-hover:translate-x-0.5 rtl:group-hover:-translate-x-0.5 rtl:rotate-180 transition-all shrink-0" />
                  </Link>
                ))}
              </motion.div>
            </AnimatePresence>

            {/* Bande de miniatures = TOUS les articles */}
            {favoritePosts.length > itemsPerView && (
              <div className="flex flex-nowrap items-center justify-center gap-2 overflow-x-auto pb-1 mb-4 px-1 [&::-webkit-scrollbar]:hidden [-ms-overflow-style:none] [scrollbar-width:none]">
                {favoritePosts.map((post, idx) => (
                  <button
                    key={post.id}
                    type="button"
                    onClick={() => setBlogPageIndex(idx)}
                    className={`relative flex-1 min-w-[2.5rem] max-w-[3rem] aspect-square shrink-0 rounded-lg overflow-hidden border transition-all ${
                      isActiveThumb(idx)
                        ? "border-primary ring-2 ring-primary/20 ring-offset-1 ring-offset-background shadow-sm"
                        : "border-border/70 opacity-55 hover:opacity-85"
                    }`}
                    aria-label={post.title}
                  >
                    {post.image_url ? (
                      <ResponsiveImage
                        imagePath={post.image_url}
                        width={384}
                        widths={[384, 768, 1200]}
                        sizes="(min-width: 1024px) 33vw, 85vw"
                        alt=""
                        className="w-full h-full object-cover"
                        loading="lazy"
                      />
                    ) : (
                      <div aria-hidden="true" className="w-full h-full bg-muted flex items-center justify-center text-[10px] font-black text-muted-foreground">
                        ★
                      </div>
                    )}
                  </button>
                ))}
              </div>
            )}

            {/* CTA */}
            <Link
              to="/blog"
              className="w-full py-2.5 rounded-xl bg-primary/10 text-primary font-bold text-[10px] uppercase tracking-wider flex items-center justify-center gap-1.5 hover:bg-primary hover:text-primary-foreground transition-all"
            >
              {t.home.viewAllArticles} <ArrowRight className="w-3 h-3 rtl:rotate-180" />
            </Link>
          </motion.div>
        </div>
      </div>
    );
})()}
      </div>

      {/* SEO 1 — PRÉSENTATION : sans animation d'entrée pour ne pas retarder le LCP */}
      <section className="bg-background py-2 md:py-3">
        <div className="mx-auto max-w-7xl px-4">
          <div className="relative overflow-hidden rounded-2xl border border-primary/15 bg-gradient-to-br from-card via-card to-primary/10 p-3 shadow-lg shadow-primary/5 sm:p-4 md:p-5">
            <div aria-hidden="true" className="pointer-events-none absolute -bottom-16 h-32 w-32 rounded-full bg-primary/10 blur-3xl ltr:-right-10 rtl:-left-10" />
            <div className="relative z-10 mx-auto max-w-4xl text-center">
              <HomeSeoPresentationTitle title={seoHomeContent?.blocks.presentation.title} />
              {seoHomeContent && (
                <div className="mt-1 flex justify-center text-center">
                  <SeoBody text={seoHomeContent.blocks.presentation.body} />
                </div>
              )}
            </div>
          </div>
        </div>
      </section>
      {/* CHOISISSEZ VOTRE MATELAS */}
      <motion.section
        {...fadeInUp}
        className="bg-muted/30 py-3 md:py-5"
      >
        <div className="max-w-7xl mx-auto px-4">
          <motion.div
            {...fadeInUp}
            className="text-center mb-8 sm:mb-12"
          >
            <span className="text-xs font-bold text-primary uppercase tracking-widest">{t.home.ourRanges}</span>
            <h2 className="text-2xl sm:text-3xl md:text-4xl font-black mt-1">{t.home.chooseYourMattress}</h2>
            <p className="text-muted-foreground text-sm mt-1">{t.home.chooseYourMattressSub}</p>
          </motion.div>

          {productsLoading ? (
            <div className="flex justify-center py-12"><Loader2 className="w-10 h-10 animate-spin text-primary" /></div>
          ) : (
            <motion.div
              variants={staggerContainer}
              initial="initial"
              whileInView="whileInView"
              viewport={{ once: true }}
              className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-6"
            >
              {(products || []).filter(p => p.sizes && p.sizes.length > 0).map((p) => (
                <motion.div key={p.id} variants={fadeInUp}>
                  <ProductCard
                    product={withDisplayGamme(p)}
                    onSelectGroup={(group) => {
                      setModalProduct(p);
                      setModalGroup(group);
                      setModalOpen(true);
                    }}
                  />
                </motion.div>
              ))}
            </motion.div>
          )}
        </div>
      </motion.section>
{/* GAMMES EDITORIAL CAROUSEL */}
{gammes.length > 0 && (() => {
  const itemsPerPage = windowWidth < 640 ? 2 : windowWidth < 1024 ? 3 : 5;
  const canScroll = gammes.length > itemsPerPage;

  // Fenêtre glissante circulaire : avance d'1 item à la fois
  const visibleGammes = Array.from({ length: Math.min(itemsPerPage, gammes.length) }, (_, i) =>
    gammes[(carouselIndex + i) % gammes.length]
  );

  const goToIndex = (idx: number) => {
    setIsPaused(true);
    setCarouselIndex(((idx % gammes.length) + gammes.length) % gammes.length);
  };

  const handleDragEnd = (_: any, info: { offset: { x: number }; velocity: { x: number } }) => {
    const swipeThreshold = 50;
    const { offset, velocity } = info;

    if (offset.x < -swipeThreshold || velocity.x < -500) {
      goToIndex(carouselIndex + 1);
    } else if (offset.x > swipeThreshold || velocity.x > 500) {
      goToIndex(carouselIndex - 1);
    } else {
      setIsPaused(false);
    }
  };

return (
  <motion.section
    {...fadeInUp}
    className="py-3 md:py-5 bg-background border-b border-border"
  >
    <div className="max-w-7xl mx-auto px-4">
      {/* Carrousel */}
      <div
        className="relative overflow-hidden"
        onMouseEnter={() => setIsPaused(true)}
        onMouseLeave={() => setIsPaused(false)}
      >
        <AnimatePresence mode="popLayout">
          <motion.div
            key="gammes-carousel"
            initial={{ opacity: 0, x: 24 }}
            animate={{ opacity: 1, x: 0 }}
            exit={{ opacity: 0, x: -24 }}
            transition={{ duration: 0.4, ease: "easeInOut" }}
            drag="x"
            dragConstraints={{ left: 0, right: 0 }}
            dragElastic={0.15}
            onDragStart={() => setIsPaused(true)}
            onDragEnd={handleDragEnd}
            className="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-6 lg:grid-cols-5 cursor-grab active:cursor-grabbing touch-pan-y"
          >
            {visibleGammes.map((g, i) => {
              const handleNavigate = () => {
                const matched = (products || []).filter(p => (p.gamme || '') === g.name);
                if (matched.length === 1 && matched[0].slug) {
                  navigate(`/produit/${matched[0].slug}`);
                } else {
                  navigate(`/boutique?gamme=${encodeURIComponent(g.name)}`);
                }
              };

              return (
                <motion.div
                  key={g.id}
                  whileHover={{ y: -4 }}
                  transition={{ type: "spring", stiffness: 300, damping: 20 }}
                  className="w-full h-full flex flex-col select-none group"
                >
                  <button type="button" onClick={handleNavigate} aria-label={`Afficher la gamme ${seoHomeContent?.range_names?.[g.name] || g.name}`} className="w-full text-left rtl:text-right">
                    <div className="w-full aspect-square relative overflow-hidden rounded-lg border border-border/70">
                      {g.cover_image ? (
                        <ResponsiveImage
                          imagePath={g.cover_image}
                          width={384}
                          widths={[192, 384, 768]}
                          sizes="(min-width: 1024px) 20vw, (min-width: 640px) 33vw, 50vw"
                          alt=""
                          className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500 pointer-events-none"
                          draggable={false}
                          loading="lazy"
                        />
                      ) : (
                        <div className="w-full h-full bg-muted flex items-center justify-center">
                          <span className="text-[10px] text-muted-foreground text-center">Sans image</span>
                        </div>
                      )}
                    </div>
                  </button>

                  <div className="pt-3 sm:pt-4 flex items-start justify-between gap-2">
                    <div className="flex-1 min-w-0">
                      <span className="block w-6 h-[2px] bg-primary mb-1.5 sm:mb-2" />
                      <button
                        type="button"
                        onClick={handleNavigate}
                        className="text-xs sm:text-sm font-bold text-left rtl:text-right leading-tight line-clamp-2 group-hover:text-primary transition-colors"
                      >
                        {seoHomeContent?.range_names?.[g.name] || g.name}
                      </button>
                    </div>

                    <button
                      type="button"
                      onClick={handleNavigate}
                      aria-label={`Découvrir ${seoHomeContent?.range_names?.[g.name] || g.name}`}
                      className="shrink-0 w-7 h-7 sm:w-8 sm:h-8 flex items-center justify-center rounded-full border border-border text-muted-foreground group-hover:bg-primary group-hover:text-primary-foreground group-hover:border-primary transition-all"
                    >
                      <ArrowRight className="w-3.5 h-3.5" />
                    </button>
                  </div>
                </motion.div>
              );
            })}
          </motion.div>
        </AnimatePresence>
      </div>

      {/* Flèches + Dots (PC et mobile) */}
      {canScroll && (
        <div className="flex items-center justify-center gap-4 mt-6 sm:mt-8" dir="ltr">
          <button
            type="button"
            onClick={() => goToIndex(isRTL ? carouselIndex + 1 : carouselIndex - 1)}
            className="w-9 h-9 flex items-center justify-center rounded-full border border-border bg-card hover:bg-primary hover:text-primary-foreground hover:border-primary transition-all flex-shrink-0"
            aria-label="Gamme précédente"
          >
            <ChevronLeft className="w-4 h-4" />
          </button>

          <div className="flex gap-2 flex-wrap justify-center max-w-full">
            {gammes.map((_, idx) => (
              <button
                key={idx}
                type="button"
                onClick={() => goToIndex(idx)}
                className={`h-2.5 rounded-full transition-all flex-shrink-0 ${
                  carouselIndex === idx
                    ? 'w-10 bg-primary shadow-[0_0_15px_rgba(59,130,246,0.4)]'
                    : 'w-2.5 bg-primary/20 hover:bg-primary/40'
                }`}
                aria-label={`Aller à la gamme ${idx + 1}`}
              />
            ))}
          </div>

          <button
            type="button"
            onClick={() => goToIndex(isRTL ? carouselIndex - 1 : carouselIndex + 1)}
            className="w-9 h-9 flex items-center justify-center rounded-full border border-border bg-card hover:bg-primary hover:text-primary-foreground hover:border-primary transition-all flex-shrink-0"
            aria-label="Gamme suivante"
          >
            <ChevronRight className="w-4 h-4" />
          </button>
        </div>
      )}
    </div>
  </motion.section>
);
})()}

      {trustBadges.length > 0 && (
        <motion.section
          variants={staggerContainer}
          initial="initial"
          whileInView="whileInView"
          viewport={{ once: true }}
          className="bg-primary text-primary-foreground py-10"
        >
          <div className="max-w-7xl mx-auto px-4 grid grid-cols-2 md:grid-cols-4 gap-8 text-center">
            {trustBadges.map(({ icon, title, sub }, i) => (
              <motion.div
                key={i}
                variants={fadeInUp}
                className="flex flex-col items-center gap-3"
              >
                <div className="p-3 bg-white/10 rounded-2xl">
                  <LucideIcon name={icon} className="w-7 h-7" />
                </div>
                <p className="font-bold text-sm tracking-tight">{title}</p>
                <p className="text-xs opacity-80">{sub}</p>
              </motion.div>
            ))}
          </div>
        </motion.section>
      )}

      {/* SEO 3 — MARQUE */}
      {seoHomeContent && <HomeSeoTextBlock block={seoHomeContent.blocks.brand} variant="brand" />}

      {/* DIMENSION GUIDE */}
      <motion.section
        {...fadeInUp}
        className="max-w-7xl mx-auto px-4 py-3 md:py-5"
      >
        <div className="text-center mb-8">
          <span className="text-xs font-bold text-primary uppercase tracking-widest">{t.home.quickGuide}</span>
          <h2 className="text-3xl md:text-4xl font-black mt-2 mb-2">{t.home.chooseDimension}</h2>
          <p className="text-muted-foreground text-sm">{t.home.chooseDimensionSub}</p>
        </div>
        <div className="max-w-4xl mx-auto">
          <motion.div
            layout
            className={`grid grid-cols-3 ${
              showAllDimensions 
                ? 'sm:grid-cols-6 md:grid-cols-8' 
                : visibleDimensions.length === 7 ? 'sm:grid-cols-7'
                : visibleDimensions.length === 5 ? 'sm:grid-cols-5'
                : visibleDimensions.length === 8 ? 'sm:grid-cols-4 md:grid-cols-8'
                : 'sm:grid-cols-6'
            } gap-3`}
          >
            <AnimatePresence>
              {visibleDimensions.map((d, index) => {
                const available = allDimensions.includes(d);
                const isStandard = standardDimensionLabels.includes(d);
                return (
                  <motion.button
                    key={d}
                    initial={{ opacity: 0, scale: 0.8 }}
                    animate={{ opacity: 1, scale: 1 }}
                    exit={{ opacity: 0, scale: 0.8 }}
                    transition={{ delay: index * 0.05 }}
                    onClick={() => {
                      sessionStorage.setItem("selectedDimension", d);
                      navigate(`/boutique?dimension=${encodeURIComponent(d)}`);
                    }}
                    disabled={!available}
                    whileHover={available ? { scale: 1.05, y: -2 } : {}}
                    whileTap={available ? { scale: 0.95 } : {}}
                    className={`relative py-5 px-2 rounded-2xl border-2 text-center font-bold text-sm transition-all overflow-hidden ${available
                      ? isStandard
                        ? "border-primary bg-primary/5 hover:bg-primary hover:text-primary-foreground hover:border-primary hover:shadow-lg"
                        : "border-amber-200 bg-amber-50/30 hover:bg-amber-100 hover:border-amber-400"
                      : "border-border bg-muted/30 text-muted-foreground opacity-50 cursor-not-allowed"
                      }`}
                  >
                    {!isStandard && available && (
                      <span className="absolute top-0 right-0 bg-amber-500 text-white text-[7px] font-black px-1.5 py-0.5 rounded-bl-lg uppercase tracking-tighter">
                        {t.shop.special}
                      </span>
                    )}
                    {isStandard && available && (
                      <span className="absolute top-0 left-0 bg-primary/10 text-primary text-[7px] font-black px-1.5 py-0.5 rounded-br-lg uppercase tracking-tighter">
                        {t.shop.standard}
                      </span>
                    )}
                    <span className="relative z-10">{d}</span>
                    {available && (
                      <span className="block text-[10px] font-normal mt-0.5 opacity-70 relative z-10">
                        {(products || []).filter(p => p.sizes.some(s => s.label === d)).length} {t.home.models}
                      </span>
                    )}
                  </motion.button>
                );
              })}
            </AnimatePresence>
          </motion.div>
          {finalExtra.length > 0 && (
            <div className="text-center mt-4">
              <button
                onClick={() => setShowAllDimensions(!showAllDimensions)}
                className="inline-flex items-center gap-1.5 text-sm font-medium text-primary hover:underline transition-colors"
              >
                <ChevronDown aria-hidden="true" className={`w-4 h-4 transition-transform duration-300 ${showAllDimensions ? "rotate-180" : ""}`} />
                {showAllDimensions ? t.home.showLess : t.home.showMore}
              </button>
            </div>
          )}
        </div>
      </motion.section>



      {/* 3D SHOWCASE */}
      <LazyThreeDShowcase features={trustBadges} />

      {/* COLLECTIONS */}
      <motion.section
        {...fadeInUp}
        className="max-w-7xl mx-auto px-4 pb-8"
      >
        <div className="text-center mb-6">
          <span className="text-[10px] font-bold text-primary uppercase tracking-[0.2em]">{t.home.collections}</span>
          <h2 className="text-2xl md:text-3xl font-black mt-1 mb-2">{t.home.ourCollections}</h2>
        </div>
        <div className="relative group/carousel">
          <motion.div
            ref={collectionsRef}
            onScroll={handleCollectionsScroll}
            variants={staggerContainer}
            initial="initial"
            whileInView="whileInView"
            viewport={{ once: true }}
            className={
              categories.length > 5
                ? "flex gap-4 sm:gap-6 overflow-x-auto pb-8 pt-2 px-2 -mx-2 snap-x [&::-webkit-scrollbar]:hidden [-ms-overflow-style:'none'] [scrollbar-width:'none'] transition-all scroll-smooth"
                : `grid grid-cols-1 gap-4 ${
                    categories.length === 1 ? 'md:grid-cols-1 max-w-md mx-auto w-full' :
                    categories.length === 2 ? 'md:grid-cols-2 max-w-3xl mx-auto w-full' :
                    categories.length === 4 ? 'md:grid-cols-2 lg:grid-cols-4' :
                    categories.length === 5 ? 'md:grid-cols-3 lg:grid-cols-5' :
                    'md:grid-cols-3'
                  }`
            }
          >
            {categories.length > 0 ? categories.map((c) => (
              <motion.button
                key={c.id}
                variants={fadeInUp}
                whileHover={{ y: -5, scale: 1.02 }}
                onClick={() => navigate(`/boutique/${normalizeExistingSlug(c.slug?.trim() || c.label)}`)}
                className={`rounded-2xl p-6 text-center shadow-sm hover:shadow-xl transition-all group relative overflow-hidden flex flex-col items-center justify-center min-h-[160px] ${
                  categories.length > 5 ? 'min-w-[240px] max-w-[260px] snap-center shrink-0 flex-1' : 'w-full'
                }`}
                style={{ backgroundColor: c.color || '#f5f0eb', color: c.text_color || '#1a1a2e' }}
              >
                <div className="absolute top-0 right-0 p-3 opacity-5 group-hover:opacity-10 transition-opacity">
                  <ChevronRight className="w-10 h-10 rotate-[-45deg]" />
                </div>
                {c.image ? (
                  <ResponsiveImage
                    imagePath={c.image}
                    width={96}
                    widths={[96, 192, 384]}
                    sizes="64px"
                    alt=""
                    className="w-16 h-16 object-contain mb-3 group-hover:scale-110 transition-transform duration-500"
                    loading="lazy"
                  />
                ) : (
                  <div className="w-16 h-16 bg-background/50 rounded-xl mb-3 flex items-center justify-center shadow-sm">
                    <span className="text-[10px] opacity-40">Plus</span>
                  </div>
                )}
                <h3 className="font-black text-base capitalize relative z-10">{c.label}</h3>
                <p className="text-xs opacity-70 relative z-10 max-w-[180px] line-clamp-1">{c.description}</p>
              </motion.button>
            )) : (
              <div className="col-span-full text-center py-6 text-muted-foreground w-full">Aucune collection disponible</div>
            )}
          </motion.div>

          {/* Dots Pagination - Seulement pour ce qui dépasse les 5 premiers */}
          {categories.length > 5 && (
            <div className="flex justify-center gap-2.5 mt-6">
              {/* Le point principal pour les 5 premiers */}
              <button
                onClick={() => scrollToCollection(0)}
                aria-label="Afficher le début des collections"
                className={`h-1.5 rounded-full transition-all duration-500 ${activeCollectionDot < 5 ? 'w-10 bg-primary shadow-[0_0_15px_rgba(var(--primary),0.4)]' : 'w-2.5 bg-primary/20 hover:bg-primary/40'}`}
              />
              {/* Les points pour les suivants */}
              {Array.from({ length: categories.length - 5 }).map((_, idx) => {
                const targetIdx = idx + 5;
                return (
                  <button
                    key={idx}
                    onClick={() => scrollToCollection(targetIdx)}
                    aria-label={`Afficher la collection ${targetIdx + 1}`}
                    className={`h-1.5 rounded-full transition-all duration-500 ${activeCollectionDot === targetIdx ? 'w-10 bg-primary shadow-[0_0_15px_rgba(var(--primary),0.4)]' : 'w-2.5 bg-primary/20 hover:bg-primary/40'}`}
                  />
                );
              })}
            </div>
          )}
        </div>
      </motion.section>

      {/* SEO 2 — GUIDE */}
      {seoHomeContent && <HomeSeoTextBlock block={seoHomeContent.blocks.guide} variant="guide" />}

      {/* BEST SELLERS */}
      <section className="bg-muted/50 py-3 md:py-5">
        <div className="max-w-7xl mx-auto px-4">
          <motion.div
            {...fadeInUp}
            className="flex items-center justify-between mb-8 sm:mb-12"
          >
            <div>
              <span className="text-xs font-bold text-primary uppercase tracking-widest">{t.home.popular}</span>
              <h2 className="text-2xl sm:text-3xl md:text-4xl font-black mt-1">{t.home.bestSellers}</h2>
            </div>
            <Link to="/boutique" className="flex items-center gap-1 text-sm font-bold text-primary hover:underline">
              {t.home.viewAll} <ChevronRight className="w-4 h-4 rtl:rotate-180" />
            </Link>
          </motion.div>
          {productsLoading ? (
            <div className="flex justify-center py-12"><Loader2 className="w-10 h-10 animate-spin text-primary" /></div>
          ) : (
            <motion.div
              variants={staggerContainer}
              initial="initial"
              whileInView="whileInView"
              viewport={{ once: true }}
              className="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-8"
            >
              {allProducts.map((p) => (
                <motion.div key={p.id} variants={fadeInUp}>
                  <ProductCard
                    product={withDisplayGamme(p)}
                    verticalPlaceButtons
                    onImageClick={() => {
                      setModalProduct(p);
                      setModalGroup(getBestGroupForProduct(p));
                      setModalOpen(true);
                    }}
                    onSelectGroup={(group) => {
                      setModalProduct(p);
                      setModalGroup(group);
                      setModalOpen(true);
                    }}
                  />
                </motion.div>
              ))}
            </motion.div>
          )}
        </div>
      </section>
      {seoHomeContent && (
        <>
          {/* SEO 4 — PRIX */}
          <HomeSeoTextBlock block={seoHomeContent.blocks.prices} variant="prices" />

          {/* SEO 5 — MEDICO */}
          {seoHomeContent.blocks.medico && (
            <motion.section {...seoFadeInUp} className="bg-muted/30 py-2 md:py-3">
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
                        alt={seoHomeContent.facts?.medico?.image_alt || seoHomeContent.blocks.medico.title}
                        loading="lazy"
                        className="aspect-square w-full rounded-xl object-cover shadow-lg shadow-primary/10 md:rounded-2xl"
                      />
                    </div>
                  )}
                  {/* Carte de texte chevauchant légèrement l'image à partir de md */}
                  <div
                    className={`relative z-10 rounded-xl border border-primary/10 bg-gradient-to-br from-card via-card to-primary/5 p-3 shadow-xl shadow-primary/10 sm:p-4 md:rounded-2xl ${
                      medicoProduct?.image
                        ? "md:col-span-8 lg:col-span-9 ltr:md:-ml-5 rtl:md:-mr-5"
                        : "mx-auto md:col-span-12 md:max-w-3xl"
                    }`}
                  >
                    <div className="min-w-0">
                      <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                        <h2 className={`min-w-0 flex-1 ${SEO_HEADING_CLASS} text-lg sm:text-xl md:text-2xl`}>{seoHomeContent.blocks.medico.title}</h2>
                        <SeoCta to={seoHomeContent.blocks.medico.cta_url} label={seoHomeContent.blocks.medico.cta_label} />
                      </div>
                      <div className="mt-2"><SeoBody text={seoHomeContent.blocks.medico.body} /></div>
                    </div>
                  </div>
                </div>
              </div>
            </motion.section>
          )}
        </>
      )}
      {modalProduct && (
        <OrderModal
          product={modalProduct}
          open={modalOpen}
          onOpenChange={setModalOpen}
          sizeGroup={modalGroup}
        />
      )}
      {/* PROMO BANNER CAROUSEL */}
      <motion.section
        {...fadeInUp}
        className="max-w-7xl mx-auto px-4 py-10 md:py-16"
      >
        <div className="relative overflow-hidden rounded-[1.5rem] md:rounded-[2rem] bg-secondary text-secondary-foreground shadow-2xl shadow-secondary/20">
          <AnimatePresence mode="wait">
            <motion.div
              key={promoIndex}
              initial={{ opacity: 0, x: 20 }}
              animate={{ opacity: 1, x: 0 }}
              exit={{ opacity: 0, x: -20 }}
              transition={{ duration: 0.5 }}
              className="relative flex flex-col lg:flex-row items-center gap-6 p-6 sm:p-10 lg:p-16 pb-14 sm:pb-16 lg:pb-16"
            >
              {/* Background watermark image */}
              <div className="absolute right-0 top-0 w-1/2 h-full opacity-10 pointer-events-none">
                <ResponsiveImage
                  imagePath={promoCardsList[promoIndex]?.image}
                  width={768}
                  widths={[384, 768, 1200]}
                  sizes="50vw"
                  alt=""
                  className="w-full h-full object-cover"
                  loading="lazy"
                />
              </div>

              {/* Text content */}
              <div className="relative z-10 flex-1 w-full">
                <motion.span
                  initial={{ x: -20, opacity: 0 }}
                  whileInView={{ x: 0, opacity: 1 }}
                  className="inline-block bg-primary text-primary-foreground text-[10px] sm:text-xs font-black px-3 sm:px-4 py-1 sm:py-1.5 rounded-full uppercase tracking-widest"
                >
                  {translatePromoField(promoCardsList[promoIndex]?.badge || "OFFRE LIMITÉE", 'badge')}
                </motion.span>
                <h2 className="text-2xl sm:text-3xl md:text-4xl lg:text-5xl font-black mt-4 mb-3 leading-tight">
                  {translatePromoField(promoCardsList[promoIndex]?.title, 'title')}
                </h2>
                <p className="text-secondary-foreground/80 mb-6 text-sm sm:text-base lg:text-lg max-w-lg leading-relaxed">
                  {translatePromoField(promoCardsList[promoIndex]?.description, 'description')}
                </p>
                <motion.button
                  whileHover={{ scale: 1.05 }}
                  whileTap={{ scale: 0.95 }}
                  onClick={() => navigate(promoCardsList[promoIndex]?.link_url || "/boutique")}
                  className="bg-primary text-primary-foreground font-black px-6 sm:px-8 lg:px-10 py-3 sm:py-4 lg:py-5 rounded-xl sm:rounded-2xl hover:opacity-90 transition-all shadow-xl shadow-primary/20 flex items-center gap-2 text-sm sm:text-base w-fit"
                >
                  {translatePromoField(promoCardsList[promoIndex]?.link_text || "Profiter de l'offre", 'link_text')} <ArrowRight className="w-4 h-4 sm:w-5 sm:h-5" />
                </motion.button>
              </div>

              {/* Side image — visible from lg */}
              <motion.div
                initial={{ scale: 0.8, opacity: 0, rotate: 5 }}
                whileInView={{ scale: 1, opacity: 1, rotate: 0 }}
                className="relative z-10 hidden lg:block flex-shrink-0"
              >
                <ResponsiveImage
                  imagePath={promoCardsList[promoIndex]?.image}
                  width={768}
                  widths={[384, 768, 1200]}
                  sizes="(min-width: 1280px) 320px, 288px"
                  alt={promoCardsList[promoIndex]?.title}
                  className="w-72 xl:w-80 h-52 xl:h-60 object-cover rounded-3xl shadow-2xl border-4 border-white/20"
                />
              </motion.div>

              {/* Mobile image square */}
              <motion.div
                initial={{ opacity: 0, y: 10 }}
                whileInView={{ opacity: 1, y: 0 }}
                className="relative z-10 block lg:hidden w-full aspect-square max-h-64"
              >
                <ResponsiveImage
                  imagePath={promoCardsList[promoIndex]?.image}
                  width={384}
                  widths={[192, 384, 768]}
                  sizes="(max-width: 1023px) 100vw, 0px"
                  alt={promoCardsList[promoIndex]?.title}
                  className="w-full h-full object-cover rounded-2xl shadow-lg border-2 border-white/10"
                />
              </motion.div>
            </motion.div>
          </AnimatePresence>

          {promoCardsList.length > 1 && (
            <div className="absolute bottom-4 left-0 right-0 flex justify-center gap-2 z-20">
              {promoCardsList.map((_, idx) => (
                <button
                  key={idx}
                  onClick={() => setPromoIndex(idx)}
                  className={`h-2 rounded-full transition-all ${
                    promoIndex === idx ? "w-8 bg-primary" : "w-2 bg-primary/30 hover:bg-primary/50"
                  }`}
                  aria-label={`Aller à l'offre ${idx + 1}`}
                />
              ))}
            </div>
          )}
        </div>
      </motion.section>

      {/* REVIEWS */}
      <section className="bg-muted/50 py-3 md:py-5">
        <div className="max-w-7xl mx-auto px-4">
          <motion.div
            {...fadeInUp}
            className="text-center mb-16"
          >
            <span className="text-xs font-bold text-primary uppercase tracking-widest">{t.home.testimonials}</span>
            <h2 className="text-4xl font-black mt-2">{t.home.clientsSay}</h2>
            {averageRating !== null && (
              <div className="flex items-center justify-center gap-1.5 mt-4">
                {[1, 2, 3, 4, 5].map((i) => <Star key={i} className={`w-6 h-6 ${i <= Math.round(averageRating) ? 'fill-yellow-400 text-yellow-400' : 'text-gray-200'}`} />)}
                <span className="text-lg font-black text-primary ml-3">{averageRating}/5</span>
              </div>
            )}
          </motion.div>
          <div className="relative">
            <AnimatePresence mode="wait">
              <motion.div
                key={reviewsPageIndex}
                initial={{ opacity: 0, x: 20 }}
                animate={{ opacity: 1, x: 0 }}
                exit={{ opacity: 0, x: -20 }}
                transition={{ duration: 0.5 }}
                className="grid grid-cols-1 md:grid-cols-3 gap-8"
              >
                {reviewsList.slice(reviewsPageIndex * reviewsItemsPerPage, (reviewsPageIndex + 1) * reviewsItemsPerPage).map((r, i) => (
                  <motion.div
                    key={i}
                    variants={fadeInUp}
                    whileHover={{ y: -8 }}
                    className="bg-card rounded-[2rem] p-8 border border-border shadow-sm flex flex-col hover:shadow-xl transition-all"
                  >
                    <div className="flex items-center gap-1 mb-5">
                      {[1, 2, 3, 4, 5].map((s) => (
                        <Star key={s} className={`w-4 h-4 ${s <= r.rating ? 'fill-yellow-400 text-yellow-400' : 'text-gray-200'}`} />
                      ))}
                    </div>
                    <div className="flex-1">
                      <p className={`text-base text-foreground/80 mb-4 italic leading-relaxed ${expandedReviews.includes(r.id) ? 'whitespace-pre-wrap' : 'line-clamp-4'}`}>"{r.message}"</p>
                      {r.message.length > 180 && (
                        <button
                          type="button"
                          onClick={(e) => {
                            e.stopPropagation();
                            setExpandedReviews(prev => prev.includes(r.id) ? prev.filter(id => id !== r.id) : [...prev, r.id]);
                          }}
                          className="text-sm font-bold text-primary hover:underline"
                        >
                          {expandedReviews.includes(r.id) ? t.common.seeLess : t.common.seeMore}
                        </button>
                      )}
                    </div>
                    <div className="flex items-center gap-3 pt-4 border-t border-border/50">
                      {r.name && <div className="w-12 h-12 bg-primary/10 text-primary rounded-2xl flex items-center justify-center text-lg font-black shadow-inner">{r.name[0]}</div>}
                      <div>
                        {r.name && <p className="text-base font-black truncate">{r.name}</p>}
                        <p className="text-xs text-muted-foreground uppercase font-bold tracking-wider">{r.city || ''}</p>
                      </div>
                    </div>
                  </motion.div>
                ))}
              </motion.div>
            </AnimatePresence>

            {reviewsList.length > reviewsItemsPerPage && (
              <div className="flex justify-center gap-3 mt-12">
                {Array.from({ length: Math.ceil(reviewsList.length / reviewsItemsPerPage) }).map((_, idx) => (
                  <button
                    key={idx}
                    onClick={() => setReviewsPageIndex(idx)}
                    aria-label={`Afficher la page d’avis ${idx + 1}`}
                    className={`h-2 rounded-full transition-all duration-500 ${reviewsPageIndex === idx ? "w-12 bg-primary shadow-[0_0_15px_rgba(var(--primary),0.4)]" : "w-2 bg-primary/20 hover:bg-primary/40"}`}
                  />
                ))}
              </div>
            )}

            {reviewsList.length === 0 && (
              <div className="py-12 text-center text-muted-foreground italic">
                {t.home.noArticles}
              </div>
            )}
          </div>
        </div>
      </section>

      {/* LATEST BLOG POSTS CARDS */}
      {blogPosts.length > 0 && (
        <section className="max-w-7xl mx-auto px-4 py-12 md:py-20">
          <motion.div
            {...fadeInUp}
            className="flex items-end justify-between mb-8 md:mb-12"
          >
            <div>
              <span className="text-[10px] md:text-xs font-bold text-primary uppercase tracking-widest">
                {t.home.tipsAndSleep}
              </span>

              <h2 className="text-2xl md:text-4xl font-black mt-1">
                {t.home.latestArticles}
              </h2>
            </div>

            <Link
              to="/blog"
              className="flex items-center gap-1 text-xs md:text-sm font-bold text-primary hover:underline whitespace-nowrap"
            >
              {t.home.allArticles}
              <ChevronRight className="w-4 h-4 rtl:rotate-180" />
            </Link>
          </motion.div>

          <motion.div
            variants={staggerContainer}
            initial="initial"
            whileInView="whileInView"
            viewport={{ once: true }}
            className="grid grid-cols-2 md:grid-cols-3 gap-4 md:gap-8"
          >
            {blogPosts.map((post) => (
              <motion.div key={post.id} variants={fadeInUp}>
                <Link
                  to={`/blog/${normalizeExistingSlug(post.slug)}`}
                  className="group flex flex-col h-full overflow-hidden rounded-3xl bg-card border border-border shadow-sm hover:shadow-2xl hover:-translate-y-1 transition-all duration-300 text-left rtl:text-right"
                >
                  {/* IMAGE */}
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

                    {/* Catégorie */}
                    <div className="absolute top-3 left-3 rtl:left-auto rtl:right-3">
                      <span className="rounded-full bg-white/95 backdrop-blur-md px-3 py-1 text-[9px] md:text-[10px] font-black uppercase text-primary shadow">
                        {post.category}
                      </span>
                    </div>
                  </div>

                  {/* CONTENU */}
                  <div className="flex flex-col flex-1 p-4 md:p-8">
                    <h3 className="font-black text-sm md:text-xl leading-snug md:leading-tight break-words group-hover:text-primary transition-colors">
                      {post.title}
                    </h3>
                    <p className="mt-3 text-[11px] md:text-sm leading-relaxed text-muted-foreground line-clamp-3">
                      {post.excerpt}
                    </p>

                    {/* Bouton */}
                    <div className="mt-auto pt-5">
                      <div className="inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary/5 px-3 py-2 md:px-5 md:py-2.5 text-[11px] md:text-sm font-bold text-primary transition-all group-hover:bg-primary group-hover:text-white">
                        <span>{t.home.readArticle}</span>
                        <ArrowRight className="w-4 h-4 transition-transform group-hover:translate-x-1 rtl:group-hover:-translate-x-1 rtl:rotate-180" />
                      </div>
                    </div>
                  </div>
                </Link>
              </motion.div>
            ))}
          </motion.div>
        </section>
      )}

      {/* NEWSLETTER */}
      <motion.section
        {...fadeInUp}
        className="max-w-7xl mx-auto px-4 py-20"
      >
        <div className="relative overflow-hidden bg-accent rounded-[3rem] p-12 md:p-20 text-center shadow-xl">
          <div className="absolute top-0 left-0 w-full h-full bg-gradient-to-br from-primary/5 to-transparent pointer-events-none" />
          <h2 className="text-3xl md:text-5xl font-black mb-4 text-accent-foreground relative z-10 leading-tight">{t.home.stayInformed}</h2>
          <p className="text-muted-foreground mb-10 text-base md:text-lg max-w-2xl mx-auto relative z-10">{t.home.newsletterSub}</p>
          <form className="flex flex-col sm:flex-row gap-4 max-w-xl mx-auto relative z-10" onSubmit={handleNewsletterSubmit}>
            <input
              type="email"
              required
              value={newsletterEmail}
              onChange={(e) => setNewsletterEmail(e.target.value)}
              placeholder={t.home.emailPlaceholder}
              className="flex-1 bg-white border-2 border-transparent rounded-2xl px-6 py-4 text-lg shadow-inner focus:outline-none focus:ring-4 focus:ring-primary/20 focus:border-primary transition-all"
            />
            <motion.button
              whileHover={{ scale: 1.05 }}
              whileTap={{ scale: 0.95 }}
              type="submit"
              disabled={isSubscribing}
              className="bg-primary text-primary-foreground font-black px-8 py-4 rounded-2xl hover:bg-primary/90 transition-all text-lg shadow-lg shadow-primary/20 flex items-center justify-center gap-2 min-w-[160px]"
            >
              {isSubscribing ? <Loader2 className="w-6 h-6 animate-spin" /> : (
                <>
                  {t.home.subscribe} <Send className="w-5 h-5 ml-1 rtl:mr-1 rtl:ml-0 rtl:rotate-180" />
                </>
              )}
            </motion.button>
          </form>
          <div className="absolute -bottom-10 -right-10 w-40 h-40 bg-primary/10 rounded-full blur-3xl" />
          <div className="absolute -top-10 -left-10 w-40 h-40 bg-accent-foreground/5 rounded-full blur-3xl" />
        </div>
      </motion.section>

      {seoHomeContent && (
        <>
          {/* SEO 6 — SHOWROOMS */}
          <HomeSeoTextBlock block={seoHomeContent.blocks.showrooms} variant="showrooms" />

          {/* SEO 7 — FAQ */}
          <motion.section {...seoFadeInUp} className="home-seo-faq-section bg-gradient-to-b from-primary/5 via-background to-background py-3 md:py-5">
            <div className="mx-auto grid max-w-7xl grid-cols-1 gap-3 px-4 lg:grid-cols-12 lg:gap-6">
              <div className="lg:col-span-4">
                <div className="rounded-2xl border border-primary/10 bg-gradient-to-br from-primary/10 to-card p-4 shadow-sm sm:p-5 lg:sticky lg:top-24">
                  <SeoIconBadge />
                  <h2 className={`${SEO_HEADING_CLASS} text-xl sm:text-2xl md:text-3xl`}>{seoHomeContent.blocks.faq_title}</h2>
                </div>
              </div>
              {/* Liste unique : un seul conteneur arrondi, questions séparées par des filets */}
              <div className="overflow-hidden rounded-2xl border border-border/80 bg-card/90 shadow-md shadow-primary/5 lg:col-span-8">
                <div className="divide-y divide-border/70">
                  {seoHomeContent.faq.map(({ question, answer }) => (
                    <details
                      key={question}
                      className="group px-3 transition-colors open:bg-primary/5 sm:px-5"
                    >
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
          </motion.section>
          {shouldRenderHomepageFaqJsonLd(
            homeSeoMetaQuery.data?.json_ld_data,
            homeSeoMetaQuery.isFetched && !homeSeoMetaQuery.isError
          ) && (
            <script
              type="application/ld+json"
              data-seo-jsonld-source="home-faq"
              dangerouslySetInnerHTML={{
                __html: JSON.stringify({
                  "@context": "https://schema.org",
                  "@type": "FAQPage",
                  mainEntity: seoHomeContent.faq.map(({ question, answer }) => ({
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
      )}

      {/* WhatsApp floating */}
      <motion.a
        initial={{ scale: 0, opacity: 0 }}
        animate={{ scale: 1, opacity: 1 }}
        transition={{ delay: 1, type: "spring" }}
        whileHover={{ scale: 1.2, rotate: 10 }}
        whileTap={{ scale: 0.9 }}
        href={socials.find(s => s.name.toLowerCase().includes('whatsapp') || s.icon?.lucide_name?.toLowerCase().includes('message'))?.url || `https://wa.me/${(settings.contact_phone || "21671000000").replace(/[^\d]/g, '')}`}
        target="_blank"
        rel="noopener noreferrer"
        aria-label="Contacter Super Siesta sur WhatsApp (s'ouvre dans un nouvel onglet)"
        onClick={() => trackGAContactClick("whatsapp", "Floating Button")}
        className="fixed bottom-8 right-8 rtl:right-auto rtl:left-8 z-40 bg-green-500 text-white w-16 h-16 rounded-3xl flex items-center justify-center shadow-xl hover:bg-green-600 transition-colors"
        title={t.nav.whatsapp}
      >
        <svg viewBox="0 0 24 24" className="w-8 h-8 fill-current" aria-hidden="true">
          <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z" />
          <path d="M12 0C5.373 0 0 5.373 0 12c0 2.123.558 4.112 1.532 5.836L.057 23.999l6.352-1.656A11.952 11.952 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 22c-1.851 0-3.576-.5-5.065-1.373l-.363-.215-3.768.987.997-3.641-.235-.375A9.958 9.958 0 012 12C2 6.477 6.477 2 12 2s10 4.477 10 10-4.477 10-10 10z" />
        </svg>
      </motion.a>
    </main>
  );
}