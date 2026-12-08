import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/apiClient';

export interface SiteSettings {
  contact_phone: string;
  contact_email: string;
  contact_address: string;
  contact_facebook: string;
  contact_instagram: string;
  contact_whatsapp: string;
  contact_hours: string;
  top_banner_text: string;
  footer_description: string;
  trust_badges?: string;
  product_special_dimension_notice_fr?: string;
  product_special_dimension_notice_en?: string;
  product_special_dimension_notice_ar?: string;
  checkout_special_dimension_notice_fr?: string;
  checkout_special_dimension_notice_en?: string;
  checkout_special_dimension_notice_ar?: string;
  [key: string]: string | undefined;
}

const defaultSettings: SiteSettings = {
  contact_phone: "+216 99 015 100",
  contact_email: "contact@siestaofficiel.com",
  contact_address: "Tunis, Tunisie",
  contact_facebook: "#",
  contact_instagram: "#",
  contact_whatsapp: "https://wa.me/21671000000",
  contact_hours: "Lun-Sam 9h-19h",
  top_banner_text: "🚚 Livraison gratuite partout en Tunisie | 📞 99 015 100 | Paiement à la livraison",
  footer_description: "Matelas N°1 en Tunisie depuis 1993. Qualité, confort et hygiène pour votre sommeil.",
};

export function useSettings() {
  const query = useQuery({
    queryKey: ['site-settings'],
    queryFn: async () => {
      try {
        const data = await api.get<Partial<SiteSettings>>("/settings");
        return { ...defaultSettings, ...data };
      } catch (error) {
        console.error('Error fetching site settings:', error);
        throw error;
      }
    },
    staleTime: 1000 * 60 * 5,
    retry: false,
    refetchOnWindowFocus: false,
  });

  return { settings: query.data || defaultSettings, loading: query.isLoading };
}
