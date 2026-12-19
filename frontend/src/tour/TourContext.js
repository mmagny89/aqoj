import { createContext, useContext } from 'react'

/**
 * Visite guidée en cours : `{ tour, index }` ou `null`. `start(id)` ouvre la page
 * de la visite si besoin ; `stop()` la ferme. Valeur par défaut inerte : un
 * composant rendu hors `TourProvider` (tests, visiteur) ne fait rien.
 */
export const TourContext = createContext({ active: null, seen: [], isSnoozed: () => false, start: () => {}, stop: () => {}, go: () => {}, markSeen: () => {}, dismissAll: () => {}, snooze: () => {} })

export function useTour() {
  return useContext(TourContext)
}
