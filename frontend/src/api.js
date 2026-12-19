const BASE = '/api'
const MEMBERSHIP_PATH = '/compte/adhesion'

function getToken() {
  return localStorage.getItem('aqoj_token')
}

async function request(path, options = {}) {
  const token = getToken()
  const headers = { 'Content-Type': 'application/json' }
  if (token) headers['Authorization'] = `Bearer ${token}`

  const res = await fetch(BASE + path, { ...options, headers })

  if (res.status === 401 && path !== '/auth/login' && path !== '/auth/register') {
    localStorage.removeItem('aqoj_token')
    window.location.href = '/connexion'
    return
  }

  // Compte existant sans adhésion rattachée : toute l'API se ferme sauf le rattachement (F11). On l'envoie sur
  // la page qui le règle, sauf s'il y est déjà (sinon la page se rechargerait en boucle).
  if (res.status === 403 && !window.location.pathname.startsWith(MEMBERSHIP_PATH)) {
    const body = await res.clone().json().catch(() => null)
    if (body?.code === 'adhesion_requise') {
      window.location.href = MEMBERSHIP_PATH
      // La page se recharge : l'appelant n'a rien à lire, on ne lui rend ni valeur ni erreur.
      return new Promise(() => {})
    }
  }

  if (!res.ok) {
    const err = await res.json().catch(() => ({ error: 'Erreur réseau' }))
    const error = new Error(err.error || `HTTP ${res.status}`)
    // Le code machine d'une erreur (ex. email_not_verified) permet à la page de proposer la bonne suite.
    error.code = err.code
    error.status = res.status
    error.data = err
    throw error
  }
  if (res.status === 204) return null
  return res.json()
}

// Auth
// `extras` : { code } pour un code d'invitation, { membershipNumber, membershipEmail } pour une adhésion.
// L'e-mail d'adhésion ne sert qu'à cet appel : le serveur ne le conserve pas.
export const register = (email, password, extras = {}) =>
  request('/auth/register', { method: 'POST', body: JSON.stringify({ email, password, ...extras }) })

// Rattache l'adhésion à un compte existant (même vérification que l'inscription)
export const attachMembership = (membershipNumber, membershipEmail) =>
  request('/account/membership', { method: 'POST', body: JSON.stringify({ membershipNumber, membershipEmail }) })

// Dit comment on s'inscrit : { mode: 'adhesion' | 'code' | 'libre', captcha: boolean }
export const getRegistrationConfig = () => request('/auth/registration')

// `altchaPayload` : preuve du widget anti-robot (absente quand la vérification est désactivée).
export const login = (email, password, altchaPayload) =>
  request('/auth/login', { method: 'POST', body: JSON.stringify({ email, password, altchaPayload }) })

export const getMe = () => request('/auth/me')

// Renouvelle la session en cours (jeton de 8 h), sans mot de passe
export const refreshSession = () => request('/auth/refresh', { method: 'POST' })

// Confirmation de l'adresse e-mail
export const verifyEmail = (token) =>
  request('/auth/verify-email', { method: 'POST', body: JSON.stringify({ token }) })
export const resendVerification = (email) =>
  request('/auth/resend-verification', { method: 'POST', body: JSON.stringify({ email }) })

// Mot de passe oublié, réinitialisation et changement ; numéro d'adhérent
export const forgotPassword = (email, altchaPayload) =>
  request('/auth/forgot-password', { method: 'POST', body: JSON.stringify({ email, altchaPayload }) })
export const resetPassword = (token, password) =>
  request('/auth/reset-password', { method: 'POST', body: JSON.stringify({ token, password }) })
export const changePassword = (currentPassword, newPassword) =>
  request('/user/password', { method: 'PATCH', body: JSON.stringify({ currentPassword, newPassword }) })

// Games
export const getGames = (params = {}) => {
  const qs = new URLSearchParams(Object.entries(params).filter(([, v]) => v != null && v !== ''))
  return request('/games' + (qs.toString() ? '?' + qs : ''))
}

// Filtres de contexte (voir utils/contexte.js) : joueurs, ajustement, durée, poids, mode, âge, déjà joué.
const setContext = (qs, { players, fit, maxTime, weight, coop, age, played } = {}) => {
  if (players) qs.set('players', players)
  if (fit) qs.set('fit', fit)
  if (maxTime) qs.set('maxTime', maxTime)
  if (weight) qs.set('weight', weight)
  if (coop != null) qs.set('coop', coop ? '1' : '0')
  if (age) qs.set('age', age)
  if (played != null) qs.set('played', played ? '1' : '0')
}

export const searchGames = (params = {}) => {
  const qs = new URLSearchParams()
  if (params.q) qs.set('q', params.q)
  if (params.local) qs.set('local', '1')
  if (params.limit) qs.set('limit', params.limit)
  if (params.players) qs.set('players', params.players)
  if (params.maxTime) qs.set('maxTime', params.maxTime)
  ;(params.categories ?? []).forEach(c => qs.append('categories[]', c))
  if (params.page && params.page > 1) qs.set('page', params.page)
  ;(params.verbs ?? []).forEach(v => qs.append('verbs[]', v))
  return request('/games/search' + (qs.toString() ? '?' + qs : ''))
}

export const getGame = (id) => request(`/games/${id}`)
// F15 : mot de l'asso (animateurs) ; `note` vide ou null = suppression.
export const putAssociationNote = (id, note) =>
  request(`/games/${id}/association-note`, { method: 'PUT', body: JSON.stringify({ note }) })

// F29/F30 : note d'un jeu (1 à 10 par demi-point). PUT et DELETE répondent { rating, source } (note effective : saisie,
// sinon importée) ; DELETE répond 204 (null) s'il n'y avait pas de note saisie.
export const putGameRating = (id, rating) => request(`/games/${id}/rating`, { method: 'PUT', body: JSON.stringify({ rating }) })
export const deleteGameRating = (id) => request(`/games/${id}/rating`, { method: 'DELETE' })

// F19 : jeux repères. GET pour tout membre ; PUT (animateurs) remplace toute la liste, `gameIds` vide = retour au repli calculé.
export const getReferenceGames = () => request('/reference-games')
export const putReferenceGames = (gameIds) =>
  request('/reference-games', { method: 'PUT', body: JSON.stringify({ gameIds }) })

// F24 : recommandation de groupe. `guests` : [{ gameIds }] ; en POST, rien ne passe dans l'adresse. Rien n'est stocké.
export const getGroupMembers = (q = '') => request(`/group/members?q=${encodeURIComponent(q)}`)
export const getGroupProfile = () => request('/user/group-profile')
export const putGroupProfile = (body) => request('/user/group-profile', { method: 'PUT', body: JSON.stringify(body) })
export const getGroupRecommendation = (body) => request('/games/group-recommendation', { method: 'POST', body: JSON.stringify(body) })

// F22 : recommandation signée (animateurs). `recipient` : { email } ou 'all' ; réponse 204 identique que l'adresse
// corresponde ou non à un membre actif. `sent` : { items, lastAuthorName }, sans identité de destinataire.
export const sendRecommendation = (body) => request('/recommendations', { method: 'POST', body: JSON.stringify(body) })
export const getSentRecommendations = () => request('/recommendations/sent')
// Recommandations signées reçues ([{ id, game, authorName, note, createdAt }]) ; ni auteur ni cible.
export const getReceivedRecommendations = () => request('/user/recommendations')
export const dismissRecommendation = (id) => request(`/user/recommendations/${id}/dismiss`, { method: 'PUT' })
export const deleteRecommendation = (id) => request(`/recommendations/${id}`, { method: 'DELETE' })

// F18 : volontaires pour expliquer un jeu (le nom affiché est celui du compte) ; PUT idempotent, DELETE retire le volontariat.
export const putExplain = (id) => request(`/games/${id}/explain`, { method: 'PUT' })
export const deleteExplain = (id) => request(`/games/${id}/explain`, { method: 'DELETE' })

// F17 : file d'arbitrage des vidéos de règles (admin). Chaque geste est idempotent ; `replace` confirme le remplacement.
export const getAdminVideos = (q = '', tab = 'pending', offset = 0) =>
  request(`/admin/videos?${new URLSearchParams({ q, tab, offset: String(offset) })}`)
export const attachRuleVideo = (id, gameId, replace = false) =>
  request(`/admin/videos/${id}/attach`, { method: 'POST', body: JSON.stringify({ gameId, replace }) })
export const ignoreRuleVideo = (id) => request(`/admin/videos/${id}/ignore`, { method: 'POST' })
// `gameId` : ne retirer que ce jeu à une vidéo qui en sert plusieurs.
export const detachRuleVideo = (id, gameId) =>
  request(`/admin/videos/${id}/detach`, { method: 'POST', body: gameId ? JSON.stringify({ gameId }) : undefined })

// F27 : modération des codes-barres (admin). `replace` confirme le remplacement d'un lien existant.
export const getBarcodeProposals = (offset = 0) => request(`/admin/barcodes?offset=${offset}`)
// `mode` : 'replace' retire les autres jeux du code, 'add' les garde (deux boîtes, un même code).
export const approveBarcodeProposal = (id, mode = null) =>
  request(`/admin/barcodes/proposals/${id}/approve`, {
    method: 'POST',
    body: JSON.stringify({ replace: mode === 'replace', add: mode === 'add' }),
  })
export const rejectBarcodeProposal = (id) => request(`/admin/barcodes/proposals/${id}`, { method: 'DELETE' })
export const getBarcodeLinks = (q, offset = 0) =>
  request(`/admin/barcodes/links?${new URLSearchParams({ q, offset: String(offset) })}`)
export const updateBarcodeLink = (code, gameId, from) =>
  request(`/admin/barcodes/links/${code}`, { method: 'PUT', body: JSON.stringify({ gameId, from }) })
export const deleteBarcodeLink = (code, gameId) => request(`/admin/barcodes/links/${code}?gameId=${gameId}`, { method: 'DELETE' })

// F26 : lecture d'un code-barres (404 = boîte inconnue) et proposition d'un jeu pour un code inconnu.
export const lookupBarcode = (code) => request(`/barcodes/${encodeURIComponent(code)}`)
export const proposeBarcode = (code, gameId) =>
  request(`/barcodes/${encodeURIComponent(code)}/proposals`, { method: 'POST', body: JSON.stringify({ gameId }) })

// « Je l'ai » / « Je ne l'ai plus » : idempotents ; 429 au-delà de 120 écritures par heure (le message vient de l'API).
export const addToLibrary = (id) => request(`/library/${id}`, { method: 'PUT' })
export const removeFromLibrary = (id) => request(`/library/${id}`, { method: 'DELETE' })
// Grille « Construire ma ludothèque » (F09) : 24 jeux de base par page, `{ items, page, hasMore, ownedCount }`, jamais d'appel BGG.
export const getLibrarySuggestions = (page = 1) => request('/library/suggestions' + (page > 1 ? `?page=${page}` : ''))

export const getRecommendations = (params = {}) => {
  const { families = [], verbs = [], categories = [], scope = 'collection', difficulty, page = 1, type } = params
  const qs = new URLSearchParams()
  setContext(qs, params)
  if (scope !== 'collection') qs.set('scope', scope)
  if (difficulty) qs.set('difficulty', difficulty)
  if (page > 1) qs.set('page', page)
  if (type === 'expansion') qs.set('type', type)
  if (params.hidden) qs.set('hidden', '1')
  families.forEach(f => qs.append('families[]', f))
  verbs.forEach(v => qs.append('verbs[]', v))
  categories.forEach(c => qs.append('categories[]', c))
  return request('/games/recommendation?' + qs)
}

export const getForgottenGems = ({ scope } = {}) => request('/games/forgotten' + (scope === 'library' ? '?scope=library' : ''))

export const getHomeDecades = (labels, { scope } = {}) => request(`/games/home-decades?labels=${encodeURIComponent(labels.join(','))}` + (scope === 'library' ? '&scope=library' : ''))
export const getHomeRecommendations = ({ scope } = {}) => request('/games/home-reco' + (scope === 'library' ? '?scope=library' : ''))
export const getTonightRecommendations = ({ players, maxTime, scope, difficulty } = {}) => {
  const qs = new URLSearchParams()
  if (difficulty) qs.set('difficulty', difficulty)
  if (scope === 'library') qs.set('scope', scope)
  if (players) qs.set('players', players)
  if (maxTime) qs.set('maxTime', maxTime)
  return request('/games/home-tonight?' + qs)
}
// Retour sur une proposition : 'not_interested' ou 'played_meh' ; l'annulation remet le jeu en circulation.
export const setGameFeedback = (id, verdict) => request(`/games/${id}/feedback`, { method: 'PUT', body: JSON.stringify({ verdict }) })
// Jeux que le joueur aimerait jouer ([{ game, why, feedback }]) ; une partie enregistrée sur un jeu le retire.
export const getWishlist = () => request('/user/wishlist')
// Partage de mes envies (F32) : { enabled, displayName } ; PUT { displayName } active ou renomme, DELETE (204) coupe.
export const getToBring = () => request('/user/to-bring')
export const getWishSharing = () => request('/user/wish-sharing')
export const putWishSharing = () => request('/user/wish-sharing', { method: 'PUT' })
export const putDisplayName = (displayName) => request('/user/display-name', { method: 'PUT', body: JSON.stringify({ displayName }) })
export const deleteWishSharing = () => request('/user/wish-sharing', { method: 'DELETE' })
// Votes du joueur, dernier d'abord, 50 par page : { items: [{ game, verdict, source, votedAt }], total, counts: { verdict: n } }.
export const getFeedbackHistory = ({ verdict, offset = 0, limit = 50 } = {}) => {
  const qs = new URLSearchParams({ limit, offset })
  if (verdict) qs.set('verdict', verdict)
  return request(`/user/feedback?${qs}`)
}
// Possession et retours du membre sur tous ses jeux ({ owned: [id], verdicts: { id: verdict } }), chargés une fois.
export const getGameStates = () => request('/user/game-states')
export const clearGameFeedback = (id) => request(`/games/${id}/feedback`, { method: 'DELETE' })
export const getSimilarGames = (id, limit = 5) => request(`/games/${id}/similar?limit=${limit}`)

// Préférences utilisateur
export const getUserPreferences = () => request('/user/preferences')
export const analyzeMyLudo = (csv, target = 'me') => request('/myludo/analyze', { method: 'POST', body: JSON.stringify({ csv, target }) })
export const analyzeMyLudoPlays = (csv) => request('/myludo/plays/analyze', { method: 'POST', body: JSON.stringify({ csv }) })
export const importMyLudoPlays = (csv, mapping) => request('/myludo/plays/import', { method: 'POST', body: JSON.stringify({ csv, mapping }) })
export const importMyLudo = (items, target = 'me') => request('/myludo/import', { method: 'POST', body: JSON.stringify({ items, target }) })
export const completeOnboarding = () => request('/user/onboarding', { method: 'POST' })
export const saveTaste = (families) => request('/user/taste', { method: 'PUT', body: JSON.stringify({ families }) })
export const recomputeUserPreferences = () => request('/user/preferences/recompute', { method: 'POST' })

// Library (collection personnelle)
// played : true = joués (notés BGG), false = pas encore joués, undefined = tous
export const getLibrary = (page = 1, played = undefined, isExpansion = undefined) => {
  const qs = new URLSearchParams()
  if (page > 1) qs.set('page', page)
  if (played != null) qs.set('played', played ? '1' : '0')
  if (isExpansion !== undefined) qs.set('isExpansion', isExpansion ? '1' : '0')
  const q = qs.toString()
  return request('/library' + (q ? '?' + q : ''))
}

// Compte (RGPD)
export const exportAccount = () => request('/user/export')

export const deleteAccount = (password) =>
  request('/user/account', { method: 'DELETE', body: JSON.stringify({ password }) })

// BGG import
export const importBgg = (username, target = 'me') =>
  request('/bgg/import', { method: 'POST', body: JSON.stringify({ username, target }) })

export const unlinkBgg = (clearLibrary = false) =>
  request('/bgg/link', { method: 'DELETE', body: JSON.stringify({ clearLibrary }) })

// Ludothèque de l'association (administrateurs)
export const getAssociationGames = () => request('/admin/association/games')
export const addAssociationGame = (id) => request(`/admin/association/games/${id}`, { method: 'PUT' })
export const removeAssociationGame = (id) => request(`/admin/association/games/${id}`, { method: 'DELETE' })

// Admin — Mechanic Mappings
export const getMechanicMappings = () =>
  request('/admin/mechanic-mappings')

export const createMechanicMapping = (data) =>
  request('/admin/mechanic-mappings', { method: 'POST', body: JSON.stringify(data) })

export const updateMechanicMapping = (id, data) =>
  request(`/admin/mechanic-mappings/${id}`, { method: 'PUT', body: JSON.stringify(data) })

export const deleteMechanicMapping = (id) =>
  request(`/admin/mechanic-mappings/${id}`, { method: 'DELETE' }).catch(() => {})

export const recomputeActionVerbs = () =>
  request('/admin/mechanic-mappings/recompute', { method: 'POST' })

export const getUnmappedMechanics = () =>
  request('/admin/mechanic-mappings/unmapped')

export const getAdminStats = () =>
  request('/admin/stats')

// Admin — journal des tâches et explorateur du catalogue
const query = (params = {}) => {
  const qs = new URLSearchParams(Object.entries(params).filter(([, v]) => v != null && v !== ''))
  return qs.toString() ? '?' + qs : ''
}
export const getAdminJobs = (params) => request('/admin/jobs' + query(params))
export const stopAdminJob = (id) => request(`/admin/jobs/${id}/stop`, { method: 'POST' })
export const killAdminJob = (id) => request(`/admin/jobs/${id}/kill`, { method: 'POST' })
export const getAdminGameFilters = () => request('/admin/games/filters')
export const getAdminGames = (params) => request('/admin/games' + query(params))
export const getAdminGame = (bggId) => request(`/admin/games/${bggId}`)

// Admin — comptes, rôles et codes d'invitation
export const getAdminUsers = (params) => request('/admin/users' + query(params))
export const updateUserRole = (id, role) =>
  request(`/admin/users/${id}`, { method: 'PATCH', body: JSON.stringify({ role }) })
export const updateAccount = (id, patch) =>
  request(`/admin/users/${id}`, { method: 'PATCH', body: JSON.stringify(patch) })
export const getInvitations = () => request('/admin/invitations')
export const createInvitation = (data) =>
  request('/admin/invitations', { method: 'POST', body: JSON.stringify(data) })
export const revokeInvitation = (id) => request(`/admin/invitations/${id}/revoke`, { method: 'POST' })

// Theme mappings
export const getThemeMappings = () => request('/theme-mappings')
export const getAdminThemeMappings = () => request('/admin/theme-mappings')
export const getUnmappedBggCategories = () => request('/admin/theme-mappings/unmapped')
export const createThemeMapping = (data) =>
  request('/admin/theme-mappings', { method: 'POST', body: JSON.stringify(data) })
export const updateThemeMapping = (id, data) =>
  request(`/admin/theme-mappings/${id}`, { method: 'PUT', body: JSON.stringify(data) })
export const deleteThemeMapping = (id) =>
  request(`/admin/theme-mappings/${id}`, { method: 'DELETE' }).catch(() => {})

// Sessions
// Filtres de Mes parties : q, source (myludo|manual), rating (liked|disliked|none), players, year ; les vides sont omis.
const sessionQuery = (params) => {
  const qs = new URLSearchParams()
  for (const [key, value] of Object.entries(params)) {
    if (value !== '' && value !== null && value !== undefined) qs.set(key, value)
  }
  const text = qs.toString()
  return text ? `?${text}` : ''
}
export const getSessions = ({ offset = 0, limit = 50, ...filters } = {}) => request(`/sessions${sessionQuery({ offset, limit, ...filters })}`)
export const deleteSession = (id) => request(`/sessions/${id}`, { method: 'DELETE' })
export const getSessionsSummary = (filters = {}) => request(`/sessions/summary${sessionQuery(filters)}`)
export const getSessionsStats = (filters = {}) => request(`/sessions/stats${sessionQuery(filters)}`)

export const createSession = (data) =>
  request('/sessions', { method: 'POST', body: JSON.stringify(data) })
