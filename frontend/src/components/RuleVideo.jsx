import { useState } from 'react'
import ActionDialog from './ActionDialog'
import IconButton from './IconButton'
import { PlayIcon } from './icons'

/* Vidéo de règle (F17) : un bouton icône parmi les actions de la fiche, qui ouvre une fenêtre. Avant le clic, aucune
   image ni requête vers YouTube ; le cadre youtube-nocookie n'est inséré qu'à l'ouverture (la CSP n'autorise que cet
   hôte) ; sa lecture envoie l'adresse IP à YouTube. Fermer la fenêtre retire le cadre et arrête la lecture. */
export default function RuleVideo({ video }) {
  const [open, setOpen] = useState(false)
  if (!video?.youtubeId) return null

  return (
    <>
      <IconButton
        label="Voir la règle en vidéo"
        help="La règle expliquée en vidéo, lue depuis YouTube."
        Icon={PlayIcon}
        onClick={() => setOpen(true)}
      />
      <ActionDialog open={open} title="La règle en vidéo" wide onClose={() => setOpen(false)}>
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
      </ActionDialog>
    </>
  )
}
