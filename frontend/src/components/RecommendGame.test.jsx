import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import RecommendGame from './RecommendGame'
import { getSentRecommendations, sendRecommendation } from '../api'

vi.mock('../api', () => ({ getSentRecommendations: vi.fn(), sendRecommendation: vi.fn() }))

const renderForm = () => render(<MemoryRouter><RecommendGame gameId={7} /></MemoryRouter>)

describe('RecommendGame (F22)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    getSentRecommendations.mockResolvedValue({ items: [], lastAuthorName: 'Camille' })
    sendRecommendation.mockResolvedValue(null)
  })

  // F22-S14 : au clavier, signature pré-remplie, message « Envoyée si… » sans dire si le compte existe
  it('F22-S14 : s’ouvre et s’envoie au clavier, avec la signature pré-remplie et le message neutre', async () => {
    renderForm()
    await userEvent.tab()
    await userEvent.keyboard('{Enter}')
    expect(await screen.findByLabelText(/Signature/)).toHaveValue('Camille')

    await userEvent.type(screen.getByLabelText(/Adresse e-mail du membre/), ' Membre@Example.test ')
    await userEvent.type(screen.getByLabelText(/Votre mot/), 'À essayer')
    expect(screen.getByLabelText(/Votre mot/).closest('div')).toHaveTextContent('9/280')
    await userEvent.click(screen.getByRole('button', { name: 'Envoyer' }))

    expect(sendRecommendation).toHaveBeenCalledWith({
      gameId: 7, recipient: { email: 'Membre@Example.test' }, authorName: 'Camille', note: 'À essayer',
    })
    expect(await screen.findByRole('status')).toHaveTextContent('Envoyée si l’adresse correspond à un membre actif.')
  })

  // F22-S04 : « Tous les membres » n'envoie pas d'e-mail
  it('F22-S04 : « Tous les membres » masque l’e-mail et envoie "all"', async () => {
    renderForm()
    await userEvent.click(screen.getByRole('button', { name: 'Conseiller ce jeu' }))
    await userEvent.click(screen.getByRole('radio', { name: 'Tous les membres' }))
    expect(screen.queryByLabelText(/Adresse e-mail du membre/)).toBeNull()
    await userEvent.click(screen.getByRole('button', { name: 'Envoyer' }))

    expect(sendRecommendation).toHaveBeenCalledWith({ gameId: 7, recipient: 'all', authorName: 'Camille', note: undefined })
  })

  it('F22-S08 : affiche l’erreur du serveur', async () => {
    sendRecommendation.mockRejectedValue(new Error('La signature doit compter de 2 à 30 caractères.'))
    renderForm()
    await userEvent.click(screen.getByRole('button', { name: 'Conseiller ce jeu' }))
    await userEvent.click(screen.getByRole('radio', { name: 'Tous les membres' }))
    await userEvent.click(screen.getByRole('button', { name: 'Envoyer' }))

    expect(await screen.findByText(/La signature doit compter/)).toBeInTheDocument()
  })
})
