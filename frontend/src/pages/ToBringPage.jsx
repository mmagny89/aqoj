import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { getToBring } from '../api'
import GameCard from '../components/GameCard'
import { ErrorMessage } from '../components/forms'
import { PageHeader } from '../components/AdminUi'

/* F33 : parmi les jeux de MA ludothèque, ceux que d'autres membres aimeraient jouer (ils partagent leurs envies, F32).
   Les noms viennent du serveur (20 au plus, puis « et N autres ») ; jamais d'e-mail ni d'identifiant. */
export function wishersLine({ names = [], others = 0 }) {
  const list = names.join(', ')
  if (others > 0) return `${list} et ${others} autre${others > 1 ? 's' : ''}`
  return list
}

/* « Alice a envie d'y jouer » / « Alice, Bob et 2 autres ont envie d'y jouer ». */
export function wishersSentence(wishers) {
  const { names = [], others = 0 } = wishers
  return `${wishersLine(wishers)} ${names.length + others > 1 ? 'ont' : 'a'} envie d’y jouer`
}

export default function ToBringPage() {
  const [items, setItems] = useState(null)
  const [error, setError] = useState('')
  // Réglage de partage de l'appelant, rapporté par le composant : sert à la phrase d'invitation.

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
        <p className="panel mx-auto m-0 max-w-prose bg-snow p-6 text-center text-lg leading-relaxed text-stone-700 sm:p-8">
          Personne ne partage encore d’envie sur un jeu de votre ludothèque. Les membres qui acceptent de montrer leurs envies apparaissent ici ;
          {' '}<Link to="/compte#profil" className="font-bold text-brand-blue underline underline-offset-4">réglez le partage de vos propres envies</Link>{' '}
          dans Mon compte, ou <Link to="/ludotheque/construire" className="font-bold text-brand-blue underline underline-offset-4">complétez votre ludothèque</Link>.
        </p>
      )}

      {items !== null && items.length > 0 && (
        <ul aria-label="Jeux à emmener" className="m-0 grid list-none grid-cols-1 gap-5 p-0 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
          {items.map(({ game, wishers }) => (
            <li key={game.id}>
              <GameCard game={game} banner={wishersSentence(wishers)} />
            </li>
          ))}
        </ul>
      )}

    </div>
  )
}
