import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { getGameStates } from '../api'
import { useAuth } from './AuthContext'

const MyGamesContext = createContext(null)

/* L'état du membre sur ses jeux (possédés, retour courant), chargé une fois à la connexion : toutes les cartes de jeu,
   sur toutes les listes, montrent ainsi la même chose et suivent un changement fait ailleurs. Sans fournisseur (tests,
   visiteur), `useMyGames()` rend `null` ou un état non chargé, et les cartes s'en tiennent à leurs props. */
export function MyGamesProvider({ children }) {
  const { user } = useAuth()
  const userId = user?.id ?? null
  const [state, setState] = useState(null)

  const [version, setVersion] = useState(0)
  const refresh = useCallback(() => setVersion(v => v + 1), [])

  useEffect(() => {
    if (userId == null) return undefined
    let live = true
    getGameStates()
      .then(data => {
        if (!live || !data) return
        setState({
          userId,
          owned: new Set((data.owned ?? []).map(Number)),
          recommended: new Set((data.recommended ?? []).map(Number)),
          verdicts: new Map(Object.entries(data.verdicts ?? {}).map(([id, verdict]) => [Number(id), verdict])),
          ratings: new Map(Object.entries(data.ratings ?? {}).map(([id, rating]) => [Number(id), rating])),
          platform: new Map(Object.entries(data.platform ?? {}).map(([id, p]) => [Number(id), p])),
        })
      })
      .catch(() => { /* les cartes gardent les données de leur liste */ })
    return () => { live = false }
  }, [userId, version])

  // Un état chargé pour un autre compte ne compte pas.
  const current = state && state.userId === userId ? state : null

  const setOwned = useCallback((id, owned) => setState(prev => {
    if (!prev) return prev
    const next = new Set(prev.owned)
    if (owned) next.add(Number(id))
    else next.delete(Number(id))
    return { ...prev, owned: next }
  }), [])

  const setVerdict = useCallback((id, verdict) => setState(prev => {
    if (!prev) return prev
    const next = new Map(prev.verdicts)
    if (verdict) next.set(Number(id), verdict)
    else next.delete(Number(id))
    return { ...prev, verdicts: next }
  }), [])

  const value = useMemo(() => ({
    loaded: current != null,
    isOwned: (id) => (current ? current.owned.has(Number(id)) : undefined),
    // Conseillé par l'asso (F22) : `false` tant que rien n'est chargé, la médaille n'apparaît qu'à coup sûr.
    isRecommended: (id) => Boolean(current?.recommended.has(Number(id))),
    verdictOf: (id) => (current ? current.verdicts.get(Number(id)) ?? null : undefined),
    // Ma note et moyenne de l'asso (nombre de votants compris) ; `null` quand il n'y en a pas.
    ratingOf: (id) => current?.ratings.get(Number(id)) ?? null,
    platformOf: (id) => current?.platform.get(Number(id)) ?? null,
    refresh,
    setOwned,
    setVerdict,
  }), [current, setOwned, setVerdict, refresh])

  return <MyGamesContext.Provider value={value}>{children}</MyGamesContext.Provider>
}

export const useMyGames = () => useContext(MyGamesContext)
