/**
 * Visites guidées : une par page principale. Chaque étape désigne son élément
 * par un sélecteur (attribut `data-tour` ou repère d'accessibilité déjà là) ;
 * sans élément — page encore vide, liste sans jeu —, l'étape s'affiche au
 * centre et reste lisible seule. Les textes ne citent aucun chiffre de règle.
 *
 * `path` : page où la visite démarre (`null` : elle ne se lance que depuis la
 * page elle-même) ; `paths` : préfixes d'adresse où elle est proposée (le plus
 * long l'emporte) ; `exact` : l'adresse elle-même seulement.
 */
const MENU = { target: 'nav[aria-label="Navigation principale"]', title: 'Le menu', text: 'Les pages du site sont ici : recommandations, exploration du catalogue, votre ludothèque, vos parties et votre compte. Le menu se replie en icônes sur grand écran.' }
const SEARCH = { target: '[role="search"]', title: 'La recherche', text: 'Depuis n’importe quelle page : tapez le nom d’un jeu pour ouvrir sa fiche.' }

export const TOURS = [
  {
    id: 'accueil',
    title: 'L’accueil',
    path: '/',
    paths: ['/'],
    exact: true,
    summary: 'Des idées de jeux et les raccourcis du site.',
    steps: [
      { target: null, title: 'Bienvenue', text: 'À quoi on joue ? aide les adhérents d’Envie de Jouer à choisir un jeu de société selon la table, le temps et les goûts. Cette visite fait le tour de l’accueil ; chaque page a la sienne, à retrouver dans « Aide ».' },
      { target: '[aria-label="Raccourcis"]', title: 'Les raccourcis', text: 'Les pages dont vous vous servez le plus : recommandations, ludothèque, exploration, parties, scanner.' },
      { target: '[role="tablist"]', title: 'Des idées par thème', text: 'Des suggestions rangées en onglets : ce qu’il y a dans votre ludothèque, ce que jouent les autres membres de l’association, ou des nouveautés à découvrir.' },
      SEARCH,
      MENU,
    ],
  },
  {
    id: 'recommander',
    title: 'À quoi on joue ?',
    path: '/recommander',
    paths: ['/recommander'],
    summary: 'Les jeux qui conviennent à votre table.',
    steps: [
      { target: '[role="tablist"][aria-label="Où chercher"]', title: 'Où chercher', text: 'Votre ludothèque, celle de l’association, ou tout le catalogue. Chaque onglet affiche son nombre de jeux.' },
      { target: '[data-tour="reco-scenarios"]', title: 'Un scénario en un clic', text: 'Une soirée à deux, des enfants, une partie rapide… Un scénario règle les filtres pour vous. Vous pouvez aussi ne garder que les jeux déjà joués ou jamais joués.' },
      { target: 'main aside', title: 'Les filtres', text: 'Nombre de joueurs, durée, difficulté, mode coopératif ou non, âge, genres et univers. La liste se met à jour toute seule, et vos réglages restent dans l’adresse de la page.' },
      { target: 'main button[aria-haspopup="dialog"]', title: 'On joue à plusieurs ?', text: 'Ajoutez les personnes présentes : leurs goûts comptent avec les vôtres. Rien n’est enregistré.' },
      { target: null, title: 'Une proposition ne vous plaît pas ?', text: 'Sur chaque jeu, vous pouvez dire que vous n’êtes pas intéressé ou que vous y avez déjà joué : la liste s’affine avec vos retours.' },
    ],
  },
  {
    id: 'explorer',
    title: 'Explorer',
    path: '/rechercher',
    paths: ['/rechercher'],
    summary: 'Parcourir et filtrer tout le catalogue.',
    steps: [
      { target: '[role="search"]', title: 'Chercher un jeu', text: 'Par nom, sur tout le catalogue. Les résultats arrivent pendant que vous tapez.' },
      { target: '#f-univers', title: 'Des filtres pour affiner', text: 'Univers, mécaniques, nombre de joueurs, durée… Combinez-les pour trouver le jeu qui manque à la soirée.' },
      { target: '[role="tablist"][aria-label="Type de résultats"]', title: 'Jeux ou extensions', text: 'Basculez entre les jeux de base et leurs extensions.' },
      { target: '[aria-label="Résultats"]', title: 'Les résultats', text: 'Cliquez sur un jeu pour ouvrir sa fiche : description, règles en vidéo, avis, où l’acheter.' },
    ],
  },
  {
    id: 'ludotheque',
    title: 'Ma ludothèque',
    path: '/ludotheque',
    paths: ['/ludotheque'],
    summary: 'Les jeux que vous possédez, et comment les importer.',
    steps: [
      { target: '[role="toolbar"][aria-label="Actions sur la ludothèque"]', title: 'Alimenter la ludothèque', text: 'Synchronisez votre collection BoardGameGeek, ou importez l’export CSV de MyLudo. Sans compte sur l’un ni l’autre, vous pouvez la construire à la main.' },
      { target: '[role="tablist"][aria-label="Jeux joués ou non"]', title: 'Joués ou non', text: 'Séparez ce que vous avez déjà joué de ce qui attend sur l’étagère.' },
      { target: '[role="group"][aria-label="Type de fiches"]', title: 'Jeux et extensions', text: 'Les extensions se montrent à part, pour ne pas noyer les jeux de base.' },
      { target: null, title: 'Au service des recommandations', text: 'Ce que vous possédez et ce que vous aimez servent à classer les propositions de « À quoi on joue ? ».' },
    ],
  },
  {
    id: 'construire',
    title: 'Construire ma ludothèque',
    path: '/ludotheque/construire',
    paths: ['/ludotheque/construire'],
    summary: 'Cocher ses jeux quand on n’a pas de compte BGG.',
    steps: [
      { target: '[aria-labelledby="titre-recherche"]', title: 'Chercher un jeu', text: 'Tapez son nom, puis ajoutez-le à votre ludothèque en un clic.' },
      { target: '[aria-labelledby="titre-grille"]', title: 'Des jeux à cocher', text: 'Une sélection de jeux courants : cochez ceux que vous avez chez vous, et la ludothèque se remplit sans rien saisir.' },
      { target: null, title: 'Vous pourrez y revenir', text: 'Rien n’est définitif : ajoutez ou retirez des jeux quand vous voulez, depuis « Ma ludothèque ».' },
    ],
  },
  {
    id: 'scanner',
    title: 'Scanner une boîte',
    path: '/scanner',
    paths: ['/scanner'],
    summary: 'Ouvrir la fiche d’un jeu grâce à son code-barres.',
    steps: [
      { target: null, title: 'Le code-barres', text: 'Présentez le code-barres de la boîte devant la caméra : la fiche du jeu s’ouvre. L’image ne quitte pas votre appareil.' },
      { target: null, title: 'Boîte inconnue ?', text: 'Si le code n’est pas encore connu, vous pouvez chercher le jeu par son nom : le code lui sera associé pour la prochaine fois.' },
    ],
  },
  {
    id: 'fiche',
    title: 'La fiche d’un jeu',
    path: null,
    paths: ['/games'],
    summary: 'Tout savoir sur un jeu et noter ce que vous en pensez. Se lance depuis une fiche.',
    steps: [
      { target: 'h1', title: 'Le jeu', text: 'Son nom, son image et ses informations principales : joueurs, durée, âge, difficulté.' },
      { target: '[role="toolbar"][aria-label="Actions sur ce jeu"]', title: 'Vos actions', text: 'Dites que vous le possédez, notez-le, marquez une envie, ou enregistrez une partie. Ces retours affinent vos recommandations.' },
      { target: '[aria-labelledby="titre-achat"]', title: 'Où l’acheter', text: 'Des liens vers des boutiques pour trouver le jeu.' },
      { target: null, title: 'Plus bas', text: 'La fiche technique, les extensions et les jeux proches se déplient en bas de page.' },
    ],
  },
  {
    id: 'parties',
    title: 'Mes parties',
    path: '/parties',
    paths: ['/parties'],
    summary: 'Le journal de ce que vous avez joué.',
    steps: [
      { target: '[role="toolbar"][aria-label="Actions sur les parties"]', title: 'Ajouter des parties', text: 'Enregistrez une partie à la main, avec votre avis, ou importez le CSV des parties exporté de MyLudo : rejouer un fichier n’ajoute aucun doublon.' },
      { target: '[aria-label="Filtres"]', title: 'Retrouver une partie', text: 'Cherchez par jeu, filtrez par nombre de joueurs, année, origine ou avis.' },
      { target: null, title: 'Pour mieux recommander', text: 'Vos parties disent à quoi vous avez joué : elles servent à ne pas vous reproposer ce que vous connaissez, et à repérer vos goûts.' },
    ],
  },
  {
    id: 'a-emmener',
    title: 'À emmener',
    path: '/a-emmener',
    paths: ['/a-emmener'],
    summary: 'Les jeux de votre ludothèque que d’autres veulent jouer.',
    steps: [
      { target: '[aria-label="Jeux à emmener"]', title: 'Des envies à satisfaire', text: 'Les jeux de votre ludothèque que d’autres membres aimeraient jouer. Pratique pour savoir quoi glisser dans le sac avant une soirée.' },
      { target: null, title: 'Vos envies aussi', text: 'Les membres n’apparaissent ici que s’ils acceptent de montrer leurs envies : vous réglez la vôtre dans « Mon compte ».' },
    ],
  },
  {
    id: 'compte',
    title: 'Mon compte',
    path: '/compte',
    paths: ['/compte'],
    summary: 'Votre profil, vos goûts, vos données.',
    steps: [
      { target: 'nav[aria-label="Mon compte"]', title: 'Les rubriques', text: 'Profil, goûts, compte BoardGameGeek, numéro d’adhérent, mot de passe : tout se règle depuis ce menu.' },
      { target: '#titre-gouts-compte', title: 'Vos goûts', text: 'Les styles de jeu que vous aimez : ils servent de profil, même sans collection BGG.' },
      { target: '#titre-export', title: 'Vos données', text: 'Vous pouvez les récupérer à tout moment, ou supprimer votre compte.' },
    ],
  },
]

/** Visite proposée sur une adresse : le préfixe le plus long l'emporte, `exact` n'accepte que l'adresse elle-même. */
export function tourForPath(pathname) {
  let best = null
  let bestLength = -1
  for (const tour of TOURS) {
    for (const prefix of tour.paths) {
      const matches = tour.exact ? pathname === prefix : pathname === prefix || pathname.startsWith(`${prefix}/`)
      if (matches && prefix.length > bestLength) {
        best = tour
        bestLength = prefix.length
      }
    }
  }

  return best
}

export function tourById(id) {
  return TOURS.find((tour) => tour.id === id) ?? null
}
