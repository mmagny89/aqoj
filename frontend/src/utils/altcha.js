/* Chargement du widget ALTCHA à la demande (pages de connexion, d'inscription et de mot de passe oublié seulement).
   Variante « external » : script, feuille de style et workers servis par nous (CSP `'self'`), aucun service tiers. */
let loading = null

export function loadAltcha() {
  loading ??= (async () => {
    await import('altcha/external')
    await import('altcha/altcha.css')
    await import('altcha/i18n/fr-fr')
    const [{ default: Pbkdf2Worker }, { default: ShaWorker }] = await Promise.all([
      import('altcha/workers/pbkdf2?worker'),
      import('altcha/workers/sha?worker'),
    ])
    for (const name of ['PBKDF2/SHA-256', 'PBKDF2/SHA-384', 'PBKDF2/SHA-512']) {
      window.$altcha.algorithms.set(name, () => new Pbkdf2Worker())
    }
    for (const name of ['SHA-256', 'SHA-384', 'SHA-512']) {
      window.$altcha.algorithms.set(name, () => new ShaWorker())
    }
  })().catch((err) => { loading = null; throw err })
  return loading
}
