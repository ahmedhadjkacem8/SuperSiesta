
import { initializeMetaPixel, META_PIXEL_ID } from "@/services/metaPixel";
import { onCLS, onFCP, onINP, onLCP, onTTFB, type MetricWithAttribution } from "web-vitals/attribution";

/**
 * Type de la fonction Meta Pixel.
 * any[] permet la compatibilité avec les déclarations
 * globales existantes de window.fbq.
 */
type QueuedPixel = ((...args: any[]) => void) & {
  callMethod?: (...args: any[]) => void;
  queue: any[][];
  push: (...args: any[]) => void;
  loaded: boolean;
  version: string;
};

/**
 * Typage personnalisé de Window pour les scripts tiers.
 * On évite les conflits avec les déclarations globales existantes.
 */
type ThirdPartyWindow = Omit<
  Window,
  | "fbq"
  | "_fbq"
  | "dataLayer"
  | "requestIdleCallback"
  | "cancelIdleCallback"
> & {
  fbq?: QueuedPixel;
  _fbq?: QueuedPixel;
  dataLayer?: Array<Record<string, unknown>>;

  requestIdleCallback?: (
    callback: IdleRequestCallback,
    options?: IdleRequestOptions
  ) => number;

  cancelIdleCallback?: (handle: number) => void;
};

const GTM_ID = import.meta.env.VITE_GTM_ID || "GTM-TMR85P2N";

let scheduled = false;
let loaded = false;

let idleHandle: number | undefined;
let timeoutHandle: number | undefined;

/**
 * Initialise les files d'attente de Meta Pixel et GTM.
 */
function initializeQueues(target: ThirdPartyWindow) {
  // Initialisation du DataLayer GTM
  target.dataLayer = target.dataLayer || [];

  // Initialisation de Meta Pixel uniquement si nécessaire
  if (META_PIXEL_ID && !target.fbq) {
    const fbq = ((...args: any[]) => {
      if (fbq.callMethod) {
        fbq.callMethod(...args);
      } else {
        fbq.queue.push(args);
      }
    }) as QueuedPixel;

    fbq.queue = [];
    fbq.push = fbq;
    fbq.loaded = false;
    fbq.version = "2.0";

    target.fbq = target._fbq = fbq;
  }

  // Initialise le Pixel et place ses événements en attente
  if (META_PIXEL_ID) {
    initializeMetaPixel();
  }
}

/**
 * Charge réellement les scripts externes.
 */
function loadScripts(target: ThirdPartyWindow) {
  if (loaded) return;

  loaded = true;

  // ==========================
  // GOOGLE TAG MANAGER
  // ==========================
  if (
    GTM_ID &&
    !document.querySelector(
      'script[data-third-party="gtm"], script[src*="googletagmanager.com/gtm.js"]'
    )
  ) {
    target.dataLayer = target.dataLayer || [];

    target.dataLayer.push({
      "gtm.start": Date.now(),
      event: "gtm.js",
    });

    const gtm = document.createElement("script");

    gtm.async = true;
    gtm.dataset.thirdParty = "gtm";

    gtm.src = `https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(
      GTM_ID
    )}`;

    document.head.appendChild(gtm);
  }

  // ==========================
  // META PIXEL
  // ==========================
  if (
    META_PIXEL_ID &&
    !document.querySelector(
      'script[data-third-party="meta-pixel"], script[src*="connect.facebook.net/en_US/fbevents.js"]'
    )
  ) {
    const pixel = document.createElement("script");

    pixel.async = true;
    pixel.dataset.thirdParty = "meta-pixel";

    pixel.src = "https://connect.facebook.net/en_US/fbevents.js";

    document.head.appendChild(pixel);
  }
}

let webVitalsRegistered = false;

function registerWebVitals(target: ThirdPartyWindow) {
  if (webVitalsRegistered) return;
  webVitalsRegistered = true;

  const sendMetric = (metric: MetricWithAttribution) => {
    target.dataLayer = target.dataLayer || [];
    target.dataLayer.push({
      event: "web_vitals",
      metric_name: metric.name,
      metric_value: Math.round(metric.name === "CLS" ? metric.value * 1000 : metric.value),
      metric_rating: metric.rating,
      metric_id: metric.id,
      metric_attribution: metric.attribution,
    });
  };

  onCLS(sendMetric);
  onFCP(sendMetric);
  onINP(sendMetric);
  onLCP(sendMetric);
  onTTFB(sendMetric);
}

/**
 * Planifie le chargement différé des scripts tiers.
 */
export function loadThirdParties() {
  if (typeof window === "undefined" || scheduled) return;

  scheduled = true;

  const target = window as unknown as ThirdPartyWindow;
  // 1. Préparer les files d'attente
  initializeQueues(target);
  registerWebVitals(target);

  // 2. Événements qui déclenchent le chargement
  const interactionEvents: Array<keyof WindowEventMap> = [
    "scroll",
    "touchstart",
    "click",
    "keydown",
  ];

  // 3. Nettoyage des événements et des callbacks
  const cleanup = () => {
    interactionEvents.forEach((event) => {
      window.removeEventListener(event, onInteraction);
    });

    window.removeEventListener("load", onLoad);

    if (idleHandle !== undefined) {
      target.cancelIdleCallback?.(idleHandle);
      idleHandle = undefined;
    }

    if (timeoutHandle !== undefined) {
      window.clearTimeout(timeoutHandle);
      timeoutHandle = undefined;
    }
  };

  // 4. Chargement après une interaction utilisateur
  const onInteraction = () => {
    cleanup();
    loadScripts(target);
  };

  // 5. Chargement après le chargement complet de la page (max 5 s)
  const onLoad = () => {
    if (target.requestIdleCallback) {
      idleHandle = target.requestIdleCallback(
        () => {
          cleanup();
          loadScripts(target);
        },
        { timeout: 5000 }
      );
    } else {
      timeoutHandle = window.setTimeout(() => {
        cleanup();
        loadScripts(target);
      }, 5000);
    }
  };

  // 6. Écouter les interactions
  interactionEvents.forEach((event) => {
    window.addEventListener(event, onInteraction, {
      once: true,
      passive: true,
    });
  });

  // 7. Vérifier si la page est déjà complètement chargée
  if (document.readyState === "complete") {
    onLoad();
  } else {
    window.addEventListener("load", onLoad, { once: true });
  }
}
