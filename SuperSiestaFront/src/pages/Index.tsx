import { lazy, Suspense, useState, useEffect, useRef, type ReactNode } from "react";
import { Link, useNavigate } from "react-router-dom";
import {
  Clock,
  ChevronRight, Loader2, ArrowRight, ChevronDown, Send,
  ChevronLeft
} from "lucide-react";
import { m, AnimatePresence } from "framer-motion";
import { useProducts, useCategories, Product } from "@/hooks/useProducts";
import type { OrderSizeGroup } from "@/components/OrderModal";
const OrderModal = lazy(() => import("@/components/OrderModal"));
const DeferredHomeSection = lazy(() => import("./IndexDeferredSections"));
const ProductCard = lazy(() => import("@/components/ProductCard"));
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
import { useHomeSeoContent } from "@/hooks/useHomeSeoContent";
import type { HomeSeoContent } from "@/hooks/useHomeSeoContent";
import { useHomeSeoMeta } from "@/hooks/useHomeSeoMeta";
import { findHomeSeoProductBySlug } from "@/lib/homeSeoProduct";
import { normalizeExistingSlug } from "@/lib/slug";
import { showToast } from "@/lib/toastNotifications";
import {
  getProductionSiteUrl,
  syncHomepageJsonLd,
} from "@/lib/siteMetadata";

const ThreeDShowcase = lazy(() => import("@/components/ThreeDShowcase"));
type DeferredSectionKind =
  | "presentation"
  | "brand"
  | "guide"
  | "prices"
  | "showrooms-faq"
  | "reviews"
  | "blog";

type DeferredHomeSlotProps = {
  ready: boolean;
  fallback: ReactNode;
  kind: DeferredSectionKind;
  content?: HomeSeoContent;
  contentLoading?: boolean;
  medicoProduct?: Product;
  faqJsonLdData?: unknown;
  faqMetaReady?: boolean;
};

function DeferredHomeSlot({ ready, fallback, ...props }: DeferredHomeSlotProps) {
  if (!ready) return fallback;
  return (
    <Suspense fallback={fallback}>
      <DeferredHomeSection {...props} />
    </Suspense>
  );
}

function ProductGridPlaceholder({ count, className }: { count: number; className: string }) {
  return (
    <div className={className}>
      {Array.from({ length: count }, (_, index) => (
        <div key={index} aria-hidden="true" className="h-[340px] rounded-2xl bg-muted/50 animate-pulse sm:h-[400px]" />
      ))}
    </div>
  );
}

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

type HomeSeoTextBlockVariant = "brand" | "guide" | "prices" | "showrooms";

function HomeSeoBlockPlaceholder({ variant }: { variant: HomeSeoTextBlockVariant }) {
  const sectionClassName = variant === "brand"
    ? "bg-background"
    : variant === "prices"
      ? "bg-background"
      : "bg-muted/30";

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

export default function Index() {
  const navigate = useNavigate();
  const { t, isRTL } = useLanguage();
  const { data: products, isLoading: productsLoading } = useProducts();
  const { allDimensions } = useCategories(products);
  const dbDimensions = useDimensions();
  const allProducts = (products || []).filter(p => p.sizes && p.sizes.length > 0).slice(0, 6);
  const { data: seoHomeContent, isLoading: seoHomeContentLoading } = useHomeSeoContent();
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
  const [deferredSectionsReady, setDeferredSectionsReady] = useState(false);
  const { settings } = useSettings();

  useEffect(() => {
    let idleCallbackHandle: number | undefined;
    let timeoutHandle: number | undefined;
    const idleWindow = window as Window & {
      requestIdleCallback?: (callback: () => void, options?: { timeout: number }) => number;
      cancelIdleCallback?: (handle: number) => void;
    };

    if (typeof idleWindow.requestIdleCallback === "function") {
      idleCallbackHandle = idleWindow.requestIdleCallback(
        () => setDeferredSectionsReady(true),
        { timeout: 500 }
      );
    } else {
      timeoutHandle = window.setTimeout(() => setDeferredSectionsReady(true), 100);
    }

    return () => {
      if (idleCallbackHandle !== undefined) idleWindow.cancelIdleCallback?.(idleCallbackHandle);
      if (timeoutHandle !== undefined) window.clearTimeout(timeoutHandle);
    };
  }, []);

  // ÉTATS DYNAMIQUES VIA REACT QUERY
  const { data: heroSlides = [], isLoading: slidesLoading } = useHeroSlides(true);

  // ÉTATS POUR LES GAMMES ET DIMENSIONS
  const [blogPageIndex, setBlogPageIndex] = useState(0);
  const [gammes, setGammes] = useState<any[]>([]);
  const [gammesLoading, setGammesLoading] = useState(true);
  const [categories, setCategories] = useState<{ id: string, label: string, slug?: string | null, image: string | null, description: string | null, color: string | null, text_color: string | null }[]>([]);
  const [categoriesLoading, setCategoriesLoading] = useState(true);
  const [newsletterEmail, setNewsletterEmail] = useState("");
  const { subscribe, isSubscribing } = useNewsletters();
  const { socials } = useSocialNetworks();

  const { data: favoritePosts = [], isLoading: favoritePostsLoading } = useBlogPosts({ is_favorite: true });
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

  // CHARGEMENT DES AUTRES DONNÉES
  useEffect(() => {
    const fetchGammes = async () => {
      try {
        const data = await api.get<any[]>("/gammes?per_page=20");
        const sorted = (data || []).sort((a: any, b: any) => a.sort_order - b.sort_order);
        setGammes(sorted);
      } catch (err) {
        console.error("Erreur gammes:", err);
      } finally {
        setGammesLoading(false);
      }
    };
    const fetchCategories = async () => {
      try {
        const data = await api.get<any[]>("/categories");
        const sorted = (data || []).sort((a: any, b: any) => (a.sort_order || 0) - (b.sort_order || 0));
        setCategories(sorted);
      } catch (err) {
        console.error("Erreur categories:", err);
      } finally {
        setCategoriesLoading(false);
      }
    };
    fetchGammes();
    fetchCategories();
  }, []);

  // Autoplay pour le carrousel des blogs favoris
  useEffect(() => {
    if (favoritePosts.length <= blogItemsPerPage) return;
    const interval = setInterval(() => {
      setBlogPageIndex((prev) => (prev + 1) % Math.ceil(favoritePosts.length / blogItemsPerPage));
    }, 8000); 
    return () => clearInterval(interval);
  }, [favoritePosts.length, blogItemsPerPage]);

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
      showToast("success", "Succès !", {
        description: "Vous êtes maintenant inscrit à notre newsletter."
      });
      setNewsletterEmail("");
    } catch (err: any) {
      const message = err.response?.data?.message || "Une erreur est survenue lors de l'inscription.";
      showToast("error", "Erreur", {
        description: message
      });
    }
  };

const [carouselIndex, setCarouselIndex] = useState(0);
const [isPaused, setIsPaused] = useState(false);
const [hasUserScrolled, setHasUserScrolled] = useState(false);
const gammesCarouselRef = useRef<HTMLDivElement>(null);
const gammeSlideRefs = useRef<(HTMLDivElement | null)[]>([]);

const scrollToGamme = (idx: number, pause = true) => {
  if (gammes.length === 0) return;
  const target = ((idx % gammes.length) + gammes.length) % gammes.length;
  if (pause) setIsPaused(true);
  setCarouselIndex(target);
  const container = gammesCarouselRef.current;
  if (!container) return;
  const slideEl = gammeSlideRefs.current[target];
  const gap = windowWidth < 640 ? 12 : 24;
  const slideWidth = slideEl ? slideEl.clientWidth + gap : container.clientWidth;
  container.scrollTo({ left: target * slideWidth, behavior: "smooth" });
};

useEffect(() => {
  const container = gammesCarouselRef.current;
  if (!container || gammes.length === 0 || typeof IntersectionObserver === "undefined") return;

  const observer = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (entry.isIntersecting) {
          const idx = Number((entry.target as HTMLElement).dataset.slideIndex);
          if (!Number.isNaN(idx)) {
            setCarouselIndex(idx);
          }
          break;
        }
      }
    },
    { root: container, threshold: 0.6 }
  );

  gammeSlideRefs.current.forEach((el) => {
    if (el) observer.observe(el);
  });

  return () => observer.disconnect();
}, [gammes.length]);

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
    scrollToGamme(carouselIndex + 1, false);
  }, 3500);

  return () => clearInterval(timer);
}, [carouselIndex, gammes.length, hasUserScrolled, isPaused]);




  return (
    <main className="overflow-hidden">
      <div className="relative">
        {/* HERO SLIDER FULL WIDTH — sans animation d'opacité pour ne pas retarder le LCP */}
        <section className="relative overflow-hidden">
          <div className="relative h-[450px] sm:h-[530px] md:h-[650px] bg-muted/20">
            {slidesLoading && heroSlides.length === 0 ? (
              <div className="absolute inset-0 flex items-center justify-center bg-muted/30">
                <Loader2 className="w-8 h-8 animate-spin text-primary" />
              </div>
            ) : (
              <HeroSlider slides={heroSlides} />
            )}
          </div>
        </section>

        {/* FLOAT CARD FAVORITES OVER HERO */}
{favoritePostsLoading && favoritePosts.length === 0 && (
  <div aria-hidden="true" className="relative z-20 mx-auto -mt-6 max-w-9xl px-2 pb-4 md:absolute md:inset-x-0 md:bottom-8 md:mt-0 md:px-2 md:pb-0 md:pointer-events-none">
    <div className="flex justify-center pr-0 md:justify-end md:pr-10">
      <div className="min-h-[220px] w-full max-w-[400px] rounded-2xl border border-border bg-background p-5 shadow-sm sm:min-h-[190px]">
        <div className="mb-4 h-3 w-24 animate-pulse rounded bg-muted" />
        <div className="mb-4 flex gap-3">
          <div className="h-12 w-12 shrink-0 animate-pulse rounded-xl bg-muted" />
          <div className="flex-1 space-y-2 py-1">
            <div className="h-3 w-3/4 animate-pulse rounded bg-muted" />
            <div className="h-3 w-1/2 animate-pulse rounded bg-muted" />
          </div>
        </div>
        <div className="h-9 animate-pulse rounded-xl bg-muted" />
      </div>
    </div>
  </div>
)}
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
      <m.div
            initial={{ opacity: 0, y: 50 }}
            whileInView={{ opacity: 1, y: 0 }}
            transition={{ delay: 0.3, duration: 0.8 }}
            className="min-h-[220px] w-full max-w-[400px] bg-background border border-border rounded-2xl p-5 shadow-[0_25px_80px_-15px_rgba(0,0,0,0.2)] pointer-events-auto sm:min-h-[190px]"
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
              <m.div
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
              </m.div>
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
          </m.div>
        </div>
      </div>
    );
})()}
      </div>

      {/* SEO 1 — PRÉSENTATION : sans animation d'entrée pour ne pas retarder le LCP */}
      <DeferredHomeSlot
        ready={deferredSectionsReady}
        kind="presentation"
        content={seoHomeContent}
        contentLoading={seoHomeContentLoading}
        fallback={
          <section aria-hidden="true" className="min-h-[140px] bg-background py-2 md:min-h-[130px] md:py-3">
            <div className="mx-auto max-w-7xl px-4">
              <div className="min-h-[120px] rounded-2xl border border-primary/15 bg-card p-3 sm:p-4 md:min-h-[110px] md:p-5">
                <div className="mx-auto mt-2 h-6 max-w-2xl animate-pulse rounded bg-muted" />
                <div className="mx-auto mt-4 max-w-3xl space-y-2">
                  <div className="h-3 w-full animate-pulse rounded bg-muted" />
                  <div className="h-3 w-5/6 animate-pulse rounded bg-muted" />
                  <div className="h-3 w-2/3 animate-pulse rounded bg-muted" />
                </div>
              </div>
            </div>
          </section>
        }
      />
      {/* CHOISISSEZ VOTRE MATELAS */}
      <m.section
        {...fadeInUp}
        className="bg-muted/30 py-3 md:py-5"
      >
        <div className="max-w-7xl mx-auto px-4">
          <m.div
            {...fadeInUp}
            className="text-center mb-8 sm:mb-12"
          >
            <span className="text-xs font-bold text-primary uppercase tracking-widest">{t.home.ourRanges}</span>
            <h2 className="text-2xl sm:text-3xl md:text-4xl font-black mt-1">{t.home.chooseYourMattress}</h2>
            <p className="text-muted-foreground text-sm mt-1">{t.home.chooseYourMattressSub}</p>
          </m.div>

          {productsLoading || !deferredSectionsReady ? (
            <ProductGridPlaceholder count={4} className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-6" />
          ) : (
            <Suspense fallback={<ProductGridPlaceholder count={4} className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-6" />}>
              <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-6">
              {(products || []).filter(p => p.sizes && p.sizes.length > 0).map((p) => (
                <div key={p.id}>
                  <ProductCard
                    product={withDisplayGamme(p)}
                    onSelectGroup={(group) => {
                      setModalProduct(p);
                      setModalGroup(group);
                      setModalOpen(true);
                    }}
                  />
                </div>
              ))}
              </div>
            </Suspense>
          )}
        </div>
      </m.section>
{/* GAMMES EDITORIAL CAROUSEL */}
{gammesLoading && gammes.length === 0 && (
  <section aria-hidden="true" className="border-b border-border bg-background py-3 md:py-5">
    <div className="mx-auto flex max-w-7xl gap-3 overflow-hidden px-4 sm:gap-6">
      {Array.from({ length: 5 }, (_, index) => (
        <div key={index} className="w-[calc((100%-0.75rem)/2)] shrink-0 sm:w-[calc((100%-3rem)/3)] lg:w-[calc((100%-6rem)/5)]">
          <div className="aspect-square animate-pulse rounded-lg bg-muted" />
          <div className="mt-3 h-3 w-2/3 animate-pulse rounded bg-muted sm:mt-4" />
          <div className="mt-2 h-3 w-1/3 animate-pulse rounded bg-muted" />
        </div>
      ))}
    </div>
  </section>
)}
{gammes.length > 0 && (() => {
  const itemsPerPage = windowWidth < 640 ? 2 : windowWidth < 1024 ? 3 : 5;
  const canScroll = gammes.length > itemsPerPage;
  const goToIndex = (idx: number) => scrollToGamme(idx, true);

return (
  <m.section
    {...fadeInUp}
    className="py-3 md:py-5 bg-background border-b border-border"
  >
    <div className="max-w-7xl mx-auto px-4">
      {/* Carrousel natif CSS scroll-snap */}
      <div
        className="relative"
        onMouseEnter={() => setIsPaused(true)}
        onMouseLeave={() => setIsPaused(false)}
      >
        <div
          ref={gammesCarouselRef}
          className="flex overflow-x-auto snap-x snap-mandatory scroll-smooth overscroll-x-contain gap-3 sm:gap-6 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
        >
          {gammes.map((g, idx) => {
            const handleNavigate = () => {
              const matched = (products || []).filter(p => (p.gamme || '') === g.name);
              if (matched.length === 1 && matched[0].slug) {
                navigate(`/produit/${matched[0].slug}`);
              } else {
                navigate(`/boutique?gamme=${encodeURIComponent(g.name)}`);
              }
            };

            return (
              <div
                key={g.id}
                ref={(el) => { gammeSlideRefs.current[idx] = el; }}
                data-slide-index={idx}
                className="snap-start shrink-0 w-[calc((100%-0.75rem)/2)] sm:w-[calc((100%-3rem)/3)] lg:w-[calc((100%-6rem)/5)] flex flex-col select-none group transition-transform duration-200 hover:-translate-y-1"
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
              </div>
            );
          })}
        </div>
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
  </m.section>
);
})()}

      {trustBadges.length > 0 && (
        <m.section
          variants={staggerContainer}
          initial="initial"
          whileInView="whileInView"
          viewport={{ once: true }}
          className="bg-primary text-primary-foreground py-10"
        >
          <div className="max-w-7xl mx-auto px-4 grid grid-cols-2 md:grid-cols-4 gap-8 text-center">
            {trustBadges.map(({ icon, title, sub }, i) => (
              <m.div
                key={i}
                variants={fadeInUp}
                className="flex flex-col items-center gap-3"
              >
                <div className="p-3 bg-white/10 rounded-2xl">
                  <LucideIcon name={icon} className="w-7 h-7" />
                </div>
                <p className="font-bold text-sm tracking-tight">{title}</p>
                <p className="text-xs opacity-80">{sub}</p>
              </m.div>
            ))}
          </div>
        </m.section>
      )}

      {/* SEO 3 — MARQUE */}
      <DeferredHomeSlot
        ready={deferredSectionsReady}
        kind="brand"
        content={seoHomeContent}
        contentLoading={seoHomeContentLoading}
        fallback={seoHomeContent || seoHomeContentLoading ? <HomeSeoBlockPlaceholder variant="brand" /> : null}
      />

      {/* DIMENSION GUIDE */}
      <m.section
        {...fadeInUp}
        className="max-w-7xl mx-auto px-4 py-3 md:py-5"
      >
        <div className="text-center mb-8">
          <span className="text-xs font-bold text-primary uppercase tracking-widest">{t.home.quickGuide}</span>
          <h2 className="text-3xl md:text-4xl font-black mt-2 mb-2">{t.home.chooseDimension}</h2>
          <p className="text-muted-foreground text-sm">{t.home.chooseDimensionSub}</p>
        </div>
        <div className="max-w-4xl mx-auto">
          <div
            className={`grid grid-cols-3 ${
              showAllDimensions 
                ? 'sm:grid-cols-6 md:grid-cols-8' 
                : visibleDimensions.length === 7 ? 'sm:grid-cols-7'
                : visibleDimensions.length === 5 ? 'sm:grid-cols-5'
                : visibleDimensions.length === 8 ? 'sm:grid-cols-4 md:grid-cols-8'
                : 'sm:grid-cols-6'
            } min-h-[172px] gap-3 sm:min-h-[80px]`}
          >
              {visibleDimensions.length === 0 && Array.from({ length: 6 }, (_, index) => (
                <div key={`dimension-placeholder-${index}`} aria-hidden="true" className="h-[80px] animate-pulse rounded-2xl bg-muted/50" />
              ))}
              {visibleDimensions.map((d) => {
                const available = allDimensions.includes(d);
                const isStandard = standardDimensionLabels.includes(d);
                return (
                  <button
                    key={d}
                    onClick={() => {
                      sessionStorage.setItem("selectedDimension", d);
                      navigate(`/boutique?dimension=${encodeURIComponent(d)}`);
                    }}
                    disabled={!available}
                    className={`relative py-5 px-2 rounded-2xl border-2 text-center font-bold text-sm transition-transform duration-200 overflow-hidden ${available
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
                  </button>
                );
              })}
          </div>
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
      </m.section>



      {/* 3D SHOWCASE */}
      <LazyThreeDShowcase features={trustBadges} />

      {/* COLLECTIONS */}
      <m.section
        {...fadeInUp}
        className="max-w-7xl mx-auto px-4 pb-8"
      >
        <div className="text-center mb-6">
          <span className="text-[10px] font-bold text-primary uppercase tracking-[0.2em]">{t.home.collections}</span>
          <h2 className="text-2xl md:text-3xl font-black mt-1 mb-2">{t.home.ourCollections}</h2>
        </div>
        <div className="relative group/carousel">
          <m.div
            ref={collectionsRef}
            onScroll={handleCollectionsScroll}
            variants={staggerContainer}
            initial="initial"
            whileInView="whileInView"
            viewport={{ once: true }}
            className={
              categoriesLoading || categories.length > 5
                ? "min-h-[200px] flex gap-4 sm:gap-6 overflow-x-auto pb-8 pt-2 px-2 -mx-2 snap-x [&::-webkit-scrollbar]:hidden [-ms-overflow-style:'none'] [scrollbar-width:'none'] transition-all scroll-smooth"
                : `min-h-[200px] grid grid-cols-1 gap-4 ${
                    categories.length === 1 ? 'md:grid-cols-1 max-w-md mx-auto w-full' :
                    categories.length === 2 ? 'md:grid-cols-2 max-w-3xl mx-auto w-full' :
                    categories.length === 4 ? 'md:grid-cols-2 lg:grid-cols-4' :
                    categories.length === 5 ? 'md:grid-cols-3 lg:grid-cols-5' :
                    'md:grid-cols-3'
                  }`
            }
          >
            {categoriesLoading ? Array.from({ length: 6 }, (_, index) => (
              <div
                key={`collection-placeholder-${index}`}
                aria-hidden="true"
                className="min-h-[160px] min-w-[240px] max-w-[260px] shrink-0 animate-pulse rounded-2xl bg-muted/50"
              />
            )) : categories.length > 0 ? categories.map((c) => (
              <m.button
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
              </m.button>
            )) : (
              <div className="col-span-full text-center py-6 text-muted-foreground w-full">Aucune collection disponible</div>
            )}
          </m.div>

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
      </m.section>

      {/* SEO 2 — GUIDE */}
      <DeferredHomeSlot
        ready={deferredSectionsReady}
        kind="guide"
        content={seoHomeContent}
        contentLoading={seoHomeContentLoading}
        fallback={seoHomeContent || seoHomeContentLoading ? <HomeSeoBlockPlaceholder variant="guide" /> : null}
      />

      {/* BEST SELLERS */}
      <section className="bg-muted/50 py-3 md:py-5">
        <div className="max-w-7xl mx-auto px-4">
          <m.div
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
          </m.div>
          {productsLoading || !deferredSectionsReady ? (
            <ProductGridPlaceholder count={6} className="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-8" />
          ) : (
            <Suspense fallback={<ProductGridPlaceholder count={6} className="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-8" />}>
              <div className="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-8">
              {allProducts.map((p) => (
                <div key={p.id}>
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
                </div>
              ))}
              </div>
            </Suspense>
          )}
        </div>
      </section>
      <DeferredHomeSlot
        ready={deferredSectionsReady}
        kind="prices"
        content={seoHomeContent}
        contentLoading={seoHomeContentLoading}
        medicoProduct={medicoProduct}
        fallback={seoHomeContent || seoHomeContentLoading ? (
          <>
            <HomeSeoBlockPlaceholder variant="prices" />
            {seoHomeContent?.blocks.medico || seoHomeContentLoading ? (
              <div aria-hidden="true" className="min-h-[220px] bg-muted/30 py-2 md:min-h-[180px] md:py-3">
                <div className="mx-auto max-w-7xl px-4">
                  <div className="h-[204px] animate-pulse rounded-2xl bg-muted/50 md:h-[156px]" />
                </div>
              </div>
            ) : null}
          </>
        ) : null}
      />
      {modalProduct && modalOpen && (
        <Suspense fallback={null}>
          <OrderModal
            product={modalProduct}
            open={modalOpen}
            onOpenChange={setModalOpen}
            sizeGroup={modalGroup}
          />
        </Suspense>
      )}
      {/* PROMO BANNER CAROUSEL */}
      <m.section
        {...fadeInUp}
        className="max-w-7xl mx-auto px-4 py-10 md:py-16"
      >
        <div className="relative overflow-hidden rounded-[1.5rem] md:rounded-[2rem] bg-secondary text-secondary-foreground shadow-2xl shadow-secondary/20">
          <AnimatePresence mode="wait">
            <m.div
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
                <m.span
                  initial={{ x: -20, opacity: 0 }}
                  whileInView={{ x: 0, opacity: 1 }}
                  className="inline-block bg-primary text-primary-foreground text-[10px] sm:text-xs font-black px-3 sm:px-4 py-1 sm:py-1.5 rounded-full uppercase tracking-widest"
                >
                  {translatePromoField(promoCardsList[promoIndex]?.badge || "OFFRE LIMITÉE", 'badge')}
                </m.span>
                <h2 className="text-2xl sm:text-3xl md:text-4xl lg:text-5xl font-black mt-4 mb-3 leading-tight">
                  {translatePromoField(promoCardsList[promoIndex]?.title, 'title')}
                </h2>
                <p className="text-secondary-foreground/80 mb-6 text-sm sm:text-base lg:text-lg max-w-lg leading-relaxed">
                  {translatePromoField(promoCardsList[promoIndex]?.description, 'description')}
                </p>
                <m.button
                  whileHover={{ scale: 1.05 }}
                  whileTap={{ scale: 0.95 }}
                  onClick={() => navigate(promoCardsList[promoIndex]?.link_url || "/boutique")}
                  className="bg-primary text-primary-foreground font-black px-6 sm:px-8 lg:px-10 py-3 sm:py-4 lg:py-5 rounded-xl sm:rounded-2xl hover:opacity-90 transition-all shadow-xl shadow-primary/20 flex items-center gap-2 text-sm sm:text-base w-fit"
                >
                  {translatePromoField(promoCardsList[promoIndex]?.link_text || "Profiter de l'offre", 'link_text')} <ArrowRight className="w-4 h-4 sm:w-5 sm:h-5" />
                </m.button>
              </div>

              {/* Side image — visible from lg */}
              <m.div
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
              </m.div>

              {/* Mobile image square */}
              <m.div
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
              </m.div>
            </m.div>
          </AnimatePresence>

          {promoCardsList.length > 1 && (
            <div className="absolute bottom-4 left-0 right-0 flex justify-center gap-2 z-20">
              {promoCardsList.map((_, idx) => (
                <button
                  key={idx}
                  onClick={() => setPromoIndex(idx)}
                  aria-label={`Aller à l'offre ${idx + 1}`}
                  className={`relative h-2 rounded-full transition-all after:absolute after:-inset-x-4 after:-inset-y-4 ${
                    promoIndex === idx ? "w-8 bg-primary" : "w-2 bg-primary/30 hover:bg-primary/50"
                  }`}
                />
              ))}
            </div>
          )}
        </div>
      </m.section>

      <DeferredHomeSlot
        ready={deferredSectionsReady}
        kind="reviews"
        fallback={
          <section aria-hidden="true" className="bg-muted/50 py-3 md:py-5">
            <div className="mx-auto max-w-7xl px-4">
              <div className="mb-16 min-h-[128px] text-center">
                <div className="mx-auto h-4 w-36 animate-pulse rounded bg-muted" />
                <div className="mx-auto mt-3 h-10 w-64 animate-pulse rounded bg-muted" />
                <div className="mx-auto mt-4 h-8 w-40 animate-pulse rounded bg-muted" />
              </div>
              <div className="grid min-h-[260px] grid-cols-1 gap-8 md:grid-cols-3">
                {Array.from({ length: 3 }, (_, index) => (
                  <div
                    key={index}
                    className={`${index > 0 ? "hidden md:block" : ""} min-h-[260px] rounded-[2rem] border border-border bg-card p-8`}
                  >
                    <div className="mb-5 h-4 w-28 animate-pulse rounded bg-muted" />
                    <div className="mb-2 h-4 w-full animate-pulse rounded bg-muted" />
                    <div className="mb-2 h-4 w-5/6 animate-pulse rounded bg-muted" />
                    <div className="h-4 w-2/3 animate-pulse rounded bg-muted" />
                  </div>
                ))}
              </div>
            </div>
          </section>
        }
      />

      <DeferredHomeSlot
        ready={deferredSectionsReady}
        kind="blog"
        fallback={
          <section aria-hidden="true" className="mx-auto max-w-7xl px-4 py-12 md:py-20">
            <div className="mb-8 flex min-h-12 items-end justify-between md:mb-12">
              <div className="space-y-2">
                <div className="h-3 w-36 animate-pulse rounded bg-muted" />
                <div className="h-8 w-56 animate-pulse rounded bg-muted" />
              </div>
              <div className="h-5 w-28 animate-pulse rounded bg-muted" />
            </div>
            <div className="grid grid-cols-2 gap-4 md:grid-cols-3 md:gap-8">
              {Array.from({ length: 6 }, (_, index) => (
                <div key={index} className="overflow-hidden rounded-3xl border border-border bg-card">
                  <div className="aspect-[4/3] animate-pulse bg-muted md:aspect-square" />
                  <div className="min-h-[180px] space-y-3 p-4 md:min-h-[200px] md:p-8">
                    <div className="h-4 w-5/6 animate-pulse rounded bg-muted" />
                    <div className="h-3 w-full animate-pulse rounded bg-muted" />
                    <div className="h-3 w-2/3 animate-pulse rounded bg-muted" />
                  </div>
                </div>
              ))}
            </div>
          </section>
        }
      />

      {/* NEWSLETTER */}
      <m.section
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
            <m.button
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
            </m.button>
          </form>
          <div className="absolute -bottom-10 -right-10 w-40 h-40 bg-primary/10 rounded-full blur-3xl" />
          <div className="absolute -top-10 -left-10 w-40 h-40 bg-accent-foreground/5 rounded-full blur-3xl" />
        </div>
      </m.section>

      <DeferredHomeSlot
        ready={deferredSectionsReady}
        kind="showrooms-faq"
        content={seoHomeContent}
        contentLoading={seoHomeContentLoading}
        faqJsonLdData={homeSeoMetaQuery.data?.json_ld_data}
        faqMetaReady={homeSeoMetaQuery.isFetched && !homeSeoMetaQuery.isError}
        fallback={seoHomeContent || seoHomeContentLoading ? (
          <>
            <HomeSeoBlockPlaceholder variant="showrooms" />
            <section aria-hidden="true" className="min-h-[400px] bg-gradient-to-b from-primary/5 via-background to-background py-3 md:min-h-[360px] md:py-5 lg:min-h-[300px]">
              <div className="mx-auto grid max-w-7xl grid-cols-1 gap-3 px-4 lg:grid-cols-12 lg:gap-6">
                <div className="min-h-24 animate-pulse rounded-2xl bg-muted/50 p-4 lg:col-span-4" />
                <div className="space-y-2 rounded-2xl border border-border/80 bg-card/90 p-3 lg:col-span-8">
                  {Array.from({ length: 6 }, (_, index) => (
                    <div key={index} className="h-10 animate-pulse rounded bg-muted/50" />
                  ))}
                </div>
              </div>
            </section>
          </>
        ) : null}
      />

      {/* WhatsApp floating */}
      <m.a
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
      </m.a>
    </main>
  );
}