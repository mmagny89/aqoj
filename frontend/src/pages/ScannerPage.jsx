import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { lookupBarcode, proposeBarcode } from '../api'
import GamePicker from '../components/GamePicker'
import { ErrorMessage, Field } from '../components/forms'
import { loadBarcodeReader } from '../utils/barcodeReader'

const SCAN_DELAY_MS = 200

const cameraMessage = (error) => {
  if (error?.name === 'NotAllowedError' || error?.name === 'SecurityError') {
    return 'L’accès à la caméra est refusé. Autorisez-le dans les réglages du navigateur, ou saisissez les chiffres.'
  }
  if (error?.name === 'NotFoundError' || error?.name === 'OverconstrainedError') {
    return 'Aucune caméra trouvée sur cet appareil. Saisissez les chiffres.'
  }
  return 'La caméra n’est pas disponible. Saisissez les chiffres.'
}

/* Scanner une boîte (F26). L'image reste dans le navigateur : seuls les chiffres lus partent au serveur. */
export default function ScannerPage() {
  const navigate = useNavigate()
  const videoRef = useRef(null)
  const readerRef = useRef(null)
  const streamRef = useRef(null)
  const timerRef = useRef(null)
  // Numéro de la lecture en cours : couper la caméra ou quitter la page périme tout ce qui attendait encore.
  const sessionRef = useRef(0)
  const requestRef = useRef(0)
  const sendingRef = useRef(false)
  const unknownRef = useRef(null)

  const [readerState, setReaderState] = useState('loading') // loading | ready | failed
  const [camera, setCamera] = useState('off') // off | starting | on
  const [cameraError, setCameraError] = useState(null)
  const [input, setInput] = useState('')
  const [status, setStatus] = useState('')
  const [error, setError] = useState(null)
  const [unknown, setUnknown] = useState(null) // code lu sans lien
  const [validated, setValidated] = useState(null) // jeu lié entre la lecture et la proposition

  useEffect(() => {
    let cancelled = false
    loadBarcodeReader()
      .then(reader => {
        if (cancelled) return
        readerRef.current = reader
        setReaderState('ready')
      })
      .catch(() => { if (!cancelled) setReaderState('failed') })
    return () => { cancelled = true }
  }, [])

  const stopCamera = useCallback(() => {
    sessionRef.current += 1
    clearTimeout(timerRef.current)
    streamRef.current?.getTracks().forEach(track => track.stop())
    streamRef.current = null
    if (videoRef.current) videoRef.current.srcObject = null
    setCamera('off')
  }, [])

  useEffect(() => {
    const onVisibility = () => { if (document.hidden) stopCamera() }
    document.addEventListener('visibilitychange', onVisibility)
    window.addEventListener('pagehide', stopCamera)
    return () => {
      document.removeEventListener('visibilitychange', onVisibility)
      window.removeEventListener('pagehide', stopCamera)
      requestRef.current += 1
      stopCamera()
    }
  }, [stopCamera])

  useEffect(() => { if (unknown) unknownRef.current?.focus() }, [unknown])

  const lookup = async (code) => {
    const request = ++requestRef.current
    setError(null)
    setUnknown(null)
    setValidated(null)
    setStatus(`Code ${code} : recherche…`)
    try {
      const { game } = await lookupBarcode(code)
      if (request === requestRef.current) navigate(`/games/${game.id}`)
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

  const startCamera = async () => {
    stopCamera()
    const session = sessionRef.current
    setCamera('starting')
    setCameraError(null)
    setError(null)
    setStatus('Ouverture de la caméra…')
    let stream
    try {
      stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } },
        audio: false,
      })
    } catch (err) {
      if (session !== sessionRef.current) return
      setCamera('off')
      setStatus('')
      setCameraError(cameraMessage(err))
      return
    }
    // La page a été quittée ou masquée pendant la demande d'autorisation.
    if (session !== sessionRef.current || document.hidden) {
      stream.getTracks().forEach(track => track.stop())
      if (session === sessionRef.current) stopCamera()
      return
    }
    streamRef.current = stream
    const video = videoRef.current
    video.srcObject = stream
    video.play()?.catch(() => {})
    setCamera('on')
    setStatus('Caméra activée : placez le code-barres devant l’objectif.')

    const scan = async () => {
      let found
      try {
        [found] = await readerRef.current.detect(video)
      } catch {
        // Première image pas encore prête : on réessaie.
      }
      if (session !== sessionRef.current) return
      if (!found) {
        timerRef.current = setTimeout(scan, SCAN_DELAY_MS)
        return
      }
      stopCamera()
      lookup(found.rawValue)
    }
    scan()
  }

  const submit = (event) => {
    event.preventDefault()
    const code = input.trim()
    stopCamera()
    if (!/^\d+$/.test(code)) {
      setStatus('')
      setUnknown(null)
      setError('Saisissez uniquement des chiffres : 8, 12 ou 13.')
      return
    }
    lookup(code)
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
    <div className="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-6 sm:px-6 lg:py-8">
      <div>
        <h1 className="text-4xl leading-tight sm:text-5xl">Scanner une boîte</h1>
        <p className="mt-1 text-lg text-stone-600">Lisez son code-barres pour ouvrir la fiche du jeu. L’image ne quitte pas votre appareil.</p>
      </div>

      <section aria-labelledby="titre-camera" className="panel flex flex-col items-start gap-3 p-5">
        <h2 id="titre-camera" className="text-2xl">Avec la caméra</h2>
        {/* Toujours dans la page : la lecture s'y branche dès que la caméra répond. */}
        <video
          ref={videoRef}
          muted
          autoPlay
          playsInline
          aria-label="Aperçu de la caméra"
          className={camera === 'on' ? 'max-h-[60vh] w-full rounded-xl border-[3px] border-ink bg-ink object-contain' : 'hidden'}
        />
        {readerState === 'failed' ? (
          <ErrorMessage>La lecture par la caméra n’a pas pu être chargée. Rechargez la page, ou saisissez les chiffres.</ErrorMessage>
        ) : camera === 'on' ? (
          <button type="button" className="btn btn-secondary" onClick={() => { stopCamera(); setStatus('Caméra coupée.') }}>Couper la caméra</button>
        ) : (
          <button type="button" className="btn btn-primary" onClick={startCamera} disabled={readerState !== 'ready' || camera === 'starting'}>
            Activer la caméra
          </button>
        )}
        <ErrorMessage>{cameraError}</ErrorMessage>
      </section>

      <section aria-labelledby="titre-saisie" className="panel p-5">
        <h2 id="titre-saisie" className="mb-3 text-2xl">Sans la caméra</h2>
        <form onSubmit={submit} className="flex flex-col items-start gap-3">
          <Field
            label="Saisir les chiffres"
            inputMode="numeric"
            autoComplete="off"
            value={input}
            onChange={event => setInput(event.target.value)}
            hint="(sous le code-barres, sans espaces)"
            required
          />
          <button type="submit" className="btn btn-secondary">Chercher ce code</button>
        </form>
      </section>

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
