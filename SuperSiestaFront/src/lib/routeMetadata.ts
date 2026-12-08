export interface RouteMetadata {
  title: string;
  description: string;
}

export const HOME_SEO_H1 = "Matelas en Tunisie – Super Siesta Officiel";

const SITE_TITLE_SUFFIX = " | Super Siesta";
const DESCRIPTION_EXTENSION = " Retrouvez nos collections de literie, nos conseils et nos services pour profiter d’un sommeil confortable partout en Tunisie.";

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

function createMetadata(titleCore: string, description: string): RouteMetadata {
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
  if (normalizedDescription.length < 140) {
    if (!/[.!?]$/.test(normalizedDescription)) {
      normalizedDescription += ".";
    }

    for (const word of DESCRIPTION_EXTENSION.trim().split(/\s+/)) {
      if (normalizedDescription.length + word.length + 1 > 160) break;
      normalizedDescription += ` ${word}`;
      if (normalizedDescription.length >= 140) break;
    }
  }
  normalizedDescription = truncateAtWord(normalizedDescription, 160, 140);

  return {
    title: `${normalizedTitle}${SITE_TITLE_SUFFIX}`,
    description: normalizedDescription,
  };
}

export function getRouteMetadata(pathname: string, search: string): RouteMetadata {
  const segments = pathname.split("/").filter(Boolean);
  const route = pathname.toLowerCase();
  const cleanCategory = route.match(/^\/boutique\/([^/]+)\/?$/)?.[1];
  const category = cleanCategory || new URLSearchParams(search).get("categorie");

  if (route === "/") {
    return createMetadata(
      "Matelas et literie haut de gamme en Tunisie",
      "Découvrez les matelas et la literie Super Siesta en Tunisie : comparez les modèles, les dimensions et les prix, puis commandez en ligne dans notre boutique officielle."
    );
  }
  if ((route === "/boutique" || cleanCategory) && category && !category.includes(",")) {
    const categoryName = formatSlugForMetadata(category);
    return createMetadata(
      `Sélection ${categoryName} : matelas, sommiers et literie`,
      `Découvrez notre sélection ${categoryName.toLowerCase()} de matelas, sommiers et articles de literie chez Super Siesta. Comparez les modèles et dimensions pour trouver le confort adapté en Tunisie.`
    );
  }

  const staticMetadata: Record<string, RouteMetadata> = {
    "/boutique": createMetadata(
      "Boutique officielle de matelas et literie en Tunisie",
      "Parcourez notre boutique de matelas, sommiers et accessoires de literie : comparez les modèles, les gammes et les prix, puis choisissez votre confort en Tunisie."
    ),
    "/commander": createMetadata(
      "Commander vos matelas et votre literie en ligne",
      "Commandez vos matelas, sommiers et accessoires de literie directement auprès de Super Siesta. Comparez les modèles, choisissez vos dimensions et profitez de la livraison en Tunisie."
    ),
    "/connexion": createMetadata(
      "Connexion à votre compte client Super Siesta",
      "Connectez-vous à votre compte Super Siesta pour retrouver vos informations, suivre vos commandes et gérer vos préférences en toute sécurité depuis notre site officiel."
    ),
    "/register": createMetadata(
      "Créer un compte client Super Siesta en Tunisie",
      "Créez un compte client Super Siesta pour faciliter vos commandes de matelas et de literie, sauvegarder vos informations et suivre vos achats en ligne en toute sécurité."
    ),
    "/mon-compte": createMetadata(
      "Gestion de votre compte client et commandes",
      "Accédez à votre espace client Super Siesta pour consulter vos commandes, gérer vos informations personnelles et retrouver les détails de vos achats de literie en ligne."
    ),
    "/a-propos": createMetadata(
      "Notre histoire et savoir-faire en literie en Tunisie",
      "Découvrez l’histoire de Super Siesta, notre expertise en literie et notre engagement pour le confort du sommeil. Explorez nos matelas et nos gammes conçus pour durer en Tunisie."
    ),
    "/contact": createMetadata(
      "Contact et assistance Super Siesta en Tunisie",
      "Contactez l’équipe Super Siesta pour obtenir des conseils sur nos matelas, nos produits de literie, votre commande ou nos services. Nous vous accompagnons partout en Tunisie."
    ),
    "/mentions-legales": createMetadata(
      "Informations légales du site Super Siesta",
      "Consultez les informations légales de Super Siesta, les conditions d’utilisation et les règles qui encadrent la vente de nos matelas et articles de literie sur notre site."
    ),
    "/blog": createMetadata(
      "Conseils experts pour la literie et le sommeil",
      "Retrouvez les articles et conseils Super Siesta pour choisir votre matelas, améliorer le confort de votre literie et mieux comprendre les habitudes qui favorisent un sommeil réparateur."
    ),
    "/showrooms": createMetadata(
      "Showrooms de literie et matelas en Tunisie",
      "Découvrez les showrooms Super Siesta en Tunisie, leurs adresses et leurs horaires. Visitez nos espaces pour comparer les matelas et recevoir des conseils personnalisés pour votre sommeil."
    ),
  };

  if (staticMetadata[route]) {
    return staticMetadata[route];
  }

  if (segments[0] === "produit" && segments[1]) {
    const productName = formatSlugForMetadata(segments[1]);
    return createMetadata(
      `${productName} : matelas et literie de qualité`,
      `Découvrez ${productName} chez Super Siesta : informations sur le modèle, dimensions disponibles et détails pour choisir votre matelas en Tunisie. Comparez nos solutions et trouvez la literie adaptée à votre confort.`
    );
  }
  if (segments[0] === "blog" && segments[1]) {
    const articleTitle = formatSlugForMetadata(segments[1]);
    return createMetadata(
      `${articleTitle} : conseils sommeil et literie`,
      `Lisez notre article « ${articleTitle} » pour découvrir les conseils Super Siesta sur la literie et le sommeil. Explorez nos recommandations et trouvez des réponses pratiques pour mieux choisir en Tunisie.`
    );
  }
  if (segments[0] === "gamme" && segments[1]) {
    const gammeName = formatSlugForMetadata(segments[1]);
    return createMetadata(
      `Gamme ${gammeName} : matelas et literie en Tunisie`,
      `Découvrez la gamme ${gammeName} de Super Siesta : matelas, caractéristiques et conseils pour choisir une literie adaptée à votre confort et à votre sommeil partout en Tunisie.`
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
