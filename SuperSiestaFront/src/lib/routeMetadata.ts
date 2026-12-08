export interface RouteMetadata {
  title: string;
  description: string;
}

export interface RouteEntityMetadata {
  name?: string;
  description?: string;
  category?: string;
}

export const HOME_SEO_H1 = "Matelas en Tunisie – Super Siesta Officiel";

const SITE_TITLE_SUFFIX = " | Super Siesta";
const DESCRIPTION_EXTENSION = " Consultez les informations disponibles sur cette page et les modèles présentés par Super Siesta en Tunisie.";

function formatSlugForMetadata(slug: string): string {
  return slug
    .split(/[-_]+/)
    .filter(Boolean)
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join(" ");
}

function truncateAtWord(value: string, maxLength: number, minCutoff = Math.floor(maxLength * 0.75)): string {
  if (value.length <= maxLength) return value;

  const truncated = value.slice(0, maxLength - 1);
  const lastSpace = truncated.lastIndexOf(" ");
  const cutoff = lastSpace >= minCutoff ? lastSpace : maxLength - 1;
  return `${truncated.slice(0, cutoff).trimEnd()}…`;
}

function createMetadata(titleCore: string, description: string, uniqueText = ""): RouteMetadata {
  let normalizedTitle = titleCore.trim().replace(/\s+/g, " ");
  const maxTitleCoreLength = 60 - SITE_TITLE_SUFFIX.length;
  const minTitleCoreLength = 50 - SITE_TITLE_SUFFIX.length;

  if (!normalizedTitle) {
    normalizedTitle = "Matelas et literie haut de gamme en Tunisie";
  }
  if (normalizedTitle.length < minTitleCoreLength) {
    normalizedTitle += " — Matelas et literie en Tunisie";
  }
  normalizedTitle = truncateAtWord(normalizedTitle, maxTitleCoreLength, minTitleCoreLength)
    .replace(/[.…\s—–-]+$/, "");

  let normalizedDescription = description.trim().replace(/\s+/g, " ");
  if (normalizedDescription.length < 120 && uniqueText) {
    normalizedDescription = `${uniqueText.trim()}. ${normalizedDescription}`.trim();
  }
  if (normalizedDescription.length < 120) {
    if (!/[.!?]$/.test(normalizedDescription)) {
      normalizedDescription += ".";
    }

    for (const word of DESCRIPTION_EXTENSION.trim().split(/\s+/)) {
      if (normalizedDescription.length + word.length + 1 > 155) break;
      normalizedDescription += ` ${word}`;
      if (normalizedDescription.length >= 120) break;
    }
  }
  normalizedDescription = truncateAtWord(normalizedDescription, 155, 110);

  return {
    title: `${normalizedTitle}${SITE_TITLE_SUFFIX}`,
    description: normalizedDescription,
  };
}

export function getRouteMetadata(
  pathname: string,
  search: string,
  entity: RouteEntityMetadata = {}
): RouteMetadata {
  const segments = pathname.split("/").filter(Boolean);
  const route = pathname.toLowerCase();
  const cleanCategory = route.match(/^\/boutique\/([^/]+)\/?$/)?.[1];
  const category = cleanCategory || new URLSearchParams(search).get("categorie");

  if (route === "/") {
    return createMetadata(
      "Matelas et literie en Tunisie : modèles",
      entity.description || "Découvrez les matelas et la literie Super Siesta en Tunisie. Comparez les modèles et dimensions, puis consultez les informations de chaque produit.",
      "Matelas Super Siesta"
    );
  }
  if ((route === "/boutique" || cleanCategory) && category && !category.includes(",")) {
    const categoryName = entity.name?.replace(/\s*\|\s*Super Siesta$/i, "").trim()
      || formatSlugForMetadata(category);
    return createMetadata(
      `${categoryName} en Tunisie : modèles et prix`,
      entity.description || `Découvrez les modèles ${categoryName.toLowerCase()} présentés par Super Siesta. Consultez leurs caractéristiques et les informations disponibles sur cette catégorie.`,
      categoryName
    );
  }

  const staticMetadata: Record<string, RouteMetadata> = {
    "/boutique": createMetadata(
      "Boutique de matelas et literie en Tunisie",
      "Parcourez les modèles de matelas, sommiers et accessoires de literie présentés dans la boutique Super Siesta. Consultez les dimensions, gammes et informations de chaque produit."
    ),
    "/commander": createMetadata(
      "Commande de matelas et literie en ligne",
      "Retrouvez les étapes de commande des matelas et articles de literie sur le site Super Siesta. Consultez les informations disponibles avant de finaliser votre achat."
    ),
    "/connexion": createMetadata(
      "Connexion au compte client Super Siesta",
      "Connectez-vous à votre compte client Super Siesta pour retrouver les informations et fonctions disponibles depuis votre espace personnel sur le site."
    ),
    "/register": createMetadata(
      "Créer un compte client Super Siesta",
      "Créez votre compte client Super Siesta pour accéder à l’espace personnel et retrouver les fonctions de gestion disponibles sur le site."
    ),
    "/mon-compte": createMetadata(
      "Espace client et commandes Super Siesta",
      "Accédez à votre espace client Super Siesta pour consulter les commandes et gérer les informations disponibles sur votre compte."
    ),
    "/a-propos": createMetadata(
      "Notre histoire et savoir-faire en literie",
      "Découvrez la présentation de Super Siesta et les informations publiées sur son histoire, son activité et ses collections de literie en Tunisie."
    ),
    "/contact": createMetadata(
      "Contact et conseils literie en Tunisie",
      "Retrouvez les moyens de contact de Super Siesta et les informations disponibles pour vos questions sur les produits, les commandes et les services."
    ),
    "/mentions-legales": createMetadata(
      "Mentions légales du site Super Siesta",
      "Consultez les mentions légales et les informations publiées sur l’éditeur du site Super Siesta et les conditions applicables à son utilisation."
    ),
    "/blog": createMetadata(
      "Conseils literie et sommeil en Tunisie",
      "Parcourez les articles publiés par Super Siesta sur la literie et le sommeil. Retrouvez les sujets et informations disponibles sur le blog."
    ),
    "/showrooms": createMetadata(
      "Showrooms Super Siesta et adresses en Tunisie",
      "Consultez la liste des showrooms Super Siesta et les informations d’adresse disponibles pour préparer votre visite en Tunisie."
    ),
  };

  if (staticMetadata[route]) {
    return staticMetadata[route];
  }

  if (segments[0] === "produit" && segments[1]) {
    const productName = (entity.name || formatSlugForMetadata(segments[1])).trim();
    const productShortName = productName.replace(/^matelas\s+/i, "").trim();
    const rawCategory = entity.category?.trim() || "";
    const categoryName = /^matelas$/i.test(rawCategory)
      ? ""
      : rawCategory.replace(/^matelas\s+/i, "").trim();
    let titleCore = categoryName
      ? `${productShortName} | Matelas ${categoryName} en Tunisie`
      : `${productName} | Matelas en Tunisie`;
    if (titleCore.length < 35) titleCore += " : caractéristiques et dimensions";
    return createMetadata(
      titleCore,
      entity.description || `Découvrez ${productName} chez Super Siesta et consultez les caractéristiques et dimensions indiquées sur sa fiche produit.`,
      productName
    );
  }
  if (segments[0] === "blog" && segments[1]) {
    const articleTitle = entity.name || formatSlugForMetadata(segments[1]);
    return createMetadata(
      articleTitle,
      entity.description || `Lisez l’article « ${articleTitle} » publié par Super Siesta et retrouvez les informations présentées sur la literie et le sommeil.`,
      articleTitle
    );
  }
  if (segments[0] === "gamme" && segments[1]) {
    const gammeName = (entity.name || formatSlugForMetadata(segments[1])).replace(/\s*\|\s*Super Siesta$/i, "").replace(/^Gamme\s+/i, "");
    return createMetadata(
      `Gamme ${gammeName} en Tunisie`,
      entity.description || `Découvrez la gamme ${gammeName} de Super Siesta et consultez les modèles et caractéristiques présentés sur cette page.`,
      gammeName
    );
  }
  if (route.startsWith("/admin")) {
    return createMetadata(
      "Administration du site Super Siesta en Tunisie",
      "Accédez à l’administration de Super Siesta pour gérer les contenus, commandes et paramètres du site. Cet espace est réservé aux utilisateurs autorisés et nécessite une connexion."
    );
  }

  return createMetadata(
    "Page introuvable sur le site Super Siesta",
    "La page demandée n’est pas disponible ou a été déplacée. Vérifiez l’adresse, retournez à l’accueil Super Siesta ou explorez notre boutique de matelas et de literie en Tunisie."
  );
}
