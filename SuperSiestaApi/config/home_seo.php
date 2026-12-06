<?php

return [
    'delivery_claim_confirmed' => false,
    'medico_product_slug' => 'ortho-medical',
    'mattress_product_slugs' => [
        'Matelas-top-relax-matelas-viscoélastique',
        'Matelas-relax',
        'Matelas-Tendresse+',
        'ortho-medical',
        'Matelas-Venise+',
        'Matelas-Soft+',
        'Matelas-Relax-Pillow',
        'Matelas-tendresse-pillow',
        'Matelas-Médico-pillow',
        'Matelas-Venise-pillow',
    ],
    'guide_range_names' => ['Soft+', 'Venise+', 'Medico+', 'Relax+', 'Tendresse+'],
    'faq_range_names' => ['Soft+', 'Venise+', 'Medico+'],
    'meta' => [
        'title' => 'Matelas en Tunisie | Super Siesta Officiel',
        'description' => 'Découvrez les matelas orthopédiques, ortho-médicaux et ergonomiques Super Siesta en Tunisie. Consultez nos prix.:delivery_meta',
    ],
    'blocks' => [
        'presentation' => [
            'title' => 'Matelas en Tunisie – Super Siesta Officiel',
            'body' => 'Découvrez Super Siesta, votre spécialiste de la literie et du matelas en Tunisie. Retrouvez sur Siesta Officiel une sélection de matelas orthopédiques, ortho-médicaux et ergonomiques, conçus pour répondre à vos besoins de confort et de soutien. Choisissez votre matelas Siesta en Tunisie parmi nos différentes gammes et profitez de garanties longue durée:delivery_presentation.',
            'cta_label' => 'Découvrir nos matelas',
            'cta_url' => '/boutique',
        ],
        'guide' => [
            'title' => 'Comment choisir le meilleur matelas orthopédique en Tunisie ?',
            'body' => 'Choisir le meilleur matelas orthopédique dépend de votre morphologie, de votre poids, de votre position de sommeil et de vos préférences de fermeté. Super Siesta propose différentes technologies, des ressorts Bonnell aux ressorts ensachés.:featured_range_sentence',
            'cta_label' => 'Comparer nos gammes',
            'cta_url' => '/boutique',
        ],
        'prices' => [
            'title' => 'Matelas orthopédique : prix et offres en Tunisie',
            'body' => 'Vous recherchez un matelas orthopédique à un prix adapté à votre budget ? Super Siesta Officiel propose des modèles associant confort et durabilité. Le prix varie selon les dimensions, la technologie, l’épaisseur et les matériaux utilisés. Retrouvez nos modèles pour une ou deux personnes ainsi que nos dimensions non standard. Consultez les prix et promotions en ligne:delivery_prices.',
            'cta_label' => 'Voir les prix des matelas',
            'cta_url' => '/boutique',
        ],
        'medico' => [
            'title' => 'Matelas orthopédique médical : confort et soutien',
            'body' => 'Découvrez la gamme ortho-médicale :medico_name de Super Siesta. :medico_warranty_sentence Consultez sa fiche produit pour le détail des caractéristiques techniques et des conditions de garantie. L’appellation ortho-médicale ne constitue pas une certification de dispositif médical.',
            'cta_label' => 'Découvrir Medico+',
            'cta_url' => ':product_url',
        ],
        'brand' => [
            'title' => 'Super Siesta Tunisie – Votre spécialiste du matelas et de la literie',
            'body' => 'Super Siesta propose des matelas adaptés aux différents besoins de confort et de sommeil en Tunisie. À travers ses gammes orthopédiques, ortho-médicales et ergonomiques, la marque propose des solutions de literie pour toute la famille. Sur Super Siesta Officiel, retrouvez nos collections, nos oreillers, nos nouveautés et nos offres promotionnelles. Commandez en ligne ou découvrez nos produits en showroom.',
            'cta_label' => 'En savoir plus',
            'cta_url' => '/a-propos',
        ],
        'showrooms' => [
            'title' => 'Vente de matelas à Tunis et partout en Tunisie',
            'body' => ':showrooms_intro Achetez également votre matelas en ligne sur Siesta Officiel:delivery_showrooms.',
            'cta_label' => 'Trouver un showroom',
            'cta_url' => '/showrooms',
        ],
        'faq_title' => 'Questions fréquentes sur les matelas Super Siesta',
    ],
    'faq' => [
        [
            'question' => 'Quel est le meilleur matelas orthopédique en Tunisie ?',
            'answer' => 'Celui qui correspond à votre morphologie, votre poids et vos besoins de soutien.:faq_range_sentence',
        ],
        [
            'question' => 'Quel est le prix d’un matelas orthopédique en Tunisie ?',
            'answer' => 'Le prix dépend des dimensions, des ressorts, de l’épaisseur et des matériaux. Consultez notre catalogue pour connaître les tarifs et promotions.',
        ],
        [
            'question' => 'Quelle différence entre matelas orthopédique et ortho-médical ?',
            'answer' => 'Un matelas orthopédique privilégie le soutien du corps. :medico_name associe une structure de soutien à différentes couches de confort. Ces appellations ne signifient pas nécessairement qu’il s’agit de dispositifs médicaux.',
            'requires' => [':medico_name'],
        ],
        [
            'question' => 'Où acheter un matelas Super Siesta en Tunisie ?',
            'answer' => 'Sur siestaofficiel.com:showrooms_faq.',
        ],
        [
            'question' => 'Quel est le site officiel de Super Siesta ?',
            'answer' => 'Retrouvez nos gammes, prix et promotions sur www.siestaofficiel.com.',
        ],
        [
            'question' => 'Super Siesta propose-t-elle la livraison gratuite ?',
            'answer' => 'Oui, la livraison des matelas est gratuite partout en Tunisie.',
            'requires' => [':delivery_faq'],
        ],
    ],
];
