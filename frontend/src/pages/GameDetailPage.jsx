import { useState, useEffect } from 'react'
import { useParams, useNavigate, useLocation, Link } from 'react-router-dom'
import { getGame, createSession, getSimilarGames } from '../api'
import GameCard, { coverColor, initials } from '../components/GameCard'
import { AddPlayIcon, AwardIcon, ChevronDownIcon, LinkIcon, NoteIcon, TeachIcon } from '../components/icons'
import IconButton from '../components/IconButton'
import OwnedToggle from '../components/OwnedToggle'
import GameRating from '../components/GameRating'
import SessionGameRating from '../components/SessionGameRating'
import AssociationNote from '../components/AssociationNote'
import { playerCounts } from '../utils/contexte'
import RuleVideo from '../components/RuleVideo'
import RecommendGame from '../components/RecommendGame'
import ActionDialog from '../components/ActionDialog'
import Explainers from '../components/Explainers'
import { useAuth } from '../context/AuthContext'
import { ErrorMessage, inputClass } from '../components/forms'
import { familyLabel, attributeLabels } from '../utils/verbes'
import { frenchEditionLabel, gameImage, originalEditionLabel } from '../utils/game'

/* ── Complexité visuelle ─────────────────────────────────────────────── */
/* Groupe d'actions de la fiche : un libellé discret au-dessus d'un bandeau qui réunit ses boutons. */
function ActionGroup({ label, children }) {
  return (
    <div role="group" aria-label={label} className="flex flex-col gap-1">
      <span aria-hidden="true" className="px-1 text-xs font-bold uppercase tracking-wide text-stone-600">{label}</span>
      <div className="flex flex-wrap items-start gap-2 rounded-2xl border-2 border-dashed border-stone-300 p-2">{children}</div>
    </div>
  )
}

function ComplexityBar({ value }) {
  const steps = [1, 2, 3, 4, 5]
  const label = value < 1.8 ? 'Accessible' : value < 2.5 ? 'Familial' : value < 3.5 ? 'Intermédiaire' : value < 4.2 ? 'Expert' : 'Très complexe'
  return (
    <div>
      <div className="flex gap-1 mb-1">
        {steps.map(s => (
          <div key={s} className={`h-2 flex-1 rounded-full transition-all ${s <= Math.round(value) ? 'bg-amber-400' : 'bg-stone-200'}`} />
        ))}
      </div>
      <div className="flex justify-between text-xs text-stone-400">
        <span>{value.toFixed(1)}/5</span>
        <span className="font-medium text-stone-600">{label}</span>
      </div>
    </div>
  )
}

/* ── Ligne jeu/extension cliquable (réutilisée dans plusieurs sections) ─ */
function GameRow({ g, currentId }) {
  const isCurrent = g.id === currentId
  return (
    <Link
      to={`/games/${g.id}`}
      className={`flex items-center gap-3 p-2.5 rounded-xl border transition-all hover:shadow-sm ${
        isCurrent
          ? 'bg-amber-50 border-amber-200 ring-1 ring-amber-300'
          : g.owned
            ? 'bg-emerald-50 border-emerald-200 hover:border-emerald-300'
            : 'bg-stone-50 border-stone-200 hover:border-stone-300'
      }`}
    >
      {g.imageUrl
        ? <img src={g.imageUrl} alt={g.name} className="w-10 h-10 rounded-lg object-cover flex-shrink-0" />
        : <div className="w-10 h-10 rounded-lg bg-stone-200 flex items-center justify-center flex-shrink-0 text-stone-400 text-lg">🎲</div>
      }
      <div className="min-w-0 flex-1">
        <div className="flex items-center gap-1.5 flex-wrap">
          <span className="text-sm font-semibold text-stone-800 truncate">{g.name}</span>
          {isCurrent && <span className="text-[10px] bg-amber-100 text-amber-700 px-1.5 py-0.5 rounded-full font-medium flex-shrink-0">Cette extension</span>}
          {g.owned && !isCurrent && <span className="text-[10px] bg-emerald-100 text-emerald-700 px-1.5 py-0.5 rounded-full font-medium flex-shrink-0">✓ Vous l’avez</span>}
          {!g.owned && !isCurrent && g.inAssociation && <span className="text-[10px] bg-sky-100 text-sky-800 px-1.5 py-0.5 rounded-full font-medium flex-shrink-0">À l’association</span>}
          {!g.owned && !isCurrent && !g.inAssociation && g.withMember && <span className="text-[10px] bg-sky-100 text-sky-800 px-1.5 py-0.5 rounded-full font-medium flex-shrink-0">Chez un membre</span>}
          {g.isExpansion && !isCurrent && <span className="text-[10px] bg-stone-100 text-stone-500 px-1.5 py-0.5 rounded-full font-medium flex-shrink-0">Extension</span>}
        </div>
        {g.yearPublished && <span className="text-xs text-stone-400">{g.yearPublished}</span>}
      </div>
      <div className="flex items-center gap-1.5 flex-shrink-0">
        {g.ratingBgg && <span className="text-xs font-bold text-amber-600">{g.ratingBgg.toFixed(1)}</span>}
        {!isCurrent && <span className="text-stone-300 text-xs">›</span>}
      </div>
    </Link>
  )
}

/* ── Boutons d'achat ─────────────────────────────────────────────────── */
const SHOPS = [
  {
    key: 'crique',
    label: 'La Crique',
    url: (name) => `https://www.crique-aux-jeux.fr/recherche?controller=search&s=${encodeURIComponent(name)}`,
  },
  {
    key: 'ludipassion',
    label: 'Ludipassion',
    url: (name) => `https://ludipassion.fr/search?q=${encodeURIComponent(name)}`,
  },
  {
    key: 'passtemps',
    label: 'Le Passe Temps',
    url: (name) => `https://www.le-passe-temps.com/recherche?controller=search&s=${encodeURIComponent(name)}`,
  },
  {
    key: 'philibert',
    label: 'Philibert',
    url: (name) => `https://www.philibertnet.com/fr/recherche?search_query=${encodeURIComponent(name)}`,
  },
]

function CartIcon() {
  return (
    <svg aria-hidden="true" viewBox="0 0 24 24" className="h-5 w-5 shrink-0" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round">
      <path d="M3 4h2.5l2.2 10.2a1.5 1.5 0 0 0 1.5 1.2h7.6a1.5 1.5 0 0 0 1.5-1.1L20 8H6.2" />
      <circle cx="9.5" cy="19.5" r="1.3" />
      <circle cx="17" cy="19.5" r="1.3" />
    </svg>
  )
}

/* Bloc replié par défaut (« Où l'acheter » n'en est plus un : toujours ouvert) : le titre (un `h2`) est le résumé, le contenu reste dans le DOM. */
function Disclosure({ id, title, count, children }) {
  return (
    <details className="group panel p-4">
      <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3">
        <h2 id={id} className="m-0 text-xl">
          {title}{count != null && <span className="text-base font-normal text-stone-600"> ({count})</span>}
        </h2>
        {/* Indicateur seul (le résumé entier est cliquable) : chevron rond qui pivote à l'ouverture. */}
        <span aria-hidden="true" className="grid h-9 w-9 shrink-0 place-items-center rounded-full border-2 border-ink bg-cream transition-transform group-open:rotate-180 group-hover:bg-brand-yellow">
          <ChevronDownIcon width={18} height={18} />
        </span>
      </summary>
      <div className="mt-2">{children}</div>
    </details>
  )
}

function ShopButtons({ gameName }) {
  return (
    <div>
      <ul className="m-0 flex list-none flex-wrap gap-2 p-0">
        {SHOPS.map(shop => (
          <li key={shop.key}>
            <a
              href={shop.url(gameName)}
              target="_blank"
              rel="noopener noreferrer"
              className="btn bg-paper text-sm font-bold"
              aria-label={`Chercher ${gameName} chez ${shop.label} (nouvel onglet)`}
            >
              <CartIcon />
              {shop.label}
            </a>
          </li>
        ))}
      </ul>
    </div>
  )
}

/* ── Extensions : toutes, classées côté API (les nôtres, puis les mieux notées) ── */
function ExpansionsPanel({ expansions }) {
  return (
    <Disclosure id="titre-extensions" title="Extensions" count={expansions.length}>
      <p className="mb-3 mt-0 text-xs text-stone-600">Les vôtres d’abord, puis celles que l’association ou un membre peut prêter, puis les mieux notées.</p>
      <div className="space-y-2">
        {expansions.map(exp => (
          <GameRow key={exp.id} g={exp} currentId={null} />
        ))}
      </div>
    </Disclosure>
  )
}

/* ── Page principale ─────────────────────────────────────────────────── */
/* Une fiche par jeu : passer d'un jeu à l'autre (jeux similaires, extensions) remonte la page entière,
   qui repart d'un état vierge (possession, fenêtres, formulaire) et affiche « Chargement du jeu… »
   au lieu de laisser l'ancien jeu à l'écran ; la vue revient en haut. */
const formatNote = n => n.toLocaleString('fr', { minimumFractionDigits: 1, maximumFractionDigits: 1 })

export default function GameDetailPage() {
  const { id } = useParams()
  useEffect(() => { window.scrollTo(0, 0) }, [id])
  return <GameDetail key={id} id={id} />
}

function GameDetail({ id }) {
  const navigate = useNavigate()
  // Message laissé par la page qui ouvre la fiche (F26 : proposition de code refusée pour la journée).
  const notice = useLocation().state?.notice
  const auth = useAuth()
  const [game, setGame] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [owned, setOwned] = useState(null)
  const [descExpanded,  setDescExpanded]  = useState(false)
  const [showOriginal,  setShowOriginal]  = useState(false)
  const [similarGames,  setSimilarGames]  = useState(null)
  const [similarLimit,  setSimilarLimit]  = useState(5)
  const [similarLoading, setSimilarLoading] = useState(false)

  const [showSessionForm, setShowSessionForm] = useState(false)
  // Une seule fenêtre à la fois : 'note' | 'recommend' | 'explain', ouvertes par les boutons de la barre d'actions.
  const [dialog, setDialog] = useState(null)
  const [sessionForm, setSessionForm] = useState({ playersCount: 4, rating: null, gameRating: null, note: '' })
  const [submitting, setSubmitting] = useState(false)
  const [sessionDone, setSessionDone] = useState(false)
  const [sessionError, setSessionError] = useState('')

  useEffect(() => {
    getGame(id)
      .then(setGame)
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false))
    // Chargement initial : 5 jeux similaires
    setSimilarLoading(true)
    getSimilarGames(id, 5)
      .then(data => { setSimilarGames(data); setSimilarLimit(5) })
      .catch(() => {})
      .finally(() => setSimilarLoading(false))
  }, [id])

  const loadMoreSimilar = () => {
    const newLimit = similarLimit + 5
    setSimilarLoading(true)
    getSimilarGames(id, newLimit)
      .then(data => { setSimilarGames(data); setSimilarLimit(newLimit) })
      .catch(() => {})
      .finally(() => setSimilarLoading(false))
  }

  const openSessionForm = () => {
    setShowSessionForm(true)
    setSessionDone(false)
  }

  const closeSessionForm = () => { setShowSessionForm(false); setSessionError('') }
  const closeDialog = () => setDialog(null)
  // Après un conseil posé ou retiré : la fiche est relue (le conseil vient de l'API, identique pour tous).
  const reloadGame = () => { getGame(id).then(setGame).catch(() => {}) }

  const handleSession = async (e) => {
    e.preventDefault()
    setSubmitting(true)
    setSessionError('')
    try {
      await createSession({
        gameId: Number(id),
        playersCount: sessionForm.playersCount,
        rating: sessionForm.rating,
        // Seulement un jeu non noté ; le serveur l'ignore de toute façon si une note existe déjà.
        ...(game.myRating == null && sessionForm.gameRating != null ? { gameRating: sessionForm.gameRating } : {}),
        note: sessionForm.note || null,
      })
      setSessionDone(true)
      setShowSessionForm(false)
      setSessionForm(f => ({ ...f, gameRating: null }))
      if (sessionForm.gameRating != null) reloadGame()
    } catch (err) {
      setSessionError(err.message)
    } finally {
      setSubmitting(false)
    }
  }

  if (loading) return (
    <div role="status" className="flex min-h-[60vh] flex-col items-center justify-center gap-3">
      <div aria-hidden="true" className="h-10 w-10 animate-spin rounded-full border-4 border-ink/15 border-t-brand-red" />
      <p className="m-0 font-bold text-stone-700">Chargement du jeu…</p>
    </div>
  )

  if (error || !game) return (
    <div className="px-4 py-16 text-center text-stone-500 sm:px-6 lg:px-10">
      <div className="text-5xl mb-4">😕</div>
      <p className="font-medium">{error || 'Jeu introuvable'}</p>
      <button onClick={() => navigate(-1)} className="mt-4 text-amber-600 hover:underline text-sm">← Retour</button>
    </div>
  )

  const playerRange = game.minPlayers === game.maxPlayers
    ? `${game.minPlayers} joueur${game.minPlayers > 1 ? 's' : ''}`
    : `${game.minPlayers}–${game.maxPlayers} joueurs`

  // Familles grand public et univers : les verbes d'action n'apparaissent ni ici ni sur la fiche (filtres avancés seulement).
  const families  = game.audienceFamilies ?? []
  const universes = game.universes ?? []
  const tags      = attributeLabels(game)
  const bggMechanics = game.mechanics ?? []

  // game.name = nom d'affichage FR si dispo, sinon EN original
  // game.nameOriginal = nom BGG anglais original
  const displayName = game.name
  const image       = gameImage(game)
  const editionFr   = frenchEditionLabel(game)
  const origine     = originalEditionLabel(game)
  // Sondage BGG : « Idéal à » et « Conseillé à », sous le nombre de joueurs (null = sondage absent, rien d'affiché).
  const ideal       = playerCounts(game.bestPlayers)
  const conseille   = playerCounts(game.recommendedPlayers)
  // La traduction automatique de la description, quand elle existe, passe devant l'original anglais.
  const translated      = Boolean(game.descriptionFr) && !showOriginal
  const descriptionText = (translated ? game.descriptionFr : game.description) ?? ''
  const hasFrName   = game.nameOriginal && game.nameOriginal !== game.name
  const canAnimate  = Boolean(auth?.user?.isAnimator || auth?.user?.isAdmin) && !game.isExpansion
  const ownedNow    = owned ?? game.owned === true
  const reco        = game.associationRecommendation ?? null

  return (
    <div className="space-y-5 px-4 py-6 sm:px-6 lg:px-10">

      {/* Nav */}
      <button type="button" onClick={() => navigate(-1)} className="inline-flex min-h-11 items-center gap-2 font-bold hover:underline underline-offset-4">
        <span aria-hidden="true">←</span> Retour
      </button>

      {notice && <p role="status" className="panel bg-amber-100 p-4 font-bold">{notice}</p>}

      {/* ── Hero : image gauche + infos droite ────────────────────────── */}
      <div className="panel overflow-hidden shadow-token-lg">
        <div className="flex flex-col sm:flex-row gap-0">

          {/* Image */}
          {/* Visuel en pleine largeur de sa colonne, à sa hauteur naturelle (jamais rogné) ; le fond prolonge la colonne. */}
          <div className={`sm:w-72 lg:w-96 xl:w-[30rem] flex-shrink-0 border-b-[3px] sm:border-b-0 sm:border-r-[3px] border-ink ${image ? 'bg-cream' : coverColor(game)}`}>
            {image ? (
              <img src={image} alt="" className="block h-auto w-full" />
            ) : (
              <div className="grid h-80 w-full place-items-center font-display text-7xl sm:h-full sm:min-h-96" aria-hidden="true">{initials(game.name)}</div>
            )}
          </div>

          {/* Infos */}
          <div className="flex-1 p-5 flex flex-col gap-4">

            {/* Identité : nom, éditions sur une ligne, puis le résumé (familles et gestes ; les chiffres sont dans les faits clés) */}
            <div>
              {game.isExpansion && <span className="badge mb-1 bg-cream">Extension</span>}
              {/* Titre (et, en petit dessous, le titre d'origine s'il diffère), notes à droite. */}
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                  <h1 className="text-4xl leading-[1.05] sm:text-5xl">{displayName}</h1>
                  {hasFrName && <p className="mt-0.5 text-sm text-stone-500"><span className="sr-only">Titre d'origine : </span>{game.nameOriginal}</p>}
                </div>
                <div className="flex flex-wrap items-stretch gap-2">
                  {/* F30 : « Ma note », pour un membre connecté, à gauche de la note BGG (jeu possédé ou non). */}
                  {auth?.user && (
                    <GameRating key={`note-${game.id}-${game.myRating ?? 'x'}`} gameId={game.id} rating={game.myRating ?? null} source={game.myRatingSource ?? null} />
                  )}
                  {game.platformRating != null && (
                    <dl className="m-0 shrink-0 rounded-xl border-[3px] border-ink bg-paper px-3 py-1.5">
                      <dt className="text-xs font-bold uppercase">note de l'asso</dt>
                      <dd className="m-0 font-display text-2xl leading-tight">{formatNote(game.platformRating)}</dd>
                      <dd className="m-0 text-xs text-stone-700">{game.platformRatingCount.toLocaleString('fr')} {game.platformRatingCount > 1 ? 'votes' : 'vote'}</dd>
                    </dl>
                  )}
                  {game.ratingBgg != null && (
                    <dl className="m-0 shrink-0 rounded-xl border-[3px] border-ink bg-brand-yellow px-3 py-1.5">
                      <dt className="text-xs font-bold uppercase">note BGG</dt>
                      <dd className="m-0 font-display text-2xl leading-tight">{formatNote(game.ratingBgg)}</dd>
                      {game.usersRated != null && <dd className="m-0 text-xs text-stone-700">{game.usersRated.toLocaleString('fr')} votes</dd>}
                    </dl>
                  )}
                </div>
              </div>
              {(origine || editionFr) && (
                <p className="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-sm text-stone-600">
                  {/* Même éditeur et même année des deux côtés : une seule mention. */}
                  {origine && origine === editionFr && <span>Édition d'origine et française : <strong className="text-ink">{origine}</strong></span>}
                  {origine && origine !== editionFr && <span>Édition d'origine : <strong className="text-ink">{origine}</strong></span>}
                  {editionFr && editionFr !== origine && <span>Édition française : <strong className="text-ink">{editionFr}</strong></span>}
                </p>
              )}
              {game.summary?.text && (
                <p className="mt-2 max-w-prose text-base text-stone-700 break-words">{game.summary.text}</p>
              )}
            </div>

            {/* Faits clés et notes, sur une seule rangée de pavés bas */}
            <dl className="m-0 flex flex-wrap gap-2">
              <div className="rounded-xl border-[3px] border-ink bg-cream px-3 py-1.5">
                <dt className="text-xs font-bold uppercase text-stone-600">Joueurs</dt>
                <dd className="m-0 font-display text-2xl leading-tight">{playerRange}</dd>
                {(ideal || conseille) && (
                  <dd className="m-0 text-xs text-stone-700">
                    {[ideal && `Idéal à ${ideal}`, conseille && `Conseillé à ${conseille}`].filter(Boolean).join(' · ')}
                  </dd>
                )}
              </div>
              {game.playingTime > 0 && (
                <div className="rounded-xl border-[3px] border-ink bg-cream px-3 py-1.5">
                  <dt className="text-xs font-bold uppercase text-stone-600">Durée</dt>
                  <dd className="m-0 font-display text-2xl leading-tight">
                    {game.playingTime < 60
                      ? `${game.playingTime} min`
                      : `${Math.floor(game.playingTime / 60)} h${game.playingTime % 60 ? ' ' + game.playingTime % 60 : ''}`
                    }
                  </dd>
                </div>
              )}
              {game.minAge != null && game.minAge > 0 && (
                <div className="rounded-xl border-[3px] border-ink bg-cream px-3 py-1.5">
                  <dt className="text-xs font-bold uppercase text-stone-600">Âge</dt>
                  <dd className="m-0 font-display text-2xl leading-tight">{game.minAge} ans +</dd>
                </div>
              )}
              {game.complexity > 0 && (
                <div className="min-w-44 flex-1 rounded-xl border-[3px] border-ink bg-cream px-3 py-1.5">
                  <dt className="mb-1 text-xs font-bold uppercase text-stone-600">Complexité</dt>
                  <dd className="m-0"><ComplexityBar value={game.complexity} /></dd>
                </div>
              )}
            </dl>

            {/* Conseil de l'asso (F22, le même pour tous) et « Bon à savoir » côte à côte au bureau */}
            <div className="grid gap-3 empty:hidden lg:grid-cols-2">
              {reco && (
                <aside aria-label="Conseil de l’asso" className="rounded-xl border-[3px] border-ink bg-brand-yellow px-4 py-2.5">
                  <p className="m-0 flex items-center gap-2 font-bold">
                    <AwardIcon aria-hidden="true" className="h-5 w-5 shrink-0" />
                    L’asso vous conseille ce jeu
                  </p>
                  <p className="m-0 mt-1 break-words">
                    {reco.note && <>« {reco.note} » </>}<span className="text-sm whitespace-nowrap">— {reco.authorName}</span>
                  </p>
                </aside>
              )}
              <AssociationNote
                key={`note-${game.id}`}
                gameId={game.id}
                note={game.associationNote}
                canEdit={canAnimate}
                dialogOpen={dialog === 'note'}
                onDialogClose={closeDialog}
              />
            </div>

            <Explainers
              key={`${game.id}-${owned ?? game.owned}`}
              gameId={game.id}
              owned={owned ?? game.owned === true}
              explainers={game.explainers}
              explain={owned === null ? game.explain : { volunteer: false, displayName: game.explain?.displayName ?? '' }}
              dialogOpen={dialog === 'explain'}
              onDialogClose={closeDialog}
            />

            {/* Barre d'actions en trois groupes nommés : « Mes parties » (possession, partie, explication), « Découvrir » (vidéo, BoardGameGeek), « Animation » (animateurs) ; boutons icônes avec infobulle, chaque action s'ouvrant en fenêtre */}
            <div className="mt-auto flex flex-wrap items-start gap-2 border-t border-stone-100 pt-3">
              <div role="toolbar" aria-label="Actions sur ce jeu" className="flex flex-wrap items-start gap-x-4 gap-y-3">
                <ActionGroup label="Ma ludothèque">
                  {typeof game.owned === 'boolean' && (
                    <OwnedToggle key={`owned-${game.id}`} gameId={game.id} owned={game.owned} onChange={setOwned} />
                  )}
                  <IconButton label="Noter une partie" help="Enregistrez une partie jouée et votre avis." Icon={AddPlayIcon} onClick={openSessionForm} className="btn btn-primary !min-h-11" />
                  {ownedNow && (
                    <IconButton label="Je veux bien expliquer" help="Proposez-vous pour expliquer ce jeu aux autres membres." Icon={TeachIcon} onClick={() => setDialog('explain')} />
                  )}
                </ActionGroup>
                <ActionGroup label="Découvrir">
                  <RuleVideo key={`video-${game.id}`} video={game.ruleVideo} />
                  <IconButton
                    label={`Voir la fiche sur BoardGameGeek${game.bggRank ? ` · rang #${game.bggRank.toLocaleString('fr')}` : ''} (nouvel onglet)`}
                    help="Notes, avis et photos sur BoardGameGeek."
                    Icon={LinkIcon}
                    href={`https://boardgamegeek.com/${game.bggType === 'boardgameexpansion' ? 'boardgameexpansion' : 'boardgame'}/${game.bggId}`}
                    align="end"
                  />
                </ActionGroup>
                {canAnimate && (
                  <ActionGroup label="Animation">
                    <IconButton label="Bon à savoir" help="Une remarque durable de l’asso sur ce jeu (règle maison, matériel, astuce), affichée sur cette fiche." Icon={NoteIcon} onClick={() => setDialog('note')} />
                    <IconButton
                      label={reco ? 'Modifier le conseil de l’asso' : 'Conseiller ce jeu'}
                      help="Un conseil signé, visible de tous les membres sur cette fiche et sur l’accueil."
                      Icon={AwardIcon}
                      onClick={() => setDialog('recommend')}
                    />
                  </ActionGroup>
                )}
              </div>
              {sessionDone && <p role="status" className="m-0 w-full font-bold text-brand-green">Partie enregistrée, merci !</p>}
            </div>
            {canAnimate && (
              <RecommendGame
                key={`recommend-${game.id}-${reco?.id ?? 'aucun'}`}
                gameId={game.id}
                current={reco}
                open={dialog === 'recommend'}
                onClose={closeDialog}
                onSaved={reloadGame}
              />
            )}
          </div>
        </div>
      </div>

      {/* ── Description ──────────────────────────────────────────────────── */}
      {game.description && (
        <div className="panel p-5">
          <div className="mb-3 flex flex-wrap items-center gap-x-3 gap-y-1">
            <p className="m-0 text-xs font-semibold text-stone-400 uppercase tracking-wide">Description</p>
            {translated && <span className="badge bg-cream">Traduction automatique</span>}
          </div>
          <div className="relative">
            <p lang={translated ? 'fr' : 'en'} className={`text-stone-600 text-sm leading-relaxed whitespace-pre-line ${descExpanded ? '' : 'line-clamp-4'}`}>
              {descriptionText}
            </p>
            {!descExpanded && descriptionText.length > 300 && (
              <div className="absolute bottom-0 left-0 right-0 h-8 bg-linear-to-t from-paper to-transparent" />
            )}
          </div>
          <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1">
            {descriptionText.length > 300 && (
              <button type="button" onClick={() => setDescExpanded(v => !v)} className="inline-flex min-h-11 items-center text-xs text-amber-600 hover:underline font-medium">
                {descExpanded ? 'Voir moins ↑' : 'Lire la suite ↓'}
              </button>
            )}
            {game.descriptionFr && game.descriptionFr !== game.description && (
              <button type="button" onClick={() => setShowOriginal(v => !v)} className="inline-flex min-h-11 items-center text-xs text-brand-blue underline underline-offset-4 font-medium">
                {showOriginal ? 'Lire la traduction française' : 'Lire l’original (anglais)'}
              </button>
            )}
          </div>
          {!game.descriptionFr && game.descriptionFrPending && (
            <p role="status" className="m-0 mt-1 text-xs text-stone-500">Description en anglais : sa traduction française est en préparation.</p>
          )}
        </div>
      )}

      {/* ── Achat : sous la description, toujours visible ─────────────────────── */}
      <section aria-labelledby="titre-achat" className="panel p-4">
        <h2 id="titre-achat" className="m-0 mb-3 text-xl">Où l’acheter</h2>
        <ShopButtons gameName={game.name} />
      </section>

      {/* ── Fiche technique : familles grand public et univers ; les mécaniques précises restent repliées ─ */}
      {(families.length > 0 || universes.length > 0 || tags.length > 0 || bggMechanics.length > 0) && (
        <Disclosure id="titre-technique" title="Fiche technique">
          {(families.length > 0 || universes.length > 0 || tags.length > 0) && (
            <dl className="m-0 grid gap-y-1.5 text-xs sm:grid-cols-[5.5rem_1fr]">
              {families.length > 0 && (
                <div className="contents">
                  <dt className="pt-0.5 font-bold uppercase text-stone-600">Genre</dt>
                  <dd className="m-0 flex flex-wrap gap-1">
                    {families.map(key => (
                      <span key={key} className="rounded-full border border-ink/40 bg-cream px-2 py-0.5 font-medium">{familyLabel(key)}</span>
                    ))}
                  </dd>
                </div>
              )}
              {tags.length > 0 && (
                <div className="contents">
                  <dt className="pt-0.5 font-bold uppercase text-stone-600">Format</dt>
                  <dd className="m-0 flex flex-wrap gap-1">
                    {tags.map(label => (
                      <span key={label} className="rounded-full border border-ink/40 bg-cream px-2 py-0.5 font-medium">{label}</span>
                    ))}
                  </dd>
                </div>
              )}
              {universes.length > 0 && (
                <div className="contents">
                  <dt className="pt-0.5 font-bold uppercase text-stone-600">Univers</dt>
                  <dd className="m-0 flex flex-wrap gap-1">
                    {universes.map(u => (
                      <span key={u.key} className="rounded-full border border-ink/30 bg-cream px-2 py-0.5">
                        {u.emoji && <span aria-hidden="true" className="mr-1">{u.emoji}</span>}{u.label}
                      </span>
                    ))}
                  </dd>
                </div>
              )}
            </dl>
          )}

          {bggMechanics.length > 0 && (
            <details className="mt-2 text-xs">
              <summary className="inline-flex min-h-11 cursor-pointer items-center font-bold text-brand-blue underline underline-offset-4">Mécaniques précises (BGG)</summary>
              <p className="m-0 mt-1 text-stone-700">{bggMechanics.join(', ')}</p>
            </details>
          )}
        </Disclosure>
      )}

      {/* ── Jeu de base (quand on consulte une extension) ─────────────────── */}
      {game.isExpansion && game.baseGames?.length > 0 && (
        <div className="bg-amber-50 rounded-2xl border border-amber-200 shadow-sm p-5">
          <p className="text-xs font-semibold text-amber-600 uppercase tracking-wide mb-3">🎲 Jeu de base</p>
          <div className="space-y-2 mb-4">
            {game.baseGames.map(bg => (
              <GameRow key={bg.id} g={bg} currentId={null} />
            ))}
          </div>

          {/* Extensions sœurs */}
          {game.siblingExpansions?.length > 0 && (
            <>
              <p className="text-xs font-semibold text-stone-400 uppercase tracking-wide mb-2 mt-4">
                ➕ Autres extensions ({game.siblingExpansions.length})
              </p>
              <div className="space-y-2">
                {game.siblingExpansions.map(sib => (
                  <GameRow key={sib.id} g={sib} currentId={game.id} />
                ))}
              </div>
            </>
          )}
        </div>
      )}

      {/* ── Extensions d'un jeu de base : les vôtres, celles qu'on peut emprunter, puis les mieux notées ── */}
      {!game.isExpansion && game.expansions?.length > 0 && <ExpansionsPanel expansions={game.expansions} />}

      {/* ── Jeux similaires ──────────────────────────────────────────────── */}
      {/* L'API /similar retourne des objets plats : { ...game, similarity } */}
      {(similarGames?.length > 0 || similarLoading) && (
        <div className="panel p-5">
          <p className="text-xs font-semibold text-stone-400 uppercase tracking-wide mb-4">🎯 Jeux similaires</p>

          {similarLoading && similarGames === null ? (
            <div className="flex items-center gap-2 text-stone-400 text-sm py-4">
              <div className="w-4 h-4 border-2 border-stone-200 border-t-amber-400 rounded-full animate-spin" />
              Recherche…
            </div>
          ) : (
            <>
              <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                {similarGames?.map((sg) => (
                  <GameCard
                    key={sg.id}
                    game={sg}
                    similarity={sg.similarity}
                  />
                ))}
              </div>

              {/* Bouton "Voir plus" */}
              <div className="mt-4 text-center">
                {similarLoading ? (
                  <div className="inline-flex items-center gap-2 text-stone-400 text-sm">
                    <div className="w-4 h-4 border-2 border-stone-200 border-t-amber-400 rounded-full animate-spin" />
                    Chargement…
                  </div>
                ) : similarGames?.length === similarLimit ? (
                  <button
                    onClick={loadMoreSimilar}
                    className="px-5 py-2 bg-stone-100 hover:bg-stone-200 text-stone-600 text-sm font-semibold rounded-xl transition-all"
                  >
                    Voir 5 de plus ↓
                  </button>
                ) : (
                  <p className="text-xs text-stone-300">Tous les jeux similaires sont affichés</p>
                )}
              </div>
            </>
          )}
        </div>
      )}

      {/* ── Enregistrer une partie : fenêtre ouverte par « Noter une partie » ───────── */}
      <ActionDialog open={showSessionForm} title="Enregistrer une partie" onClose={closeSessionForm}>
      <form onSubmit={handleSession} className="space-y-4">
        <fieldset>
          <legend className="mb-2 font-bold">Combien de joueurs ?</legend>
          <div className="flex flex-wrap gap-2">
            {[1, 2, 3, 4, 5, 6, 7, 8].map(n => (
              <button key={n} type="button" aria-pressed={sessionForm.playersCount === n}
                onClick={() => setSessionForm(f => ({ ...f, playersCount: n }))}
                className="chip w-11 justify-center !px-0">{n}</button>
            ))}
          </div>
        </fieldset>
        <fieldset>
          <legend className="mb-2 font-bold">Votre avis sur la partie <span className="font-normal text-stone-600">(facultatif)</span></legend>
          <div className="flex flex-wrap gap-2">
            {[{ val: 5, icon: '👍', label: 'Aimé' }, { val: 1, icon: '👎', label: 'Pas aimé' }].map(({ val, icon, label }) => (
              <button key={val} type="button" aria-pressed={sessionForm.rating === val}
                onClick={() => setSessionForm(f => ({ ...f, rating: f.rating === val ? null : val }))}
                className="chip gap-2"><span aria-hidden="true">{icon}</span>{label}</button>
            ))}
          </div>
        </fieldset>
        <SessionGameRating id="partie-fiche" current={game.myRating ?? null} value={sessionForm.gameRating} onChange={v => setSessionForm(f => ({ ...f, gameRating: v }))} />
        <div>
          <label htmlFor="note-partie" className="mb-1 block font-bold">
            Un commentaire <span className="font-normal text-stone-600">(facultatif)</span>
          </label>
          <textarea
            id="note-partie"
            value={sessionForm.note}
            onChange={e => setSessionForm(f => ({ ...f, note: e.target.value }))}
            rows={2}
            className={`${inputClass} resize-none`}
          />
        </div>
        {sessionError && <ErrorMessage>{sessionError}</ErrorMessage>}
        <div className="flex flex-wrap gap-3">
          <button type="submit" disabled={submitting} className="btn btn-primary">
            {submitting ? 'Enregistrement…' : 'Enregistrer la partie'}
          </button>
          <button type="button" onClick={closeSessionForm} className="btn bg-paper">
            Annuler
          </button>
        </div>
      </form>
      </ActionDialog>

    </div>
  )
}
