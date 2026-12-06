import { useQuery } from "@tanstack/react-query";
import { api } from "@/lib/apiClient";

export interface HomeSeoBlock {
  title: string;
  body: string;
  cta_label: string;
  cta_url: string;
}

export interface HomeSeoContent {
  meta: {
    title: string;
    description: string;
  };
  blocks: {
    presentation: HomeSeoBlock;
    guide: HomeSeoBlock;
    prices: HomeSeoBlock;
    medico?: HomeSeoBlock;
    brand: HomeSeoBlock;
    showrooms: HomeSeoBlock;
    faq_title: string;
  };
  range_names?: Record<string, string>;
  facts?: {
    medico?: {
      name: string;
      slug: string;
      image_alt: string;
    };
  };
  faq: Array<{
    question: string;
    answer: string;
  }>;
}

export const HOME_SEO_CONTENT_QUERY_KEY = ["seo-home-content"] as const;

export function useHomeSeoContent({ enabled = true }: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: HOME_SEO_CONTENT_QUERY_KEY,
    queryFn: () => api.get<HomeSeoContent>("/seo/home-content"),
    enabled,
    staleTime: 0,
    refetchOnMount: "always",
    refetchOnWindowFocus: true,
  });
}
