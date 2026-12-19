import { lazy } from 'react'

const RELOAD_KEY = 'aqoj_rechargement_module'

/* `lazy` pour une page chargée à la visite. Après un déploiement, un onglet resté ouvert redemande un fichier dont le nom a
   changé : l'import échoue ; on recharge alors la page une fois (le drapeau évite une boucle) pour repartir sur les
   fichiers à jour. `pick` choisit l'export nommé quand le module n'a pas d'export par défaut. */
export function lazyPage(load, pick) {
  return lazy(() =>
    load()
      .then(module => {
        sessionStorage.removeItem(RELOAD_KEY)
        return pick ? { default: module[pick] } : module
      })
      .catch(error => {
        if (!sessionStorage.getItem(RELOAD_KEY)) {
          sessionStorage.setItem(RELOAD_KEY, '1')
          window.location.reload()
          // Le rechargement est lancé : on n'affiche rien d'ici là.
          return new Promise(() => {})
        }
        throw error
      }),
  )
}
