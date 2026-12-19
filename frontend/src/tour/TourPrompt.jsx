import { useEffect, useState } from 'react'
import { useLocation } from 'react-router-dom'
import { useTour } from './TourContext.js'
import { tourForPath } from './tours.js'

const DELAY_MS = 1800

/**
 * Proposition discrète de la visite d'une page, la première fois qu'on y vient :
 * un petit encart en bas, après un court délai, qui ne bloque rien. « Non
 * merci » vaut visites toutes faites (rien n'est plus proposé) ; « Plus tard »
 * repousse la proposition de 24 h.
 */
export function TourPrompt() {
  const { pathname } = useLocation()
  const { active, seen, isSnoozed: isTourSnoozed, start, dismissAll, snooze } = useTour()
  const tour = tourForPath(pathname)
  const [shownFor, setShownFor] = useState(null)

  const isSnoozed = Boolean(tour) && isTourSnoozed(tour.id)

  useEffect(() => {
    if (!tour || seen.includes(tour.id) || isSnoozed) return undefined
    const timer = window.setTimeout(() => setShownFor(tour.id), DELAY_MS)

    return () => window.clearTimeout(timer)
  }, [tour, seen, isSnoozed])

  if (!tour || active || shownFor !== tour.id || seen.includes(tour.id) || isSnoozed) return null

  return (
    <section aria-labelledby="visite-proposee" className="panel fixed right-4 bottom-20 z-50 flex w-[min(22rem,calc(100vw-2rem))] flex-col gap-2 bg-snow p-4 lg:bottom-4">
      <h2 id="visite-proposee" className="text-xl">Nouveau ici&nbsp;?</h2>
      <p className="m-0 text-sm text-stone-700">{`Faites la visite guidée de « ${tour.title} » : moins d’une minute, et vous saurez tout ce qu’on peut y faire.`}</p>
      <div className="flex flex-wrap gap-2">
        <button type="button" className="btn btn-primary" onClick={() => start(tour.id)}>Lancer la visite</button>
        <button type="button" className="btn btn-secondary" onClick={() => snooze(tour.id)}>Plus tard</button>
        <button type="button" className="btn min-h-11 px-2 text-sm underline" onClick={() => dismissAll()}>Non merci</button>
      </div>
    </section>
  )
}
