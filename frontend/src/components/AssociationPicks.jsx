import { useEffect, useState } from 'react'
import { getReceivedRecommendations } from '../api'
import GameCard from './GameCard'

/* F23 : « L'asso vous conseille ». Chaque carte porte la signature de l'animateur et son mot ; sans mot ni bouton, la carte
   suffit. Rien ne s'affiche tant que la liste est vide ou en échec. */
export default function AssociationPicks({ items, feedback }) {
  if (items.length === 0) return null

  return (
    <section aria-labelledby="titre-asso" className="flex flex-col gap-3">
      <h2 id="titre-asso" className="text-2xl sm:text-3xl">L’asso vous conseille</h2>
      <ul aria-label="L’asso vous conseille" className="m-0 flex list-none snap-x snap-mandatory gap-5 overflow-x-auto px-1 pb-4 pt-1" style={{ scrollbarWidth: 'thin' }}>
        {items.map(item => (
          <li key={item.id} className="flex w-56 shrink-0 snap-start flex-col gap-2 sm:w-60">
            <GameCard game={item.game} verdict={feedback?.verdictOf(item.game.id, null)} onFeedback={feedback?.send} />
            <p className="m-0 text-sm font-bold">Conseillé par {item.authorName}</p>
          </li>
        ))}
      </ul>
    </section>
  )
}

/* Chargement des recommandations reçues : liste vide en cas d'échec (la rangée est facultative). */
export function useAssociationPicks(enabled) {
  const [items, setItems] = useState([])

  useEffect(() => {
    if (!enabled) return
    getReceivedRecommendations().then(setItems).catch(() => setItems([]))
  }, [enabled])

  const remove = (id) => setItems(prev => prev.filter(item => item.id !== id))

  return [items, remove]
}
