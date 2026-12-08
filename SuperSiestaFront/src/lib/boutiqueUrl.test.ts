import { describe, expect, it } from "vitest";
import { buildBoutiqueUrl } from "./boutiqueUrl";

describe("buildBoutiqueUrl", () => {
  it("uses a clean path for one category without other filters", () => {
    expect(
      buildBoutiqueUrl(
        ["mousse-a-memoire-viscoelastique"],
        new URLSearchParams("categorie=mousse-a-memoire-viscoelastique")
      )
    ).toBe("/boutique/mousse-a-memoire-viscoelastique");
  });

  it("uses the boutique query for a category combined with another filter", () => {
    expect(
      buildBoutiqueUrl(
        ["mousse-a-memoire-viscoelastique"],
        new URLSearchParams("fermete=Ferme")
      )
    ).toBe("/boutique?fermete=Ferme&categorie=mousse-a-memoire-viscoelastique");
  });

  it("keeps multi-category filters on the boutique route", () => {
    expect(
      buildBoutiqueUrl(
        ["orthopedique", "ergonomique"],
        new URLSearchParams("tri=prix")
      )
    ).toBe("/boutique?tri=prix&categorie=orthopedique%2Cergonomique");
  });
});
