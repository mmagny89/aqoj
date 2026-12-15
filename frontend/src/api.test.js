import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { attachMembership, getMe, login } from './api'

function reponse(status, corps) {
  const res = { status, ok: status >= 200 && status < 300, json: () => Promise.resolve(corps) }
  res.clone = () => res
  return res
}

describe('api', () => {
  beforeEach(() => {
    vi.stubGlobal('fetch', vi.fn())
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('envoie le jeton en Bearer quand il existe', async () => {
    localStorage.setItem('aqoj_token', 'abc')
    fetch.mockResolvedValue(reponse(200, { email: 'a@example.test' }))

    await getMe()

    expect(fetch.mock.calls[0][1].headers.Authorization).toBe('Bearer abc')
  })

  it("remonte le message d'erreur de l'API", async () => {
    fetch.mockResolvedValue(reponse(401, { error: 'E-mail ou mot de passe incorrect.' }))

    await expect(login('a@example.test', 'x')).rejects.toThrow('E-mail ou mot de passe incorrect.')
  })

  // F11 : un compte sans adhésion rattachée est envoyé sur la page de rattachement, une seule fois.
  describe('adhésion requise (403 adhesion_requise)', () => {
    const REQUISE = { error: 'Adhésion requise.', code: 'adhesion_requise' }

    afterEach(() => {
      window.history.pushState({}, '', '/')
    })

    it('redirige vers /compte/adhesion', async () => {
      const assign = vi.spyOn(window, 'location', 'get')
      const loc = { pathname: '/ludotheque', href: '' }
      assign.mockReturnValue(loc)
      fetch.mockResolvedValue(reponse(403, REQUISE))

      // La page se recharge : l'appel ne rend jamais la main, on attend seulement la redirection.
      getMe()
      await vi.waitFor(() => expect(loc.href).toBe('/compte/adhesion'))
      assign.mockRestore()
    })

    it('ne boucle pas quand on y est déjà : l’erreur remonte', async () => {
      const spy = vi.spyOn(window, 'location', 'get')
      const loc = { pathname: '/compte/adhesion', href: '' }
      spy.mockReturnValue(loc)
      fetch.mockResolvedValue(reponse(403, REQUISE))

      await expect(getMe()).rejects.toThrow('Adhésion requise.')
      expect(loc.href).toBe('')
      spy.mockRestore()
    })

    it('un autre 403 reste une erreur ordinaire', async () => {
      fetch.mockResolvedValue(reponse(403, { error: 'Accès refusé.' }))

      await expect(getMe()).rejects.toThrow('Accès refusé.')
    })

    it('le rattachement envoie le numéro et l’e-mail d’adhésion', async () => {
      fetch.mockResolvedValue(reponse(200, { membershipNumber: 'EDJ-0012' }))

      await attachMembership('EDJ-0012', 'a@example.test')

      expect(fetch.mock.calls[0][0]).toBe('/api/account/membership')
      expect(JSON.parse(fetch.mock.calls[0][1].body)).toEqual({ membershipNumber: 'EDJ-0012', membershipEmail: 'a@example.test' })
    })
  })
})
