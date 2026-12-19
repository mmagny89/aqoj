import { useEffect, useRef, useState } from 'react'
import { lookupBarcode, proposeBarcode } from '../api'
import BarcodeCapture from './BarcodeCapture'
import GameCard from './GameCard'
import GamePicker from './GamePicker'
import { ErrorMessage } from './forms'

/* « Scanner mes boîtes » (F28) : la caméra reste ouverte d'une boîte à l'autre et rien n'est ajouté sans « Je l'ai ».
   La liste de la séance vit ici, une entrée par code, la dernière lue en tête ; elle disparaît avec la page. La possession
   reste à la page (`ownedOf`, `onOwnedChange`, `count`), que la grille partage. */
export default function SerialScanner({ ownedOf, onOwnedChange, count }) {
  const [open, setOpen] = useState(false)
  const [boxes, setBoxes] = useState([]) // { code, game, notice, error }
  const [status, setStatus] = useState('')
  const [error, setError] = useState(null)
  const sendingRef = useRef(new Set())
  const ownedRef = useRef(ownedOf)
  useEffect(() => { ownedRef.current = ownedOf })

  const announce = ({ code, game, games }) => {
    if (games?.length > 1) setStatus(`Code ${code} : ${games.length} jeux portent ce code, choisissez le vôtre.`)
    else if (!game) setStatus(`Boîte inconnue : code ${code}.`)
    else if (ownedRef.current(game)) setStatus(`${game.name} : déjà dans votre ludothèque.`)
    else setStatus(`${game.name} : touchez « Je l’ai » pour l’ajouter.`)
  }

  // Un code déjà listé remonte en tête, avec ce qu'on en sait déjà (le jeu choisi d'une boîte inconnue, par exemple).
  const list = (code, game, games) => {
    setBoxes(prev => {
      const known = prev.find(box => box.code === code)
      return [known ?? { code, game, games }, ...prev.filter(box => box.code !== code)]
    })
    announce({ code, game, games })
  }

  const lookup = async (code) => {
    const known = boxes.find(box => box.code === code)
    setError(null)
    if (known) {
      list(code, known.game, known.games)
      return
    }
    setStatus(`Code ${code} : recherche…`)
    try {
      const data = await lookupBarcode(code)
      list(data.barcode ?? code, data.game, data.games)
    } catch (err) {
      if (err.status === 404) {
        list(err.data?.barcode ?? code, null)
      } else {
        setStatus('')
        setError(err.message)
      }
    }
  }

  const update = (code, changes) => setBoxes(prev => prev.map(box => box.code === code ? { ...box, ...changes } : box))

  const choose = async (code, game) => {
    if (!game || sendingRef.current.has(code)) return
    sendingRef.current.add(code)
    update(code, { error: null })
    setStatus('Envoi de votre proposition…')
    try {
      await proposeBarcode(code, game.id)
      update(code, { game })
      announce({ code, game })
    } catch (err) {
      if (err.status === 429) {
        // Quota de propositions atteint : le jeu peut quand même être ajouté.
        update(code, { game, notice: err.message })
        announce({ code, game })
      } else if (err.status === 409 && err.data?.game) {
        const notice = `Ce code vient d’être validé pour ${err.data.game.name}.`
        update(code, { game: err.data.game, notice })
        setStatus(notice)
      } else {
        setStatus('')
        update(code, { error: err.message })
      }
    } finally {
      sendingRef.current.delete(code)
    }
  }

  const changed = (game, next) => {
    onOwnedChange(game, next)
    setStatus(next ? `${game.name} : ajouté à votre ludothèque.` : `${game.name} : retiré de votre ludothèque.`)
  }

  const toggle = () => {
    setOpen(!open)
    setStatus('')
    setError(null)
  }

  return (
    <div className="flex flex-col gap-4">
      <button type="button" onClick={toggle} aria-expanded={open} className={`btn self-start ${open ? 'btn-secondary' : 'btn-primary'}`}>
        {open ? 'Fermer le scanner' : 'Scanner mes boîtes'}
      </button>

      {open && (
        <>
          <BarcodeCapture
            continuous
            manualFirst
            onCode={lookup}
            onStart={() => setError(null)}
            onStatus={setStatus}
            onInvalid={(message) => { setStatus(''); setError(message) }}
          />
          <p role="status" className="font-bold">{status}</p>
          <ErrorMessage>{error}</ErrorMessage>
        </>
      )}

      {boxes.length > 0 && (
        <section aria-labelledby="titre-boites" className="flex flex-col gap-3">
          <div className="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="titre-boites" className="text-2xl">Boîtes scannées</h2>
            <p className="font-bold tabular-nums">{count} jeu{count > 1 ? 'x' : ''} dans ma ludothèque</p>
          </div>
          <ul aria-labelledby="titre-boites" className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4">
            {boxes.flatMap(({ code, game, games, notice, error: failure }) => games?.length > 1 ? games.map((shared) => (
              <li key={`${code}-${shared.id}`}>
                <GameCard game={shared} owned={ownedOf(shared)} onOwnedChange={(next) => changed(shared, next)} />
                <p className="mt-1 text-sm text-stone-600">Code {code} : {games.length} jeux, choisissez le vôtre.</p>
              </li>
            )) : game ? [(
              <li key={code}>
                <GameCard game={game} owned={ownedOf(game)} onOwnedChange={(next) => changed(game, next)} />
                {notice && <p className="mt-1 text-sm text-stone-600">{notice}</p>}
              </li>
            )] : [(
              <li key={code} className="panel col-span-full flex flex-col gap-3 p-5">
                <h3 className="text-xl">Boîte inconnue</h3>
                <p>
                  Le code <strong className="tabular-nums">{code}</strong> n’est lié à aucun jeu. Choisissez le vôtre : votre
                  proposition sera vérifiée par un administrateur.
                </p>
                <GamePicker value={null} onChange={(chosen) => choose(code, chosen)} label={`Quel est ce jeu ? (code ${code})`} />
                <ErrorMessage>{failure}</ErrorMessage>
              </li>
            )])}
          </ul>
        </section>
      )}
    </div>
  )
}
