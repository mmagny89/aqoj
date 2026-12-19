import { useState, useEffect, useRef, useCallback } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { getLibrary, getUserPreferences, importBgg, recomputeUserPreferences } from '../api'
import { useAuth } from '../context/AuthContext'
import GameCard from '../components/GameCard'
import { familyLabel, isFamily } from '../utils/verbes'
import { useThemeMappings } from '../hooks/useThemeMappings'
import IconButton from '../components/IconButton'
import LibraryImportPanel from '../components/LibraryImportPanel'
import { ErrorMessage } from '../components/forms'
import { BagIcon, CheckIcon, CloseIcon, PlusIcon, ScanIcon, SyncIcon, UploadIcon } from '../components/icons'

/* ── Hook pour un onglet paginé ────────────────────────────────────────── */
// isExpansion: true = extensions seulement, false = base seulement, null = tous
// `version` change après un import ou une synchronisation : l'onglet actif se recharge, les autres au prochain affichage.
function useLibraryTab(played, active, isExpansion = null, version = 0) {
  const [games, setGames]           = useState([])
  const [userRatings, setUserRatings] = useState({})
  const [bggUsername, setBggUsername] = useState(null)
  const [page, setPage]             = useState(1)
  const [hasMore, setHasMore]       = useState(true)
  const [total, setTotal]           = useState(null)
  const [counts, setCounts]         = useState(null)
  const [loading, setLoading]       = useState(false)
  const [initialLoading, setInitialLoading] = useState(true)
  const [error, setError]           = useState(null)
  const loaded                      = useRef(false)
  const seenVersion                 = useRef(version)

  const fetchPage = useCallback(async (pageNum, replace) => {
    setLoading(true)
    try {
      const data = await getLibrary(pageNum, played, isExpansion)
      setBggUsername(data.bggUsername)
      setTotal(data.total)
      setCounts(data.counts ?? null)
      setGames(prev => replace ? data.games : [...prev, ...data.games])
      setHasMore(data.hasMore)
      if (replace) setUserRatings(data.userRatings ?? {})
      else setUserRatings(prev => ({ ...prev, ...(data.userRatings ?? {}) }))
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
      if (replace) setInitialLoading(false)
    }
  }, [played, isExpansion])

  // Reset quand isExpansion change
  useEffect(() => {
    loaded.current = false
    setGames([])
    setPage(1)
    setTotal(null)
    setHasMore(true)
  }, [isExpansion])

  // Chargement initial : déclenché la première fois que l'onglet devient actif
  useEffect(() => {
    if (active && !loaded.current) {
      loaded.current = true
      setInitialLoading(true)
      fetchPage(1, true)
    }
  }, [active, fetchPage])

  useEffect(() => {
    if (version === seenVersion.current) return
    seenVersion.current = version
    if (active) {
      setPage(1)
      fetchPage(1, true)
    } else {
      loaded.current = false
    }
  }, [version, active, fetchPage])

  // Pages suivantes
  useEffect(() => {
    if (page > 1) fetchPage(page, false)
  }, [page]) // eslint-disable-line react-hooks/exhaustive-deps

  const loadMore = useCallback(() => {
    if (hasMore && !loading) setPage(p => p + 1)
  }, [hasMore, loading])

  // « Je ne l'ai plus » depuis une carte : le jeu quitte la liste, le total suit.
  const removeGame = useCallback((id) => {
    setGames(prev => prev.filter(g => g.id !== id))
    setTotal(t => (t === null ? t : Math.max(0, t - 1)))
  }, [])

  return { games, userRatings, bggUsername, hasMore, total, counts, loading, initialLoading, error, loadMore, removeGame }
}

/* ── Sentinelle d'infinite scroll ─────────────────────────────────────── */
function InfiniteScrollSentinel({ onVisible }) {
  const ref = useRef(null)
  useEffect(() => {
    const el = ref.current
    if (!el) return
    const obs = new IntersectionObserver(
      ([entry]) => { if (entry.isIntersecting) onVisible() },
      { rootMargin: '200px' }
    )
    obs.observe(el)
    return () => obs.disconnect()
  }, [onVisible])
  return <div ref={ref} className="h-4" />
}

/* ── Composant principal ──────────────────────────────────────────────── */
const TABS = [
  { key: 'all',      label: 'Tous',              played: null,  emptyMsg: 'Votre ludothèque est vide pour l’instant.', emptyHint: 'Ajoutez les jeux que vous possédez, ou importez votre collection.' },
  { key: 'played',   label: 'Déjà joués',        played: true,  emptyMsg: 'Aucun jeu joué pour l’instant.', emptyHint: 'Vos notes BGG et vos parties alimentent cette liste, et ajustent vos suggestions.' },
  { key: 'unplayed', label: 'Pas encore joués',   played: false, emptyMsg: 'Tous vos jeux ont été joués !',        emptyHint: null },
]

/* ── Bloc préférences mécaniques ─────────────────────────────────────── */
function PrefGroup({ title, children }) {
  return (
    <div>
      <h3 className="mb-2 text-sm font-bold uppercase text-stone-600">{title}</h3>
      <div className="flex flex-wrap gap-2">{children}</div>
    </div>
  )
}

function MechanicPrefsBlock({ prefs }) {
  const { byBgg } = useThemeMappings()
  if (!prefs) return null
  // Familles grand public (les verbes d'action restent dans les filtres avancés) et univers des catégories favorites.
  const families  = (prefs.rankedFamilies ?? []).filter(isFamily).slice(0, 4)
  const universes = [...new Map((prefs.topCategories ?? []).map(c => byBgg.get(c)).filter(Boolean).map(u => [u.key, u])).values()]
  if (families.length + universes.length === 0 && !(prefs.coverage?.total > 0)) return null

  return (
    <section aria-labelledby="titre-styles" className="panel flex flex-col gap-4 p-5">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="titre-styles" className="text-2xl">Vos styles de jeu</h2>
        <span className="text-sm text-stone-600">Calculés depuis votre collection (BGG ou MyLudo), vos notes et vos parties</span>
      </div>

      {families.length > 0 && (
        <PrefGroup title="Genres favoris">
          {families.map((key, i) => (
            <span key={key} className="rounded-full border-2 border-ink/40 bg-cream px-3 py-1.5 text-sm font-bold">
              {i === 0 && <span aria-hidden="true">★ </span>}
              {familyLabel(key)}
              {i === 0 && <span className="sr-only"> (le plus fréquent)</span>}
            </span>
          ))}
        </PrefGroup>
      )}

      {universes.length > 0 && (
        <PrefGroup title="Univers favoris">
          {universes.map(u => (
            <span key={u.key} className="badge bg-amber-100 !text-sm">
              {u.emoji && <span aria-hidden="true" className="mr-1">{u.emoji}</span>}{u.label}
            </span>
          ))}
        </PrefGroup>
      )}

      {prefs.coverage?.total > 0 && prefs.coverage.analysed < prefs.coverage.total && (
        <p role="note" className="m-0 text-sm text-stone-700">
          {prefs.coverage.analysed} jeu{prefs.coverage.analysed > 1 ? 'x' : ''} sur {prefs.coverage.total} analysé{prefs.coverage.analysed > 1 ? 's' : ''} :
          les autres sont pris en compte au fil de l’enrichissement des fiches.
        </p>
      )}

      {prefs.updatedAt && (
        <p className="text-sm text-stone-600">Mis à jour le {new Date(prefs.updatedAt).toLocaleDateString('fr-FR')}</p>
      )}
    </section>
  )
}

export default function LibraryPage() {
  const { user }     = useAuth()
  const [activeTab, setActiveTab] = useState('all')
  const [subTab,    setSubTab]    = useState('base')  // 'base' | 'ext'
  const [userPrefs, setUserPrefs] = useState(null)
  const [prefsLoading, setPrefsLoading] = useState(false)
  const [version, setVersion] = useState(0)
  const [params, setParams] = useSearchParams()
  const importOpen = params.get('import') === 'myludo'
  const [sync, setSync] = useState({ loading: false, result: null, error: null })

  const toggleImport = () => setParams(importOpen ? {} : { import: 'myludo' }, { replace: true })
  const refresh = () => setVersion(v => v + 1)

  // Synchronisation de la collection BGG liée au compte (le pseudo se règle dans « Mon compte »).
  const syncBgg = async () => {
    setSync({ loading: true, result: null, error: null })
    try {
      const data = await importBgg(user.bggUsername, 'me')
      setSync({ loading: false, result: data, error: null })
      refresh()
    } catch (err) {
      setSync({ loading: false, result: null, error: err.message || 'La synchronisation a échoué.' })
    }
  }

  // Charger les préférences, et recalculer si elles n'existent pas encore
  useEffect(() => {
    if (!user) return
    getUserPreferences().then(prefs => {
      if (prefs) {
        setUserPrefs(prefs)
      } else {
        // Pas encore calculées → on déclenche le calcul automatiquement
        setPrefsLoading(true)
        recomputeUserPreferences()
          .then(setUserPrefs)
          .catch(() => {})
          .finally(() => setPrefsLoading(false))
      }
    }).catch(() => {})
  }, [user])

  // Réinitialiser le sous-onglet quand on change d'onglet principal
  const handleTabChange = (key) => {
    setActiveTab(key)
    setSubTab('base')
  }

  const isExpansionFilter = subTab === 'ext' ? true : false

  const allTab      = useLibraryTab(null,  activeTab === 'all',      isExpansionFilter, version)
  const playedTab   = useLibraryTab(true,  activeTab === 'played',   isExpansionFilter, version)
  const unplayedTab = useLibraryTab(false, activeTab === 'unplayed', isExpansionFilter, version)

  const tab    = { all: allTab, played: playedTab, unplayed: unplayedTab }[activeTab]
  const tabDef = TABS.find(t => t.key === activeTab)
  // Pluriel irrégulier : « jeux », pas « jeus ».
  const countLabel = (n) => `${n} ${subTab === 'ext' ? 'extension' : 'jeu'}${n > 1 ? (subTab === 'ext' ? 's' : 'x') : ''}`

  // Total = jeux de base + extensions, quel que soit le sous-onglet affiché.
  const sumCounts = (t) => t.counts ? t.counts.base + t.counts.expansion : t.total
  const grandTotal = sumCounts(tab)

  if (!user) {
    return (
      <div className="px-4 py-8 sm:px-6 lg:px-10">
        <section className="panel mx-auto flex max-w-xl flex-col items-center gap-3 p-8 text-center">
          <img src="/edj-mascotte.png" alt="" width="120" height="133" className="h-28 w-auto" />
          <h1 className="text-4xl">Ma ludothèque</h1>
          <p className="text-stone-600">Connectez-vous pour retrouver votre collection.</p>
          <Link to="/connexion" className="btn btn-primary">Se connecter</Link>
        </section>
      </div>
    )
  }

  if (tab.initialLoading) {
    return (
      <p role="status" className="flex min-h-[60vh] items-center justify-center gap-3 text-stone-600">
        <span className="h-6 w-6 animate-spin rounded-full border-[3px] border-stone-300 border-t-brand-red" aria-hidden="true" />
        Chargement de votre ludothèque…
      </p>
    )
  }

  return (
    <div className="flex flex-col gap-6 px-4 py-6 sm:px-6 lg:px-10 lg:py-8">

      <div className="flex flex-wrap items-end justify-between gap-2">
        <div>
          <h1 className="text-4xl leading-tight sm:text-5xl">Ma ludothèque</h1>
          {tab.bggUsername && (
            <p className="mt-1 text-lg text-stone-600">Collection BGG de <strong className="text-ink">{tab.bggUsername}</strong></p>
          )}
        </div>
        <div className="flex flex-wrap items-center gap-3">
          {grandTotal !== null && (
            <p className="badge bg-cream !text-base tabular-nums" aria-live="polite">
              {grandTotal} {grandTotal > 1 ? 'jeux et extensions' : 'jeu ou extension'}
            </p>
          )}
          <div role="toolbar" aria-label="Actions sur la ludothèque" className="flex flex-wrap gap-2">
            {user.bggUsername ? (
              <IconButton
                label={sync.loading ? 'Synchronisation avec BGG en cours…' : 'Synchroniser avec BGG'}
                help={`Reprend la collection BGG de ${user.bggUsername} (1 à 2 minutes).`}
                Icon={SyncIcon}
                onClick={syncBgg}
                disabled={sync.loading}
                className={`btn bg-paper ${sync.loading ? 'animate-pulse' : ''}`}
              />
            ) : (
              <IconButton label="Lier mon compte BGG" help="Renseignez votre pseudo BGG dans votre compte pour synchroniser votre collection." Icon={SyncIcon} to="/compte#bgg" />
            )}
            <IconButton
              label="Importer depuis MyLudo"
              help="Depuis le fichier CSV exporté de MyLudo."
              Icon={UploadIcon}
              onClick={toggleImport}
              aria-expanded={importOpen}
              aria-controls="import-myludo"
            />
            <IconButton label="À emmener" help="Les jeux de votre ludothèque que d’autres membres aimeraient jouer." Icon={BagIcon} to="/a-emmener" />
            <IconButton label="Scanner une boîte" help="Lisez le code-barres d’une boîte pour retrouver le jeu." Icon={ScanIcon} to="/scanner" />
            <IconButton label="Ajouter des jeux" help="Cochez vos jeux un à un, ou scannez vos boîtes en série." Icon={PlusIcon} to="/ludotheque/construire" align="end" className="btn btn-secondary" />
          </div>
        </div>
      </div>

      {sync.loading && <p role="status" className="panel bg-cream p-4">Patientez, on parle à BoardGameGeek.</p>}
      {sync.result && (
        <p role="status" className="panel bg-cream p-4">
          Collection BGG synchronisée : {sync.result.imported} {sync.result.imported > 1 ? 'nouveaux jeux' : 'nouveau jeu'}, {sync.result.skipped} déjà {sync.result.skipped > 1 ? 'présents' : 'présent'}.
        </p>
      )}
      <ErrorMessage>{sync.error}</ErrorMessage>

      {importOpen && (
        <section id="import-myludo" className="panel flex flex-col gap-4 p-5 sm:p-6" aria-labelledby="titre-import-myludo">
          <div className="flex items-start justify-between gap-3">
            <h2 id="titre-import-myludo" className="m-0 text-2xl">Importer depuis MyLudo</h2>
            <button type="button" onClick={toggleImport} aria-label="Fermer" title="Fermer" className="-mr-2 inline-flex min-h-11 min-w-11 items-center justify-center text-brand-blue"><CloseIcon /></button>
          </div>
          <LibraryImportPanel onImported={refresh} />
        </section>
      )}

      {prefsLoading ? (
        <p role="status" className="panel flex items-center gap-3 p-4 text-stone-600">
          <span className="h-4 w-4 animate-spin rounded-full border-[3px] border-stone-300 border-t-brand-red" aria-hidden="true" />
          Calcul de vos préférences mécaniques…
        </p>
      ) : (
        <MechanicPrefsBlock prefs={userPrefs} />
      )}

      {/* Onglets principaux */}
      <div role="tablist" aria-label="Jeux joués ou non" className="tab-list">
        {TABS.map(t => {
          const total = sumCounts({ all: allTab, played: playedTab, unplayed: unplayedTab }[t.key])
          return (
            <button
              key={t.key}
              type="button"
              role="tab"
              id={`ludo-${t.key}`}
              aria-selected={activeTab === t.key}
              aria-controls="ludo-panneau"
              onClick={() => handleTabChange(t.key)}
              className="tab"
            >
              {t.label}
              {total !== null && <span className="ml-2 text-sm opacity-80">{total}</span>}
            </button>
          )
        })}
      </div>

      <div id="ludo-panneau" role="tabpanel" aria-labelledby={`ludo-${activeTab}`} className="flex flex-col gap-5">
        {/* Jeux de base / extensions */}
        <div role="group" aria-label="Type de fiches" className="flex gap-2">
          {[
            { key: 'base', label: 'Jeux de base', count: tab.counts?.base },
            { key: 'ext',  label: 'Extensions',   count: tab.counts?.expansion },
          ].map(s => (
            <button
              key={s.key}
              type="button"
              aria-pressed={subTab === s.key}
              onClick={() => setSubTab(s.key)}
              className="chip chip-sm chip-type"
            >
              {subTab === s.key && <CheckIcon aria-hidden="true" width={14} height={14} className="mr-1" />}
              {s.label}
              {s.count != null && <span className="ml-2 text-sm opacity-80">{s.count}</span>}
            </button>
          ))}
        </div>

        {tab.error && (
          <p role="alert" className="panel border-brand-red bg-amber-100 p-4 font-bold">{tab.error}</p>
        )}

        {!tab.error && tab.games.length === 0 && !tab.loading && (
          <section className="panel mx-auto flex max-w-xl flex-col items-center gap-3 p-8 text-center">
            <h2 className="text-2xl">
              {subTab === 'ext' ? 'Aucune extension dans cette catégorie.' : tabDef.emptyMsg}
            </h2>
            {subTab === 'base' && tabDef.emptyHint && <p className="text-stone-600">{tabDef.emptyHint}</p>}
            {activeTab !== 'unplayed' && subTab === 'base' && (
              <ul className="m-0 mt-2 grid w-full list-none gap-2 p-0 sm:grid-cols-2">
                <li className="sm:col-span-2"><Link to="/ludotheque/construire" className="btn btn-primary w-full">Construire ma ludothèque</Link></li>
                <li><Link to="/compte#bgg" className="btn btn-secondary w-full">Renseigner mon compte BGG</Link></li>
                <li><Link to="/ludotheque?import=myludo" className="btn btn-secondary w-full">Importer ma ludothèque MyLudo</Link></li>
                <li><Link to="/parties?import=myludo" className="btn btn-secondary w-full">Importer mes parties MyLudo</Link></li>
                <li><Link to="/parties" className="btn btn-secondary w-full">Enregistrer des parties</Link></li>
              </ul>
            )}
          </section>
        )}

        {tab.games.length > 0 && (
          <ul className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4">
            {tab.games.map(game => (
              <li key={game.id}>
                <GameCard
                  game={game}
                  userRating={tab.userRatings[game.id] ?? null}
                  owned
                  onOwnedChange={(next) => { if (!next) tab.removeGame(game.id) }}
                />
              </li>
            ))}
          </ul>
        )}

        <InfiniteScrollSentinel onVisible={tab.loadMore} />

        {tab.loading && tab.games.length > 0 && (
          <p role="status" className="py-4 text-center">
            <span className="inline-block h-5 w-5 animate-spin rounded-full border-[3px] border-stone-300 border-t-brand-red" aria-hidden="true" />
            <span className="sr-only">Chargement de la suite</span>
          </p>
        )}

        {!tab.hasMore && tab.games.length > 0 && (
          <p className="py-2 text-center text-sm text-stone-600">
            {countLabel(tab.total ?? tab.games.length)}
          </p>
        )}
      </div>
    </div>
  )
}
