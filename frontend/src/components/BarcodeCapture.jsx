import { useCallback, useEffect, useRef, useState } from 'react'
import { ErrorMessage, Field } from './forms'
import { loadBarcodeReader } from '../utils/barcodeReader'
import { createRepeatFilter } from '../utils/scanRepeat'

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

/* Lecture d'un code-barres par la caméra ou la saisie (F26, F28). L'image reste dans le navigateur : seul `onCode(chiffres)`
   sort d'ici. La caméra se coupe au premier code lu, sauf avec `continuous` ; elle est toujours coupée au démontage et
   quand l'onglet est masqué. `onStart`, `onStatus` et `onInvalid` laissent la page tenir sa propre zone d'annonce. */
export default function BarcodeCapture({ onCode, onStart, onStatus, onInvalid, continuous = false, manualFirst = false }) {
  const videoRef = useRef(null)
  const readerRef = useRef(null)
  const streamRef = useRef(null)
  const timerRef = useRef(null)
  // Numéro de la lecture en cours : couper la caméra ou quitter la page périme tout ce qui attendait encore.
  const sessionRef = useRef(0)
  // La boucle de lecture dure plus qu'un rendu : elle appelle toujours la dernière version de `onCode`.
  const onCodeRef = useRef(onCode)
  useEffect(() => { onCodeRef.current = onCode })

  const [readerState, setReaderState] = useState('loading') // loading | ready | failed
  const [camera, setCamera] = useState('off') // off | starting | on
  const [cameraError, setCameraError] = useState(null)
  const [input, setInput] = useState('')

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
      stopCamera()
    }
  }, [stopCamera])

  const startCamera = async () => {
    stopCamera()
    const session = sessionRef.current
    setCamera('starting')
    setCameraError(null)
    onStart?.()
    onStatus('Ouverture de la caméra…')
    let stream
    try {
      stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } },
        audio: false,
      })
    } catch (err) {
      if (session !== sessionRef.current) return
      setCamera('off')
      onStatus('')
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
    onStatus('Caméra activée : placez le code-barres devant l’objectif.')

    const accept = createRepeatFilter()
    const scan = async () => {
      let found
      try {
        [found] = await readerRef.current.detect(video)
      } catch {
        // Première image pas encore prête : on réessaie.
      }
      if (session !== sessionRef.current) return
      if (found && !continuous) {
        stopCamera()
        onCodeRef.current(found.rawValue)
        return
      }
      if (found && accept(found.rawValue)) onCodeRef.current(found.rawValue)
      timerRef.current = setTimeout(scan, SCAN_DELAY_MS)
    }
    scan()
  }

  const submit = (event) => {
    event.preventDefault()
    const code = input.trim()
    if (!continuous) stopCamera()
    if (!/^\d+$/.test(code)) {
      onInvalid('Saisissez uniquement des chiffres : 8, 12 ou 13.')
      return
    }
    if (continuous) setInput('')
    onCodeRef.current(code)
  }

  const cameraSection = (
    <section aria-labelledby="titre-camera" className="panel flex flex-col items-start gap-3 p-5">
      <h2 id="titre-camera" className="text-2xl">Avec la caméra</h2>
      {/* Toujours dans la page : la lecture s'y branche dès que la caméra répond. En série, l'aperçu est plus bas
          pour laisser voir la carte du jeu lu. */}
      <video
        ref={videoRef}
        muted
        autoPlay
        playsInline
        aria-label="Aperçu de la caméra"
        className={camera === 'on' ? `${continuous ? 'max-h-[35vh]' : 'max-h-[60vh]'} w-full rounded-xl border-[3px] border-ink bg-ink object-contain` : 'hidden'}
      />
      {readerState === 'failed' ? (
        <ErrorMessage>La lecture par la caméra n’a pas pu être chargée. Rechargez la page, ou saisissez les chiffres.</ErrorMessage>
      ) : camera === 'on' ? (
        <button type="button" className="btn btn-secondary" onClick={() => { stopCamera(); onStatus('Caméra coupée.') }}>Couper la caméra</button>
      ) : (
        <button type="button" className="btn btn-primary" onClick={startCamera} disabled={readerState !== 'ready' || camera === 'starting'}>
          Activer la caméra
        </button>
      )}
      <ErrorMessage>{cameraError}</ErrorMessage>
    </section>
  )

  const manualSection = (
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
  )

  // Côte à côte dès la largeur d'une tablette (gain de place), l'un sous l'autre sur téléphone.
  return (
    <div className="grid items-start gap-4 md:grid-cols-2">
      {manualFirst ? <>{manualSection}{cameraSection}</> : <>{cameraSection}{manualSection}</>}
    </div>
  )
}
