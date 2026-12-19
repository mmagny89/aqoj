import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import AdminAssociationPage from './AdminAssociationPage'
import { addAssociationGame, getAssociationGames, importBgg, removeAssociationGame, searchGames } from '../api'

vi.mock('../context/AuthContext', () => ({ useAuth: () => ({ user: { email: 'admin@example.test', isAdmin: true }, login: vi.fn() }) }))
vi.mock('../api', () => ({
  importBgg: vi.fn(), getMe: vi.fn(), analyzeMyLudo: vi.fn(), importMyLudo: vi.fn(), searchGames: vi.fn(),
  getAssociationGames: vi.fn(), removeAssociationGame: vi.fn(), addAssociationGame: vi.fn(),
}))

const jeux = { count: 2, games: [{ id: 1, name: 'Azul', yearPublished: 2017, isExpansion: false }, { id: 2, name: 'Dixit', yearPublished: 2008, isExpansion: false }] }
const renderPage = () => render(<MemoryRouter><AdminAssociationPage /></MemoryRouter>)

describe('AdminAssociationPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    getAssociationGames.mockResolvedValue(jeux)
  })

  it('importe depuis le compte BGG de l’association, pseudo vide au départ', async () => {
    importBgg.mockResolvedValue({ message: 'ok', total: 3, imported: 1, skipped: 2, enriched: 0, target: 'association' })
    renderPage()

    expect(await screen.findByRole('heading', { name: 'Ludothèque de l’association (2 jeux)' })).toBeInTheDocument()
    expect(screen.getByLabelText('Pseudo BoardGameGeek de l’association')).toHaveValue('')

    await userEvent.type(screen.getByLabelText('Pseudo BoardGameGeek de l’association'), 'EnvieDeJouer')
    await userEvent.click(screen.getByRole('button', { name: 'Importer dans la ludothèque de l’association' }))

    expect(importBgg).toHaveBeenCalledWith('EnvieDeJouer', 'association')
    expect(await screen.findByRole('heading', { name: 'Import terminé' })).toBeInTheDocument()
    expect(getAssociationGames).toHaveBeenCalledTimes(2)
  })

  it('ajoute un jeu à la main puis relit la liste', async () => {
    searchGames.mockResolvedValue([{ id: 3, name: 'Catan', yearPublished: 1995 }])
    addAssociationGame.mockResolvedValue({ added: true })
    renderPage()
    await screen.findByRole('heading', { name: /Ludothèque de l’association \(2/ })

    await userEvent.type(screen.getByLabelText('Ajouter un jeu à la main'), 'Catan')
    await userEvent.click(await screen.findByRole('button', { name: /Catan/ }))

    expect(addAssociationGame).toHaveBeenCalledWith(3)
    await vi.waitFor(() => expect(getAssociationGames).toHaveBeenCalledTimes(2))
  })

  it('retire un jeu de la ludothèque de l’association', async () => {
    removeAssociationGame.mockResolvedValue({ removed: 1 })
    renderPage()

    await userEvent.click(await screen.findByText('Voir les jeux'))
    await userEvent.click(screen.getByRole('button', { name: 'Retirer Azul' }))

    expect(removeAssociationGame).toHaveBeenCalledWith(1)
    expect(await screen.findByRole('heading', { name: 'Ludothèque de l’association (1 jeu)' })).toBeInTheDocument()
    expect(screen.queryByText('Azul')).not.toBeInTheDocument()
  })
})
