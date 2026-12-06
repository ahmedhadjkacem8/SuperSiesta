import { describe, expect, it } from "vitest";
import { findHomeSeoProductBySlug } from "./homeSeoProduct";

describe("findHomeSeoProductBySlug", () => {
  it("uses the selected product image rather than the former fixed product", () => {
    const products = [
      { slug: "ortho-medical", image: "ortho.jpg" },
      { slug: "Matelas-Venise+", image: "venise.jpg" },
    ];

    expect(findHomeSeoProductBySlug(products, "Matelas-Venise+")?.image).toBe("venise.jpg");
  });

  it("does not fall back to another product when the selected slug is absent", () => {
    const products = [{ slug: "ortho-medical", image: "ortho.jpg" }];

    expect(findHomeSeoProductBySlug(products, undefined)).toBeUndefined();
    expect(findHomeSeoProductBySlug(products, "missing")).toBeUndefined();
  });
});
