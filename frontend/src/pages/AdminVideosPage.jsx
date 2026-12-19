import { useCallback, useEffect, useRef, useState } from 'react'
import { attachRuleVideo, detachRuleVideo, getAdminVideos, ignoreRuleVideo } from '../api'
import { PageHeader, Section, Spinner } from '../components/AdminUi'
import { ErrorMessage, Field } from '../components/forms'
import GamePicker from '../components/GamePicker'

const TABS = [
  { id: 'pending', label: 'À arbitrer' },
  { id: 'auto', label: 'Rattachées automatiquement' },
  { id: 'manual', label: 'Rattachées à la main' },
]

const gameUrl = (id) => `/games/${id}`

function GameLink({ game, children }) {
  return (
    <a href={gameUrl(game.id)} target="_blank" rel="noopener noreferrer" className="underline">
      {children}<span className="sr-only"> (fiche du jeu, nouvel onglet)</span>
    </a>
  )
}

const watchUrl = (id) => `https://www.youtube.com/watch?v=${encodeURIComponent(id)}`

/* Visuel, nom (lien vers la fiche), année, éditeur et identifiant BGG : de quoi départager deux jeux homonymes. */
function GameInfo({ game }) {
  return (
    <>
      {game.imageUrl ? (
        <img src={game.imageUrl} alt="" loading="lazy" className="size-16 shrink-0 border-2 border-ink bg-cream object-cover" />
      ) : (
        <span className="size-16 shrink-0 border-2 border-ink bg-cream" aria-hidden="true" />
      )}
      <span className="flex min-w-0 flex-col">
        <span className="break-words font-bold"><GameLink game={game}>{game.name}</GameLink></span>
        <span className="text-sm text-stone-600">{[game.year, game.publisher, game.bggId && `BGG ${game.bggId}`].filter(Boolean).join(' · ')}</span>
      </span>
    </>
  )
}

/* File d'arbitrage des vidéos de règles (F17) : vidéos en attente avec leurs jeux candidats, et rattachements
   automatiques détachables, en deux onglets avec recherche. Les listes se chargent par lots au défilement (le serveur
   cherche les candidats de chaque ligne : tout d'un coup dépassait le délai). Les liens ouvrent YouTube dans un autre
   onglet, jamais un cadre intégré. */
export default function AdminVideosPage() {
  const [box, setBox] = useState({ tab: 'pending', items: [] })
  const [totals, setTotals] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(true)
  const [tab, setTab] = useState('pending')
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const request = useRef(0)
  const fetching = useRef(false)
  const sentinel = useRef(null)

  // Recherche différée : une requête au repos, pas une par frappe.
  useEffect(() => {
    const timer = setTimeout(() => setQuery(search.trim()), 300)
    return () => clearTimeout(timer)
  }, [search])

  const fetchPage = useCallback(async (offset) => {
    const id = ++request.current
    fetching.current = true
    setLoading(true)
    try {
      const data = await getAdminVideos(query, tab, offset)
      if (id !== request.current) return
      setTotals({ pending: data.pendingTotal, auto: data.autoTotal, manual: data.manualTotal })
      const list = data[tab]
      setBox((prev) => ({ tab, items: offset === 0 || prev.tab !== tab ? list : [...prev.items, ...list] }))
    } catch (e) {
      if (id === request.current) setError(e.message)
    } finally {
      if (id === request.current) {
        fetching.current = false
        setLoading(false)
      }
    }
  }, [query, tab])

  // Un autre onglet ou une autre recherche repart du début.
  useEffect(() => {
    setBox({ tab, items: [] })
    fetchPage(0)
  }, [fetchPage, tab])

  // Jamais les lignes d'un autre onglet (leur forme diffère) pendant le changement.
  const items = box.tab === tab ? box.items : []
  const total = totals ? totals[tab] : 0
  const hasMore = items.length < total

  // Le lot suivant se charge quand la fin de la liste approche ; le bouton reste le recours au clavier.
  useEffect(() => {
    const el = sentinel.current
    if (!hasMore || !el || typeof IntersectionObserver === 'undefined') return undefined
    const observer = new IntersectionObserver((entries) => {
      if (entries[0].isIntersecting && !fetching.current) fetchPage(items.length)
    }, { rootMargin: '400px' })
    observer.observe(el)
    return () => observer.disconnect()
  }, [hasMore, items.length, fetchPage])

  // Un geste à la fois : le double clic ne part qu'une fois (le serveur est de toute façon idempotent).
  // La ligne traitée sort de la liste sans tout recharger (le défilement reste en place) ; seuls les totaux se relisent.
  const act = async (fn, id) => {
    if (busy) return
    setBusy(true)
    setError('')
    try {
      await fn()
      setBox((prev) => ({ ...prev, items: prev.items.filter((v) => v.id !== id) }))
      const data = await getAdminVideos(query, 'totals')
      setTotals({ pending: data.pendingTotal, auto: data.autoTotal, manual: data.manualTotal })
    } catch (e) {
      setError(e.message)
    } finally {
      setBusy(false)
    }
  }

  const attach = (video, game) => {
    const replace = Boolean(game.currentVideo)
    if (replace && !confirm(`« ${game.name} » a déjà une vidéo (${game.currentVideo}). La remplacer ? L’ancienne sera détachée.`)) return
    act(() => attachRuleVideo(video.id, game.id, replace), video.id)
  }

  // Jeu cherché dans tout le catalogue : le serveur dit si le jeu a déjà une vidéo, le remplacement se confirme alors.
  // Un geste sur les jeux d'une vidéo déjà rattachée : la ligne reste, on relit la liste depuis le début.
  const actOnGames = async (fn) => {
    if (busy) return
    setBusy(true)
    setError('')
    try {
      await fn()
    } catch (e) {
      setError(e.message)
    } finally {
      await fetchPage(0)
      setBusy(false)
    }
  }

  const addGame = (video, game) => actOnGames(async () => {
    try {
      await attachRuleVideo(video.id, game.id, false)
    } catch (e) {
      if (e.status !== 409) throw e
      const current = e.data?.current?.title ? ` (${e.data.current.title})` : ''
      if (!confirm(`« ${game.name} » a déjà une vidéo${current}. La remplacer ? L’ancienne perdra ce jeu.`)) throw e
      await attachRuleVideo(video.id, game.id, true)
    }
  })

  const attachChosen = (video, game) => act(async () => {
    try {
      await attachRuleVideo(video.id, game.id, false)
    } catch (e) {
      if (e.status !== 409) throw e
      const current = e.data?.current?.title ? ` (${e.data.current.title})` : ''
      if (!confirm(`« ${game.name} » a déjà une vidéo${current}. La remplacer ? L’ancienne sera détachée.`)) throw e
      await attachRuleVideo(video.id, game.id, true)
    }
  }, video.id)

  if (!totals && !error) return <Spinner />

  const empty = !loading && items.length === 0
  return (
    <>
      <PageHeader title="Vidéos de règles" intro="Rapprochements douteux de la playlist LudoChrono : rattachez, ignorez ou détachez." />
      <ErrorMessage>{error}</ErrorMessage>
      {totals && (
        <>
          <div role="tablist" aria-label="Vidéos de règles" className="tab-list mb-5">
            {TABS.map(({ id, label }) => (
              <button key={id} type="button" role="tab" id={`onglet-${id}`} aria-selected={tab === id} aria-controls="videos-panneau"
                onClick={() => setTab(id)} className="tab">
                {label} ({totals[id]})
              </button>
            ))}
          </div>
          <div id="videos-panneau" role="tabpanel" aria-labelledby={`onglet-${tab}`}>
            <Section
              id={`videos-${tab}`}
              title={TABS.find((t) => t.id === tab).label}
              intro={tab === 'manual'
                ? 'Une vidéo peut expliquer plusieurs jeux : ajoutez-en, ou retirez-en un seul.'
                : tab === 'auto' ? 'Détacher une vidéo la retire de la fiche ; la synchronisation ne la reprendra pas.' : undefined}
            >
              <Field
                label="Rechercher"
                hint="(titre de la vidéo, nom du jeu)"
                type="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                autoComplete="off"
                className="max-w-xl"
              />
              {empty && <p className="m-0 font-bold">{query ? 'Aucune vidéo ne correspond.' : 'Aucune vidéo.'}</p>}
              <ul className="m-0 flex list-none flex-col gap-4 p-0">
                {tab === 'pending' && items.map((video) => (
                  <li key={video.id} className="flex flex-col gap-2 border-b-2 border-stone-200 pb-4 last:border-0">
                    <p className="m-0 break-words font-bold">
                      <a href={watchUrl(video.youtubeId)} target="_blank" rel="noopener noreferrer" className="underline">
                        {video.title}<span className="sr-only"> (s’ouvre sur YouTube, nouvel onglet)</span>
                      </a>
                    </p>
                    {video.candidates.length === 0 && <p className="m-0 text-sm text-stone-600">Aucun jeu candidat.</p>}
                    <ul className="m-0 flex list-none flex-col gap-2 p-0">
                      {video.candidates.map((game) => (
                        <li key={game.id} className="flex flex-wrap items-center gap-3">
                          <GameInfo game={game} />
                          <button type="button" disabled={busy} onClick={() => attach(video, game)} className="btn btn-secondary">
                            Rattacher à ce jeu<span className="sr-only"> : {game.name}</span>
                          </button>
                        </li>
                      ))}
                    </ul>
                    <details className="max-w-xl">
                      <summary className="inline-flex min-h-11 cursor-pointer items-center font-bold underline underline-offset-4">
                        Chercher un autre jeu<span className="sr-only"> : {video.title}</span>
                      </summary>
                      <GamePicker value={null} onChange={(game) => game && attachChosen(video, game)} label={`Jeu de la vidéo « ${video.title} »`} />
                    </details>
                    <div>
                      <button type="button" disabled={busy} onClick={() => act(() => ignoreRuleVideo(video.id), video.id)} className="btn bg-paper">
                        Ignorer<span className="sr-only"> : {video.title}</span>
                      </button>
                    </div>
                  </li>
                ))}
                {tab === 'auto' && items.map((video) => (
                  <li key={video.id} className="flex flex-wrap items-center gap-3 border-b-2 border-stone-200 pb-4 last:border-0">
                    <GameInfo game={video.game} />
                    <p className="m-0 min-w-0 break-words text-sm">
                      <a href={watchUrl(video.youtubeId)} target="_blank" rel="noopener noreferrer" className="underline">
                        {video.title}<span className="sr-only"> (s’ouvre sur YouTube, nouvel onglet)</span>
                      </a>
                    </p>
                    <button type="button" disabled={busy} onClick={() => act(() => detachRuleVideo(video.id), video.id)} className="btn bg-paper">
                      Détacher<span className="sr-only"> : {video.title}</span>
                    </button>
                  </li>
                ))}
                {tab === 'manual' && items.map((video) => (
                  <li key={video.id} className="flex flex-col gap-2 border-b-2 border-stone-200 pb-4 last:border-0">
                    <p className="m-0 break-words font-bold">
                      <a href={watchUrl(video.youtubeId)} target="_blank" rel="noopener noreferrer" className="underline">
                        {video.title}<span className="sr-only"> (s’ouvre sur YouTube, nouvel onglet)</span>
                      </a>
                    </p>
                    <ul className="m-0 flex list-none flex-col gap-2 p-0">
                      {video.games.map((game) => (
                        <li key={game.id} className="flex flex-wrap items-center gap-3">
                          <GameInfo game={game} />
                          <button type="button" disabled={busy} onClick={() => actOnGames(() => detachRuleVideo(video.id, game.id))} className="btn bg-paper">
                            Retirer ce jeu<span className="sr-only"> : {game.name}</span>
                          </button>
                        </li>
                      ))}
                    </ul>
                    <details className="max-w-xl">
                      <summary className="inline-flex min-h-11 cursor-pointer items-center font-bold underline underline-offset-4">
                        Ajouter un jeu<span className="sr-only"> : {video.title}</span>
                      </summary>
                      <GamePicker value={null} onChange={(game) => game && addGame(video, game)} label={`Jeu à ajouter à « ${video.title} »`} />
                    </details>
                  </li>
                ))}
              </ul>
              {loading && <Spinner />}
              {hasMore && !loading && (
                <div ref={sentinel} className="mt-4">
                  <button type="button" onClick={() => fetchPage(items.length)} className="btn bg-paper">
                    Voir la suite ({items.length} sur {total})
                  </button>
                </div>
              )}
            </Section>
          </div>
        </>
      )}
    </>
  )
}
