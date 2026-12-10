import { act, renderHook, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { api } from "@/lib/apiClient";
import { useOptimizedProducts } from "./useOptimizedProducts";

describe("useOptimizedProducts", () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("maps backend original prices to the product-card field", async () => {
    vi.spyOn(api, "get").mockResolvedValue([
      {
        id: "product-1",
        name: "Mattress",
        slug: "mattress",
        sizes: [{ id: "size-1", label: "90×190", price: "500", original_price: "650" }],
      },
    ] as never);

    const { result } = renderHook(() => useOptimizedProducts(undefined, { preloadAll: true }));

    await waitFor(() => {
      expect(result.current.products).toHaveLength(1);
    });

    expect(result.current.products[0].sizes[0].price).toBe(500);
    expect(result.current.products[0].sizes[0].originalPrice).toBe(650);

    await act(async () => {
      result.current.filterClientSide({ gamme: "Tous" });
    });
    expect(result.current.products[0].sizes[0].originalPrice).toBe(650);
  });

  it("reports the initial request as loading until the response resolves", async () => {
    let resolveRequest!: (value: unknown) => void;
    const request = new Promise<unknown>((resolve) => {
      resolveRequest = resolve;
    });
    vi.spyOn(api, "get").mockReturnValue(request as never);

    const { result } = renderHook(() => useOptimizedProducts());
    expect(result.current.loading).toBe(true);

    await act(async () => {
      resolveRequest([]);
    });

    await waitFor(() => {
      expect(result.current.loading).toBe(false);
    });
  });
});
