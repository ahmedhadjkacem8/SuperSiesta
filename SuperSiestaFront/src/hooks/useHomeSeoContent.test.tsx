import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { api } from "@/lib/apiClient";
import HomeSeoPresentationTitle from "@/components/seo/HomeSeoPresentationTitle";
import { HOME_SEO_CONTENT_QUERY_KEY, HomeSeoContent, useHomeSeoContent } from "./useHomeSeoContent";

function ApiBackedPresentationTitle() {
  const { data } = useHomeSeoContent();
  return <HomeSeoPresentationTitle title={data?.blocks.presentation.title} />;
}

describe("useHomeSeoContent", () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("renders the refreshed public API content instead of cached SEO text", async () => {
    const queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    });
    const cachedContent = {
      meta: { title: "Ancien titre", description: "" },
      blocks: {
        presentation: { title: "Ancien titre", body: "", cta_label: "", cta_url: "" },
        guide: { title: "", body: "", cta_label: "", cta_url: "" },
        prices: { title: "", body: "", cta_label: "", cta_url: "" },
        brand: { title: "", body: "", cta_label: "", cta_url: "" },
        showrooms: { title: "", body: "", cta_label: "", cta_url: "" },
        faq_title: "",
      },
      faq: [],
    } satisfies HomeSeoContent;
    queryClient.setQueryData(HOME_SEO_CONTENT_QUERY_KEY, cachedContent);

    vi.spyOn(api, "get").mockResolvedValue({
      ...cachedContent,
      blocks: {
        ...cachedContent.blocks,
        presentation: {
          ...cachedContent.blocks.presentation,
          title: "Titre publié via l’API",
        },
      },
    });

    render(
      <QueryClientProvider client={queryClient}>
        <ApiBackedPresentationTitle />
      </QueryClientProvider>
    );

    expect(await screen.findByRole("heading", { level: 1, name: "Titre publié via l’API" })).toBeInTheDocument();
    expect(api.get).toHaveBeenCalledWith("/seo/home-content");
    queryClient.clear();
  });
});
