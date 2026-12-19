import { useCallback, useEffect, useRef, useState } from 'react'
import { getRegistrationConfig } from '../api'
import { loadAltcha } from '../utils/altcha'

/**
 * Anti-robot ALTCHA (preuve de travail auto-hébergée) des formulaires d'accès. L'API dit si la vérification est
 * active (`captcha`) ; sinon rien n'est affiché ni exigé. Une preuve ne sert qu'une fois : `reset()` après chaque
 * envoi remonte le widget pour en obtenir une neuve.
 */
export function useCaptcha() {
  const [enabled, setEnabled] = useState(false)
  const [payload, setPayload] = useState('')
  const [nonce, setNonce] = useState(0)

  useEffect(() => {
    let alive = true
    Promise.resolve()
      .then(() => getRegistrationConfig())
      .then(config => { if (alive) setEnabled(Boolean(config?.captcha)) })
      .catch(() => {})
    return () => { alive = false }
  }, [])

  const reset = useCallback(() => { setPayload(''); setNonce(n => n + 1) }, [])

  return { enabled, payload, setPayload, nonce, reset, pending: enabled && !payload }
}

/** Widget à poser dans le formulaire, au-dessus du bouton d'envoi. */
export default function Captcha({ captcha }) {
  const { enabled, setPayload, nonce } = captcha
  const [ready, setReady] = useState(false)
  const [failed, setFailed] = useState(false)
  const widget = useRef(null)

  useEffect(() => {
    if (!enabled) return undefined
    let alive = true
    loadAltcha().then(() => { if (alive) setReady(true) }).catch(() => { if (alive) setFailed(true) })
    return () => { alive = false }
  }, [enabled])

  useEffect(() => {
    const el = widget.current
    if (!ready || !el) return undefined
    const onVerified = (ev) => setPayload(ev.detail?.payload ?? '')
    const onState = (ev) => { if (ev.detail?.state !== 'verified') setPayload('') }
    el.addEventListener('verified', onVerified)
    el.addEventListener('statechange', onState)
    return () => {
      el.removeEventListener('verified', onVerified)
      el.removeEventListener('statechange', onState)
    }
  }, [ready, nonce, setPayload])

  if (!enabled) return null
  return (
    <div>
      {ready && (
        <altcha-widget
          key={nonce}
          ref={widget}
          challenge="/api/auth/captcha"
          language="fr-fr"
          auto="onfocus"
        />
      )}
      {failed && <p role="alert" className="m-0 font-bold">La vérification anti-robot n’a pas pu se charger. Rechargez la page, ou réessayez dans un instant.</p>}
    </div>
  )
}
