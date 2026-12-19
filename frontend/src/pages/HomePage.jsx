import { useState, useEffect, useRef } from 'react'
import { Link } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { getForgottenGems, getHomeRecommendations, getTonightRecommendations, getWishlist } from '../api'
import WishSharing from '../components/WishSharing'
import InfoTip from '../components/InfoTip'
import GameCard from '../components/GameCard'
import AssociationPicks, { useAssociationPicks } from '../components/AssociationPicks'
import { FeedbackNotice } from '../components/GameFeedback'
import { useGameFeedback } from '../hooks/useGameFeedback'
import { momentDeLaJournee } from '../utils/moment'
import { DiceIcon, DownloadIcon, ScanIcon, SearchIcon, ShelfIcon, SparkIcon } from '../components/icons'

/* ── Bandeau d'accueil : titre et raccourcis vers les fonctionnalités ─── */
const SHORTCUTS = [
  { to: '/recommander', label: 'À quoi on joue', text: 'Des idées selon la table et le temps.', Icon: SparkIcon, accent: 'bg-brand-red' },
  { to: '/ludotheque', label: 'Ma ludothèque', text: 'Votre collection, jeu par jeu.', Icon: ShelfIcon, accent: 'bg-brand-green' },
  { to: '/rechercher', label: 'Explorer', text: 'Chercher un jeu, filtrer par style.', Icon: SearchIcon, accent: 'bg-brand-blue' },
  { to: '/parties', label: 'Mes parties', text: 'Garder la trace de vos parties.', Icon: DiceIcon, accent: 'bg-brand-yellow' },
  { to: '/scanner', label: 'Scanner une boîte', text: 'Retrouver un jeu par son code-barres.', Icon: ScanIcon, accent: 'bg-brand-green' },
]

function Hero() {
  return (
    <section aria-labelledby="titre-hero" className="flex flex-col gap-4">
      <h1 id="titre-hero" className="text-2xl leading-tight sm:text-3xl">À quoi on joue {momentDeLaJournee()}&nbsp;?</h1>
      <ul aria-label="Raccourcis" className="m-0 grid list-none grid-cols-2 gap-3 p-0 sm:grid-cols-3 xl:grid-cols-6">
        {SHORTCUTS.map(({ to, label, text, Icon, accent }) => (
          <li key={to}>
            <Link to={to} className="token-card h-full gap-2 p-4">
              <span aria-hidden="true" className={`flex size-11 items-center justify-center rounded-full border-[3px] border-ink ${accent}`}>
                <Icon width={22} height={22} />
              </span>
              <span className="font-display text-xl leading-tight">{label}</span>
              <span className="text-sm text-stone-600">{text}</span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  )
}

/* ── Carrousel horizontal ────────────────────────────────────────────── */
function Carousel({ items, label, feedback }) {
  const ref = useRef(null)
  const scroll = (dir) => ref.current?.scrollBy({ left: dir * 300, behavior: 'smooth' })

  return (
    <div className="relative">
      <button type="button" onClick={() => scroll(-1)} aria-label={`${label} : précédents`}
        className="btn absolute -left-3 top-1/3 z-10 hidden !min-h-11 w-11 !px-0 bg-paper shadow-token-sm lg:flex">‹</button>
      <ul ref={ref} aria-label={label} className="m-0 flex list-none snap-x snap-mandatory gap-5 overflow-x-auto px-1 pb-4 pt-1" style={{ scrollbarWidth: 'thin' }}>
        {items.map(({ game, why, feedback: saved }) => (
          <li key={game.id} className="w-56 shrink-0 snap-start sm:w-60">
            <GameCard game={game} why={why} verdict={feedback?.verdictOf(game.id, saved)} onFeedback={feedback?.send} />
          </li>
        ))}
      </ul>
      <button type="button" onClick={() => scroll(1)} aria-label={`${label} : suivants`}
        className="btn absolute -right-3 top-1/3 z-10 hidden !min-h-11 w-11 !px-0 bg-paper shadow-token-sm lg:flex">›</button>
    </div>
  )
}

// Rappel discret pour qui n'a rien déclaré (profil déduit ou démarrage à froid) : le questionnaire vit dans le compte : « Plus tard » le masque une semaine.
const INVITE_KEY = 'aqoj_gouts_plus_tard'
const INVITE_DELAY = 7 * 24 * 3600 * 1000

function inviteSnoozed(key = INVITE_KEY) {
  try {
    return Date.now() - Number(localStorage.getItem(key) ?? 0) < INVITE_DELAY
  } catch {
    return false
  }
}

// Plus rien à recommander sans matière : ni ludothèque ni partie. Trois façons d'en fournir, la plus rapide en premier.
const HISTORY_KEY = 'aqoj_historique_plus_tard'
const HISTORY_WAYS = [
  { to: '/compte#bgg', label: 'Renseigner mon compte BGG', text: 'Votre collection et vos notes arrivent en un clic.' },
  { to: '/ludotheque?import=myludo', label: 'Importer ma ludothèque MyLudo', text: 'Depuis le fichier CSV exporté de MyLudo.' },
  { to: '/parties', label: 'Enregistrer des parties', text: 'Quelques parties jouées suffisent pour cerner vos goûts.' },
]

function HistoryInvite({ hasTastes }) {
  const [hidden, setHidden] = useState(() => inviteSnoozed(HISTORY_KEY))
  if (hidden) return null

  const later = () => {
    try { localStorage.setItem(HISTORY_KEY, String(Date.now())) } catch { /* stockage indisponible : le rappel reviendra */ }
    setHidden(true)
  }

  return (
    <section aria-labelledby="titre-historique" className="panel flex flex-col gap-4 bg-amber-100 p-5">
      <div>
        <h2 id="titre-historique" className="text-xl sm:text-2xl">Des suggestions à votre image</h2>
        <p className="mt-1 text-stone-700">Dites-nous à quoi vous avez déjà joué : les idées de cette page s’ajusteront à vos goûts.</p>
      </div>
      <ul className="m-0 grid list-none gap-3 p-0 sm:grid-cols-3">
        {HISTORY_WAYS.map(({ to, label, text }) => (
          <li key={to}>
            <Link to={to} className="token-card h-full gap-1 p-4">
              <span className="font-bold">{label}</span>
              <span className="text-sm text-stone-600">{text}</span>
            </Link>
          </li>
        ))}
      </ul>
      <div className="flex flex-wrap items-center gap-x-5 gap-y-1">
        <Link to="/ludotheque/construire" className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4">Choisir parmi des jeux connus</Link>
        {!hasTastes && <Link to="/compte#gouts" className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4">Ou choisir mes goûts</Link>}
        <button type="button" onClick={later} className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4">Plus tard</button>
      </div>
    </section>
  )
}

function TasteInvite() {
  const [hidden, setHidden] = useState(inviteSnoozed)
  if (hidden) return null

  const later = () => {
    try { localStorage.setItem(INVITE_KEY, String(Date.now())) } catch { /* stockage indisponible : le rappel reviendra */ }
    setHidden(true)
  }

  return (
    <section aria-labelledby="titre-invitation" className="panel flex flex-col gap-3 bg-amber-100 p-5 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h2 id="titre-invitation" className="text-xl sm:text-2xl">Dites-nous ce que vous aimez</h2>
        <p className="mt-1 text-stone-700">Quelques styles de jeu suffisent pour des suggestions plus justes.</p>
      </div>
      <div className="flex flex-wrap items-center gap-3">
        <Link to="/compte#gouts" className="btn btn-primary">Choisir mes goûts</Link>
        <Link to="/ludotheque/construire" className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4">Choisir parmi des jeux connus</Link>
        <button type="button" onClick={later} className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4">Plus tard</button>
      </div>
    </section>
  )
}

/* ── Onglets décennie ────────────────────────────────────────────────── */
function DecadeTabs({ byDecade, feedback }) {
  const labels = Object.keys(byDecade)
  const [active, setActive] = useState(labels[0])

  if (labels.length === 0) return null
  const games = byDecade[active] ?? []

  return (
    <div>
      <div role="tablist" aria-label="Décennies" className="-mt-2 mb-2 flex gap-1.5 overflow-x-auto overflow-y-hidden py-2">
        {labels.map(label => (
          <button key={label} type="button" role="tab" id={`epoque-${label}`} aria-selected={active === label} aria-controls="epoque-panneau"
            onClick={() => setActive(label)} className="chip chip-sm shrink-0">
            {label}
            <span className="ml-1.5 opacity-80">{byDecade[label].length}</span>
          </button>
        ))}
      </div>
      {/* Dix jeux par décennie, dans le même carrousel que les autres rangées de l'accueil. */}
      <div id="epoque-panneau" role="tabpanel" aria-labelledby={`epoque-${active}`}>
        <Carousel key={active} items={games} label={`Par époque : ${active}`} feedback={feedback} />
      </div>
    </div>
  )
}

/* ── Onglets de la page : nouveautés, oubliés, époques ───────────────── */
function DiscoverTabs({ id: section, title, intro, tabs }) {
  const [active, setActive] = useState(tabs[0].id)
  const current = tabs.find(t => t.id === active) ?? tabs[0]

  return (
    <section aria-labelledby={`titre-${section}`} className="flex flex-col gap-2">
      <h2 id={`titre-${section}`} className="text-2xl sm:text-3xl">{title}</h2>
      {intro && <p className="m-0 text-stone-600">{intro}</p>}
      <div className="relative mb-3 mt-2">
        <div role="tablist" aria-label={title} className="tab-list">
          {tabs.map(({ id, label }) => (
            <button key={id} type="button" role="tab" id={`onglet-${section}-${id}`} aria-selected={current.id === id} aria-controls={`panneau-${section}`}
              onClick={() => setActive(id)} className="tab">
              {label}
            </button>
          ))}
        </div>
        {/* L'explication de l'onglet affiché vit au bout du filet, pas dans le contenu. */}
        {current.hint && <InfoTip className="absolute bottom-0 right-0" align="end" label={`À propos de « ${current.label} »`}>{current.hint}</InfoTip>}
      </div>
      <div id={`panneau-${section}`} role="tabpanel" aria-labelledby={`onglet-${section}-${current.id}`}>
        {current.content}
      </div>
    </section>
  )
}

const ENTRIES = [
  { to: '/rechercher', label: 'Chercher un jeu', text: 'Par son nom, en français ou en anglais.', Icon: SearchIcon },
  { to: '/recommander', label: 'À quoi on joue', text: 'Des idées selon la table et le temps.', Icon: DiceIcon },
  { to: '/ludotheque', label: 'Ma ludothèque', text: 'Votre collection, jeu par jeu.', Icon: ShelfIcon },
  { to: '/ludotheque?import=myludo', label: 'Importer ma collection', text: 'Depuis MyLudo, ou BGG depuis votre compte.', Icon: DownloadIcon },
]

/* ── Page ────────────────────────────────────────────────────────────── */
export default function HomePage() {
  const { user, loading: authLoading } = useAuth()
  const feedback = useGameFeedback()
  const [picksAll] = useAssociationPicks(!authLoading && !!user)

  // Suggestions sans filtre : le catalogue (nouveautés, époques) ; la ludothèque commune (ce que jouent les autres,
  // faciles à expliquer, oubliés) ; la ludothèque du membre (oubliés) ; ses envies.
  const [reco, setReco]               = useState(null)
  const [libraryIdeas, setLibraryIdeas] = useState({ easy: [], popular: [] })
  const [assoForgotten, setAssoForgotten] = useState([])
  const [ownForgotten, setOwnForgotten]   = useState([])
  const [wishlist, setWishlist]       = useState([])
  const [recoLoading, setRecoLoading] = useState(false)
  const [recoError, setRecoError]     = useState(null)

  useEffect(() => {
    if (authLoading || !user) return
    let current = true
    setRecoLoading(true)
    setRecoError(null)
    getHomeRecommendations()
      .then(data => { if (current) setReco(data) })
      .catch(err => { if (current) setRecoError(err.message) })
      .finally(() => { if (current) setRecoLoading(false) })
    getTonightRecommendations({ scope: 'library' })
      .then(data => { if (current) setLibraryIdeas(data) })
      .catch(() => { if (current) setLibraryIdeas({ easy: [], popular: [] }) })
    getForgottenGems({ scope: 'library' }).then(list => { if (current) setAssoForgotten(list) }).catch(() => { if (current) setAssoForgotten([]) })
    getForgottenGems().then(list => { if (current) setOwnForgotten(list) }).catch(() => { if (current) setOwnForgotten([]) })
    // Les envies de jeu : une partie enregistrée les retire côté serveur.
    getWishlist().then(list => { if (current) setWishlist(list) }).catch(() => { if (current) setWishlist([]) })
    return () => { current = false }
  }, [user, authLoading])

  // Un même jeu ne s'affiche qu'une fois dans une section ; un jeu écarté (« pas intéressé », « bof ») disparaît sans rechargement.
  const kept  = (list) => list.filter(({ game }) => !feedback.isHidden(game.id))
  // « L'asso vous conseille » passe en premier ; « Pas intéressé » en retire aussi la recommandation.
  const picks = picksAll.filter(({ game }) => !feedback.isHidden(game.id))
  const shown = new Set(picks.map(({ game }) => game.id))
  const fresh = (list) => {
    const out = kept(list).filter(({ game }) => !shown.has(game.id))
    out.forEach(({ game }) => shown.add(game.id))
    return out
  }

  // Envies du serveur + celles marquées ici depuis, sans celles retirées ou écartées entre-temps ; chaque jeu une fois.
  const wishIds = new Set()
  const wished  = [
    ...feedback.wanted.map(game => ({ game, feedback: 'want_to_play' })),
    ...wishlist,
  ].filter(({ game }) => {
    if (wishIds.has(game.id) || feedback.verdictOf(game.id, 'want_to_play') !== 'want_to_play') return false
    wishIds.add(game.id)
    return true
  })
  wished.forEach(({ game }) => shown.add(game.id))

  const own        = fresh(ownForgotten.map(game => ('game' in game ? game : { game })))
  const popular    = fresh(libraryIdeas.popular)
  const easy       = fresh(libraryIdeas.easy)
  const asso       = fresh(assoForgotten.map(game => ('game' in game ? game : { game })))
  const recentList = fresh(reco?.recent ?? [])
  const byDecade   = Object.fromEntries(Object.entries(reco?.byDecade ?? {}).map(([label, list]) => [label, kept(list)]).filter(([, list]) => list.length > 0))

  const noHistory  = !recoLoading && reco !== null && reco.hasHistory === false
  const showInvite = !recoLoading && reco !== null && !noHistory && !(reco.declared?.length > 0)

  const mineTabs = [
    wished.length > 0 && { id: 'envies', label: `Mes envies de jeu (${wished.length})`, hint: 'Les jeux que vous aimeriez jouer. Une partie enregistrée sur un jeu le retire de cette liste.', content: (
      <>
        <WishSharing compact />
        <Carousel items={wished} label="Mes envies de jeu" feedback={feedback} />
      </>
    ) },
    own.length > 0 && { id: 'oublies', label: 'À ressortir', hint: 'Des jeux de votre ludothèque que vous n’avez pas joués depuis un moment.', content: (
      <Carousel items={own} label="À ressortir de ma ludothèque" />
    ) },
  ].filter(Boolean)

  const assoTabs = [
    popular.length > 0 && { id: 'populaires', label: 'Ce que jouent les autres membres', content: <Carousel items={popular} label="Ce que jouent les autres membres" feedback={feedback} /> },
    easy.length > 0 && { id: 'faciles', label: 'Faciles à expliquer', content: <Carousel items={easy} label="Faciles à expliquer" feedback={feedback} /> },
    asso.length > 0 && { id: 'oublies', label: 'Oubliés de la ludothèque', content: <Carousel items={asso} label="Oubliés de la ludothèque de l’asso" /> },
  ].filter(Boolean)

  const discoverTabs = [
    recentList.length > 0 && { id: 'nouveautes', label: 'Nouveautés pour vous', hint: 'Dix nouveautés parmi les plus suivies sur BGG, sorties récemment ou à paraître, qui ne sont pas dans votre ludothèque.', content: (
      <Carousel items={recentList} label="Nouveautés pour vous" feedback={feedback} />
    ) },
    Object.keys(byDecade).length > 0 && { id: 'epoque', label: 'Par époque', content: <DecadeTabs byDecade={byDecade} feedback={feedback} /> },
  ].filter(Boolean)

  const empty = !recoLoading && !recoError && reco !== null && [mineTabs, assoTabs, discoverTabs].every(t => t.length === 0) && picks.length === 0

  return (
    <div className="flex flex-col gap-10 px-4 py-6 sm:px-6 lg:px-10 lg:py-8">
      {!authLoading && user && <Hero />}
      {!authLoading && !user && (
        <section aria-label="Par où commencer" className="flex flex-col gap-4">
          <h1 className="text-2xl leading-tight sm:text-3xl">À quoi on joue {momentDeLaJournee()}&nbsp;?</h1>
          <ul className="m-0 grid list-none grid-cols-1 gap-5 p-0 sm:grid-cols-2 xl:grid-cols-4">
            {ENTRIES.map(({ to, label, text, Icon }) => (
              <li key={to}>
                <Link to={to} className="token-card h-full gap-2 p-5">
                  <Icon width={32} height={32} />
                  <span className="font-display text-2xl leading-tight">{label}</span>
                  <span className="text-stone-600">{text}</span>
                </Link>
              </li>
            ))}
          </ul>
          <p className="mt-2 text-center">
            <Link to="/connexion" className="btn btn-secondary">Se connecter pour des suggestions sur mesure</Link>
          </p>
        </section>
      )}

      {!authLoading && user && (
        <>
          {noHistory && <HistoryInvite hasTastes={reco.declared?.length > 0} />}

          <AssociationPicks items={picks} feedback={feedback} />

          {recoLoading && (
            <p role="status" className="flex items-center justify-center gap-3 py-12 text-stone-600">
              <span className="h-5 w-5 animate-spin rounded-full border-[3px] border-stone-300 border-t-brand-red" aria-hidden="true" />
              Analyse de votre profil…
            </p>
          )}

          {!recoLoading && recoError && (
            <p role="alert" className="py-8 text-center text-stone-600">Impossible de charger les recommandations.</p>
          )}

          {!recoLoading && mineTabs.length > 0 && <DiscoverTabs id="mienne" title="Dans ma ludothèque" tabs={mineTabs} />}
          {!recoLoading && assoTabs.length > 0 && <DiscoverTabs id="asso" title="À l’association" tabs={assoTabs} />}
          {!recoLoading && discoverTabs.length > 0 && <DiscoverTabs id="decouvrir" title="À découvrir" tabs={discoverTabs} />}

          {showInvite && <TasteInvite />}

          {empty && (
            <section className="panel mx-auto max-w-xl p-8 text-center">
              <h2 className="text-2xl">Pas encore de recommandations</h2>
              <p className="mt-2 mb-5 text-stone-600">
                Ajoutez des jeux à votre ludothèque et notez-les pour débloquer des suggestions personnalisées.
              </p>
              <Link to="/ludotheque" className="btn btn-primary">Ma ludothèque</Link>
            </section>
          )}
        </>
      )}

      <FeedbackNotice feedback={feedback} />
    </div>
  )
}
