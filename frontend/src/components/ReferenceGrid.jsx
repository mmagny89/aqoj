/* Grille des jeux repères (F19), partagée par le questionnaire de goûts (F20) et la recommandation de groupe (F24).
   Elle n'écrit rien : `children(game)` pose les actions sous chaque jeu. */
export default function ReferenceGrid({ games, label = 'Jeux repères', children }) {
  return (
    <ul aria-label={label} className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4 2xl:grid-cols-6">
      {games.map(game => (
        <li key={game.id} className="flex flex-col gap-2">
          {game.image && <img src={game.image} alt="" loading="lazy" className="aspect-square w-full rounded-xl border-[3px] border-ink bg-cream object-cover" />}
          <strong className="break-words">{game.name}</strong>
          {children(game)}
        </li>
      ))}
    </ul>
  )
}
