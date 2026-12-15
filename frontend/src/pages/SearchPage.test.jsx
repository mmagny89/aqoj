import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import SearchPage from './SearchPage'

vi.mock('../api', () => ({ searchGames: vi.fn(), getThemeMappings: vi.fn() }))
import { getThemeMappings, searchGames } from '../api'

const catan = { id: 616, name: 'Catan', minPlayers: 3, maxPlayers: 4, playingTime: 90, complexity: 2.3, ratingBgg: 7.1, owned: true }
const extension = { id: 700, name: 'Catan : Marins', isExpansion: true, minPlayers: 3, maxPlayers: 4, playingTime: 90, complexity: 2.3 }

describe('SearchPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    searchGames.mockResolvedValue([catan, extension])
    getThemeMappings.mockResolvedValue([{ key: 'ville', label: 'Ville et commerce', emoji: '🏙️', bggCategories: ['Economic'] }])
  })

  it('cherche par nom et sépare jeux de base et extensions', async () => {
    render(<MemoryRouter initialEntries={['/rechercher?q=catan']}><SearchPage /></MemoryRouter>)

    expect(await screen.findByRole('link', { name: 'Catan' })).toHaveAttribute('href', '/games/616')
    expect(screen.queryByRole('link', { name: 'Catan : Marins' })).not.toBeInTheDocument()

    await userEvent.click(screen.getByRole('tab', { name: /Extensions/ }))

    expect(screen.getByRole('link', { name: 'Catan : Marins' })).toBeInTheDocument()
  })

  // F03-S02 : filtres avancés repliés au chargement, dépliés au clavier
  it('range les verbes derrière « Filtres avancés », repliés par défaut', async () => {
    render(<MemoryRouter><SearchPage /></MemoryRouter>)

    const avances = screen.getByRole('button', { name: /Filtres avancés/ })
    expect(avances).toHaveAttribute('aria-expanded', 'false')
    expect(screen.queryByRole('button', { name: 'Placer ses ouvriers' })).not.toBeInTheDocument()
    avances.focus()
    await userEvent.keyboard('{Enter}')
    expect(avances).toHaveAttribute('aria-expanded', 'true')
    expect(screen.getByRole('heading', { name: 'Explorer le catalogue' })).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Placer ses ouvriers' }))
    expect(avances).toHaveTextContent('(1)')
    await waitFor(() => expect(searchGames).toHaveBeenCalledWith({ q: undefined, verbs: ['ouvriers'] }))
  })

  it('propose les univers, plus de thèmes ni de types de jeu par catégorie BGG', async () => {
    searchGames.mockResolvedValue([{ ...catan, categories: ['Economic'] }, { ...extension, id: 701, name: 'Autre', isExpansion: false, categories: ['Fantasy'] }])
    render(<MemoryRouter><SearchPage /></MemoryRouter>)

    const univers = await screen.findByRole('button', { name: /Ville et commerce/ })
    expect(screen.queryByText(/Wargame|Party game|Guerre de Corée/)).not.toBeInTheDocument()
    await userEvent.click(univers)

    expect(await screen.findByRole('link', { name: 'Catan' })).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Autre' })).not.toBeInTheDocument()
  })
})
