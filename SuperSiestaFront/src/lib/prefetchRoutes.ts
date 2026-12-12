type RouteModule = { default: React.ComponentType };
type RouteLoader = () => Promise<RouteModule>;
type NetworkConnection = {
  saveData?: boolean;
  effectiveType?: string;
};
type IdleDeadline = {
  didTimeout: boolean;
  timeRemaining: () => number;
};
type IdleWindow = Window & {
  requestIdleCallback?: (
    callback: (deadline: IdleDeadline) => void,
    options?: { timeout: number }
  ) => number;
  cancelIdleCallback?: (handle: number) => void;
};
type NavigatorWithConnection = Navigator & {
  connection?: NetworkConnection;
};

export const loadBoutique = () => import("../pages/Boutique");
export const loadProduitDetail = () => import("../pages/ProduitDetail");
export const loadCommander = () => import("../pages/Commander");
export const loadBlog = () => import("../pages/Blog");
export const loadBlogPost = () => import("../pages/BlogPost");
export const loadContact = () => import("../pages/Contact");
export const loadAPropos = () => import("../pages/APropos");
export const loadShowrooms = () => import("../pages/Showrooms");
export const loadGammeDetail = () => import("../pages/GammeDetail");

const popularRoutePaths = [
  "/boutique",
  "/produit",
  "/contact",
];

let popularRoutesPrefetched = false;
let prefetchScheduleActive = false;

function canPrefetch(): boolean {
  const connection = (navigator as NavigatorWithConnection).connection;
  return !connection?.saveData && connection?.effectiveType !== "2g";
}

function loaderForPath(path: string): RouteLoader | undefined {
  const pathname = path.split(/[?#]/, 1)[0].replace(/\/+$/, "") || "/";

  if (pathname === "/boutique" || pathname.startsWith("/boutique/")) return loadBoutique;
  if (pathname === "/produit" || pathname.startsWith("/produit/")) return loadProduitDetail;
  if (pathname === "/commander") return loadCommander;
  if (pathname === "/blog") return loadBlog;
  if (pathname.startsWith("/blog/")) return loadBlogPost;
  if (pathname === "/contact") return loadContact;
  if (pathname === "/a-propos") return loadAPropos;
  if (pathname === "/showrooms") return loadShowrooms;
  if (pathname === "/gamme" || pathname.startsWith("/gamme/")) return loadGammeDetail;

  return undefined;
}

export function prefetchRoute(path: string): void {
  if (!canPrefetch()) return;

  const loader = loaderForPath(path);
  if (!loader) return;

  void loader().catch((error: unknown) => {
    console.error(`Unable to prefetch route "${path}".`, error);
  });
}

function prefetchPopularRoutes(): void {
  if (popularRoutesPrefetched) return;
  popularRoutesPrefetched = true;
  if (!canPrefetch()) return;

  popularRoutePaths.forEach(prefetchRoute);
}

export function schedulePopularRoutePrefetch(): () => void {
  if (prefetchScheduleActive || popularRoutesPrefetched) return () => {};

  prefetchScheduleActive = true;
  let idleCallbackHandle: number | undefined;
  const idleWindow = window as IdleWindow;
  let timer: number | undefined;
  let lastInteractionAt = 0;
  let cancelled = false;
  const interactionEvents = ["pointerdown", "pointermove", "keydown", "touchstart", "wheel", "scroll"];

  const cleanup = () => {
    interactionEvents.forEach((eventName) => {
      window.removeEventListener(eventName, recordInteraction);
    });
  };

  const recordInteraction = () => {
    lastInteractionAt = Date.now();
    if (idleCallbackHandle !== undefined) {
      idleWindow.cancelIdleCallback?.(idleCallbackHandle);
      idleCallbackHandle = undefined;
      scheduleAttempt(1000);
    }
  };

  const scheduleAttempt = (delay: number) => {
    if (timer !== undefined) window.clearTimeout(timer);
    timer = window.setTimeout(attemptPrefetch, delay);
  };

  const attemptPrefetch = () => {
    if (cancelled) return;
    if (
      document.visibilityState === "hidden" ||
      Date.now() - lastInteractionAt < 1000
    ) {
      scheduleAttempt(1000);
      return;
    }

    const prefetchWhenIdle = () => {
      if (cancelled) return;
      if (
        document.visibilityState === "hidden" ||
        Date.now() - lastInteractionAt < 1000
      ) {
        scheduleAttempt(1000);
        return;
      }

      prefetchPopularRoutes();
      cleanup();
    };

    if (typeof idleWindow.requestIdleCallback === "function") {
      idleCallbackHandle = idleWindow.requestIdleCallback(
        prefetchWhenIdle,
        { timeout: 1000 }
      );
    } else {
      prefetchWhenIdle();
    }
  };

  interactionEvents.forEach((eventName) => {
    window.addEventListener(eventName, recordInteraction, { passive: true });
  });
  scheduleAttempt(5000);

  return () => {
    cancelled = true;
    if (timer !== undefined) window.clearTimeout(timer);
    if (idleCallbackHandle !== undefined) {
      idleWindow.cancelIdleCallback?.(idleCallbackHandle);
    }
    cleanup();
    if (!popularRoutesPrefetched) prefetchScheduleActive = false;
  };
}
