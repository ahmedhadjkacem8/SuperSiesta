import { createContext, useContext, useState, useEffect, ReactNode } from "react";
import { fr, availableLanguages, type LangCode, type Translations } from "@/i18n";

async function loadTranslations(lang: Exclude<LangCode, "fr">): Promise<Translations> {
  if (lang === "ar") {
    const { ar } = await import("@/i18n/ar");
    return ar as unknown as Translations;
  }

  const { en } = await import("@/i18n/en");
  return en as unknown as Translations;
}

function getStoredLanguage(): LangCode {
  const saved = localStorage.getItem("lang") as LangCode | null;
  if (saved && (saved === "fr" || saved === "ar" || saved === "en")) return saved;
  if ((saved as string) === "tn") return "ar";
  return "fr";
}

interface LanguageContextType {
  lang: LangCode;
  t: Translations;
  setLang: (lang: LangCode) => void;
  toggleLang: () => void;
  availableLanguages: typeof availableLanguages;
  isRTL: boolean;
}

const LanguageContext = createContext<LanguageContextType>({
  lang: "fr",
  t: fr,
  setLang: () => {},
  toggleLang: () => {},
  availableLanguages,
  isRTL: false,
});

export function LanguageProvider({ children }: { children: ReactNode }) {
  const [lang, setLangState] = useState<LangCode>(getStoredLanguage);
  const [locale, setLocale] = useState<{ lang: LangCode; translations: Translations }>(() => ({
    lang: "fr",
    translations: fr,
  }));
  const t = locale.lang === lang ? locale.translations : fr;
  const localeReady = locale.lang === lang;
  const isRTL = t.dir === "rtl";

  const setLang = (l: LangCode) => {
    const applyLanguage = (translations: Translations) => {
      setLocale({ lang: l, translations });
      setLangState(l);
      localStorage.setItem("lang", l);
    };

    if (l === "fr") {
      applyLanguage(fr);
      return;
    }

    void loadTranslations(l)
      .then(applyLanguage)
      .catch((error: unknown) => {
        console.error(`Unable to load the "${l}" translations.`, error);
      });
  };

  const toggleLang = () => {
    if (lang === "fr") setLang("ar");
    else if (lang === "ar") setLang("en");
    else setLang("fr");
  };

  useEffect(() => {
    if (lang === "fr" || locale.lang === lang) return;

    let active = true;
    void loadTranslations(lang)
      .then((translations) => {
        if (active) setLocale({ lang, translations });
      })
      .catch((error: unknown) => {
        if (!active) return;
        console.error(`Unable to load the initial "${lang}" translations.`, error);
        setLocale({ lang: "fr", translations: fr });
        setLangState("fr");
        localStorage.setItem("lang", "fr");
      });

    return () => {
      active = false;
    };
  }, [lang, locale.lang]);

  useEffect(() => {
    document.documentElement.dir = t.dir;
    document.documentElement.lang = lang === "ar" ? "ar-TN" : lang;
    if (t.dir === "rtl") {
      document.documentElement.classList.add("rtl");
      document.body.classList.add("rtl");
    } else {
      document.documentElement.classList.remove("rtl");
      document.body.classList.remove("rtl");
    }
  }, [lang, t.dir]);

  return (
    <LanguageContext.Provider value={{ lang, t, setLang, toggleLang, availableLanguages, isRTL }}>
      {localeReady ? children : <div className="min-h-screen" aria-busy="true" />}
    </LanguageContext.Provider>
  );
}

/**
 * AdminLanguageProvider — Force toujours le français (LTR) pour le panneau d'administration.
 * Le choix de langue du client n'affecte pas l'admin.
 */
export function AdminLanguageProvider({ children }: { children: ReactNode }) {
  useEffect(() => {
    // Forcer LTR et français sur le document quand l'admin est actif
    document.documentElement.dir = "ltr";
    document.documentElement.lang = "fr";
    document.documentElement.classList.remove("rtl");
    document.body.classList.remove("rtl");

    // Restaurer la langue cliente à la sortie de l'admin
    return () => {
      const savedLang = localStorage.getItem("lang") as LangCode | null;
      const lang = (savedLang && ["fr", "ar", "en"].includes(savedLang)) ? savedLang : "fr";
      const direction = lang === "ar" ? "rtl" : "ltr";
      document.documentElement.dir = direction;
      document.documentElement.lang = lang === "ar" ? "ar-TN" : lang;
      if (direction === "rtl") {
        document.documentElement.classList.add("rtl");
        document.body.classList.add("rtl");
      }
    };
  }, []);

  return (
    <LanguageContext.Provider value={{
      lang: "fr",
      t: fr,
      setLang: () => {},
      toggleLang: () => {},
      availableLanguages,
      isRTL: false,
    }}>
      {children}
    </LanguageContext.Provider>
  );
}

export const useLanguage = () => useContext(LanguageContext);
