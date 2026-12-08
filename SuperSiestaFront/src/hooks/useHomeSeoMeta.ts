import { useQuery } from "@tanstack/react-query";
import { api } from "@/lib/apiClient";

export interface PublicSeoMeta {
  page_identifier?: string;
  meta_title?: string | null;
  meta_description?: string | null;
  og_image: string | null;
  json_ld_data: unknown;
}

export const HOME_SEO_META_QUERY_KEY = ["seo-page", "home"] as const;

export function useHomeSeoMeta({ enabled = true }: { enabled?: boolean } = {}) {
  return useQuery<PublicSeoMeta | null>({
    queryKey: HOME_SEO_META_QUERY_KEY,
    queryFn: () => api.getSeoByPage<PublicSeoMeta | null>("home"),
    enabled,
    retry: false,
    staleTime: 0,
    refetchOnMount: "always",
    refetchOnWindowFocus: true,
  });
}
