import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import OwnedToggle from './OwnedToggle'
import GameCard from './GameCard'

vi.mock('../api', () => ({ addToLibrary: vi.fn(), removeFromLibrary: vi.fn() }))
import { addToLibrary, removeFromLibrary } from '../api'

const game = { id: 7, name: 'Azul', minPlayers: 2, maxPlayers: 4 }

describe('OwnedToggle', () => {
  beforeEach(() => vi.clearAllMocks())

  // F08-S11 : libellés, aria-pressed et mise à jour immédiate
  it('passe de « Je l’ai » à « Je ne l’ai plus » avec aria-pressed, et appelle l’API', async () => {
    addToLibrary.mockResolvedValue({ gameId: 7, owned: true })
    render(<OwnedToggle gameId={7} owned={false} />)

    const bouton = screen.getByRole('button', { name: 'Je l’ai' })
    expect(bouton).toHaveAttribute('aria-pressed', 'false')
    await userEvent.click(bouton)

    expect(addToLibrary).toHaveBeenCalledWith(7)
    expect(screen.getByRole('button', { name: 'Je ne l’ai plus' })).toHaveAttribute('aria-pressed', 'true')
  })

  // F08-S11 : échec réseau -> retour arrière et message
  it('revient en arrière et explique l’échec quand l’API répond une erreur', async () => {
    addToLibrary.mockRejectedValue(new Error('Trop de modifications de votre ludothèque en peu de temps.'))
    render(<OwnedToggle gameId={7} owned={false} />)

    await userEvent.click(screen.getByRole('button', { name: 'Je l’ai' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('Trop de modifications')
    expect(screen.getByRole('button', { name: 'Je l’ai' })).toHaveAttribute('aria-pressed', 'false')
  })

  // F08-S11 : le retrait d'un jeu importé le dit
  it('prévient qu’un jeu importé reviendra au réimport', async () => {
    removeFromLibrary.mockResolvedValue(null)
    render(<OwnedToggle gameId={7} owned origin="bgg" />)

    await userEvent.click(screen.getByRole('button', { name: 'Je ne l’ai plus' }))

    expect(await screen.findByRole('status')).toHaveTextContent('Ce jeu reviendra si vous réimportez votre collection BGG (ou votre export MyLudo).')
    expect(screen.getByRole('button', { name: 'Je l’ai' })).toHaveAttribute('aria-pressed', 'false')
  })

  it('ne dit rien du réimport pour un jeu qu’on vient d’ajouter à la main', async () => {
    addToLibrary.mockResolvedValue({})
    removeFromLibrary.mockResolvedValue(null)
    render(<OwnedToggle gameId={7} owned={false} />)

    await userEvent.click(screen.getByRole('button', { name: 'Je l’ai' }))
    await userEvent.click(await screen.findByRole('button', { name: 'Je ne l’ai plus' }))

    expect(await screen.findByRole('button', { name: 'Je l’ai' })).toBeInTheDocument()
    expect(screen.getByRole('status')).toBeEmptyDOMElement()
  })
})

describe('GameCard et OwnedToggle', () => {
  // F08-S11 : bouton sur la carte, badge synchronisé ; absent pour un visiteur (owned inconnu)
  it('affiche le bouton sur la carte d’un membre et met le badge à jour', async () => {
    addToLibrary.mockResolvedValue({})
    render(<MemoryRouter><GameCard game={game} owned={false} /></MemoryRouter>)

    expect(screen.queryByText('✓ Possédé')).not.toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Je l’ai' }))

    expect(await screen.findByText('✓ Possédé')).toBeInTheDocument()
  })

  it('n’affiche aucun bouton quand la possession est inconnue', () => {
    render(<MemoryRouter><GameCard game={game} /></MemoryRouter>)

    expect(screen.queryByRole('button', { name: /Je l’ai|Je ne l’ai plus/ })).not.toBeInTheDocument()
  })
})
