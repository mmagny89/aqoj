import { useState, useEffect, useCallback, useMemo } from 'react'
import { useSearchParams } from 'react-router-dom'
import { searchGames } from '../api'
import GameCard from '../components/GameCard'
import FilterRow from '../components/FilterRow'
import VerbFilters from '../components/VerbFilters'
import { useThemeMappings } from '../hooks/useThemeMappings'
import { verbLabel } from '../utils/verbes'

function useDebounce(value, delay) {
  const [debounced, setDebounced] = useState(value)
  useEffect(() => {
    const t = setTimeout(() => setDebounced(value), delay)
    return () => clearTimeout(t)
  }, [value, delay])
  return debounced
}

/** Trie une liste : possédés en tête, puis par note BGG décroissante */
function sortResults(games) {
  return [...games].sort((a, b) => {
    if (a.owned !== b.owned) return a.owned ? -1 : 1
    return (b.ratingBgg ?? 0) - (a.ratingBgg ?? 0)
  })
}

/** Onglets de résultats avec compteurs : seulement si des extensions sont présentes. */
function ResultTabs({ baseGames, expansions, activeTab, onTab }) {
  if (expansions.length === 0) return null

  const tabs = [
    { key: 'base', label: 'Jeux de base', count: baseGames.length },
    { key: 'expansions', label: 'Extensions', count: expansions.length },
  ]

  return (
    <div role="tablist" aria-label="Type de résultats" className="tab-list mb-5">
      {tabs.map(tab => (
        <button
          key={tab.key}
          type="button"
          role="tab"
          id={`resultats-${tab.key}`}
          aria-selected={activeTab === tab.key}
          aria-controls="resultats-panneau"
          onClick={() => onTab(tab.key)}
          className="tab"
        >
          {tab.label}
          <span className="ml-2 text-sm opacity-80">{tab.count}</span>
        </button>
      ))}
    </div>
  )
}

function Chip({ active, onClick, children }) {
  return (
    <button type="button" className="chip chip-sm shrink-0" aria-pressed={active} onClick={onClick}>
      {children}
    </button>
  )
}

export default function SearchPage() {
  const [searchParams, setSearchParams] = useSearchParams()

  const [query, setQuery]               = useState(searchParams.get('q') || '')
  const [selectedVerbs, setSelectedVerbs]         = useState([])
  const [selectedUniverse, setSelectedUniverse]   = useState(null)
  const { universes } = useThemeMappings()
  const [results, setResults]           = useState([])
  const [loading, setLoading]           = useState(false)
  const [searched, setSearched]         = useState(false)
  const [error, setError]               = useState(null)
  const [activeTab, setActiveTab]       = useState('base')  // 'base' | 'expansions'

  const debouncedQuery = useDebounce(query, 400)
  const universeCategories = useMemo(
    () => universes.find(u => u.key === selectedUniverse)?.bggCategories ?? null,
    [universes, selectedUniverse],
  )

  // Un univers regroupe des catégories BGG : l'API les reçoit en `categories[]` (OU entre elles, ET avec les verbes).
  // Un nom saisi garde l'ordre de l'API (le même que l'autocomplétion) ; les filtres (univers, verbes) gardent le tri par possession et note.
  const [byRelevance, setByRelevance] = useState(false)

  const doSearch = useCallback(async (q, verbs, universe) => {
    const hasQuery    = q.trim().length > 0
    const hasVerbs    = verbs.length > 0
    const hasUniverse = !!universe?.length

    if (!hasQuery && !hasVerbs && !hasUniverse) {
      setResults([])
      setSearched(false)
      return
    }

    setLoading(true)
    setError(null)
    try {
      const data = await searchGames({ q: q.trim() || undefined, verbs, categories: universe ?? [] })
      setResults(data)
      setByRelevance(hasQuery)
      setSearched(true)
      setActiveTab('base')
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    doSearch(debouncedQuery, selectedVerbs, universeCategories)
    if (debouncedQuery) {
      setSearchParams({ q: debouncedQuery }, { replace: true })
    }
  }, [debouncedQuery, selectedVerbs, universeCategories, doSearch, setSearchParams])

  const toggleVerb = (key) =>
    setSelectedVerbs(prev =>
      prev.includes(key) ? prev.filter(e => e !== key) : [...prev, key]
    )

  const toggleUniverse = (key) =>
    setSelectedUniverse(prev => prev === key ? null : key)


  // Séparation jeux de base / extensions : triés par possession puis note, sauf pour un nom saisi (ordre de l'API)
  const order = byRelevance ? (games) => games : sortResults
  const baseGames  = order(results.filter(g => !g.isExpansion))
  const expansions = order(results.filter(g =>  g.isExpansion))

  const visibleGames = activeTab === 'expansions' ? expansions : baseGames
  const hasExpansions = expansions.length > 0

  const ownedCount = visibleGames.filter(g => g.owned).length
  const shownCount = baseGames.length + expansions.length

  return (
    <div className="flex flex-col gap-6 px-4 py-6 sm:px-6 lg:px-10 lg:py-8">
      {/* Bandeau Explorer : jaune, pour ne pas se confondre avec les pages de recommandation */}
      <section aria-labelledby="titre-explorer" className="panel flex flex-col gap-3 bg-brand-yellow p-4 shadow-token-lg sm:p-6">
        <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
          <h1 id="titre-explorer" className="text-3xl leading-tight sm:text-4xl">Explorer le catalogue</h1>
          <p className="m-0 text-sm font-bold">Par son nom, son univers ou sa façon de jouer</p>
        </div>

        <form role="search" onSubmit={e => e.preventDefault()} className="relative">
          <label htmlFor="explorer-q" className="sr-only">Nom du jeu</label>
          <input
            id="explorer-q"
            type="search"
            autoFocus
            value={query}
            onChange={e => setQuery(e.target.value)}
            placeholder="Nom du jeu : Azul, Catan, Pandemic…"
            className="min-h-12 w-full rounded-xl border-[3px] border-ink bg-paper px-4 text-lg outline-none placeholder:text-stone-500 focus-visible:outline-4 focus-visible:outline-offset-3 focus-visible:outline-brand-blue"
          />
          {loading && (
            <span role="status" className="absolute right-4 top-1/2 -translate-y-1/2">
              <span className="block h-5 w-5 animate-spin rounded-full border-[3px] border-stone-300 border-t-brand-red" aria-hidden="true" />
              <span className="sr-only">Recherche en cours</span>
            </span>
          )}
        </form>

        {/* Univers visibles ; verbes d'action en filtres avancés, repliés ; tous absents dès qu'un nom est saisi */}
        {!query.trim() && (
          <>
            {universes.length > 0 && (
              <FilterRow scroll id="f-univers" label="Univers">
                {universes.filter(u => u.bggCategories?.length > 0).map(u => (
                  <Chip key={u.key} active={selectedUniverse === u.key} onClick={() => toggleUniverse(u.key)}>
                    {u.emoji && <span aria-hidden="true" className="mr-1">{u.emoji}</span>}{u.label}
                  </Chip>
                ))}
              </FilterRow>
            )}
            <VerbFilters selected={selectedVerbs} onToggle={toggleVerb} id="filtres-avances" />
          </>
        )}
      </section>

      {error && (
        <p role="alert" className="panel border-brand-red bg-amber-100 p-4 font-bold">{error}</p>
      )}

      {/* État vide */}
      {!query.trim() && selectedVerbs.length === 0 && !selectedUniverse && (
        <p className="m-0 text-center text-stone-700">Tapez un nom, ou ouvrez les filtres avancés : les jeux sont cherchés dans la base, puis sur BGG si besoin.</p>
      )}

      {searched && shownCount === 0 && !loading && (
        <section className="panel mx-auto max-w-xl p-8 text-center">
          <h2 className="text-2xl">
            {query.trim() ? `Aucun résultat pour « ${query} »` : 'Aucun jeu avec ce filtre'}
          </h2>
          <p className="mt-2 text-stone-600">
            {query.trim()
              ? "Vérifiez l'orthographe ou essayez le titre en anglais."
              : 'Importez votre collection ou essayez un autre filtre.'}
          </p>
        </section>
      )}

      {shownCount > 0 && (
        <section aria-label="Résultats">
          <p className="mb-4 flex flex-wrap items-center gap-2 text-stone-600" aria-live="polite">
            <span className="font-bold text-ink">{shownCount} résultat{shownCount > 1 ? 's' : ''}</span>
            {ownedCount > 0 && (
              <span className="badge bg-brand-green text-paper">{ownedCount} possédé{ownedCount > 1 ? 's' : ''}</span>
            )}
            {!query.trim() && selectedVerbs.map(v => (
              <span key={v} className="badge bg-cream">{verbLabel(v)}</span>
            ))}
          </p>

          <ResultTabs baseGames={baseGames} expansions={expansions} activeTab={activeTab} onTab={setActiveTab} />

          {!hasExpansions && baseGames.length === 0 && (
            <p className="py-8 text-center text-stone-600">Aucun résultat dans cette catégorie.</p>
          )}

          <ul
            id="resultats-panneau"
            role={hasExpansions ? 'tabpanel' : undefined}
            aria-labelledby={hasExpansions ? `resultats-${activeTab}` : undefined}
            className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4"
          >
            {visibleGames.map(game => (
              <li key={game.id}>
                <GameCard game={game} owned={game.owned != null ? game.owned : undefined} />
              </li>
            ))}
          </ul>

          {visibleGames.some(g => g.owned) && visibleGames.some(g => !g.owned) && (
            <p className="mt-4 text-center text-sm text-stone-600">
              Les jeux de votre collection viennent en premier.
            </p>
          )}
        </section>
      )}
    </div>
  )
}
