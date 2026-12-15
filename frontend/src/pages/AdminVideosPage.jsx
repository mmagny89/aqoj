import { useCallback, useEffect, useState } from 'react'
import { attachRuleVideo, detachRuleVideo, getAdminVideos, ignoreRuleVideo } from '../api'
import { PageHeader, Section, Spinner } from '../components/AdminUi'
import { ErrorMessage } from '../components/forms'

const watchUrl = (id) => `https://www.youtube.com/watch?v=${encodeURIComponent(id)}`

/* File d'arbitrage des vidéos de règles (F17) : vidéos en attente avec leurs jeux candidats, et rattachements
   automatiques détachables. Les liens ouvrent YouTube dans un autre onglet, jamais un cadre intégré. */
export default function AdminVideosPage() {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  const load = useCallback(() => getAdminVideos().then(setData).catch((e) => setError(e.message)), [])
  useEffect(() => { load() }, [load])

  // Un geste à la fois : le double clic ne part qu'une fois (le serveur est de toute façon idempotent).
  const act = async (fn) => {
    if (busy) return
    setBusy(true)
    setError('')
    try {
      await fn()
      await load()
    } catch (e) {
      setError(e.message)
    } finally {
      setBusy(false)
    }
  }

  const attach = (video, game) => {
    const replace = Boolean(game.currentVideo)
    if (replace && !confirm(`« ${game.name} » a déjà une vidéo (${game.currentVideo}). La remplacer ? L’ancienne sera détachée.`)) return
    act(() => attachRuleVideo(video.id, game.id, replace))
  }

  if (!data && !error) return <Spinner />

  return (
    <>
      <PageHeader title="Vidéos de règles" intro="Rapprochements douteux de la playlist LudoChrono : rattachez, ignorez ou détachez." />
      <ErrorMessage>{error}</ErrorMessage>
      {data && (
        <>
          <Section id="videos-attente" title={`À arbitrer (${data.pendingTotal})`} intro={data.pendingTotal > data.pending.length ? `Les ${data.pending.length} plus récentes sont affichées ; les suivantes viennent à mesure que vous arbitrez.` : undefined}>
            {data.pending.length === 0 && <p className="m-0 font-bold">Aucune vidéo en attente.</p>}
            <ul className="m-0 flex list-none flex-col gap-4 p-0">
              {data.pending.map((video) => (
                <li key={video.id} className="flex flex-col gap-2 border-b-2 border-stone-200 pb-4 last:border-0">
                  <p className="m-0 break-words font-bold">
                    <a href={watchUrl(video.youtubeId)} target="_blank" rel="noopener noreferrer" className="underline">
                      {video.title}<span className="sr-only"> (s’ouvre sur YouTube, nouvel onglet)</span>
                    </a>
                  </p>
                  {video.candidates.length === 0 && <p className="m-0 text-sm text-stone-600">Aucun jeu candidat.</p>}
                  <ul className="m-0 flex list-none flex-col gap-2 p-0">
                    {video.candidates.map((game) => (
                      <li key={game.id} className="flex flex-wrap items-center gap-2">
                        <span className="min-w-0 break-words">{game.name}</span>
                        <button type="button" disabled={busy} onClick={() => attach(video, game)} className="btn btn-secondary">
                          Rattacher à ce jeu<span className="sr-only"> : {game.name}</span>
                        </button>
                      </li>
                    ))}
                  </ul>
                  <div>
                    <button type="button" disabled={busy} onClick={() => act(() => ignoreRuleVideo(video.id))} className="btn bg-paper">
                      Ignorer<span className="sr-only"> : {video.title}</span>
                    </button>
                  </div>
                </li>
              ))}
            </ul>
          </Section>

          <Section id="videos-auto" title={`Rattachées automatiquement (${data.auto.length})`} intro="Détacher une vidéo la retire de la fiche ; la synchronisation ne la reprendra pas.">
            {data.auto.length === 0 && <p className="m-0 font-bold">Aucune.</p>}
            <ul className="m-0 flex list-none flex-col gap-3 p-0">
              {data.auto.map((video) => (
                <li key={video.id} className="flex flex-wrap items-center gap-2">
                  <span className="min-w-0 break-words"><strong>{video.game.name}</strong> : {video.title}</span>
                  <button type="button" disabled={busy} onClick={() => act(() => detachRuleVideo(video.id))} className="btn bg-paper">
                    Détacher<span className="sr-only"> : {video.title}</span>
                  </button>
                </li>
              ))}
            </ul>
          </Section>
        </>
      )}
    </>
  )
}
