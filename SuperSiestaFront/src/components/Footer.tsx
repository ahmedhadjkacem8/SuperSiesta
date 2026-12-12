import { Link } from "react-router-dom";
import { prefetchRoute } from "@/lib/prefetchRoutes";
import { Phone, Mail, MapPin } from "lucide-react";
import { useLanguage } from "@/context/LanguageContext";
import { useSettings } from "@/hooks/useSettings";
import { useSocialNetworks } from "@/hooks/useSocialNetworks";
import LucideIcon from "@/components/common/LucideIcon";

import { trackGAContactClick } from "@/services/analytics";

export default function Footer() {
  const { t } = useLanguage();
  const { settings } = useSettings();
  const { socials } = useSocialNetworks();
  const socialGroups = socials
    .filter(s => s.is_active)
    .reduce<{ title: string; networks: typeof socials }[]>((groups, social) => {
      const title = social.footer_block_title?.trim() || "Réseaux sociaux";
      const group = groups.find(item => item.title === title);
      if (group) {
        group.networks.push(social);
      } else {
        groups.push({ title, networks: [social] });
      }
      return groups;
    }, []);

  return (
    <footer className="bg-foreground text-background mt-20">
      <div className="max-w-7xl mx-auto px-4 py-14 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-10">
        <div className="md:col-span-1">
          <div className="flex items-center gap-2 mb-4">
            <img src="/images/logo.webp" alt="Super Siesta" width={305} height={184} className="h-10 w-[66.3px]" />
          </div>
          <p className="text-sm text-background/70 leading-relaxed">
            {settings.footer_description || `${t.footer.tagline} ${t.footer.taglineSub}`}
          </p>
          <div className="mt-4 space-y-3">
            {socialGroups.map((group) => (
              <div key={group.title}>
                <p className="mb-2 text-xs font-bold text-background/90">{group.title}</p>
                <div className="flex flex-wrap gap-3">
                  {group.networks.map((s) => {
                    const isWhatsapp = s.name.toLowerCase().includes('whatsapp') || s.icon?.lucide_name?.toLowerCase().includes('message');
                    return (
                      <a
                        key={s.id}
                        href={s.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label={`Suivre Super Siesta sur ${s.name} (s'ouvre dans un nouvel onglet)`}
                        onClick={() => {
                          if (isWhatsapp) {
                            trackGAContactClick("whatsapp", s.name);
                          }
                        }}
                        className="flex min-h-11 min-w-11 items-center justify-center p-2 bg-background/10 rounded-xl transition-all hover:scale-110"
                        style={{ color: s.icon?.hex_color || 'currentColor' }}
                      >
                        <LucideIcon name={s.icon?.lucide_name} className="w-4 h-4" aria-hidden="true" />
                      </a>
                    );
                  })}
                </div>
              </div>
            ))}
          </div>
        </div>

        <div>
          <h2 className="font-bold mb-4 text-background">{t.footer.shop}</h2>
          <ul className="space-y-2 text-sm text-background/70">
            {[
              { label: t.nav.home, href: "/" },
              { label: t.nav.shop, href: "/boutique" },
              { label: t.nav.showrooms, href: "/showrooms" },
              { label: t.nav.blog, href: "/blog" },
              { label: t.nav.about, href: "/a-propos" },
              { label: t.nav.contact, href: "/contact" },
            ].map((l) => (
              <li key={l.href}><Link to={l.href} onMouseEnter={() => prefetchRoute(l.href)} onTouchStart={() => prefetchRoute(l.href)} className="inline-flex min-h-11 items-center hover:text-background transition-colors">{l.label}</Link></li>
            ))}
          </ul>
        </div>

        <div>
          <h2 className="font-bold mb-4 text-background">{t.nav.myAccount}</h2>
          <ul className="space-y-2 text-sm text-background/70">
            {[
              { label: t.nav.login, href: "/connexion" },
              { label: t.nav.register, href: "/register" },
              { label: t.account.orders, href: "/mon-compte" },
              { label: t.cart.myCart, href: "#", onClick: (e: any) => { e.preventDefault(); (window as any).dispatchEvent(new CustomEvent('open-cart')); } },
            ].map((l) => (
              <li key={l.label}>
                <Link 
                  to={l.href} 
                  onClick={l.onClick}
                  className="inline-flex min-h-11 items-center hover:text-background transition-colors"
                >
                  {l.label}
                </Link>
              </li>
            ))}
          </ul>
        </div>

        <div>
          <h2 className="font-bold mb-4 text-background">{t.footer.contact}</h2>
          <ul className="space-y-3 text-sm text-background/70">
            <li className="flex items-center gap-2">
              <Phone className="w-4 h-4 text-primary flex-shrink-0" aria-hidden="true" />
              <a
                href={`tel:${(settings.contact_phone || "+21671000000").replace(/\s+/g, '')}`}
                onClick={() => trackGAContactClick("call", settings.contact_phone || "+216 99 015 100")}
                className="inline-flex min-h-11 items-center hover:text-background transition-colors"
                dir="ltr"
              >
                {settings.contact_phone || "+216 99 015 100"}
              </a>
            </li>
            <li className="flex items-center gap-2">
              <Mail className="w-4 h-4 text-primary flex-shrink-0" aria-hidden="true" />
              <a
                href={`mailto:${settings.contact_email || "contact@siestaofficiel.com"}`}
                className="inline-flex min-h-11 items-center hover:text-primary transition-colors"
                dir="ltr"
              >
                {settings.contact_email || "contact@siestaofficiel.com"}
              </a>
            </li>
            <li className="flex items-start gap-2">
              <MapPin className="w-4 h-4 text-primary flex-shrink-0 mt-0.5" />
              <span>{settings.contact_address || "Tunis, Tunisie"}</span>
            </li>
          </ul>
        </div>

        <div>
          <h2 className="font-bold mb-4 text-background">{t.footer.legalNotices}</h2>
          <ul className="space-y-2 text-sm text-background/70">
            {[
              { label: t.footer.privacy, href: "/mentions-legales#confidentialite" },
              { label: t.footer.conditions, href: "/mentions-legales#conditions" },
              { label: t.footer.security, href: "/mentions-legales#securite" },
              { label: t.footer.cookies, href: "/mentions-legales#cookies" },
            ].map((link) => (
              <li key={link.href}>
                <Link to={link.href} className="inline-flex min-h-11 items-center hover:text-background transition-colors">
                  {link.label}
                </Link>
              </li>
            ))}
          </ul>
        </div>
      </div>

      <div className="border-t border-background/10 px-4 py-5 text-center text-xs text-background/70">
        © {new Date().getFullYear()} {t.footer.copyright}
      </div>
    </footer>
  );
}
