import { useEffect, useId, useState } from 'react'
import { familyLabel, isFamily } from '../utils/verbes'
import { BookmarkIcon, CloseIcon, NotInterestedIcon, SparkIcon, ThumbDownIcon, ThumbUpIcon } from './icons'

/* « Parce que vous avez aimé X, et que vous aimez le style Y » : un lien discret « Pourquoi ce jeu ? » qui déplie la raison de la proposition. */
const WHY_CHIPS = 3

export function WhyLine({ why }) {
  if (!why) return null
  const { liked } = why
  // Seules les familles grand public s'affichent : un verbe d'action n'apparaît que dans les filtres avancés.
  const families = (why.families ?? []).filter(isFamily)
  if (!liked && families.length === 0) return null
  const shown = families.slice(0, WHY_CHIPS)
  const extra = families.length - shown.length
  const plural = families.length > 1 ? 'ces styles de jeu' : 'ce style de jeu'

  return (
    <details data-testid="why" className="relative z-10 text-sm">
      <summary className="flex min-h-11 cursor-pointer list-none items-center gap-1 text-xs font-bold text-stone-600 hover:text-ink [&::-webkit-details-marker]:hidden">
        <SparkIcon aria-hidden="true" className="h-3.5 w-3.5 shrink-0" />
        <span className="whitespace-nowrap underline underline-offset-4">Pourquoi ce jeu ?</span>
      </summary>
      <div className="mb-1 flex flex-col gap-1 border-l-[3px] border-brand-yellow pl-2 leading-snug text-stone-700">
        <p className="m-0 break-words">
          {liked && <>Parce que vous avez aimé <strong className="font-bold text-ink">{liked.name}</strong></>}
          {liked && families.length > 0 && <>, et que vous aimez {plural}&nbsp;:</>}
          {liked && families.length === 0 && '.'}
          {!liked && <>Vous aimez {plural}&nbsp;:</>}
        </p>
        {families.length > 0 && (
          <ul className="m-0 flex list-none flex-wrap gap-1 p-0">
            {shown.map(f => (
              <li key={f} className="rounded-full border border-ink/40 bg-cream px-2 py-0.5 text-xs font-medium">{familyLabel(f)}</li>
            ))}
            {extra > 0 && <li className="rounded-full border border-stone-300 bg-paper px-2 py-0.5 text-xs font-medium">+{extra}</li>}
          </ul>
        )}
      </div>
    </details>
  )
}

/* Les quatre retours possibles : icônes seules, expliquées par une infobulle au survol et au focus (Échap la ferme). */
const OPTIONS = [
  { verdict: 'not_interested', label: 'Pas intéressé', help: 'Ne plus me proposer ce jeu.', Icon: NotInterestedIcon },
  { verdict: 'played_meh', label: 'Déjà joué, bof', help: 'J’y ai joué sans accrocher : il reste proposé, marqué comme joué.', Icon: ThumbDownIcon },
  { verdict: 'want_to_play', label: 'J’aimerais jouer', help: 'Ce jeu me tente : mes goûts en tiennent compte.', Icon: BookmarkIcon },
  { verdict: 'played_liked', label: 'J’ai joué, et j’aime', help: 'J’y ai joué et j’ai aimé : mes goûts en tiennent compte.', Icon: ThumbUpIcon },
]

export const VERDICT_LABELS = Object.fromEntries(OPTIONS.map(o => [o.verdict, o.label]))

export function FeedbackButtons({ game, verdict = null, onFeedback }) {
  const [tip, setTip] = useState(null)
  const tipId = useId()
  const hideTip = () => setTip(null)

  // Échap ferme l'infobulle, qu'elle soit ouverte par le survol ou par le focus.
  useEffect(() => {
    if (!tip) return
    const onKey = (e) => { if (e.key === 'Escape') setTip(null) }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [tip])

  return (
    <div
      role="group"
      aria-label={`Votre avis sur ${game.name}`}
      className="relative -mx-2 mt-auto flex"
      onMouseLeave={hideTip}
    >
      {tip && (
        <div id={tipId} role="tooltip" className="pointer-events-none absolute inset-x-0 bottom-full z-20 mb-1 rounded-xl border-[3px] border-ink bg-paper p-2 text-xs leading-snug shadow-token-sm">
          <strong className="block">{tip.label}</strong>
          {tip.help}
        </div>
      )}
      {OPTIONS.map(option => (
        <button
          key={option.verdict}
          type="button"
          aria-label={`${option.label} : ${game.name}`}
          aria-pressed={verdict === option.verdict}
          aria-describedby={tip?.verdict === option.verdict ? tipId : undefined}
          onMouseEnter={() => setTip(option)}
          onFocus={() => setTip(option)}
          onBlur={hideTip}
          onClick={() => onFeedback(game, verdict === option.verdict ? null : option.verdict, verdict)}
          className="relative z-10 grid min-h-11 flex-1 cursor-pointer place-items-center rounded-lg text-stone-600 hover:text-ink aria-pressed:bg-brand-yellow aria-pressed:text-ink"
        >
          <option.Icon aria-hidden="true" className="h-5 w-5" />
        </button>
      ))}
    </div>
  )
}

const VERDICT_TEXT = {
  not_interested: 'ne vous sera plus proposé',
  played_meh: 'est noté comme joué, sans accrocher',
  played_liked: 'compte parmi vos goûts',
  want_to_play: 'est noté comme une envie de jeu',
}

/* Message de confirmation, avec annulation ; une zone `status` pour que le retrait soit annoncé. */
export function FeedbackNotice({ feedback }) {
  const { notice, undo, dismiss } = feedback
  if (!notice) return <div role="status" className="sr-only" />

  return (
    <div role="status" className="panel fixed inset-x-4 bottom-4 z-50 mx-auto flex max-w-md flex-wrap items-center justify-between gap-x-4 px-4 py-2">
      {notice.error ? (
        <span>Impossible d’enregistrer ce retour pour l’instant.</span>
      ) : (
        <>
          <span>« {notice.game.name} » {VERDICT_TEXT[notice.verdict]}.</span>
          <button type="button" onClick={undo} className="inline-flex min-h-11 cursor-pointer items-center font-bold text-brand-blue underline underline-offset-4">
            Annuler
          </button>
        </>
      )}
      {notice.error && (
        <button type="button" onClick={dismiss} aria-label="Fermer" title="Fermer" className="inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center text-brand-blue">
          <CloseIcon />
        </button>
      )}
    </div>
  )
}
