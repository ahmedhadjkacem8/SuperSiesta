export interface RouteMetadata {
  title: string;
  description: string;
}

function formatSlugForMetadata(slug: string): string {
  return slug
    .split(/[-_]+/)
    .filter(Boolean)
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join(" ");
}

export function getRouteMetadata(pathname: string, search: string): RouteMetadata {
  const segments = pathname.split("/").filter(Boolean);
  const route = pathname.toLowerCase();
  const category = new URLSearchParams(search).get("categorie");

  if (route === "/") {
    return {
      title: "Découvrez nos matelas, sommiers et accessoires de literie | Super Siesta",
      description: "Découvrez notre sélection de matelas, sommiers et accessoires de literie pour un sommeil plus confortable.",
    };
  }
  if (route === "/boutique" && category) {
    const categoryName = formatSlugForMetadata(category);
    return {
      title: `${categoryName} | Boutique Super Siesta`,
      description: `Découvrez notre sélection ${categoryName.toLowerCase()} dans la boutique Super Siesta.`,
    };
  }

  const staticMetadata: Record<string, RouteMetadata> = {
    "/boutique": {
      title: "Boutique de literie | Super Siesta",
      description: "Explorez les matelas, sommiers et articles de literie de la boutique Super Siesta.",
    },
    "/commander": {
      title: "Commander | Super Siesta",
      description: "Finalisez votre commande de literie auprès de Super Siesta.",
    },
    "/connexion": {
      title: "Connexion | Super Siesta",
      description: "Connectez-vous à votre compte Super Siesta.",
    },
    "/register": {
      title: "Créer un compte | Super Siesta",
      description: "Créez votre compte client Super Siesta.",
    },
    "/mon-compte": {
      title: "Mon compte | Super Siesta",
      description: "Gérez votre compte et vos commandes Super Siesta.",
    },
    "/a-propos": {
      title: "À propos | Super Siesta",
      description: "Découvrez Super Siesta et son savoir-faire en literie.",
    },
    "/contact": {
      title: "Contact | Super Siesta",
      description: "Contactez l’équipe Super Siesta pour toute question.",
    },
    "/mentions-legales": {
      title: "Mentions légales | Super Siesta",
      description: "Consultez les mentions légales du site Super Siesta.",
    },
    "/blog": {
      title: "Conseils literie et sommeil | Super Siesta",
      description: "Retrouvez nos conseils pour choisir votre literie et améliorer votre sommeil.",
    },
    "/showrooms": {
      title: "Nos showrooms | Super Siesta",
      description: "Découvrez les showrooms et points de vente Super Siesta.",
    },
  };

  if (staticMetadata[route]) {
    return staticMetadata[route];
  }

  if (segments[0] === "produit" && segments[1]) {
    const productName = formatSlugForMetadata(segments[1]);
    return {
      title: `${productName} | Super Siesta`,
      description: `Découvrez ${productName} et les options disponibles chez Super Siesta.`,
    };
  }
  if (segments[0] === "blog" && segments[1]) {
    const articleTitle = formatSlugForMetadata(segments[1]);
    return {
      title: `${articleTitle} | Blog Super Siesta`,
      description: `Lisez notre article « ${articleTitle} » et retrouvez les conseils Super Siesta.`,
    };
  }
  if (segments[0] === "gamme" && segments[1]) {
    const gammeName = formatSlugForMetadata(segments[1]);
    return {
      title: `${gammeName} | Super Siesta`,
      description: `Découvrez la gamme ${gammeName} chez Super Siesta.`,
    };
  }
  if (route.startsWith("/admin")) {
    return {
      title: "Administration | Super Siesta",
      description: "Espace d’administration Super Siesta.",
    };
  }

  return {
    title: "Page introuvable | Super Siesta",
    description: "La page demandée est introuvable sur le site Super Siesta.",
  };
}
