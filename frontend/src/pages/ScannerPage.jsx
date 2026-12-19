import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { lookupBarcode, proposeBarcode } from '../api'
import BarcodeCapture from '../components/BarcodeCapture'
import GamePicker from '../components/GamePicker'
import { ErrorMessage } from '../components/forms'

/* Scanner une boîte (F26). L'image reste dans le navigateur : seuls les chiffres lus partent au serveur. */
export default function ScannerPage() {
  const navigate = useNavigate()
  const requestRef = useRef(0)
  const sendingRef = useRef(false)
  const unknownRef = useRef(null)

  const [status, setStatus] = useState('')
  const [error, setError] = useState(null)
  const [unknown, setUnknown] = useState(null) // code lu sans lien
  const [validated, setValidated] = useState(null) // jeu lié entre la lecture et la proposition
  const [several, setSeveral] = useState(null) // jeux d'un code partagé (Behind et Behind: Purple)

  // Page quittée : la réponse en attente ne redirige plus.
  useEffect(() => () => { requestRef.current += 1 }, [])

  useEffect(() => { if (unknown) unknownRef.current?.focus() }, [unknown])

  const lookup = async (code) => {
    const request = ++requestRef.current
    setError(null)
    setUnknown(null)
    setValidated(null)
    setSeveral(null)
    setStatus(`Code ${code} : recherche…`)
    try {
      const { game, games } = await lookupBarcode(code)
      if (request !== requestRef.current) return
      if (games?.length > 1) {
        setSeveral(games)
        setStatus(`Code ${code} : ${games.length} jeux portent ce code, choisissez le vôtre.`)
      } else {
        navigate(`/games/${game.id}`)
      }
    } catch (err) {
      if (request !== requestRef.current) return
      if (err.status === 404) {
        const read = err.data?.barcode ?? code
        setUnknown(read)
        setStatus(`Boîte inconnue : code ${read}.`)
      } else {
        setStatus('')
        setError(err.message)
      }
    }
  }

  const invalid = (message) => {
    setStatus('')
    setUnknown(null)
    setError(message)
  }

  const choose = async (game) => {
    if (!game || sendingRef.current) return
    sendingRef.current = true
    const request = requestRef.current
    setError(null)
    setStatus('Envoi de votre proposition…')
    try {
      await proposeBarcode(unknown, game.id)
      if (request === requestRef.current) navigate(`/games/${game.id}`)
    } catch (err) {
      if (request !== requestRef.current) return
      if (err.status === 429) {
        navigate(`/games/${game.id}`, { state: { notice: err.message } })
      } else if (err.status === 409 && err.data?.game) {
        setUnknown(null)
        setValidated(err.data.game)
        setStatus(`Ce code vient d’être validé pour ${err.data.game.name}.`)
      } else {
        setStatus('')
        setError(err.message)
      }
    } finally {
      sendingRef.current = false
    }
  }

  return (
    <div className="flex flex-col gap-6 px-4 py-6 sm:px-6 lg:px-10 lg:py-8">
      <div>
        <h1 className="text-4xl leading-tight sm:text-5xl">Scanner une boîte</h1>
        <p className="mt-1 text-lg text-stone-600">Lisez son code-barres pour ouvrir la fiche du jeu. L’image ne quitte pas votre appareil.</p>
      </div>

      <BarcodeCapture onCode={lookup} onStart={() => setError(null)} onStatus={setStatus} onInvalid={invalid} />

      <p role="status" className="font-bold">{status}</p>
      <ErrorMessage>{error}</ErrorMessage>

      {unknown && (
        <section aria-labelledby="titre-inconnue" className="panel flex flex-col gap-3 p-5">
          <h2 id="titre-inconnue" ref={unknownRef} tabIndex={-1} className="text-2xl">Boîte inconnue</h2>
          <p>
            Le code <strong className="tabular-nums">{unknown}</strong> n’est lié à aucun jeu. Choisissez le vôtre : votre
            proposition sera vérifiée par un administrateur.
          </p>
          <GamePicker value={null} onChange={choose} label="Quel est ce jeu ?" />
        </section>
      )}

      {several && (
        <section aria-labelledby="titre-plusieurs" className="panel flex flex-col gap-3 p-5">
          <h2 id="titre-plusieurs" className="text-2xl">Plusieurs jeux pour ce code</h2>
          <ul className="m-0 flex list-none flex-col gap-1 p-0">
            {several.map((game) => (
              <li key={game.id}>
                <Link to={`/games/${game.id}`} className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4">
                  {game.name}{game.yearPublished ? ` (${game.yearPublished})` : ''}
                </Link>
              </li>
            ))}
          </ul>
        </section>
      )}

      {validated && (
        <section className="panel p-5">
          <p>
            Ce code vient d’être validé pour{' '}
            <Link to={`/games/${validated.id}`} className="inline-flex min-h-11 items-center font-bold text-brand-blue underline underline-offset-4">
              {validated.name}
            </Link>.
          </p>
        </section>
      )}
    </div>
  )
}
