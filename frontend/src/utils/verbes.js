// Les 13 verbes d'action et les 8 familles grand public, en langage courant.
// Source : docs/specifications/taxonomie-correspondance.md ; les clés sont celles de l'API
// (`actionVerbs`, `audienceFamilies`, paramètres `verbs=` et `families=`).

export const VERBS = {
  ouvriers:    'placer ses ouvriers',
  paquet:      'construire son paquet',
  moteur:      'construire un moteur',
  territoires: 'se disputer des territoires',
  cartes:      'jouer ses cartes',
  encheres:    'enchérir et négocier',
  tuiles:      'poser des tuiles',
  deplacement: 'déplacer ses pions',
  ressources:  'gérer ses ressources',
  chance:      'lancer les dés et tenter sa chance',
  bluff:       'bluffer et déduire',
  equipe:      'jouer ensemble',
  adresse:     'adresse, mémoire et rapidité',
}

export const FAMILIES = {
  enfants:   'Enfants',
  cooperatif: 'Coopératif',
  duo:       'Duo',
  enquete:   'Enquête',
  ambiance:  'Ambiance',
  rapide:    'Rapide',
  familial:  'Familial',
  strategie: 'Stratégie',
}

/** Attributs d'un jeu, affichés en étiquettes sur la fiche (clés de l'API : `isSolo`, `isCampaign`). */
export const ATTRIBUTES = {
  isSolo:     'Jouable en solo',
  isCampaign: 'Campagne',
}

/** Libellés des attributs vrais pour ce jeu, dans l'ordre fixe d'`ATTRIBUTES`. */
export const attributeLabels = (game) => Object.keys(ATTRIBUTES).filter(k => game?.[k] === true).map(k => ATTRIBUTES[k])

/** Nombre de goûts qu'un membre peut déclarer (règle de l'API). */
export const TASTES_MAX = 6

export const isVerb = (key) => key in VERBS
export const isFamily = (key) => key in FAMILIES

const upperFirst = (text) => text.charAt(0).toUpperCase() + text.slice(1)

/** Libellé courant d'un verbe, d'une famille ou, à défaut, la clé brute. */
export function taxonomyLabel(key) {
  return FAMILIES[key] ?? (VERBS[key] ? upperFirst(VERBS[key]) : key)
}

export const familyLabel = (key) => FAMILIES[key] ?? key
export const verbLabel = (key) => (VERBS[key] ? upperFirst(VERBS[key]) : key)

/** Sépare une liste de clés mélangées en familles et verbes (clés inconnues ignorées). */
export function splitKeys(keys = []) {
  return {
    families: keys.filter(isFamily),
    verbs: keys.filter(isVerb),
  }
}
