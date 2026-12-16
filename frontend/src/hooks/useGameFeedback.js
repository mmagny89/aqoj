import { useCallback, useEffect, useRef, useState } from 'react'
import { clearGameFeedback, setGameFeedback } from '../api'
import { useMyGames } from '../context/MyGamesContext'

const NOTICE_MS = 8000

/* Ces retours retirent le jeu de la liste ; « J'aimerais jouer » et « J'ai joué, et j'aime » le laissent, bouton enfoncé. */
const HIDING = new Set(['not_interested', 'played_meh'])

/**
 * Retours sur les propositions : le jeu écarté disparaît aussitôt de la liste, le serveur ne le reproposera plus,
 * et un message laisse huit secondes pour annuler. `verdictOf` rend le retour courant d'un jeu (celui du serveur,
 * sauf s'il vient d'être changé ici).
 */
export function useGameFeedback() {
  const [marked, setMarked] = useState(() => new Map())
  const [notice, setNotice] = useState(null)
  const timer = useRef(null)
  const myGames = useMyGames()
  const syncVerdict = myGames?.setVerdict

  useEffect(() => () => clearTimeout(timer.current), [])

  const announce = useCallback((next) => {
    clearTimeout(timer.current)
    setNotice(next)
    if (next) timer.current = setTimeout(() => setNotice(null), NOTICE_MS)
  }, [])

  // Le jeu est gardé avec son retour : la section « Mes envies » s'alimente sans attendre un rechargement.
  // L'état commun suit aussi : les autres listes montrent le même retour.
  const apply = (game, verdict) => {
    setMarked(prev => new Map(prev).set(game.id, { verdict, game }))
    syncVerdict?.(game.id, verdict)
  }
  const persist = (game, verdict) => (verdict ? setGameFeedback(game.id, verdict) : clearGameFeedback(game.id))

  /* `verdict` = null retire le retour ; `previous` = le retour d'avant, pour annuler. */
  const send = useCallback((game, verdict, previous = null) => {
    apply(game, verdict)
    announce(verdict ? { game, verdict, previous } : null)
    persist(game, verdict).catch(() => {
      apply(game, previous)
      announce({ game, error: true })
    })
  }, [announce]) // eslint-disable-line react-hooks/exhaustive-deps -- `apply` ne dépend que de `syncVerdict`, stable

  const undo = useCallback(() => {
    if (!notice?.game) return
    const { game, previous, verdict } = notice
    apply(game, previous)
    announce(null)
    persist(game, previous).catch(() => {
      apply(game, verdict)
      announce({ game, error: true })
    })
  }, [notice, announce]) // eslint-disable-line react-hooks/exhaustive-deps -- idem

  // Ordre : changé ici, puis l'état commun du membre (plus frais que la liste), puis la liste.
  const loaded = myGames?.loaded
  const shared = myGames?.verdictOf
  const verdictOf = useCallback(
    (id, fromServer = null) => (marked.has(id) ? marked.get(id).verdict : loaded ? shared(id) : fromServer),
    [marked, loaded, shared],
  )
  const isHidden = useCallback((id) => HIDING.has(marked.get(id)?.verdict), [marked])
  // Les jeux marqués « J'aimerais jouer » depuis cette page.
  const wanted = [...marked.values()].filter(m => m.verdict === 'want_to_play').map(m => m.game)
  const dismiss = useCallback(() => announce(null), [announce])

  return { isHidden, verdictOf, wanted, send, undo, dismiss, notice }
}
