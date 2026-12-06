export function findHomeSeoProductBySlug<T extends { slug: string }>(
  products: readonly T[] | undefined,
  slug: string | undefined
): T | undefined {
  if (!slug) {
    return undefined;
  }

  return products?.find((product) => product.slug === slug);
}
