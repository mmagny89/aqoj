import { useState } from 'react'

/* Vidéo de règle (F17). Avant le clic : un simple bouton, aucune image ni requête vers YouTube. Au clic seulement,
   le cadre youtube-nocookie est inséré (la CSP n'autorise que cet hôte) ; sa lecture envoie l'adresse IP à YouTube. */
export default function RuleVideo({ video }) {
  const [open, setOpen] = useState(false)
  if (!video?.youtubeId) return null

  return (
    <section aria-label="Règle en vidéo" className="mt-3 max-w-prose">
      {open ? (
        <div className="aspect-video w-full overflow-hidden rounded-xl border-[3px] border-ink bg-ink">
          <iframe
            src={`https://www.youtube-nocookie.com/embed/${encodeURIComponent(video.youtubeId)}?autoplay=1`}
            title={video.title}
            allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
            allowFullScreen
            referrerPolicy="strict-origin-when-cross-origin"
            className="h-full w-full"
          />
        </div>
      ) : (
        <button type="button" onClick={() => setOpen(true)} className="btn btn-secondary max-w-full">
          Voir la règle en vidéo
        </button>
      )}
    </section>
  )
}
