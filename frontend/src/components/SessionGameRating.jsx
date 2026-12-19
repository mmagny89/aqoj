import StarRating, { formatRating } from './StarRating'

/* Question « Note du jeu » des formulaires de partie (F31). `current` est la note effective du jeu pour le membre (saisie ou
   importée), `null` si le jeu n'est pas noté, `undefined` tant qu'elle n'est pas connue : rien n'est alors proposé.
   Jeu déjà noté : le formulaire le dit et ne propose rien (la note se change sur la fiche). Sinon, la saisie est celle de F30
   et reste facultative. `value` et `onChange` portent la valeur choisie ; l'enregistrement est celui de la partie. */
export default function SessionGameRating({ id, current, value, onChange }) {
  if (current === undefined) return null
  if (current !== null) {
    return <p className="m-0">Vous l’avez noté {formatRating(current)} sur 10. Pour la changer, ouvrez la fiche du jeu.</p>
  }
  return (
    <fieldset className="m-0 border-0 p-0">
      <legend className="mb-1 font-bold">Note du jeu <span className="font-normal text-stone-600">(facultatif)</span></legend>
      <p id={`${id}-valeur`} role="status" className="my-1 font-display text-xl leading-tight">
        {value == null ? 'Pas de note' : `Note du jeu : ${formatRating(value)} sur 10`}
      </p>
      <StarRating value={value} onChange={onChange} label="Note du jeu sur 10" />
      {value != null && (
        <button type="button" onClick={() => onChange(null)} className="inline-flex min-h-11 items-center px-2 font-bold text-brand-blue underline underline-offset-4">
          Effacer la note du jeu
        </button>
      )}
    </fieldset>
  )
}
