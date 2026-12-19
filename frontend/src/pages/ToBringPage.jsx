import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { getToBring } from '../api'
import GameCard from '../components/GameCard'
import WishSharing from '../components/WishSharing'
import { ErrorMessage } from '../components/forms'
import { PageHeader } from '../components/AdminUi'

/* F33 : parmi les jeux de MA ludothèque, ceux que d'autres membres aimeraient jouer (ils partagent leurs envies, F32).
   Les noms viennent du serveur (20 au plus, puis « et N autres ») ; jamais d'e-mail ni d'identifiant. */
export function wishersLine({ names = [], others = 0 }) {
  const list = names.join(', ')
  if (others > 0) return `${list} et ${others} autre${others > 1 ? 's' : ''}`
  return list
}

export default function ToBringPage() {
  const [items, setItems] = useState(null)
  const [error, setError] = useState('')
  // Réglage de partage de l'appelant, rapporté par le composant : sert à la phrase d'invitation.
  const [sharing, setSharing] = useState(null)

  useEffect(() => {
    let cancelled = false
    getToBring()
      .then(list => { if (!cancelled) setItems(Array.isArray(list) ? list : []) })
      .catch(e => { if (!cancelled) setError(e.message) })
    return () => { cancelled = true }
  }, [])

  return (
    <div className="flex flex-col gap-6 px-4 py-6 sm:px-6 lg:px-10 lg:py-8">
      <PageHeader
        title="À emmener"
        intro="Les jeux de votre ludothèque que d’autres membres aimeraient jouer."
      />
      <ErrorMessage>{error}</ErrorMessage>

      {items !== null && items.length === 0 && (
        <p className="m-0 max-w-prose text-stone-700">
          Personne ne partage encore d’envie sur un jeu de votre ludothèque. Les membres qui acceptent de montrer leurs envies apparaissent ici ;
          {' '}<a href="#partage" className="font-bold text-brand-blue underline underline-offset-4">réglez le partage de vos propres envies</a>{' '}
          plus bas, ou <Link to="/ludotheque/construire" className="font-bold text-brand-blue underline underline-offset-4">complétez votre ludothèque</Link>.
        </p>
      )}

      {items !== null && items.length > 0 && (
        <ul aria-label="Jeux à emmener" className="m-0 grid list-none grid-cols-1 gap-5 p-0 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
          {items.map(({ game, wishers }) => (
            <li key={game.id} className="flex flex-col gap-2">
              <GameCard game={game} />
              <p className="m-0 text-sm font-bold">Souhaité par {wishersLine(wishers)}</p>
            </li>
          ))}
        </ul>
      )}

      <section id="partage" aria-labelledby="partage-titre" className="max-w-2xl">
        <h2 id="partage-titre" className="mb-2 text-2xl">Mes envies</h2>
        {sharing === false && (
          <p className="mt-0 text-stone-700">Vous ne montrez pas vos envies : les autres membres ne voient pas ce que vous aimeriez jouer. Libre à vous de le faire, ce n’est pas obligatoire.</p>
        )}
        <WishSharing onChange={setSharing} />
      </section>
    </div>
  )
}
