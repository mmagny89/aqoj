import { useState, useEffect, useId, useRef } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { CheckIcon, PlayersIcon } from '../components/icons'
import { getGroupRecommendation, getRecommendations, getUserPreferences, getThemeMappings } from '../api'
import ActionDialog from '../components/ActionDialog'
import GuestsPanel, { guestsBody, useGuests } from '../components/GuestsPanel'
import GameCard from '../components/GameCard'
import { FeedbackNotice } from '../components/GameFeedback'
import { useGameFeedback } from '../hooks/useGameFeedback'
import { useAuth } from '../context/AuthContext'
import { storedDifficulty, storeDifficulty } from '../utils/difficulte'
import { Gauge, ScenarioRow } from '../components/ContextFilters'
import { useContextFilters } from '../hooks/useContextFilters'
import { AGES, DURATION_STEPS, FITS, PLAYER_STEPS, PLAYERS, WEIGHTS, NO_FILTERS, activeCount, durationLabel, filtersToApi } from '../utils/contexte'
import VerbFilters from '../components/VerbFilters'
import { FAMILIES, familyLabel, isFamily } from '../utils/verbes'

/* ── Chip sélectionnable ─────────────────────────────────────────────── */
function Chip({ active, onClick, icon, label, small = true }) {
  return (
    <button type="button" onClick={onClick} aria-pressed={active} className={small ? 'chip chip-sm' : 'chip !min-h-11 text-sm'}>
      {small && active && <span aria-hidden="true" className="mr-1">✓</span>}
      {icon && <span aria-hidden="true" className="mr-1.5">{icon}</span>}
      {label}
    </button>
  )
}

const hasAny = (selected, keys) => selected.some(k => keys.includes(k))

/* ── Section filtres (repliable) ─────────────────────────────────────── */
// Ouverte tant qu'un de ses éléments est retenu (`active`), fermée sinon ; un clic sur le titre reprend la main.
function FilterSection({ title, children, active = false }) {
  const [chosen, setChosen] = useState(null)
  const open = chosen ?? active
  const id = useId()
  return (
    <div className="border-b-2 border-ink/15 pb-1">
      <button
        type="button"
        onClick={() => setChosen(!open)}
        aria-expanded={open}
        aria-controls={id}
        className="flex min-h-11 w-full items-center justify-between text-left font-bold"
      >
        <span>{title}</span>
        <span aria-hidden="true" className="text-stone-600">{open ? '−' : '+'}</span>
      </button>
      <div id={id} hidden={!open} className="pb-2">{children}</div>
    </div>
  )
}

/* ── Grille de résultats avec sous-onglets base / extension ─────────── */
// Chaque type de fiche a sa propre liste paginée côté API : une page de 60 donne toujours 60 résultats du type affiché.
function ResultsGrid({ list, totals, type, onType, loading, error, onLoadMore, feedback, context, showHidden }) {
  const loaded = list.data ?? []
  // Un jeu écarté disparaît sans attendre le rechargement ; le compte suit.
  const items = feedback && !showHidden ? loaded.filter(({ game }) => !feedback.isHidden(game.id)) : loaded
  const total = list.total - (loaded.length - items.length)

  // Au premier chargement seulement : ensuite les anciens résultats restent affichés pendant l'actualisation.
  if ((loading || list.loadingMore) && list.data === null) return (
    <p role="status" className="flex h-32 items-center justify-center gap-3 text-stone-600">
      <span className="h-5 w-5 animate-spin rounded-full border-[3px] border-stone-300 border-t-brand-red" aria-hidden="true" />
      Chargement…
    </p>
  )

  if (error) return <p role="alert" className="panel border-brand-red bg-amber-100 p-4 font-bold">{error}</p>

  return (
    <div aria-busy={loading} className={loading ? 'opacity-60 transition-opacity' : 'transition-opacity'}>
      <div role="group" aria-label="Type de fiches" className="mb-4 flex flex-wrap gap-1.5">
        {[
          { key: 'base',      label: 'Jeux de base', count: totals?.base ?? 0 },
          { key: 'expansion', label: 'Extensions',   count: totals?.expansion ?? 0 },
        ].map(t => (
          <button
            key={t.key}
            type="button"
            aria-pressed={type === t.key}
            onClick={() => onType(t.key)}
            disabled={t.count === 0}
            className="chip chip-sm chip-type disabled:cursor-default disabled:opacity-40"
          >
            {type === t.key && <CheckIcon aria-hidden="true" width={14} height={14} className="mr-1" />}
            {t.label}
            <span className="ml-2 text-sm opacity-80">{t.count}</span>
          </button>
        ))}
      </div>

      {items.length === 0 ? (
        <p className="panel mx-auto max-w-xl p-6 text-center text-stone-700">
          {type === 'expansion'
            ? 'Aucune extension ne correspond à ces critères.'
            : 'Aucun jeu de base ne correspond exactement.'}
        </p>
      ) : (
        <>
          <p className="mb-3 text-stone-600" aria-live="polite">{total} jeu{total > 1 ? 'x' : ''}</p>
          <ul className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-3 sm:gap-5 xl:grid-cols-4">
            {items.map(({ game, why, everyone, feedback: saved }) => (
              <li key={game.id} className="flex flex-col">
                <div className="flex-1">
                  <GameCard
                    game={game} why={why} verdict={feedback?.verdictOf(game.id, saved)} onFeedback={feedback?.send} context={context}
                    banner={everyone ? <span className="inline-flex items-center gap-1.5"><PlayersIcon aria-hidden="true" width={16} height={16} />Plaît à tout le monde</span> : undefined}
                  />
                </div>
              </li>
            ))}
          </ul>
          {loaded.length < list.total && (
            <div className="mt-6 flex justify-center">
              <button type="button" onClick={onLoadMore} disabled={list.loadingMore} className="btn btn-primary">
                {list.loadingMore ? 'Chargement…' : `Voir plus de jeux (${list.total - loaded.length} restants)`}
              </button>
            </div>
          )}
        </>
      )}
    </div>
  )
}

/* ── Panneau résultats : trois périmètres, chacun avec son compte ───── */
const SCOPE_TABS = [
  { key: 'collection', label: 'Dans ma ludothèque' },
  { key: 'library',    label: 'À l’association' },
  { key: 'discover',   label: 'Tout le catalogue' },
]

function ResultsPanel({ results, totals, activeTab, onTabChange, type, onType, onLoadMore, feedback, context, showHidden }) {
  return (
    <div>
      <div role="tablist" aria-label="Où chercher" className="tab-list mb-5">
        {SCOPE_TABS.map(tab => (
          <button
            key={tab.key}
            type="button"
            role="tab"
            id={`reco-${tab.key}`}
            aria-selected={activeTab === tab.key}
            aria-controls="reco-panneau"
            onClick={() => onTabChange(tab.key)}
            className="tab"
          >
            {tab.label}
            <span className="ml-2 text-sm opacity-80">{totals[tab.key] ? totals[tab.key].base + totals[tab.key].expansion : '…'}</span>
          </button>
        ))}
      </div>

      <div id="reco-panneau" role="tabpanel" aria-labelledby={`reco-${activeTab}`}>
        {activeTab === 'discover' && (totals.discover?.base ?? 0) + (totals.discover?.expansion ?? 0) >= 300 && (
          <p className="mb-3 text-sm text-stone-600">
            Une sélection des 400 jeux les mieux classés pour ces critères, pas tout le catalogue : affinez les filtres pour en voir d’autres.
          </p>
        )}
        <ResultsGrid list={results[`${activeTab}:${type}`]} totals={totals[activeTab]} type={type} onType={onType}
          loading={results[`${activeTab}:base`].loading} error={results[`${activeTab}:${type}`].error} onLoadMore={() => onLoadMore(activeTab, type)}
          feedback={activeTab === 'collection' ? undefined : feedback} context={context} showHidden={showHidden} />
      </div>
    </div>
  )
}

const EMPTY_LIST = { data: null, total: 0, page: 1, loading: false, loadingMore: false, error: null }
// Une liste par périmètre et par type de fiche : « collection:base », « collection:expansion », etc.
const EMPTY_RESULTS = Object.fromEntries(SCOPE_TABS.flatMap(t => [[`${t.key}:base`, EMPTY_LIST], [`${t.key}:expansion`, EMPTY_LIST]]))

/* ── Page principale ─────────────────────────────────────────────────── */
export default function RecommendationPage() {
  const location = useLocation()
  const { user } = useAuth()
  const feedback = useGameFeedback()
  // Les filtres de contexte vivent dans l'adresse (partageable). L'accueil envoie `?joueurs=3&duree=60` : la recherche part
  // d'elle-même avec ces valeurs ; sans filtre dans l'adresse, on part de la table enregistrée et de la difficulté retenue.
  const [context, setContextRaw] = useContextFilters()
  const contextKey = JSON.stringify(context)
  const [fromUrl] = useState(() => activeCount(context) > 0)
  // Le poids choisi reste mémorisé : l'accueil le reprend (`home-tonight`).
  const setContext = (next) => setContextRaw(prev => {
    const value = typeof next === 'function' ? next(prev) : next
    storeDifficulty(value.weight)
    return value
  })
  useEffect(() => {
    if (fromUrl) return
    setContextRaw(prev => ({ ...prev, players: 4, maxTime: 60, weight: storedDifficulty() }))
  }, [fromUrl, setContextRaw])
  // « On joue à plusieurs ? » : avec des invités, les résultats viennent de l'API de groupe (mêmes filtres, rien n'est stocké).
  const guestState = useGuests()
  // `applied` = les invités validés dans la fenêtre (null : on cherche pour soi) ; `guestState` = le brouillon en cours d'édition.
  const [applied, setApplied] = useState(null)
  const [groupOpen, setGroupOpen] = useState(() => new URLSearchParams(location.search).get('groupe') === '1')
  const snapshot = useRef(null)
  const together = applied !== null
  const guestKey = applied ? JSON.stringify(guestsBody(applied)) : ''
  const openGroup = () => {
    if (!together && context.players > 1) guestState.setCount(context.players - 1)
    snapshot.current = guestState.guests
    setGroupOpen(true)
  }
  const cancelGroup = () => {
    if (snapshot.current) guestState.replace(snapshot.current)
    setGroupOpen(false)
  }
  const validateGroup = () => { setApplied(guestState.guests); setGroupOpen(false) }
  const clearGroup = () => { setApplied(null); guestState.reset() }
  const [selectedFamilies,   setSelectedFamilies]   = useState([])
  const [selectedVerbs,      setSelectedVerbs]      = useState([])
  const [selectedCategories, setSelectedCategories] = useState([])
  const [results,            setResults]            = useState(EMPTY_RESULTS)
  const [totals,             setTotals]             = useState({})
  const [type,               setType]               = useState('base')
  const [activeTab,          setActiveTab]          = useState('collection')
  const [ready,              setReady]              = useState(false)
  const [filtersOpen,        setFiltersOpen]        = useState(false)
  const [showHidden,         setShowHidden]         = useState(false)
  // Les dix univers, chacun avec ses catégories BGG (le filtre retient un jeu dont une catégorie y est rattachée)
  const [universes,           setUniverses]          = useState([])
  // Map label → liste de bggCategories (pour l'expansion lors de la soumission)
  const [themeLabelToCats,   setThemeLabelToCats]   = useState({})

  // Charger les préférences et les thèmes admin
  useEffect(() => {
    if (user) {
      getUserPreferences().then(prefs => {
        // Point de départ : la table enregistrée (sauf si l'adresse en porte une) et les styles favoris, goûts déclarés d'abord.
        if (prefs?.table && !fromUrl) {
          setContextRaw(prev => ({ ...prev, players: prefs.table.players, maxTime: prefs.table.maxTime }))
        }
        // Les goûts déclarés (familles grand public) sont présélectionnés ; les verbes ne le sont jamais, ils sont repliés.
        setSelectedFamilies((prefs?.declaredFamilies ?? []).filter(isFamily))
      }).catch(() => {}).finally(() => setReady(true))
    }
    getThemeMappings().then(list => {
      const open = list.filter(u => u.bggCategories?.length > 0)
      setUniverses(open)
      // Mémorise le libellé → bggCategories pour la soumission
      setThemeLabelToCats(Object.fromEntries(open.map(u => [u.label, u.bggCategories])))
    }).catch(() => {})
  }, [user, fromUrl, setContextRaw])

  const toggle    = (key)   => setSelectedFamilies(prev   => prev.includes(key) ? prev.filter(k => k !== key) : [...prev, key])
  const toggleVerb = (key)  => setSelectedVerbs(prev => prev.includes(key) ? prev.filter(k => k !== key) : [...prev, key])
  const toggleCat = (label) => setSelectedCategories(prev => prev.includes(label) ? prev.filter(l => l !== label) : [...prev, label])
  const clearAll  = () => { setSelectedFamilies([]); setSelectedVerbs([]); setSelectedCategories([]); setContext({ ...NO_FILTERS }) }

  // Résultats en direct : tout changement de critère relance les trois recherches (légère attente pour le curseur de durée).
  const firstLoad = useRef(true)
  // Critères de la recherche en cours : « Voir plus » demande la page suivante avec les mêmes ; `current` écarte une réponse périmée.
  const searchRef = useRef({ params: null, token: 0 })
  useEffect(() => {
    if (!user || !ready) return
    let current = true
    const expandedCats = selectedCategories.flatMap(label => themeLabelToCats[label] ?? [])
    const params = { ...filtersToApi(JSON.parse(contextKey)), families: selectedFamilies, verbs: selectedVerbs, categories: expandedCats, hidden: showHidden || undefined }
    searchRef.current.token++
    searchRef.current.params = params

    const timer = setTimeout(() => {
      const settled = {}
      SCOPE_TABS.forEach(({ key }) => {
        const baseKey = `${key}:base`
        // Les extensions se rechargent à la demande : leur liste repart de zéro avec les nouveaux critères.
        setResults(prev => ({ ...prev, [baseKey]: { ...prev[baseKey], loading: true, error: null }, [`${key}:expansion`]: EMPTY_LIST }))
        const request = together
          ? getGroupRecommendation({
            guests: JSON.parse(guestKey),
            ...(params.maxTime ? { maxTime: params.maxTime } : {}),
            scope: key,
            filters: { weight: params.weight, coop: params.coop, age: params.age, played: params.played, families: [...params.families, ...params.verbs], categories: params.categories },
          }).then(data => ({ items: data.items, total: data.items.length, totals: data.totals, expansions: data.expansions }))
          : getRecommendations({ ...params, scope: key })
        request
          .then(({ items, total, totals: counts, expansions }) => {
            settled[key] = counts.base + counts.expansion
            if (!current) return
            setTotals(prev => ({ ...prev, [key]: counts }))
            setResults(prev => ({
              ...prev,
              [baseKey]: { data: items, total, page: 1, loading: false, loadingMore: false, error: null },
              ...(expansions ? { [`${key}:expansion`]: { data: expansions, total: expansions.length, page: 1, loading: false, loadingMore: false, error: null } } : {}),
            }))
          })
          .catch(err => {
            settled[key] = 0
            if (current) setResults(prev => ({ ...prev, [baseKey]: { ...prev[baseKey], loading: false, error: err.message || 'Erreur de chargement' } }))
          })
          .finally(() => {
            // À la première arrivée, on ouvre le premier onglet qui a quelque chose à montrer.
            if (!current || !firstLoad.current || Object.keys(settled).length < SCOPE_TABS.length) return
            firstLoad.current = false
            const first = SCOPE_TABS.find(t => settled[t.key] > 0)
            if (first) setActiveTab(first.key)
          })
      })
    }, 250)

    return () => { current = false; clearTimeout(timer) }
  }, [user, ready, contextKey, selectedFamilies, selectedVerbs, selectedCategories, themeLabelToCats, showHidden, together, guestKey])

  // Charge une page d'un type de fiche (la première pour les extensions, à la demande) avec les critères de la recherche en cours.
  const loadList = (key, listType, page) => {
    const { params, token } = searchRef.current
    const listKey = `${key}:${listType}`
    setResults(prev => ({ ...prev, [listKey]: { ...prev[listKey], loadingMore: true } }))
    getRecommendations({ ...params, scope: key, type: listType, page })
      .then(({ items, total }) => {
        if (token !== searchRef.current.token) return
        setResults(prev => ({ ...prev, [listKey]: { ...prev[listKey], data: [...(page > 1 ? prev[listKey].data : []), ...items], total, page, loadingMore: false } }))
      })
      .catch(err => {
        if (token !== searchRef.current.token) return
        setResults(prev => ({ ...prev, [listKey]: { ...prev[listKey], loadingMore: false, error: err.message || 'Erreur de chargement' } }))
      })
  }
  const loadMore = (key, listType) => loadList(key, listType, results[`${key}:${listType}`].page + 1)

  const extList    = results[`${activeTab}:expansion`]
  const baseLoaded = results[`${activeTab}:base`].data !== null
  useEffect(() => {
    if (type !== 'expansion' || !baseLoaded || extList.data !== null || extList.loadingMore || extList.error) return
    loadList(activeTab, 'expansion', 1)
  }, [type, activeTab, baseLoaded, extList.data, extList.loadingMore, extList.error])

  if (!user) return (
    <div className="px-4 py-8 sm:px-6 lg:px-10">
      <section className="panel mx-auto flex max-w-xl flex-col items-center gap-3 p-8 text-center">
        <img src="/edj-mascotte.png" alt="" width="120" height="133" className="h-28 w-auto" />
        <h1 className="text-4xl">Connexion requise</h1>
        <p className="text-stone-600">Les recommandations tiennent compte de votre ludothèque et de vos goûts.</p>
        <Link to="/connexion" className="btn btn-primary">Se connecter</Link>
      </section>
    </div>
  )

  const activeFiltersCount = selectedFamilies.length + selectedVerbs.length + selectedCategories.length + activeCount(context)

  return (
    <div className="px-4 py-6 sm:px-6 lg:px-10 lg:py-8">

      <div className="mb-6">
        <h1 className="text-4xl leading-tight sm:text-5xl">À quoi on joue&nbsp;?</h1>
        <p className="mt-1 text-lg text-stone-600">Selon vos styles favoris et votre table : les résultats se mettent à jour à chaque changement.</p>
      </div>

      <div>
        <div className="flex flex-col lg:flex-row gap-6 lg:items-start">

          {/* ── Panneau filtres (sidebar) ─────────────────────────────── */}
          <aside className={`
            w-full lg:w-72 flex-shrink-0 panel p-4 space-y-1
            ${filtersOpen ? 'block' : 'hidden lg:block'}
          `}>
            <div className="flex items-center justify-between">
              <h2 className="text-2xl">Filtres</h2>
              {activeFiltersCount > 0 && (
                <button type="button" onClick={clearAll} className="chip chip-sm gap-1.5">
                  <span aria-hidden="true">×</span>
                  Tout effacer ({activeFiltersCount})
                </button>
              )}
            </div>

            {/* Table : réglages de contexte (scénario et « joué » sont en haut de la liste) */}
            {together ? (
              <p className="m-0 border-b-2 border-ink/15 py-3 font-bold">{applied.length + 1} joueurs dont vous</p>
            ) : (
            <FilterSection title="Nombre de joueurs" active={context.players != null}>
              <Gauge
                label="Nombre de joueurs"
                steps={PLAYER_STEPS}
                value={context.players}
                format={n => (n == null ? 'Tous' : n === PLAYERS.at(-1) ? `${n} joueurs et +` : `${n} joueur${n > 1 ? 's' : ''}`)}
                marks={[[null, 'Tous'], [2, '2'], [4, '4'], [6, '6'], [8, '8+']]}
                onChange={n => setContext(prev => ({ ...prev, players: n, fit: n == null ? null : prev.fit }))}
              />
              {context.players != null && (
                <div role="group" aria-label={`À ${context.players} joueurs`} className="mt-2 flex flex-wrap gap-1.5">
                  {FITS.map(fit => (
                    <Chip key={fit.label} active={context.fit === fit.value} label={fit.label} onClick={() => setContext(prev => ({ ...prev, fit: fit.value }))} />
                  ))}
                </div>
              )}
            </FilterSection>
            )}

            <FilterSection title="Durée maximum" active={context.maxTime != null}>
              <Gauge
                label="Durée maximum, en minutes"
                steps={DURATION_STEPS}
                value={context.maxTime}
                format={m => (m == null ? 'Toutes durées' : `≤ ${durationLabel(m)}`)}
                marks={[[null, 'Toutes'], [30, '30m'], [60, '1h'], [120, '2h'], [180, '3h']]}
                onChange={m => setContext(prev => ({ ...prev, maxTime: m }))}
              />
            </FilterSection>

            <FilterSection title="Difficulté" active={context.weight != null}>
              <div className="flex flex-wrap gap-1.5">
                {WEIGHTS.map(w => (
                  <Chip key={w.value} active={context.weight === w.value} label={w.label}
                    onClick={() => setContext(prev => ({ ...prev, weight: prev.weight === w.value ? null : w.value }))} />
                ))}
              </div>
            </FilterSection>

            <FilterSection title="Mode de jeu" active={context.coop != null}>
              <div className="flex flex-wrap gap-1.5">
                <Chip active={context.coop === true} label="Coopératif" onClick={() => setContext(prev => ({ ...prev, coop: prev.coop === true ? null : true }))} />
                <Chip active={context.coop === false} label="Compétitif" onClick={() => setContext(prev => ({ ...prev, coop: prev.coop === false ? null : false }))} />
              </div>
            </FilterSection>

            <FilterSection title="Joueur le plus jeune" active={context.age != null}>
              <div className="flex flex-wrap gap-1.5">
                {AGES.map(a => (
                  <Chip key={a} active={context.age === a} label={`${a} ans`}
                    onClick={() => setContext(prev => ({ ...prev, age: prev.age === a ? null : a }))} />
                ))}
              </div>
            </FilterSection>

            {/* Familles grand public : les goûts déclarés sont présélectionnés */}
            <FilterSection title="Genre de jeu" active={hasAny(selectedFamilies, Object.keys(FAMILIES))}>
              <div className="flex flex-wrap gap-1.5">
                {Object.keys(FAMILIES).map(key => (
                  <Chip
                    key={key}
                    active={selectedFamilies.includes(key)}
                    onClick={() => toggle(key)}
                    label={familyLabel(key)}
                  />
                ))}
              </div>
            </FilterSection>

            {/* Univers (regroupement de catégories BGG, géré en admin) */}
            {universes.length > 0 && (
              <FilterSection title="Univers" active={hasAny(selectedCategories, universes.map(u => u.label))}>
                <div className="flex flex-wrap gap-1.5">
                  {universes.map(item => (
                    <Chip
                      key={item.key}
                      small={false}
                      active={selectedCategories.includes(item.label)}
                      onClick={() => toggleCat(item.label)}
                      icon={item.emoji}
                      label={item.label}
                    />
                  ))}
                </div>
              </FilterSection>
            )}

            {/* Filtres avancés : les 13 verbes d'action, repliés par défaut */}
            <VerbFilters selected={selectedVerbs} onToggle={toggleVerb} id="reco-verbes" className="mt-4" />
          </aside>

          {/* ── Bouton mobile toggle filtres ─────────────────────────── */}
          <div className="order-first lg:hidden w-full">
            <button
              type="button"
              onClick={() => setFiltersOpen(v => !v)}
              aria-expanded={filtersOpen}
              className="w-full min-h-12 flex items-center justify-between px-4 panel text-base font-bold mb-0"
            >
              <span>Filtres {activeFiltersCount > 0 && `(${activeFiltersCount})`}</span>
              <span aria-hidden="true">{filtersOpen ? '−' : '+'}</span>
            </button>
          </div>

          {/* ── Zone résultats ────────────────────────────────────────── */}
          <div className="flex-1 min-w-0">
            <div className="mb-4">
              {together ? (
                /* Un seul bouton scindé : la partie gauche rouvre la fenêtre, la croix annule le groupe. */
                <div className="inline-flex items-stretch overflow-hidden rounded-2xl border-[3px] border-ink bg-brand-yellow shadow-[3px_3px_0_0_var(--color-ink)]">
                  <button type="button" aria-pressed="true" aria-haspopup="dialog" onClick={openGroup}
                    className="flex min-h-14 cursor-pointer flex-col items-start justify-center px-4 text-left hover:bg-amber-100">
                    <strong className="leading-tight">On joue à plusieurs ?</strong>
                    <span role="status" className="text-sm leading-tight">{applied.length + 1} joueurs dont vous · modifier</span>
                  </button>
                  <button type="button" onClick={clearGroup} aria-label="Annuler le groupe" title="Annuler le groupe"
                    className="flex min-w-12 cursor-pointer items-center justify-center border-l-[3px] border-ink text-lg font-bold hover:bg-brand-red">
                    <span aria-hidden="true">✕</span>
                  </button>
                </div>
              ) : (
                <button type="button" aria-pressed="false" aria-haspopup="dialog" onClick={openGroup} className="btn btn-secondary">
                  On joue à plusieurs ?
                </button>
              )}
            </div>
            <ActionDialog open={groupOpen} onClose={cancelGroup} title="On joue à plusieurs ?" wide>
              <p className="m-0 text-stone-600">Les goûts de chaque personne présente comptent avec les vôtres ; rien n’est enregistré.</p>
              <GuestsPanel state={guestState} />
              <div className="flex flex-wrap gap-3">
                <button type="button" onClick={validateGroup} className="btn btn-primary">Valider</button>
                <button type="button" onClick={cancelGroup} className="btn">Annuler</button>
              </div>
            </ActionDialog>
            {/* Scénarios, « joué » et jeux masqués restent en haut de la liste ; les autres réglages de table sont dans la barre latérale */}
            <div data-tour="reco-scenarios" className="panel mb-4 flex flex-col gap-3 bg-snow px-3 py-3">
              <ScenarioRow filters={context} onChange={setContext} idPrefix="reco-ctx" />
              <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                {/* « Joué » : un seul contrôle à trois positions plutôt que deux puces à bascule */}
                <div role="group" aria-label="Joué" className="inline-flex overflow-hidden rounded-xl border-[3px] border-ink">
                  {[
                    { value: null, label: 'Tous' },
                    { value: true, label: 'Déjà joué' },
                    { value: false, label: 'Jamais joué' },
                  ].map((o, i) => (
                    <button key={o.label} type="button" aria-pressed={(context.played ?? null) === o.value}
                      onClick={() => setContext(prev => ({ ...prev, played: o.value }))}
                      className={`min-h-11 cursor-pointer px-4 font-bold ${i > 0 ? 'border-l-[3px] border-ink' : ''} ${(context.played ?? null) === o.value ? 'bg-brand-yellow' : 'bg-paper hover:bg-amber-100'}`}>
                      {o.label}
                    </button>
                  ))}
                </div>
                <button type="button" aria-pressed={showHidden} onClick={() => setShowHidden(v => !v)} className="chip !min-h-11 gap-2 px-4">
                  <span aria-hidden="true">{showHidden ? '✓' : '○'}</span>
                  Afficher les jeux masqués
                </button>
              </div>
            </div>
            <ResultsPanel results={results} totals={totals} activeTab={activeTab} onTabChange={setActiveTab} type={type} onType={setType} onLoadMore={loadMore} feedback={feedback} context={together ? { ...context, players: applied.length + 1 } : context} showHidden={showHidden} />
          </div>

        </div>
      </div>
      <FeedbackNotice feedback={feedback} />
    </div>
  )
}
