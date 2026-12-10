import { useCallback, useEffect, useRef, useState } from "react";

export function useLazyModelViewer(autoLoadOnVisible = true) {
  const ref = useRef<HTMLDivElement>(null);
  const [isLoaded, setIsLoaded] = useState(false);
  const [isLoading, setIsLoading] = useState(false);
  const [hasError, setHasError] = useState(false);

  const loadViewer = useCallback(async () => {
    if (isLoaded || isLoading) return;
    setIsLoading(true);
    setHasError(false);
    try {
      await import("@google/model-viewer");
      setIsLoaded(true);
    } catch (error) {
      console.error("Erreur de chargement du visualiseur 3D:", error);
      setHasError(true);
    } finally {
      setIsLoading(false);
    }
  }, [isLoaded, isLoading]);

  useEffect(() => {
    if (!autoLoadOnVisible) return;
    const element = ref.current;
    if (!element) return;

    let active = true;
    const loadOnIntersect = async () => {
      try {
        await import("@google/model-viewer");
        if (active) setIsLoaded(true);
      } catch (error) {
        console.error("Erreur de chargement du visualiseur 3D:", error);
        if (active) setHasError(true);
      }
    };

    if (typeof IntersectionObserver === "undefined") {
      void loadOnIntersect();
      return () => {
        active = false;
      };
    }

    const observer = new IntersectionObserver(
      ([entry]) => {
        if (entry.isIntersecting) {
          observer.disconnect();
          void loadOnIntersect();
        }
      },
      { rootMargin: "300px" }
    );
    observer.observe(element);

    return () => {
      active = false;
      observer.disconnect();
    };
  }, [autoLoadOnVisible]);

  return { ref, isLoaded, isLoading, hasError, loadViewer, setHasError };
}
