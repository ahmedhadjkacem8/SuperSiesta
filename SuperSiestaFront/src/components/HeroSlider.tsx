import { useState, useCallback, useEffect, useLayoutEffect } from "react";
import { useNavigate } from "react-router-dom";
import { ChevronLeft, ChevronRight, ArrowRight } from "lucide-react";
import { m, AnimatePresence, type Variants } from "framer-motion";
import ResponsiveImage from "@/components/ResponsiveImage";
import { getResponsiveImageSrcSet, getResponsiveImageUrl } from "@/utils/imageUtils";
import { useLanguage } from "@/context/LanguageContext";

interface HeroSlide {
  id: string;
  title: string | null;
  subtitle: string | null;
  cta_text: string | null;
  cta_link: string | null;
  image_url: string;
  mobile_image_url?: string | null;
}

interface HeroSliderProps {
  slides: HeroSlide[];
}

const translateCta = (text: string | null | undefined, lang: string): string => {
  if (!text) return "";
  if (lang === "fr") return text;
  const lower = text.trim().toLowerCase();
  if (lang === "ar") {
    if (lower.includes("découvr") && (lower.includes("matelas") || lower.includes("nos"))) return "اكتشف مطارحنا";
    if (lower.includes("découvr") && lower.includes("collection")) return "اكتشف المجموعة";
    if (lower.includes("découvr") || lower.includes("explor")) return "اكتشف المزيد";
    if (lower.includes("command") || lower.includes("achet")) return "اطلب توّا";
    if (lower.includes("boutique") || lower.includes("magasin")) return "زور المتجر";
    if (lower.includes("voir") && lower.includes("produit")) return "شوف منتجاتنا";
    if (lower.includes("voir") && lower.includes("tout")) return "شوف الكل";
    if (lower.includes("savoir plus")) return "اعرف أكثر";
    if (lower.includes("contact")) return "اتّصل بينا";
    return "اكتشف العروض";
  }
  if (lang === "en") {
    if (lower.includes("découvr") && (lower.includes("matelas") || lower.includes("nos"))) return "Discover our mattresses";
    if (lower.includes("découvr") && lower.includes("collection")) return "Discover the collection";
    if (lower.includes("découvr") || lower.includes("explor")) return "Discover";
    if (lower.includes("command") || lower.includes("achet")) return "Order now";
    if (lower.includes("boutique") || lower.includes("magasin")) return "Visit shop";
    if (lower.includes("voir") && lower.includes("produit")) return "View products";
    if (lower.includes("voir") && lower.includes("tout")) return "View all";
    if (lower.includes("savoir plus")) return "Learn more";
    if (lower.includes("contact")) return "Contact us";
    return text;
  }
  return text;
};

export default function HeroSlider({ slides }: HeroSliderProps) {
  const navigate = useNavigate();
  const { lang, isRTL } = useLanguage();
  const [current, setCurrent] = useState(0);
  const [direction, setDirection] = useState(0);

  const next = useCallback(() => {
    if (slides.length === 0) return;
    setDirection(1);
    setCurrent((c) => (c + 1) % slides.length);
  }, [slides.length]);

  const prev = useCallback(() => {
    if (slides.length === 0) return;
    setDirection(-1);
    setCurrent((c) => (c - 1 + slides.length) % slides.length);
  }, [slides.length]);

  // Autoplay functionality
  useEffect(() => {
    if (slides.length <= 1) return;
    const timer = setInterval(next, 6000);
    return () => clearInterval(timer);
  }, [next, slides.length]);

  useLayoutEffect(() => {
    const firstSlide = slides[0];
    if (!firstSlide?.image_url) return;
    if (document.head.querySelector('link[data-hero-preload="1"]')) return;

    const preload = document.createElement("link");
    preload.rel = "preload";
    preload.as = "image";
    preload.href = getResponsiveImageUrl(firstSlide.image_url, 1200);
    preload.imageSrcset = getResponsiveImageSrcSet(firstSlide.image_url, [768, 1200, 1600]);
    preload.imageSizes = "100vw";
    if (firstSlide.mobile_image_url) {
      preload.media = "(min-width: 768px)";
    }
    document.head.appendChild(preload);

    if (firstSlide.mobile_image_url) {
      const mobilePreload = document.createElement("link");
      mobilePreload.rel = "preload";
      mobilePreload.as = "image";
      mobilePreload.href = getResponsiveImageUrl(firstSlide.mobile_image_url, 768);
      mobilePreload.imageSrcset = getResponsiveImageSrcSet(firstSlide.mobile_image_url, [384, 768, 1200]);
      mobilePreload.imageSizes = "100vw";
      mobilePreload.media = "(max-width: 767px)";
      document.head.appendChild(mobilePreload);
      return () => {
        preload.remove();
        mobilePreload.remove();
      };
    }

    return () => preload.remove();
  }, [slides]);

  if (!slides || slides.length === 0) return null;

  const slide = slides[current];

  const variants: Variants = {
    enter: (direction: number) => ({
      x: direction > 0 ? 1000 : -1000,
      opacity: 0,
      scale: 1.1
    }),
    center: {
      zIndex: 1,
      x: 0,
      opacity: 1,
      scale: 1,
      transition: {
        x: { type: "spring", stiffness: 300, damping: 30 },
        opacity: { duration: 0.8 },
        scale: { duration: 1.2 }
      }
    },
    exit: (direction: number) => ({
      zIndex: 0,
      x: direction < 0 ? 1000 : -1000,
      opacity: 0,
      scale: 1.1,
      transition: {
        x: { type: "spring", stiffness: 300, damping: 30 },
        opacity: { duration: 0.8 }
      }
    })
  };

  const textVariants: Variants = {
    hidden: { opacity: 0, y: 30 },
    visible: (i: number) => ({
      opacity: 1,
      y: 0,
      transition: {
        delay: 0.5 + i * 0.1,
        duration: 0.8,
        ease: "easeOut"
      }
    })
  };

return (
  <section className="relative overflow-hidden h-[450px] sm:h-[530px] md:h-[650px] w-full">
    {slides.map((imageSlide, index) => (
      <m.div
        key={`${imageSlide.id}-image`}
        initial={false}
        animate={{
          opacity: index === current ? 1 : 0,
          scale: index === current ? 1 : 1.1
        }}
        transition={{
          opacity: { duration: 0.8 },
          scale: { duration: 1.2 }
        }}
        aria-hidden="true"
        className="absolute inset-0 w-full h-full pointer-events-none"
        style={{ zIndex: index === current ? 1 : 0 }}
      >
        <picture>
          {imageSlide.mobile_image_url && (
            <source
              media="(max-width: 767px)"
              srcSet={getResponsiveImageSrcSet(imageSlide.mobile_image_url, [384, 768, 1200])}
              sizes="100vw"
            />
          )}
          <ResponsiveImage
            imagePath={imageSlide.image_url}
            width={1200}
            widths={[768, 1200, 1600]}
            sizes="100vw"
            alt=""
            className="w-full h-full object-cover"
            intrinsicWidth={1600}
            intrinsicHeight={650}
            loading={index === 0 ? "eager" : "lazy"}
            fetchPriority={index === 0 ? "high" : "auto"}
            decoding="async"
          />
        </picture>
      </m.div>
    ))}

    <AnimatePresence initial={false} custom={direction}>
      <m.div
        key={current}
        custom={direction}
        variants={variants}
        initial={current === 0 ? false : "enter"}
        animate="center"
        exit="exit"
        className="absolute inset-0 z-10 w-full h-full"
      >
        <div className="absolute inset-0 bg-gradient-to-t from-black/85 via-black/40 to-black/10 sm:bg-gradient-to-r sm:from-black/80 sm:via-black/40 sm:to-transparent md:from-black/70 md:via-black/30 md:to-transparent" />

        {/* Content */}
        <div className="absolute inset-0 z-10 flex items-end sm:items-center pb-24 sm:pb-0">
          <div className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 w-full">
            <div className="max-w-xl md:max-w-3xl">

              {slide.title && (
                <m.h2
                  custom={1}
                  variants={textVariants}
                  initial={current === 0 ? false : "hidden"}
                  animate="visible"
                  className="text-2xl sm:text-4xl md:text-7xl font-black text-white leading-[1.15] sm:leading-[1.1] mb-3 sm:mb-6 drop-shadow-2xl"
                >
                  {slide.title}
                </m.h2>
              )}

              {slide.subtitle && (
                <m.p
                  custom={2}
                  variants={textVariants}
                  initial={current === 0 ? false : "hidden"}
                  animate="visible"
                  className="text-white/80 mb-5 sm:mb-10 max-w-sm sm:max-w-lg text-sm sm:text-base md:text-xl leading-relaxed font-medium drop-shadow-lg line-clamp-3 sm:line-clamp-none"
                >
                  {slide.subtitle}
                </m.p>
              )}

              {slide.cta_text && slide.cta_link && (
                <m.button
                  custom={3}
                  variants={textVariants}
                  initial={current === 0 ? false : "hidden"}
                  animate="visible"
                  whileHover={{ scale: 1.05, x: isRTL ? -5 : 5 }}
                  whileTap={{ scale: 0.95 }}
                  onClick={() => navigate(slide.cta_link!)}
                  className="group bg-white text-black font-black px-6 py-3.5 sm:px-10 sm:py-5 rounded-xl sm:rounded-2xl hover:bg-primary hover:text-primary-foreground transition-all duration-300 shadow-2xl flex items-center gap-2 sm:gap-3 text-xs sm:text-sm md:text-base w-fit min-h-[44px]"
                >
                  {translateCta(slide.cta_text, lang)}
                  <ArrowRight className="w-4 h-4 sm:w-5 sm:h-5 group-hover:translate-x-1 rtl:group-hover:-translate-x-1 rtl:rotate-180 transition-transform shrink-0" />
                </m.button>
              )}
            </div>
          </div>
        </div>
      </m.div>
    </AnimatePresence>

    {/* Navigation Controls */}
    {slides.length > 1 && (
      <div className="absolute inset-x-0 bottom-4 sm:bottom-10 z-20 flex items-center justify-center sm:justify-between px-4 sm:px-6 md:px-12 max-w-7xl mx-auto">
        {/* Dots */}
        <div className="flex gap-2 sm:gap-3" dir="ltr">
          {slides.map((_, i) => (
            <button
              key={i}
              onClick={() => {
                setDirection(i > current ? 1 : -1);
                setCurrent(i);
              }}
              aria-label={`Aller à la diapositive ${i + 1}`}
              className={`relative h-1.5 sm:h-2 rounded-full transition-all duration-500 shadow-lg after:absolute after:-inset-x-[18px] after:-inset-y-[19px] ${
                i === current ? "bg-primary w-8 sm:w-12" : "bg-white/30 w-2 sm:w-3 hover:bg-white/50"
              }`}
            />
          ))}
        </div>

        {/* Arrows (desktop/tablette uniquement) */}
        <div className="hidden sm:flex gap-4" dir="ltr">
          <m.button
            whileHover={{ scale: 1.1 }}
            whileTap={{ scale: 0.9 }}
            onClick={isRTL ? next : prev}
            aria-label={isRTL ? "Diapositive suivante" : "Diapositive précédente"}
            className="min-h-11 min-w-11 flex items-center justify-center bg-white/10 backdrop-blur-md border border-white/20 rounded-2xl p-3 md:p-4 hover:bg-white/20 transition-all text-white"
          >
            <ChevronLeft className="w-5 h-5 md:w-6 md:h-6" />
          </m.button>
          <m.button
            whileHover={{ scale: 1.1 }}
            whileTap={{ scale: 0.9 }}
            onClick={isRTL ? prev : next}
            aria-label={isRTL ? "Diapositive précédente" : "Diapositive suivante"}
            className="min-h-11 min-w-11 flex items-center justify-center bg-white/10 backdrop-blur-md border border-white/20 rounded-2xl p-3 md:p-4 hover:bg-white/20 transition-all text-white"
          >
            <ChevronRight className="w-5 h-5 md:w-6 md:h-6" />
          </m.button>
        </div>
      </div>
    )}

    {/* Zones tactiles invisibles pour swipe/tap prev-next sur mobile */}
    {slides.length > 1 && (
      <div className="sm:hidden absolute inset-y-0 left-0 right-0 z-10 flex" dir="ltr">
        <button onClick={isRTL ? next : prev} aria-label="Diapositive précédente" className="w-1/3 h-full" />
        <div className="w-1/3 h-full" />
        <button onClick={isRTL ? prev : next} aria-label="Diapositive suivante" className="w-1/3 h-full" />
      </div>
    )}

<div className="absolute inset-0 bg-gradient-to-t from-black/85 via-black/40 to-black/10 sm:bg-gradient-to-r sm:from-black/80 sm:via-black/40 sm:to-transparent md:from-black/70 md:via-black/30 md:to-transparent" />  </section>
);
}
