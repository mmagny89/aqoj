import { Link } from 'react-router-dom'
import { edjSite } from '../legal'
import { ExternalIcon } from './icons'

export default function Footer({ guest = false }) {
  return (
    <footer className="mt-8 border-t-2 border-ink/15 bg-paper">
      <div className="px-4 sm:px-6 lg:px-10 py-2 pb-20 lg:pb-2 flex flex-col sm:flex-row items-center justify-between gap-1 sm:gap-3 text-sm text-stone-600">
        <nav aria-label="Informations légales" className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1">
          <Link to="/mentions-legales" className="relative inline-flex min-h-7 items-center underline-offset-4 after:absolute after:inset-x-0 after:-inset-y-2 after:content-[''] hover:underline">Mentions légales</Link>
          <Link to="/confidentialite" className="relative inline-flex min-h-7 items-center underline-offset-4 after:absolute after:inset-x-0 after:-inset-y-2 after:content-[''] hover:underline">Confidentialité</Link>
          <a href={edjSite.url} target="_blank" rel="noopener noreferrer" className="relative inline-flex min-h-7 items-center gap-1 underline-offset-4 after:absolute after:inset-x-0 after:-inset-y-2 after:content-[''] hover:underline">
            Site d’Envie de jouer
            <ExternalIcon aria-hidden="true" width={12} height={12} />
            <span className="sr-only"> (nouvel onglet)</span>
          </a>
          {!guest && <Link to="/aide" className="relative inline-flex min-h-7 items-center underline-offset-4 after:absolute after:inset-x-0 after:-inset-y-2 after:content-[''] hover:underline">Aide</Link>}
        </nav>
        <a
          href="https://boardgamegeek.com"
          target="_blank"
          rel="noopener noreferrer"
          className="relative inline-flex min-h-7 items-center gap-2 rounded-lg border-2 border-ink bg-brand-yellow px-2.5 text-xs font-bold text-ink after:absolute after:inset-x-0 after:-inset-y-2 after:content-['']"
        >
          Powered by BGG
          <ExternalIcon aria-hidden="true" width={14} height={14} />
          <span className="sr-only"> — données de BoardGameGeek (nouvel onglet)</span>
        </a>
      </div>
    </footer>
  )
}
