import { TooltipProvider } from "@/components/ui/tooltip";
import { QueryClient, QueryClientProvider, useQuery } from "@tanstack/react-query";
import { BrowserRouter, Routes, Route, Navigate, useLocation, useNavigate } from "react-router-dom";
import { CartProvider } from "@/context/CartContext";
import { LanguageProvider, AdminLanguageProvider } from "@/context/LanguageContext";
import { AuthProvider } from "@/hooks/useAuthSecure";
import { AdminNotificationProvider } from "@/context/AdminNotificationContext";
import Navbar from "@/components/Navbar";
import Footer from "@/components/Footer";
import CartDrawer from "@/components/CartDrawer";
import ProtectedRoute from "@/components/admin/ProtectedRoute";
import BoutiqueSkeleton from "./pages/BoutiqueSkeleton";
import React, { lazy, Suspense } from "react";
import { LazyMotion, domAnimation } from "framer-motion";

const DeferredToaster = lazy(() =>
  import("@/components/ui/toaster").then((module) => ({ default: module.Toaster }))
);
const DeferredSonner = lazy(() =>
  import("@/components/ui/sonner").then((module) => ({ default: module.Toaster }))
);

const Boutique = lazy(loadBoutique);
const ProduitDetail = lazy(loadProduitDetail);
const Commander = lazy(loadCommander);
const Connexion = lazy(() => import("./pages/Connexion"));
const MonCompte = lazy(() => import("./pages/MonCompte"));
const APropos = lazy(loadAPropos);
const Contact = lazy(loadContact);
const MentionsLegales = lazy(() => import("./pages/MentionsLegales"));
const Blog = lazy(loadBlog);
const BlogPost = lazy(loadBlogPost);
const NotFound = lazy(() => import("./pages/NotFound"));
const AdminLogin = lazy(() => import("./pages/admin/AdminLogin"));
const AdminDashboard = lazy(() => import("./pages/admin/AdminDashboard"));
const AdminProduits = lazy(() => import("./pages/admin/AdminProduits"));
const AdminClients = lazy(() => import("./pages/admin/AdminClients"));
const AdminDevis = lazy(() => import("./pages/admin/AdminDevis"));
const AdminCMS = lazy(() => import("./pages/admin/AdminCMS"));
const AdminBlog = lazy(() => import("./pages/admin/AdminBlog"));
const AdminShowrooms = lazy(() => import("./pages/admin/AdminShowrooms"));
const AdminAPropos = lazy(() => import("./pages/admin/AdminAPropos"));
const AdminCommandes = lazy(() => import("./pages/admin/AdminCommandes"));
const AdminHeroSlides = lazy(() => import("./pages/admin/AdminHeroSlides"));
const AdminGammes = lazy(() => import("./pages/admin/AdminGammes"));
const AdminBonLivraison = lazy(() => import("./pages/admin/AdminBonLivraison"));
const AdminLivreurs = lazy(() => import("./pages/admin/AdminLivreurs"));
const AdminSettings = lazy(() => import("./pages/admin/AdminSettings"));
const AdminReviews = lazy(() => import("./pages/admin/AdminReviews"));
const AdminNewsletter = lazy(() => import("./pages/admin/AdminNewsletter"));
const AdminAdministrateurs = lazy(() => import("./pages/admin/AdminAdministrateurs"));
const AdminProspects = lazy(() => import("./pages/admin/AdminProspects"));
const GammeDetail = lazy(loadGammeDetail);
const Register = lazy(() => import("./pages/Register"));
const Showrooms = lazy(loadShowrooms);
const SeoPanel = lazy(() => import("./pages/admin/SeoPanel"));

const queryClient = new QueryClient();

import { usePageViewTracking } from "@/hooks/usePageViewTracking";
import { initAdvancedMatching } from "@/services/metaPixel";
import { initAdsAttribution } from "@/services/adsAttribution";
import { useAuth } from "@/hooks/useAuthSecure";
import { getRouteMetadata } from "@/lib/routeMetadata";
import { normalizeExistingSlug } from "@/lib/slug";
import { useHomeSeoContent } from "@/hooks/useHomeSeoContent";
import { useHomeSeoMeta } from "@/hooks/useHomeSeoMeta";
import type { PublicSeoMeta } from "@/hooks/useHomeSeoMeta";
import {
  getHomepageOgImage,
  getProductionSiteUrl,
  getSchemaPageMetadata,
  syncRouteJsonLd,
} from "@/lib/siteMetadata";
import { api } from "@/lib/apiClient";
import {
  loadAPropos,
  loadBlog,
  loadBlogPost,
  loadBoutique,
  loadCommander,
  loadContact,
  loadGammeDetail,
  loadProduitDetail,
  loadShowrooms,
  schedulePopularRoutePrefetch,
} from "@/lib/prefetchRoutes";
import Index from "./pages/Index";

function getRouteSeoIdentifier(pathname: string, search: string): string | null {
  const path = pathname.replace(/\/+$/, "") || "/";
  const product = path.match(/^\/produit\/([^/]+)$/i);
  if (product) return `product_${normalizeExistingSlug(product[1])}`;

  const article = path.match(/^\/blog\/([^/]+)$/i);
  if (article) return `blog_${normalizeExistingSlug(article[1])}`;

  const gamme = path.match(/^\/gamme\/([^/]+)$/i);
  if (gamme) return `gamme_${normalizeExistingSlug(gamme[1])}`;

  const categoryPath = path.match(/^\/boutique\/([^/]+)$/i);
  const categoryQuery = new URLSearchParams(search).get("categorie");
  const category = categoryPath?.[1] || categoryQuery;
  if (category && !category.includes(",")) {
    return `categorie_${normalizeExistingSlug(category)}`;
  }

  if (path === "/boutique") return "boutique";
  if (path === "/blog") return "blog";
  if (path === "/showrooms") return "showrooms";
  if (path === "/contact") return "contact";
  if (path === "/a-propos") return "a-propos";
  return null;
}

function PageViewTracker() {
  usePageViewTracking();
  const { user } = useAuth();

  React.useEffect(() => {
    initAdsAttribution();
  }, []);

  React.useEffect(() => {
    const preventMediaContextMenu = (event: MouseEvent) => {
      if (event.target instanceof Element && event.target.closest("img, video")) {
        event.preventDefault();
      }
    };

    document.addEventListener("contextmenu", preventMediaContextMenu, true);
    return () => document.removeEventListener("contextmenu", preventMediaContextMenu, true);
  }, []);

  React.useEffect(() => {
    if (user) {
      const nameParts = (user.name || "").split(" ");
      initAdvancedMatching({
        email: user.email,
        phone: user.profile?.phone,
        firstName: nameParts[0],
        lastName: nameParts.slice(1).join(" "),
      });
    }
  }, [user]);

  return null;
}

function RoutePrefetchScheduler() {
  React.useEffect(() => schedulePopularRoutePrefetch(), []);
  return null;
}

function DeferredRuntimeServices() {
  const [ready, setReady] = React.useState(false);

  React.useEffect(() => {
    let idleCallbackHandle: number | undefined;
    let timeoutHandle: number | undefined;
    const idleWindow = window as Window & {
      requestIdleCallback?: (callback: () => void, options?: { timeout: number }) => number;
      cancelIdleCallback?: (handle: number) => void;
    };

    if (typeof idleWindow.requestIdleCallback === "function") {
      idleCallbackHandle = idleWindow.requestIdleCallback(
        () => setReady(true),
        { timeout: 1000 }
      );
    } else {
      timeoutHandle = window.setTimeout(() => setReady(true), 100);
    }

    return () => {
      if (idleCallbackHandle !== undefined) {
        idleWindow.cancelIdleCallback?.(idleCallbackHandle);
      }
      if (timeoutHandle !== undefined) window.clearTimeout(timeoutHandle);
    };
  }, []);

  React.useEffect(() => {
    if (!ready) return;

    void import("@/services/thirdParties")
      .then(({ loadThirdParties }) => loadThirdParties())
      .catch((error: unknown) => {
        console.error("Unable to initialize deferred third-party services.", error);
      });
  }, [ready]);

  if (!ready) return null;

  return (
    <Suspense fallback={null}>
      <DeferredToaster />
      <DeferredSonner />
    </Suspense>
  );
}

function PublicLayout({ children }: { children: React.ReactNode }) {
  const loc = useLocation();
  const isBoutiqueRoute = loc.pathname === "/boutique" || loc.pathname.startsWith("/boutique/");
  React.useEffect(() => {
    const frame = window.requestAnimationFrame(() => {
      if (loc.hash) {
        document.getElementById(loc.hash.slice(1))?.scrollIntoView({ block: "start" });
        return;
      }

      window.scrollTo({ top: 0, left: 0, behavior: "auto" });
    });

    return () => window.cancelAnimationFrame(frame);
  }, [loc.pathname, loc.hash]);

  return (
    <>
      <Navbar />
      <CartDrawer />
      <Suspense fallback={isBoutiqueRoute ? <BoutiqueSkeleton /> : <main className="max-w-7xl mx-auto min-h-[100vh] px-4 py-6 sm:py-10" aria-busy="true" />}>
        <>
          {children}
          <BootOverlayDismissal />
          <Footer />
        </>
      </Suspense>
    </>
  );
}

function BootOverlayDismissal() {
  React.useEffect(() => {
    const overlay = document.getElementById("boot-overlay");
    if (!overlay) return;

    const stylesheets = Array.from(document.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]'));
    let removeTimer: number | undefined;
    let dismissalScheduled = false;

    const removeOverlay = () => {
      if (removeTimer !== undefined) window.clearTimeout(removeTimer);
      overlay.removeEventListener("transitionend", onTransitionEnd);
      overlay.remove();
    };

    const onTransitionEnd = (event: TransitionEvent) => {
      if (event.target === overlay && event.propertyName === "opacity") removeOverlay();
    };

    const stylesheetsLoaded = () => stylesheets.every((link) =>
      link.disabled || (link.sheet !== null && link.media !== "print")
    );

    const revealSite = () => {
      if (dismissalScheduled || !stylesheetsLoaded()) return;
      dismissalScheduled = true;

      window.requestAnimationFrame(() => {
        if (!overlay.isConnected) return;
        overlay.addEventListener("transitionend", onTransitionEnd);
        overlay.style.opacity = "0";
        overlay.style.pointerEvents = "none";
        removeTimer = window.setTimeout(removeOverlay, 250);
      });
    };

    const onStylesheetError = (event: Event) => {
      const link = event.currentTarget as HTMLLinkElement;
      console.error(`Unable to load stylesheet before removing the boot overlay: ${link.href}`);
    };

    stylesheets.forEach((link) => {
      link.addEventListener("load", revealSite);
      link.addEventListener("error", onStylesheetError);
    });
    revealSite();

    return () => {
      if (removeTimer !== undefined) window.clearTimeout(removeTimer);
      stylesheets.forEach((link) => {
        link.removeEventListener("load", revealSite);
        link.removeEventListener("error", onStylesheetError);
      });
      overlay.removeEventListener("transitionend", onTransitionEnd);
    };
  }, []);

  return null;
}

function RouteMetadataUpdater() {
  const { pathname, search } = useLocation();
  const navigate = useNavigate();
  const isHomepage = pathname.toLowerCase() === "/";
  const cleanCategoryMatch = pathname.match(/^\/boutique\/([^/]+)\/?$/i);
  const cleanCategorySlug = cleanCategoryMatch?.[1];
  const seoIdentifier = getRouteSeoIdentifier(pathname, search);
  const slugPath = /^\/(?:produit|blog|gamme)\/[^/]+/i.test(pathname)
    ? `${pathname}${search}`
    : null;
  const { data: homeSeoContent } = useHomeSeoContent({ enabled: isHomepage });
  const homeSeoMetaQuery = useHomeSeoMeta({ enabled: isHomepage });
  const routeSeoMetaQuery = useQuery<PublicSeoMeta | null>({
    queryKey: ["seo-page", seoIdentifier],
    queryFn: () => {
      if (!seoIdentifier) {
        throw new Error("Cannot request SEO metadata without a page identifier.");
      }
      return api.getSeoByPage<PublicSeoMeta | null>(seoIdentifier);
    },
    enabled: !isHomepage && Boolean(seoIdentifier),
    retry: false,
    staleTime: 0,
    refetchOnMount: "always",
    refetchOnWindowFocus: true,
  });
  const routeSeoMeta = routeSeoMetaQuery.data?.page_identifier === seoIdentifier
    ? routeSeoMetaQuery.data
    : null;
  const schemaPage = getSchemaPageMetadata(routeSeoMeta?.json_ld_data);

  React.useEffect(() => {
    if (!slugPath) return;
    let active = true;

    api.get<{ path: string | null }>(`/slug-redirects/resolve?path=${encodeURIComponent(slugPath)}`)
      .then(({ path }) => {
        if (active && path && path !== slugPath) {
          navigate(path, { replace: true });
        }
      })
      .catch((error) => {
        console.error("Unable to resolve canonical slug URL.", error);
      });

    return () => {
      active = false;
    };
  }, [slugPath, navigate]);

  React.useEffect(() => {
    if (isHomepage && homeSeoMetaQuery.isError) {
      console.error("Unable to load homepage SEO metadata.", homeSeoMetaQuery.error);
    }
  }, [isHomepage, homeSeoMetaQuery.isError, homeSeoMetaQuery.error]);
  React.useEffect(() => {
    if (!isHomepage && seoIdentifier && routeSeoMetaQuery.isError) {
      console.error(`Unable to load SEO metadata for ${seoIdentifier}.`, routeSeoMetaQuery.error);
    }
  }, [isHomepage, seoIdentifier, routeSeoMetaQuery.isError, routeSeoMetaQuery.error]);

  React.useEffect(() => {
    const metadataPath = cleanCategorySlug ? "/boutique" : pathname;
    const metadataSearch = cleanCategorySlug
      ? `?categorie=${encodeURIComponent(cleanCategorySlug)}`
      : search;
    const metadata = getRouteMetadata(metadataPath, metadataSearch, {
      name: schemaPage.name,
      description: isHomepage
        ? homeSeoContent?.meta?.description
        : schemaPage.description || routeSeoMeta?.meta_description || undefined,
      category: schemaPage.category,
    });
    document.title = metadata.title;

    const setMetaContent = (selector: string, attribute: "name" | "property", key: string, content: string) => {
      let meta = document.querySelector<HTMLMetaElement>(selector);
      if (!meta) {
        meta = document.createElement("meta");
        meta.setAttribute(attribute, key);
        document.head.appendChild(meta);
      }
      meta.content = content;
    };

    const params = new URLSearchParams(search);
    const category = cleanCategorySlug || params.get("categorie");
    const canonicalUrl = new URL(pathname, getProductionSiteUrl());
    if (pathname.toLowerCase() === "/boutique" && category && params.size === 1) {
      const categories = category.split(",");
      if (categories.length === 1) {
        const categorySlug = normalizeExistingSlug(categories[0]);
        canonicalUrl.pathname = `/boutique/${categorySlug}`;
        canonicalUrl.search = "";
      } else {
        canonicalUrl.pathname = "/boutique";
        canonicalUrl.search = "";
      }
    } else if (pathname.toLowerCase().startsWith("/boutique/")) {
      canonicalUrl.pathname = cleanCategorySlug && params.size === 0
        ? `/boutique/${normalizeExistingSlug(cleanCategorySlug)}`
        : "/boutique";
      canonicalUrl.search = "";
    }

    let canonical = document.querySelector<HTMLLinkElement>('link[rel="canonical"]');
    if (!canonical) {
      canonical = document.createElement("link");
      canonical.rel = "canonical";
      document.head.appendChild(canonical);
    }
    canonical.href = canonicalUrl.toString();

    const shareImageUrl = getHomepageOgImage(
      isHomepage
        ? homeSeoMetaQuery.data?.og_image
        : routeSeoMeta?.og_image || schemaPage.image
    );
    const breadcrumbTitle = (
      schemaPage.name
      || metadata.title.replace(/\s*\|\s*Super Siesta$/i, "")
    ).replace(/\s*\|\s*Super Siesta$/i, "").trim();
    setMetaContent('meta[name="description"]', "name", "description", metadata.description);
    const isPrivateRoute = /^\/(?:commander|connexion|register|mon-compte|admin)(?:\/|$)/i.test(pathname);
    setMetaContent('meta[name="robots"]', "name", "robots", isPrivateRoute ? "noindex,nofollow" : "index, follow");
    setMetaContent('meta[property="og:title"]', "property", "og:title", metadata.title);
    setMetaContent('meta[property="og:description"]', "property", "og:description", metadata.description);
    setMetaContent('meta[property="og:url"]', "property", "og:url", canonicalUrl.toString());
    const segments = pathname.split("/").filter(Boolean);
    const ogType = segments[0] === "produit"
      ? "product"
      : segments[0] === "blog" && segments.length > 1
        ? "article"
        : "website";
    setMetaContent('meta[property="og:type"]', "property", "og:type", ogType);
    setMetaContent('meta[property="og:image"]', "property", "og:image", shareImageUrl);
    setMetaContent('meta[property="og:site_name"]', "property", "og:site_name", "Super Siesta");
    setMetaContent('meta[property="og:locale"]', "property", "og:locale", "fr_TN");
    setMetaContent('meta[name="twitter:card"]', "name", "twitter:card", "summary_large_image");
    setMetaContent('meta[name="twitter:title"]', "name", "twitter:title", metadata.title);
    setMetaContent('meta[name="twitter:description"]', "name", "twitter:description", metadata.description);
    setMetaContent('meta[name="twitter:image"]', "name", "twitter:image", shareImageUrl);
    if (!isHomepage) {
      syncRouteJsonLd(
        document,
        routeSeoMeta?.json_ld_data,
        pathname,
        canonicalUrl.toString(),
        breadcrumbTitle
      );
    }
  }, [
    pathname,
    search,
    isHomepage,
    cleanCategorySlug,
    homeSeoMetaQuery.data?.og_image,
    homeSeoContent?.meta?.description,
    routeSeoMeta,
    schemaPage.name,
    schemaPage.description,
    schemaPage.category,
    schemaPage.image,
  ]);

  return null;
}

const App = () => (
  <LazyMotion features={domAnimation} strict>
    <QueryClientProvider client={queryClient}>
    <TooltipProvider>
      <LanguageProvider>
        <AuthProvider>
          <CartProvider>
            <BrowserRouter future={{ v7_startTransition: true }}>
            <PageViewTracker />
            <RouteMetadataUpdater />
            <RoutePrefetchScheduler />
            <DeferredRuntimeServices />
            <Suspense fallback={<div className="min-h-screen" aria-busy="true" />}>
            <Routes>
              {/* Public routes */}
              <Route path="/" element={<PublicLayout><Index /></PublicLayout>} />
              <Route path="/boutique" element={<PublicLayout><Boutique /></PublicLayout>} />
              <Route path="/boutique/:slug" element={<PublicLayout><Boutique /></PublicLayout>} />
              <Route path="/produit/:slug" element={<PublicLayout><ProduitDetail /></PublicLayout>} />
              <Route path="/commander" element={<PublicLayout><Commander /></PublicLayout>} />
              <Route path="/connexion" element={<PublicLayout><Connexion /></PublicLayout>} />
              <Route path="/register" element={<PublicLayout><Register /></PublicLayout>} />
              <Route path="/mon-compte" element={<PublicLayout><MonCompte /></PublicLayout>} />
              <Route path="/a-propos" element={<PublicLayout><APropos /></PublicLayout>} />
              <Route path="/contact" element={<PublicLayout><Contact /></PublicLayout>} />
              <Route path="/mentions-legales" element={<PublicLayout><MentionsLegales /></PublicLayout>} />
              <Route path="/blog" element={<PublicLayout><Blog /></PublicLayout>} />
              <Route path="/blog/:slug" element={<PublicLayout><BlogPost /></PublicLayout>} />
              <Route path="/showrooms" element={<PublicLayout><Showrooms /></PublicLayout>} />
              <Route path="/gamme/:slug" element={<PublicLayout><GammeDetail /></PublicLayout>} />

              {/* Admin routes */}
              <Route path="/admin/login" element={<AdminLogin />} />
              <Route path="/admin/*" element={
                <AdminLanguageProvider>
                  <ProtectedRoute>
                    <AdminNotificationProvider>
                      <Routes>
                        <Route path="/" element={<AdminDashboard />} />
                        <Route path="/commandes" element={<AdminCommandes />} />
                        <Route path="/produits" element={<AdminProduits />} />
                        <Route path="/clients" element={<AdminClients />} />
                        <Route path="/devis" element={<AdminDevis />} />
                        <Route path="/cms" element={<AdminCMS />} />
                        <Route path="/blog" element={<AdminBlog />} />
                        <Route path="/showrooms" element={<AdminShowrooms />} />
                        <Route path="/hero-slides" element={<AdminHeroSlides />} />
                        <Route path="/gammes" element={<AdminGammes />} />
                        <Route path="/a-propos" element={<AdminAPropos />} />
                        <Route path="/bon-livraison" element={<AdminBonLivraison />} />
                        <Route path="/livreurs" element={<AdminLivreurs />} />
                        <Route path="/reviews" element={<AdminReviews />} />
                        <Route path="/settings" element={<AdminSettings />} />
                        <Route path="/newsletter" element={<AdminNewsletter />} />
                        <Route path="/administrateurs" element={<AdminAdministrateurs />} />
                        <Route path="/prospects" element={<AdminProspects />} />
                        <Route path="/Seo" element={<SeoPanel />} />
                        <Route path="/seo-accueil" element={<Navigate to="/admin/Seo?tab=home" replace />} />

                      </Routes>
                    </AdminNotificationProvider>
                  </ProtectedRoute>
                </AdminLanguageProvider>
              } />

              <Route path="*" element={<PublicLayout><NotFound /></PublicLayout>} />
            </Routes>
            </Suspense>
          </BrowserRouter>
        </CartProvider>
      </AuthProvider>
    </LanguageProvider>
  </TooltipProvider>
</QueryClientProvider>
    </LazyMotion>
);

export default App;
