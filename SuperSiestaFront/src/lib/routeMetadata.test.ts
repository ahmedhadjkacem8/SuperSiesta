import { describe, expect, it } from "vitest";
import { getRouteMetadata } from "./routeMetadata";

describe("getRouteMetadata", () => {
  it("returns metadata for a product route using its slug", () => {
    expect(getRouteMetadata("/produit/matelas-confort", "")).toEqual({
      title: "Matelas Confort | Super Siesta",
      description: "Découvrez Matelas Confort et les options disponibles chez Super Siesta.",
    });
  });

  it("uses the category query when navigating within the boutique", () => {
    expect(getRouteMetadata("/boutique", "?categorie=orthopedie-medicale")).toEqual({
      title: "Orthopedie Medicale | Boutique Super Siesta",
      description: "Découvrez notre sélection orthopedie medicale dans la boutique Super Siesta.",
    });
  });
});
