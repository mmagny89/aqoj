import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import AccountPage from './AccountPage'

const logout = vi.fn()
const login = vi.fn()
vi.mock('../context/AuthContext', () => ({ useAuth: () => ({ user: { email: 'a@example.test' }, login, logout }) }))
vi.mock('../api', () => ({ exportAccount: vi.fn(), deleteAccount: vi.fn(), changePassword: vi.fn(), getUserPreferences: vi.fn(), getReferenceGames: vi.fn(() => Promise.resolve([])), saveTaste: vi.fn(), getFeedbackHistory: vi.fn(), setGameFeedback: vi.fn(), clearGameFeedback: vi.fn(), importBgg: vi.fn(), getMe: vi.fn(), unlinkBgg: vi.fn(), getGroupProfile: vi.fn(() => Promise.resolve({ displayName: null, refused: false })), putGroupProfile: vi.fn(), getWishSharing: vi.fn(() => Promise.resolve({ enabled: false, displayName: null })), putWishSharing: vi.fn(), deleteWishSharing: vi.fn() }))
import { changePassword, clearGameFeedback, deleteAccount, getFeedbackHistory, getUserPreferences, saveTaste, setGameFeedback } from '../api'

const renderPage = (hash = '') => render(<MemoryRouter initialEntries={[`/compte${hash}`]}><AccountPage /></MemoryRouter>)
const ouvrir = (nom) => userEvent.click(screen.getByRole('button', { name: nom }))
const section = (name) => within(screen.getByRole('region', { name }))

describe('AccountPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    localStorage.setItem('aqoj_token', 'jeton-actuel')
    getUserPreferences.mockResolvedValue(null)
    getFeedbackHistory.mockResolvedValue({ items: [], total: 0, counts: {} })
  })

  it('demande le mot de passe avant de supprimer, puis déconnecte', async () => {
    deleteAccount.mockResolvedValue({ deleted: true })
    renderPage()
    await ouvrir('Mes données')

    await userEvent.click(screen.getByRole('button', { name: 'Supprimer mon compte' }))
    await userEvent.type(section('Supprimer mon compte').getByLabelText('Votre mot de passe, pour confirmer'), 'secret-solide')
    await userEvent.click(screen.getByRole('button', { name: 'Supprimer définitivement' }))

    await waitFor(() => expect(logout).toHaveBeenCalled())
    expect(deleteAccount).toHaveBeenCalledWith('secret-solide')
  })

  it("affiche l'erreur et garde la session si le mot de passe est refusé", async () => {
    deleteAccount.mockRejectedValue(new Error('Mot de passe incorrect.'))
    renderPage()
    await ouvrir('Mes données')

    await userEvent.click(screen.getByRole('button', { name: 'Supprimer mon compte' }))
    await userEvent.type(section('Supprimer mon compte').getByLabelText('Votre mot de passe, pour confirmer'), 'faux')
    await userEvent.click(screen.getByRole('button', { name: 'Supprimer définitivement' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('Mot de passe incorrect.')
    expect(logout).not.toHaveBeenCalled()
  })

  it('change le mot de passe et garde la session avec le nouveau jeton', async () => {
    changePassword.mockResolvedValue({ token: 'nouveau-jeton', user: { email: 'a@example.test' } })
    renderPage()
    await ouvrir('Profil et sécurité')
    const form = section('Changer mon mot de passe')

    await userEvent.type(form.getByLabelText('Mot de passe actuel'), 'ancien-mot-de-passe')
    await userEvent.type(form.getByLabelText(/^Nouveau mot de passe/), 'nouveau-mot-de-passe')
    await userEvent.type(form.getByLabelText('Confirmer le nouveau mot de passe'), 'nouveau-mot-de-passe')
    await userEvent.click(form.getByRole('button', { name: 'Changer mon mot de passe' }))

    expect(await screen.findByText(/Mot de passe modifié/)).toBeInTheDocument()
    expect(changePassword).toHaveBeenCalledWith('ancien-mot-de-passe', 'nouveau-mot-de-passe')
    expect(login).toHaveBeenCalledWith('nouveau-jeton', { email: 'a@example.test' })
  })

  it('refuse une confirmation différente sans appeler le serveur', async () => {
    renderPage()
    await ouvrir('Profil et sécurité')
    const form = section('Changer mon mot de passe')

    await userEvent.type(form.getByLabelText('Mot de passe actuel'), 'ancien-mot-de-passe')
    await userEvent.type(form.getByLabelText(/^Nouveau mot de passe/), 'nouveau-mot-de-passe')
    await userEvent.type(form.getByLabelText('Confirmer le nouveau mot de passe'), 'autre-chose-1234')
    await userEvent.click(form.getByRole('button', { name: 'Changer mon mot de passe' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('ne correspondent pas')
    expect(changePassword).not.toHaveBeenCalled()
  })

  it('montre le mot de passe saisi avec l’œil, puis le recache', async () => {
    renderPage()
    await ouvrir('Profil et sécurité')
    const champ = section('Changer mon mot de passe').getByLabelText('Mot de passe actuel')
    expect(champ).toHaveAttribute('type', 'password')

    await userEvent.click(section('Changer mon mot de passe').getAllByRole('button', { name: 'Afficher le mot de passe' })[0])
    expect(champ).toHaveAttribute('type', 'text')

    await userEvent.click(section('Changer mon mot de passe').getAllByRole('button', { name: 'Masquer le mot de passe' })[0])
    expect(champ).toHaveAttribute('type', 'password')
  })

  describe('mes goûts', () => {
    it('reprend les goûts déjà enregistrés et enregistre les changements', async () => {
      getUserPreferences.mockResolvedValue({ declaredFamilies: ['cooperatif'] })
      saveTaste.mockResolvedValue({ declaredFamilies: ['cooperatif', 'duo'] })
      renderPage()
    await ouvrir('Mes goûts')
      const gouts = section('Mes goûts')

      expect(await gouts.findByRole('button', { name: 'Coopératif' })).toHaveAttribute('aria-pressed', 'true')
      await userEvent.click(gouts.getByRole('button', { name: 'Duo' }))
      await userEvent.click(gouts.getByRole('button', { name: 'Enregistrer mes goûts' }))

      expect(saveTaste).toHaveBeenCalledWith(['cooperatif', 'duo'])
      expect(await gouts.findByText('Goûts enregistrés.')).toBeInTheDocument()
    })

    // F03-S03 : un septième choix est refusé avec un message clair
    it('refuse un septième goût avec un message', async () => {
      getUserPreferences.mockResolvedValue({ declaredFamilies: ['enfants', 'cooperatif', 'duo', 'enquete', 'ambiance', 'rapide'] })
      renderPage()
      await ouvrir('Mes goûts')
      const gouts = section('Mes goûts')

      await userEvent.click(await gouts.findByRole('button', { name: 'Familial' }))

      expect(gouts.getByRole('button', { name: 'Familial' })).toHaveAttribute('aria-pressed', 'false')
      expect(gouts.getByRole('alert')).toHaveTextContent('Six goûts au plus')
    })

    it('propose les huit familles grand public', async () => {
      renderPage()
      await ouvrir('Mes goûts')
      const gouts = section('Mes goûts')

      for (const nom of ['Enfants', 'Coopératif', 'Duo', 'Enquête', 'Ambiance', 'Rapide', 'Familial', 'Stratégie']) {
        expect(await gouts.findByRole('button', { name: nom })).toBeInTheDocument()
      }
    })

    it('permet de tout décocher pour effacer ses goûts', async () => {
      getUserPreferences.mockResolvedValue({ declaredFamilies: ['cooperatif'] })
      saveTaste.mockResolvedValue({ declaredFamilies: [] })
      renderPage()
    await ouvrir('Mes goûts')
      const gouts = section('Mes goûts')

      await userEvent.click(await gouts.findByRole('button', { name: 'Coopératif' }))
      await userEvent.click(gouts.getByRole('button', { name: 'Enregistrer mes goûts' }))

      expect(saveTaste).toHaveBeenCalledWith([])
    })

    it('propose le questionnaire vide quand rien n’a été renseigné', async () => {
      renderPage()
    await ouvrir('Mes goûts')

      const gouts = section('Mes goûts')
      expect(await gouts.findByRole('button', { name: 'Enregistrer mes goûts' })).toBeEnabled()
      expect(gouts.queryAllByRole('button', { pressed: true })).toHaveLength(0)
    })
  })

  describe('mes votes', () => {
    const vote = (id, name, verdict, source = 'user') => ({ game: { id, name }, verdict, source, votedAt: '2026-11-01T10:00:00' })
    // Réponse de l'API : la page, le total et le décompte par verdict (le filtre part au serveur).
    const page = (items) => {
      const counts = { not_interested: 0, played_meh: 0, want_to_play: 0, played_liked: 0 }
      items.forEach(v => { counts[v.verdict] += 1 })
      return (params = {}) => Promise.resolve({
        items: params.verdict ? items.filter(v => v.verdict === params.verdict) : items,
        total: params.verdict ? counts[params.verdict] : items.length,
        counts,
      })
    }

    it('liste les votes, filtrables par type', async () => {
      getFeedbackHistory.mockImplementation(page([vote(1, 'Azul', 'played_liked'), vote(2, 'Risk', 'not_interested')]))
      renderPage('#votes')

      expect(await screen.findByRole('link', { name: 'Azul' })).toBeInTheDocument()
      expect(screen.getByRole('link', { name: 'Risk' })).toBeInTheDocument()
      await userEvent.click(screen.getByRole('button', { name: 'Pas intéressé (1)' }))
      expect(screen.queryByRole('link', { name: 'Azul' })).not.toBeInTheDocument()
      expect(screen.getByRole('link', { name: 'Risk' })).toBeInTheDocument()
    })

    it('change un vote', async () => {
      getFeedbackHistory.mockImplementation(page([vote(1, 'Azul', 'played_liked')]))
      setGameFeedback.mockResolvedValue({})
      renderPage('#votes')

      await userEvent.click(await screen.findByRole('button', { name: 'J’aimerais jouer : Azul' }))

      expect(setGameFeedback).toHaveBeenCalledWith(1, 'want_to_play')
      expect(screen.getByRole('button', { name: 'J’aimerais jouer : Azul' })).toHaveAttribute('aria-pressed', 'true')
    })

    it('annule un vote : la ligne disparaît', async () => {
      getFeedbackHistory.mockImplementation(page([vote(1, 'Azul', 'played_liked')]))
      clearGameFeedback.mockResolvedValue(null)
      renderPage('#votes')

      await userEvent.click(await screen.findByRole('button', { name: 'J’ai joué, et j’aime : Azul' }))

      expect(clearGameFeedback).toHaveBeenCalledWith(1)
      await waitFor(() => expect(screen.queryByRole('link', { name: 'Azul' })).not.toBeInTheDocument())
    })

    it('signale un vote déduit des parties', async () => {
      getFeedbackHistory.mockImplementation(page([vote(1, 'Azul', 'played_liked', 'auto')]))
      renderPage('#votes')

      expect(await screen.findByText(/déduit de vos parties/)).toBeInTheDocument()
    })

    it('ouvre l’onglet des goûts depuis /compte#gouts', async () => {
      renderPage('#gouts')

      expect(await section('Mes goûts').findByRole('button', { name: 'Enregistrer mes goûts' })).toBeInTheDocument()
    })
  })

  it('porte le compte BGG dans son entrée « Compte BGG »', async () => {
    renderPage('#bgg')

    expect(await screen.findByRole('heading', { name: 'Compte BoardGameGeek' })).toBeInTheDocument()
    expect(screen.getByLabelText('Pseudo BoardGameGeek')).toBeInTheDocument()
  })
})
