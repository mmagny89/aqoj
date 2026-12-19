import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import GlobalSearch from './GlobalSearch'
import { searchGames } from '../api'

vi.mock('../api', () => ({ searchGames: vi.fn() }))

function Where() {
  const l = useLocation()
  return <p>route : {l.pathname}{l.search}</p>
}
const renderSearch = () => render(
  <MemoryRouter initialEntries={['/']}>
    <GlobalSearch />
    <Routes><Route path="*" element={<Where />} /></Routes>
  </MemoryRouter>,
)

describe('GlobalSearch', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    searchGames.mockResolvedValue([
      { id: 7, name: 'Azul', yearPublished: 2017 },
      { id: 8, name: 'Azul : Vitraux de Sintra', yearPublished: 2018 },
    ])
  })

  it('suggère des jeux locaux dès deux lettres, sans appeler BGG', async () => {
    renderSearch()
    await userEvent.type(screen.getByRole('combobox', { name: 'Chercher un jeu' }), 'azu')

    expect(await screen.findByRole('option', { name: /Azul\s*2017/ })).toBeInTheDocument()
    expect(searchGames).toHaveBeenCalledWith({ q: 'azu', local: true, limit: 6 })
  })

  it('ne cherche rien sous deux lettres', async () => {
    renderSearch()
    await userEvent.type(screen.getByRole('combobox'), 'a')
    expect(searchGames).not.toHaveBeenCalled()
    expect(screen.queryByRole('option')).toBeNull()
  })

  it('flèches puis Entrée ouvrent la fiche du jeu choisi', async () => {
    renderSearch()
    await userEvent.type(screen.getByRole('combobox'), 'azu')
    await screen.findAllByRole('option')
    await userEvent.keyboard('{ArrowDown}{ArrowDown}{Enter}')

    expect(screen.getByText('route : /games/8')).toBeInTheDocument()
  })

  it('Entrée sans choix lance la recherche complète, Échap referme la liste', async () => {
    renderSearch()
    const champ = screen.getByRole('combobox')
    await userEvent.type(champ, 'azu')
    await screen.findAllByRole('option')
    await userEvent.keyboard('{Escape}')
    expect(screen.queryByRole('option')).toBeNull()

    await userEvent.type(champ, '{Enter}')
    expect(screen.getByText('route : /rechercher?q=azu')).toBeInTheDocument()
  })
})
