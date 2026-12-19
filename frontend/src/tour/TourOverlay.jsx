import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { useTour } from './TourContext.js'

const PADDING = 6
const MARGIN = 12
const SMALL_SCREEN = 640
const SEARCH_TRIES = 14
const SEARCH_DELAY_MS = 150

/** Premier élément visible correspondant (le menu existe en double, bureau et mobile, un seul est affiché). */
function findVisible(selector) {
  if (!selector) return null
  try {
    return [...document.querySelectorAll(selector)].find((element) => element.getClientRects().length > 0) ?? null
  } catch {
    return null
  }
}

/**
 * Étape de la visite guidée : l'élément visé est mis en lumière (le reste de
 * la page s'assombrit, sans être bloqué) et une bulle l'explique, avec
 * Précédent / Suivant / Passer. Sans élément trouvé — page encore vide —, la
 * bulle s'affiche au centre. Clavier : Échap quitte, flèches gauche et droite
 * changent d'étape ; le focus arrive sur le titre de la bulle à chaque étape.
 * Sur petit écran, la bulle est collée en bas (en haut quand l'élément est
 * dans la moitié basse). Le défilement respecte `prefers-reduced-motion`.
 */
export function TourOverlay() {
  const { active, stop, go } = useTour()
  // Dernière mesure et l'étape qu'elle concerne : celle d'une étape précédente ne sert plus.
  const [measured, setMeasured] = useState(null)
  const [bubbleSize, setBubbleSize] = useState({ width: 0, height: 0 })
  const [viewport, setViewport] = useState({ width: 0, height: 0 })
  const bubbleRef = useRef(null)
  const headingRef = useRef(null)
  const step = active ? active.tour.steps[active.index] : null
  const target = measured?.step === step ? measured.rect : null

  // Cherche l'élément (la page peut encore charger), le ramène à l'écran et le mesure.
  useEffect(() => {
    if (!step) return undefined
    let cancelled = false
    let tries = 0
    let timer = null
    let interval = null
    let cleanup = () => {}

    function measure(element) {
      const rect = element.getBoundingClientRect()
      setMeasured({ step, rect: { top: rect.top - PADDING, left: rect.left - PADDING, width: rect.width + PADDING * 2, height: rect.height + PADDING * 2 } })
    }

    function look() {
      if (cancelled) return
      const element = findVisible(step.target)
      if (element) {
        const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
        element.scrollIntoView?.({ block: 'center', inline: 'nearest', behavior: reduce ? 'auto' : 'smooth' })
        measure(element)
        // Le défilement doux déplace l'élément : on le suit jusqu'à son arrêt, puis à chaque changement.
        const follow = () => {
          if (!cancelled && element.isConnected) measure(element)
        }
        interval = window.setInterval(follow, 120)
        const stopFollowing = window.setTimeout(() => window.clearInterval(interval), 900)
        window.addEventListener('resize', follow)
        window.addEventListener('scroll', follow, true)
        cleanup = () => {
          window.clearInterval(interval)
          window.clearTimeout(stopFollowing)
          window.removeEventListener('resize', follow)
          window.removeEventListener('scroll', follow, true)
        }
      } else if (step.target && tries < SEARCH_TRIES) {
        tries += 1
        timer = window.setTimeout(look, SEARCH_DELAY_MS)
      }
    }

    look()

    return () => {
      cancelled = true
      window.clearTimeout(timer)
      cleanup()
    }
  }, [step])

  useLayoutEffect(() => {
    const bubble = bubbleRef.current
    if (bubble) {
      const { width, height } = bubble.getBoundingClientRect()
      setBubbleSize((previous) => (previous.width === width && previous.height === height ? previous : { width, height }))
    }
    setViewport({ width: window.innerWidth, height: window.innerHeight })
  }, [step, target])

  useEffect(() => {
    headingRef.current?.focus({ preventScroll: true })
  }, [step])

  if (!active || !step) return null

  const { tour, index } = active
  const isLast = index === tour.steps.length - 1
  const small = viewport.width < SMALL_SCREEN
  const bubbleStyle = bubblePosition({ target, bubbleSize, viewport, small })

  function onKeyDown(event) {
    if (event.key === 'Escape') {
      event.stopPropagation()
      stop()
    } else if (event.key === 'ArrowRight' && !isLast) {
      go(index + 1)
    } else if (event.key === 'ArrowLeft' && index > 0) {
      go(index - 1)
    }
  }

  return (
    <>
      {/* Mise en lumière : un cadre dont l'ombre assombrit tout le reste. Sans élément, voile simple. */}
      {target ? (
        <div aria-hidden="true" className="pointer-events-none fixed z-[60] rounded-xl ring-4 ring-brand-yellow transition-all duration-200 motion-reduce:transition-none" style={{ top: target.top, left: target.left, width: target.width, height: target.height, boxShadow: '0 0 0 9999px rgb(28 25 23 / 0.65)' }} />
      ) : (
        <div aria-hidden="true" className="pointer-events-none fixed inset-0 z-[60] bg-ink/65" />
      )}
      <div
        ref={bubbleRef}
        role="dialog"
        aria-modal="false"
        aria-labelledby="visite-titre"
        aria-describedby="visite-texte"
        onKeyDown={onKeyDown}
        style={bubbleStyle}
        className="panel fixed z-[61] flex flex-col gap-3 bg-snow p-4"
      >
        <div className="flex items-start justify-between gap-3">
          <p className="m-0 text-xs font-bold tracking-wide text-stone-600 uppercase">{`${tour.title} · étape ${index + 1} sur ${tour.steps.length}`}</p>
          <button type="button" onClick={stop} aria-label="Quitter la visite" title="Quitter la visite" className="-mt-2 -mr-2 grid min-h-11 min-w-11 shrink-0 place-items-center rounded-lg text-stone-600 hover:bg-amber-200">
            <span aria-hidden="true">✕</span>
          </button>
        </div>
        <div>
          <h2 id="visite-titre" ref={headingRef} tabIndex={-1} className="text-xl leading-tight focus:outline-none">{step.title}</h2>
          <p id="visite-texte" className="mt-1.5 mb-0 text-sm text-stone-700">{step.text}</p>
        </div>
        <div aria-hidden="true" className="h-1.5 overflow-hidden rounded-full bg-stone-200">
          <div className="h-full rounded-full bg-brand-red transition-all motion-reduce:transition-none" style={{ width: `${((index + 1) / tour.steps.length) * 100}%` }} />
        </div>
        <div className="flex items-center justify-between gap-2">
          <button type="button" className="btn min-h-11 px-2 text-sm underline" onClick={stop}>Passer</button>
          <div className="flex gap-2">
            {index > 0 && <button type="button" className="btn btn-secondary" onClick={() => go(index - 1)}>Précédent</button>}
            <button type="button" className="btn btn-primary" onClick={() => (isLast ? stop() : go(index + 1))}>{isLast ? 'Terminer' : 'Suivant'}</button>
          </div>
        </div>
      </div>
    </>
  )
}

/**
 * Place la bulle : au centre sans élément ; sur petit écran collée en bas (en
 * haut si l'élément est dans la moitié basse) ; sinon sous l'élément, ou au-dessus
 * quand la place manque, ramenée dans l'écran.
 */
function bubblePosition({ target, bubbleSize, viewport, small }) {
  const width = small ? viewport.width - MARGIN * 2 : Math.min(384, viewport.width - MARGIN * 2)
  const base = { width: width || undefined, maxWidth: 'calc(100vw - 1.5rem)' }

  if (!target) return { ...base, top: '50%', left: '50%', transform: 'translate(-50%, -50%)' }
  if (small) {
    const inLowerHalf = target.top + target.height / 2 > viewport.height / 2

    return { ...base, left: MARGIN, ...(inLowerHalf ? { top: MARGIN } : { bottom: MARGIN }) }
  }

  const below = target.top + target.height + MARGIN
  const fitsBelow = below + bubbleSize.height <= viewport.height - MARGIN
  const top = fitsBelow ? below : Math.max(MARGIN, target.top - bubbleSize.height - MARGIN)
  const left = Math.min(Math.max(MARGIN, target.left), Math.max(MARGIN, viewport.width - width - MARGIN))

  return { ...base, top, left }
}
