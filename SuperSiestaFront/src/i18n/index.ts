import { fr } from "./fr";

export type LangCode = "fr" | "ar" | "en";
export type Translations = typeof fr;

export const availableLanguages: { code: LangCode; label: string; shortLabel: string; flag: string; dir: "ltr" | "rtl" }[] = [
  { code: "fr", label: "Français", shortLabel: "FR", flag: "🇫🇷", dir: "ltr" },
  { code: "ar", label: "العربية", shortLabel: "عربي", flag: "🇹🇳", dir: "rtl" },
  { code: "en", label: "English", shortLabel: "EN", flag: "🇬🇧", dir: "ltr" },
];

export { fr };
