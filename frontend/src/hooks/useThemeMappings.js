import { useState, useEffect } from 'react'
import { getThemeMappings } from '../api'

/**
 * Cache module-level : un seul fetch pour toute la session.
 * Contient null jusqu'au premier chargement, puis la liste des dix univers.
 */
let _cache = null
let _promise = null

/**
 * Hook : les dix univers {key, label, emoji, bggCategories} depuis la base de données.
 *
 * Retourne :
 *   universes : Univers[]
 *   byBgg     : Map<bggCategory, Univers>  (les catégories masquées n'y figurent pas)
 *   loading   : bool
 */
export function useThemeMappings() {
  const [universes, setUniverses] = useState(_cache ?? [])
  const [loading, setLoading]     = useState(_cache === null)

  useEffect(() => {
    if (_cache !== null) {
      setUniverses(_cache)
      setLoading(false)
      return
    }
    if (!_promise) {
      _promise = getThemeMappings().then(data => { _cache = data; return data })
    }
    _promise.then(data => {
      setUniverses(data)
      setLoading(false)
    }).catch(() => setLoading(false))
  }, [])

  const byBgg = new Map(universes.flatMap(u => u.bggCategories.map(c => [c, u])))

  return { universes, byBgg, loading }
}

/** Invalide le cache (utile après une modification admin). */
export function invalidateThemeCache() {
  _cache = null
  _promise = null
}
