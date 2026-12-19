import { useCallback, useMemo, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { TourContext } from './TourContext.js'
import { TOURS, tourById, tourForPath } from './tours.js'

const STORAGE_KEY = 'aqoj_visites_vues'
const SNOOZE_KEY = 'aqoj_visites_reportees'
const SNOOZE_MS = 24 * 60 * 60 * 1000

function readJson(key, fallback) {
  try {
    return JSON.parse(window.localStorage.getItem(key) ?? JSON.stringify(fallback))
  } catch {
    return fallback
  }
}

function writeJson(key, value) {
  try {
    window.localStorage.setItem(key, JSON.stringify(value))
  } catch {
    // Stockage refusé (navigation privée…) : la visite sera simplement reproposée.
  }
}

const readSeen = () => {
  const stored = readJson(STORAGE_KEY, [])

  return Array.isArray(stored) ? stored : []
}

const readSnoozed = () => {
  const stored = readJson(SNOOZE_KEY, {})

  return stored !== null && typeof stored === 'object' && !Array.isArray(stored) ? stored : {}
}

/**
 * Porte la visite guidée en cours et la liste de celles déjà vues (dans ce
 * navigateur seulement : `localStorage`, rien côté serveur). Une visite
 * s'arrête d'elle-même quand on quitte sa page.
 */
export function TourProvider({ children }) {
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const [active, setActive] = useState(null)
  const [seen, setSeen] = useState(readSeen)
  const [snoozed, setSnoozed] = useState(readSnoozed)

  const markSeen = useCallback((id) => {
    setSeen((previous) => {
      if (previous.includes(id)) return previous
      const next = [...previous, id]
      writeJson(STORAGE_KEY, next)

      return next
    })
  }, [])

  // « Non merci » : comme si on avait fait toutes les visites, plus aucune n'est proposée.
  const dismissAll = useCallback(() => {
    setSeen((previous) => {
      const next = [...new Set([...previous, ...TOURS.map((tour) => tour.id)])]
      writeJson(STORAGE_KEY, next)

      return next
    })
  }, [])

  // « Plus tard » : la visite n'est reproposée qu'au bout de 24 h.
  const snooze = useCallback((id) => {
    setSnoozed((previous) => {
      const next = { ...previous, [id]: Date.now() + SNOOZE_MS }
      writeJson(SNOOZE_KEY, next)

      return next
    })
  }, [])

  const isSnoozed = useCallback((id) => (snoozed[id] ?? 0) > Date.now(), [snoozed])

  const stop = useCallback(() => setActive(null), [])

  const start = useCallback(
    (id) => {
      const tour = tourById(id)
      if (!tour) return
      if (tourForPath(window.location.pathname)?.id !== tour.id) navigate(tour.path)
      // Lancée, elle compte comme vue : on ne la reproposera pas.
      markSeen(id)
      setActive({ tour, index: 0, isArmed: false })
    },
    [navigate, markSeen],
  )

  const go = useCallback((index) => {
    setActive((current) => (current ? { ...current, index: Math.min(Math.max(0, index), current.tour.steps.length - 1) } : current))
  }, [])

  // Quitter la page de la visite l'arrête. « Armée » dès qu'on est sur sa page : la navigation que `start` déclenche n'est pas encore faite quand la visite démarre.
  const onTourPage = active !== null && tourForPath(pathname)?.id === active.tour.id
  if (active && onTourPage && !active.isArmed) {
    setActive({ ...active, isArmed: true })
  } else if (active && active.isArmed && !onTourPage) {
    setActive(null)
  }

  const value = useMemo(() => ({ active, seen, isSnoozed, start, stop, go, markSeen, dismissAll, snooze }), [active, seen, isSnoozed, start, stop, go, markSeen, dismissAll, snooze])

  return <TourContext.Provider value={value}>{children}</TourContext.Provider>
}
