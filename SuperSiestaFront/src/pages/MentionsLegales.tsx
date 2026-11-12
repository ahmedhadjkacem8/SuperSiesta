import {
  ArrowUpRight,
  BadgeCheck,
  Building2,
  Copyright,
  CreditCard,
  FileText,
  Headset,
  LockKeyhole,
  Mail,
  PackageCheck,
  Phone,
  Scale,
  ShieldCheck,
  ShoppingBag,
  Store,
  Truck,
  type LucideIcon,
} from "lucide-react";
import type { ReactNode } from "react";

/* -------------------------------------------------------------------------- */
/*  À REMPLIR : informations légales (doivent être IDENTIQUES à vos documents  */
/*  officiels, au footer, à Meta Business Manager et à Google Merchant Center) */
/* -------------------------------------------------------------------------- */
const LEGAL = {
  raisonSociale: "BEST MOUSSE", // ex : SARL Siesta Officiel
  formeJuridique: "SARL",
  nomCommercial: "Siesta Officiel",
  matriculeFiscal: "1286466/Y/B/M/000",
  adresse: "Adresse Administrative : 49, Hédi Nouira, Résidence Qods, Ennasr 2, 2001, Tunisie.",
  siege: "Usine Sfax",
  telephone: "+216 99 015 100",
  email: "contact@siestaofficiel.com",
  directeurPublication: "Mohamed Aloulou",
  hebergeur: "OVH tunisie",
};

const sections: { id?: string; title: string; icon: LucideIcon; content: ReactNode }[] = [
  {
    id: "entreprise",
    title: "Présentation de l'entreprise",
    icon: Building2,
    content: (
      <>
        <p>
          Siesta Officiel est une entreprise tunisienne spécialisée dans la commercialisation et la distribution de matelas Super Siesta. Elle accueille ses clients dans ses showrooms et points de vente, ainsi que sur sa boutique en ligne.
        </p>
        <p>
          Son équipe accompagne les clients dans le choix d'un matelas, la commande et le suivi après-vente.
        </p>
        <p>
          Les informations d'identification de l'entreprise sont détaillées dans la rubrique « Éditeur du site ».
        </p>
        <h3 className="pt-2 text-sm font-bold text-foreground">Activité et contacts</h3>
        <dl className="grid sm:grid-cols-2 gap-3">
          {[
            ["Activité", "Commercialisation et distribution de matelas Super Siesta"],
            ["Représentant commercial", "Mohamed Aloulou"],
            ["Gérante administrative", "Emna Kallel"],
            ["Pays", "Tunisie"],
            ["Site internet", "www.siestaofficiel.com"],
            ["Service client", "+216 99 015 100"],
            ["Grand Tunis", "+216 92 187 804"],
          ].map(([label, value]) => (
            <div key={label} className="rounded-xl bg-muted/60 p-3">
              <dt className="text-xs text-muted-foreground">{label}</dt>
              <dd className="mt-1 text-sm font-semibold text-foreground">{value}</dd>
            </div>
          ))}
        </dl>
      </>
    ),
  },
  {
    id: "editeur",
    title: "Éditeur du site et identification légale",
    icon: FileText,
    content: (
      <>
        <p>Le site <a href="https://www.siestaofficiel.com">www.siestaofficiel.com</a> est édité par :</p>
        <dl className="grid sm:grid-cols-2 gap-3">
          {[
            ["Raison sociale", LEGAL.raisonSociale],
            ["Forme juridique", LEGAL.formeJuridique],
            ["Nom commercial", LEGAL.nomCommercial],
            ["Matricule fiscal", LEGAL.matriculeFiscal],
            ["Siège social", LEGAL.siege],
            ["Adresse", LEGAL.adresse],
            ["Téléphone", LEGAL.telephone],
            ["Email", LEGAL.email],
            ["Directeur de publication", LEGAL.directeurPublication],
            ["Hébergeur du site", LEGAL.hebergeur],
          ].map(([label, value]) => (
            <div key={label} className="rounded-xl bg-muted/60 p-3">
              <dt className="text-xs text-muted-foreground">{label}</dt>
              <dd className="mt-1 text-sm font-semibold text-foreground">{value}</dd>
            </div>
          ))}
        </dl>
      </>
    ),
  },
  {
    id: "showrooms",
    title: "Réseau de showrooms et points de vente",
    icon: Store,
    content: (
      <>
        <p>
          Siesta Officiel commercialise les matelas Super Siesta à travers plusieurs showrooms et points de vente officiels situés notamment dans les régions suivantes :
        </p>
        <ul>
          <li>Ariana</li>
          <li>Route de Bizerte – Tunis City (Géant)</li>
          <li>Bizerte</li>
          <li>Ezzahra</li>
          <li>Hammam Lif - Boumhel</li>
          <li>Sfax Usine</li>
        </ul>
        <p>
          Les clients peuvent visiter nos points de vente pour découvrir les différentes gammes de matelas et bénéficier des conseils de notre équipe commerciale.
        </p>
        <p>Les adresses exactes et les horaires d'ouverture peuvent être communiqués par notre service client.</p>
      </>
    ),
  },
  {
    id: "produits",
    title: "Produits et authenticité",
    icon: BadgeCheck,
    content: (
      <>
        <p>
          Les matelas commercialisés par Siesta Officiel sont présentés comme des produits authentiques de la marque Super Siesta.
        </p>
        <p>Chaque achat effectué auprès de notre réseau officiel bénéficie, selon les conditions applicables :</p>
        <ul>
          <li>D'une facture d'achat.</li>
          <li>D'une garantie correspondant au modèle acheté.</li>
          <li>D'un accompagnement commercial avant et après la vente.</li>
          <li>D'une assistance pour le choix du modèle et de ses dimensions.</li>
        </ul>
        <p>La durée et les conditions de garantie varient selon les gammes de matelas.</p>
      </>
    ),
  },
  {
    id: "commandes",
    title: "Commandes sur le site internet",
    icon: ShoppingBag,
    content: (
      <>
        <p>
          Le site www.siestaofficiel.com permet aux clients de consulter les différentes gammes, de sélectionner les dimensions souhaitées et de passer commande en ligne.
        </p>
        <p>
          Après réception d'une commande, notre équipe peut contacter le client pour vérifier les informations utiles à sa préparation et à sa livraison.
        </p>
        <p>Les prix, promotions et disponibilités affichés sont susceptibles d'évoluer. Les éléments de la commande sont confirmés avec le client avant sa préparation.</p>
      </>
    ),
  },
  {
    id: "livraison",
    title: "Livraison gratuite en Tunisie",
    icon: Truck,
    content: (
      <>
        <p>
          La livraison est proposée gratuitement en Tunisie pour les commandes de matelas éligibles à cette offre.
        </p>
        <p>
          L'adresse, les modalités et le délai estimé sont vérifiés avec le client lors de la confirmation de la commande. Ils peuvent dépendre de la destination et des possibilités logistiques.
        </p>
        <p>
          Le client doit fournir une adresse exacte et un numéro de téléphone joignable afin de faciliter la livraison.
        </p>
        <p>Les éventuelles contraintes d'accès au domicile doivent être signalées avant l'expédition.</p>
      </>
    ),
  },
  {
    id: "paiement",
    title: "Modalités de paiement",
    icon: CreditCard,
    content: (
      <>
        <p>Siesta Officiel propose le paiement à la livraison pour les commandes éligibles.</p>
        <p>Le client règle le montant de sa commande au moment de la réception du matelas.</p>
        <h3 className="text-sm font-bold text-foreground pt-2">Commandes de matelas aux dimensions non standards</h3>
        <p>
          Pour toute commande de matelas aux dimensions non standards ou fabriqués sur mesure, un acompte obligatoire de 30 % du montant total de la commande est demandé avant le lancement de sa préparation ou de sa fabrication.
        </p>
        <p>Le versement de cet acompte peut être effectué selon l'une des modalités suivantes :</p>
        <ul>
          <li>
            Par virement bancaire sur le compte de l'entreprise, dont les coordonnées sont communiquées au client lors de la confirmation de la commande.
          </li>
          <li>
            Directement dans l'un de nos showrooms officiels, auprès de notre équipe commerciale, avec remise d'un justificatif de paiement.
          </li>
        </ul>
        <p>La commande est définitivement confirmée après réception et vérification du paiement de l'acompte.</p>
        <p>Le solde restant de 70 % est payable à la livraison du matelas, sauf accord contraire convenu avec le client.</p>
        <p>
          Toute demande de modification ou d'annulation d'une commande sur mesure après le lancement de sa fabrication sera examinée conformément aux conditions générales de vente et à la législation tunisienne applicable.
        </p>
        <p>
          Pour toute information complémentaire, notre service client est disponible au{" "}
          <a href="tel:+21699015100">+216 99 015 100</a>.
        </p>
      </>
    ),
  },
  {
    id: "retours",
    title: "Réception, retour et reprise des matelas",
    icon: PackageCheck,
    content: (
      <>
        <p>
          À la livraison, vérifiez la référence, les dimensions et l'état apparent du matelas. En cas d'anomalie, signalez-la au livreur et contactez notre service client dès que possible.
        </p>
        <p>Pour toute demande de retour ou de reprise, contactez le service client avant d'organiser le renvoi du produit. L'équipe vous indiquera la démarche applicable à votre situation.</p>
        <p>
          Pour des raisons d'hygiène et de protection du produit, il est recommandé de conserver le matelas dans son emballage d'origine, fermé, propre et intact, jusqu'à la confirmation de son acceptation.
        </p>
        <h3 className="text-sm font-bold text-foreground pt-2">Conditions de reprise</h3>
        <ul>
          <li>Le matelas doit être conservé dans son état d'origine lorsqu'une reprise est demandée avant utilisation.</li>
          <li>L'emballage d'origine doit être préservé autant que possible.</li>
          <li>Le produit ne doit présenter aucune détérioration, tache ou trace d'utilisation.</li>
          <li>Toute demande doit être communiquée au service client avant l'organisation d'une récupération.</li>
          <li>Les éventuels frais de retour sont communiqués au client selon le motif de la demande et les dispositions légales applicables.</li>
        </ul>
        <p>
          Ces indications ne limitent pas les droits dont le consommateur bénéficie en vertu de la législation applicable, notamment en cas de produit défectueux ou non conforme.
        </p>
      </>
    ),
  },
  {
    id: "garantie",
    title: "Garantie et service après-vente",
    icon: ShieldCheck,
    content: (
      <>
        <p>Les matelas Super Siesta sont proposés avec des garanties dont la durée dépend du modèle acheté.</p>
        <p>
          Pour bénéficier du service après-vente, le client est invité à conserver sa facture d'achat et les documents de garantie remis avec le produit.
        </p>
        <p>
          La prise en charge est examinée au regard des conditions de garantie remises avec le produit et des dispositions légales applicables.
        </p>
      </>
    ),
  },
  {
    id: "confidentialite",
    title: "Confidentialité et données personnelles",
    icon: LockKeyhole,
    content: (
      <>
        <p>
          Les informations personnelles collectées lors d'une commande ou d'une demande de renseignements sont utilisées pour le traitement des commandes, la livraison, la facturation et la relation client.
        </p>
        <p>
          Siesta Officiel s'engage à traiter ces informations conformément à la législation tunisienne applicable à la protection des données personnelles, notamment la loi organique n° 2004-63 du 27 juillet 2004.
        </p>
        <p>
          Seules les informations utiles au traitement de la demande sont communiquées aux personnes et prestataires intervenant dans la commande ou le service concerné.
        </p>
        <p>
          Pour toute question relative à vos données personnelles, contactez-nous par téléphone au{" "}
          <a href="tel:+21699015100">+216 99 015 100</a> ou par email à{" "}
          <a href={`mailto:${LEGAL.email}`}>{LEGAL.email}</a>.
        </p>
      </>
    ),
  },
  {
    title: "Propriété intellectuelle",
    icon: Copyright,
    content: (
      <>
        <p>
          Les textes, photographies, éléments graphiques et contenus publiés sur le site www.siestaofficiel.com sont protégés par les règles applicables en matière de propriété intellectuelle.
        </p>
        <p>
          Les marques et logos Super Siesta et Siesta Best appartiennent à leurs titulaires respectifs et sont utilisés dans le cadre des activités commerciales autorisées.
        </p>
        <p>Toute reproduction, adaptation ou réutilisation sans autorisation préalable est interdite, sauf exception prévue par la loi ou accord du titulaire des droits.</p>
      </>
    ),
  },
  {
    title: "Responsabilité",
    icon: Scale,
    content: (
      <>
        <p>
          Siesta Officiel s'efforce de fournir des informations exactes et actualisées concernant les produits, leurs caractéristiques, leurs prix et leur disponibilité.
        </p>
        <p>Les photographies des produits sont présentées à titre illustratif. Les caractéristiques contractuelles sont celles confirmées lors de la commande.</p>
        <p>L'entreprise ne saurait exclure les responsabilités qui lui incombent en vertu de la législation applicable.</p>
      </>
    ),
  },
  {
    id: "contact",
    title: "Contact et réclamations",
    icon: Headset,
    content: (
      <>
        <p>
          Pour toute question concernant une commande, une livraison, une garantie ou une demande de retour, notre service client est à votre disposition.
        </p>
        <div className="space-y-3 rounded-2xl border border-primary/10 bg-primary/5 p-5">
          <p className="font-bold text-foreground">Siesta Officiel – Super Siesta</p>
          <p className="flex items-center gap-2">
            <Phone className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
            <a href="tel:+21699015100">+216 99 015 100</a>
          </p>
          <p className="flex items-center gap-2">
            <Phone className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
            Grand Tunis : <a href="tel:+21692187804">+216 92 187 804</a>
          </p>
          <p className="flex items-center gap-2">
            <Mail className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
            <a href={`mailto:${LEGAL.email}`}>{LEGAL.email}</a>
          </p>
          <p className="flex items-center gap-2">
            <ArrowUpRight className="h-4 w-4 shrink-0 text-primary" aria-hidden="true" />
            <a href="https://www.siestaofficiel.com" target="_blank" rel="noreferrer" aria-label="Site Super Siesta (s'ouvre dans un nouvel onglet)">
              www.siestaofficiel.com
            </a>
          </p>
        </div>
        <p className="font-medium text-foreground">
          Siesta Officiel – Achetez auprès de votre réseau officiel, en toute confiance.
        </p>
      </>
    ),
  },
  {
    id: "conditions",
    title: "Conditions de commande et de vente",
    icon: ShoppingBag,
    content: (
      <>
        <p>
          Le site permet de consulter les produits et de transmettre une commande. Notre équipe vérifie avec le client les éléments de la commande, dont le prix, les disponibilités et les modalités de livraison, avant sa préparation.
        </p>
        <p>
          Le client doit fournir une adresse exacte et un numéro de téléphone joignable afin de permettre la confirmation et la livraison de sa commande.
        </p>
        <p>
          Le paiement à la livraison est proposé pour les commandes éligibles. Pour les matelas sur mesure ou aux dimensions non standards, un acompte de 30 % est demandé avant le lancement de la préparation ou de la fabrication. Le solde de 70 % est payable à la livraison, sauf accord contraire.
        </p>
        <p>
          Les demandes de modification ou d'annulation d'une commande sur mesure après le début de sa fabrication sont examinées conformément aux conditions applicables et à la législation tunisienne.
        </p>
        <p>
          À la réception, le client est invité à vérifier le produit et son emballage. Toute demande de retour ou de reprise doit être adressée au service client. Ces indications ne limitent pas les droits du consommateur prévus par la législation applicable.
        </p>
        <p>
          La durée et les conditions de garantie dépendent du modèle acheté. La facture et les documents de garantie doivent être conservés pour toute demande de service après-vente.
        </p>
      </>
    ),
  },
  {
    id: "securite",
    title: "Sécurité des échanges",
    icon: ShieldCheck,
    content: (
      <>
        <p>
          Les informations transmises sur le site sont destinées aux opérations nécessaires au traitement des commandes et aux échanges avec le client.
        </p>
        <p>
          L'accès à ces informations est limité aux personnes et prestataires qui en ont besoin pour assurer le service demandé. Aucun échange en ligne ne pouvant être garanti comme totalement exempt de risque, ne transmettez pas de mot de passe ni d'information confidentielle qui ne serait pas nécessaire à votre demande.
        </p>
        <p>
          Pour toute question sur l'utilisation de vos informations, contactez-nous au{" "}
          <a href="tel:+21699015100">+216 99 015 100</a>.
        </p>
      </>
    ),
  },
  {
    id: "cookies",
    title: "Cookies",
    icon: LockKeyhole,
    content: (
      <>
        <p>
          Le site utilise le stockage du navigateur pour ses fonctions essentielles, notamment mémoriser la langue choisie et conserver le panier.
        </p>
        <p>
          Des outils tiers, notamment Google Tag Manager et Meta Pixel, peuvent également être utilisés pour mesurer l'audience et les interactions avec nos campagnes. Ils peuvent déposer ou lire des cookies et utiliser des technologies similaires.
        </p>
        <p>
          Vous pouvez supprimer ou bloquer les cookies et données de site depuis les paramètres de votre navigateur. Le blocage du stockage nécessaire peut empêcher le panier ou la mémorisation de la langue de fonctionner correctement.
        </p>
        <p>
          Pour en savoir plus sur les traitements des services tiers, consultez leurs politiques de confidentialité et leurs paramètres de confidentialité.
        </p>
      </>
    ),
  },
];

export default function MentionsLegales() {
  return (
    <main>
      <section className="relative overflow-hidden bg-accent py-16 md:py-24">
        <div className="absolute -right-20 -top-24 h-72 w-72 rounded-full bg-primary/10 blur-3xl" />
        <div className="relative mx-auto max-w-7xl px-4">
          <div className="max-w-3xl">
            <span className="inline-flex items-center gap-2 rounded-full border border-primary/10 bg-background/70 px-4 py-2 text-xs font-bold uppercase tracking-[0.2em] text-primary">
              <ShieldCheck className="h-4 w-4" aria-hidden="true" />
              Informations légales
            </span>
            <h1 className="mt-6 text-4xl font-black tracking-tight md:text-6xl">Mentions légales</h1>
            <p className="mt-5 max-w-2xl text-base leading-relaxed text-muted-foreground md:text-lg">
              Retrouvez les informations relatives à Siesta Officiel, à nos produits et aux conditions de nos services.
            </p>
          </div>
        </div>
      </section>

      {/* items-start : indispensable pour que le sticky fonctionne dans une grille */}
      <div className="mx-auto grid max-w-7xl grid-cols-1 items-start gap-8 px-4 py-10 sm:py-14 lg:grid-cols-[280px_minmax(0,1fr)] lg:gap-10">
        {/* Sommaire fixe : reste visible pendant le défilement, défile en interne s'il est trop long */}
        <aside className="h-fit rounded-3xl border border-border/70 bg-card p-5 shadow-sm lg:sticky lg:top-28 lg:flex lg:max-h-[calc(100vh-8rem)] lg:flex-col">
          <div className="mb-4 shrink-0">
            <p className="text-[11px] font-bold uppercase tracking-[0.18em] text-primary">Navigation</p>
            <h2 className="mt-1 text-lg font-bold tracking-tight">Dans cette page</h2>
          </div>
          <nav
            aria-label="Sommaire des mentions légales"
            className="min-h-0 lg:flex-1 lg:overflow-y-auto"
          >
            <ol className="space-y-1 pr-1">
              {sections.map((section, index) => (
                <li key={section.title}>
                  <a
                    href={`#${section.id || `mention-${index + 1}`}`}
                    className="group flex items-start gap-3 rounded-xl px-2.5 py-2.5 text-sm leading-5 text-muted-foreground transition-colors hover:bg-accent hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                  >
                    <span className="mt-0.5 text-[11px] font-bold tabular-nums text-primary/70 group-hover:text-primary">
                      {String(index + 1).padStart(2, "0")}
                    </span>
                    <span>{section.title}</span>
                  </a>
                </li>
              ))}
            </ol>
          </nav>
        </aside>

        <div className="min-w-0 space-y-5">
          {sections.map(({ id, title, icon: Icon, content }, index) => (
            <section
              key={title}
              id={id || `mention-${index + 1}`}
              aria-labelledby={`${id || `mention-${index + 1}`}-title`}
              className="scroll-mt-28 rounded-3xl border border-border/70 bg-card p-5 shadow-sm transition-shadow duration-300 hover:shadow-md sm:p-7 md:p-8"
            >
              <div className="mb-5 flex items-start gap-4 border-b border-border/70 pb-5 sm:mb-6 sm:pb-6">
                <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-primary ring-1 ring-inset ring-primary/10">
                  <Icon className="h-5 w-5" aria-hidden="true" />
                </span>
                <div>
                  <p className="text-[11px] font-bold uppercase tracking-[0.18em] text-primary">
                    Rubrique {String(index + 1).padStart(2, "0")}
                  </p>
                  <h2
                    id={`${id || `mention-${index + 1}`}-title`}
                    className="mt-1 text-xl font-bold tracking-tight sm:text-2xl"
                  >
                    {title}
                  </h2>
                </div>
              </div>
              <div className="space-y-4 text-[0.9375rem] leading-7 text-muted-foreground [&_a]:font-semibold [&_a]:text-primary [&_a]:underline-offset-4 hover:[&_a]:underline [&_dd]:break-words [&_h3]:text-foreground [&_li]:pl-1 [&_ul]:list-disc [&_ul]:space-y-2 [&_ul]:pl-5">
                {content}
              </div>
            </section>
          ))}
          <div className="flex items-start gap-3 rounded-2xl border border-primary/10 bg-primary/5 p-5 text-sm leading-6 text-muted-foreground">
            <Headset className="mt-0.5 h-5 w-5 shrink-0 text-primary" aria-hidden="true" />
            <p>
              Une question sur votre commande ?{" "}
              <a
                className="font-semibold text-primary underline-offset-4 hover:underline"
                href="tel:+21699015100"
              >
                Contactez notre service client au +216 99 015 100
              </a>
              . Les modalités propres à votre achat vous sont confirmées par notre équipe.
            </p>
          </div>
        </div>
      </div>
    </main>
  );
}