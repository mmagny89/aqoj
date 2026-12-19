import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import LibraryPage from './LibraryPage'
import { getLibrary, getThemeMappings, getUserPreferences, importBgg, removeFromLibrary } from '../api'

const auth = vi.hoisted(() => ({ value: { user: { id: 1 }, loading: false } }))
vi.mock('../context/AuthContext', () => ({ useAuth: () => auth.value }))
vi.mock('../api', () => ({ importBgg: vi.fn(), getLibrary: vi.fn(), getUserPreferences: vi.fn(), recomputeUserPreferences: vi.fn(), getThemeMappings: vi.fn(), addToLibrary: vi.fn(), removeFromLibrary: vi.fn() }))

describe('LibraryPage : vos styles de jeu', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    // jsdom n'a pas d'observateur d'intersection : la liste infinie n'est pas l'objet de ces tests.
    vi.stubGlobal('IntersectionObserver', class { observe() {} unobserve() {} disconnect() {} })
    getThemeMappings.mockResolvedValue([{ key: 'ville', label: 'Ville et commerce', emoji: '🏙️', bggCategories: ['Economic'] }])
    getLibrary.mockResolvedValue({ games: [], total: 0, hasMore: false, userRatings: {}, bggUsername: null })
  })

  const prefs = { rankedFamilies: ['ouvriers', 'cooperatif'], topCategories: ['Economic'], updatedAt: '2026-10-25T10:00:00+00:00' }

  it('dit combien de jeux ont servi au calcul quand une partie de la collection MyLudo n’est pas encore enrichie', async () => {
    getUserPreferences.mockResolvedValue({ ...prefs, coverage: { total: 40, analysed: 12 } })
    render(<MemoryRouter><LibraryPage /></MemoryRouter>)

    expect(await screen.findByRole('heading', { name: 'Vos styles de jeu' })).toBeInTheDocument()
    expect(screen.getByText(/BGG ou MyLudo/)).toBeInTheDocument()
    expect(screen.getByRole('note')).toHaveTextContent('12 jeux sur 40 analysés')
  })

  // F03 : ludothèque = familles grand public et univers, jamais un verbe d'action
  it('montre genres et univers favoris, sans verbe d’action', async () => {
    getUserPreferences.mockResolvedValue({ ...prefs, coverage: { total: 5, analysed: 5 } })
    render(<MemoryRouter><LibraryPage /></MemoryRouter>)

    expect(await screen.findByText('Coopératif')).toBeInTheDocument()
    expect(await screen.findByText('Ville et commerce')).toBeInTheDocument()
    expect(screen.queryByText(/ouvriers|Economic/i)).not.toBeInTheDocument()
  })

  it('ne dit rien quand toute la collection est analysée', async () => {
    getUserPreferences.mockResolvedValue({ ...prefs, coverage: { total: 5, analysed: 5 } })
    render(<MemoryRouter><LibraryPage /></MemoryRouter>)

    await screen.findByRole('heading', { name: 'Vos styles de jeu' })
    expect(screen.queryByRole('note')).not.toBeInTheDocument()
  })

  it('garde le bloc visible, avec son explication, quand rien n’est encore analysé', async () => {
    getUserPreferences.mockResolvedValue({ rankedFamilies: [], topCategories: [], coverage: { total: 8, analysed: 0 } })
    render(<MemoryRouter><LibraryPage /></MemoryRouter>)

    expect(await screen.findByRole('note')).toHaveTextContent('0 jeu sur 8 analysé')
  })

  it('invite à renseigner BGG, importer des parties MyLudo ou en saisir quand la ludothèque est vide', async () => {
    getUserPreferences.mockResolvedValue(null)
    render(<MemoryRouter><LibraryPage /></MemoryRouter>)

    expect(await screen.findByRole('heading', { name: 'Votre ludothèque est vide pour l’instant.' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Renseigner mon compte BGG' })).toHaveAttribute('href', '/compte#bgg')
    expect(screen.getByRole('link', { name: 'Importer mes parties MyLudo' })).toHaveAttribute('href', '/parties?import=myludo')
    expect(screen.getByRole('link', { name: 'Enregistrer des parties' })).toHaveAttribute('href', '/parties')
  })

  // Un jeu ajouté par « Je l'ai » n'est ni noté ni joué : il doit se voir dès l'ouverture, pas seulement dans « Pas encore joués ».
  it('s’ouvre sur tous les jeux, y compris ceux ajoutés à la main et jamais joués', async () => {
    getUserPreferences.mockResolvedValue(null)
    getLibrary.mockResolvedValue({ games: [{ id: 303, name: 'Azul', isExpansion: false }], total: 1, hasMore: false, userRatings: {}, bggUsername: null })
    render(<MemoryRouter><LibraryPage /></MemoryRouter>)

    expect(await screen.findByText('Azul')).toBeInTheDocument()
    expect(screen.getByRole('tab', { name: /Tous/, selected: true })).toBeInTheDocument()
    expect(getLibrary).toHaveBeenCalledWith(1, null, false)
    expect(getLibrary).not.toHaveBeenCalledWith(1, true, false)
  })

  it('retire un jeu de la liste quand on clique « Je ne l’ai plus » sur sa carte', async () => {
    getUserPreferences.mockResolvedValue(null)
    getLibrary.mockResolvedValue({ games: [{ id: 303, name: 'Azul', isExpansion: false }], total: 1, hasMore: false, userRatings: {}, bggUsername: null })
    removeFromLibrary.mockResolvedValue(undefined)
    render(<MemoryRouter><LibraryPage /></MemoryRouter>)

    await userEvent.click(await screen.findByRole('button', { name: 'Je ne l’ai plus' }))

    await waitFor(() => expect(screen.queryByText('Azul')).not.toBeInTheDocument())
    expect(removeFromLibrary).toHaveBeenCalledWith(303)
  })

  it('accorde « jeux » au pluriel, sans « jeus »', async () => {
    getUserPreferences.mockResolvedValue(null)
    getLibrary.mockResolvedValue({ games: [], total: 230, hasMore: false, userRatings: {}, bggUsername: null })
    render(<MemoryRouter><LibraryPage /></MemoryRouter>)

    expect(await screen.findByText('230 jeux et extensions')).toBeInTheDocument()
    expect(screen.queryByText(/jeus/)).not.toBeInTheDocument()
  })

  it('regroupe en icônes la synchro BGG, l’import MyLudo, le scanner et l’ajout', async () => {
    auth.value = { user: { id: 1, bggUsername: 'Perso' }, loading: false }
    getUserPreferences.mockResolvedValue(null)
    importBgg.mockResolvedValue({ imported: 2, skipped: 5 })
    render(<MemoryRouter><LibraryPage /></MemoryRouter>)

    const actions = await screen.findByRole('toolbar', { name: 'Actions sur la ludothèque' })
    expect(screen.getByRole('link', { name: 'Scanner une boîte' })).toHaveAttribute('href', '/scanner')
    expect(screen.getByRole('link', { name: 'Ajouter des jeux' })).toHaveAttribute('href', '/ludotheque/construire')

    await userEvent.click(screen.getByRole('button', { name: 'Synchroniser avec BGG' }))
    expect(importBgg).toHaveBeenCalledWith('Perso', 'me')
    expect(await screen.findByText(/Collection BGG synchronisée : 2 nouveaux jeux, 5 déjà présents/)).toBeInTheDocument()
    await waitFor(() => expect(getLibrary.mock.calls.length).toBeGreaterThan(1))

    const importer = screen.getByRole('button', { name: 'Importer depuis MyLudo' })
    expect(importer).toHaveAttribute('aria-expanded', 'false')
    await userEvent.click(importer)
    expect(importer).toHaveAttribute('aria-expanded', 'true')
    expect(screen.getByRole('heading', { name: 'Importer depuis MyLudo' })).toBeInTheDocument()
    expect(actions).toBeInTheDocument()
    auth.value = { user: { id: 1 }, loading: false }
  })

  it('renvoie vers le compte pour lier BGG quand aucun pseudo n’est renseigné', async () => {
    getUserPreferences.mockResolvedValue(null)
    render(<MemoryRouter><LibraryPage /></MemoryRouter>)

    expect(await screen.findByRole('link', { name: 'Lier mon compte BGG' })).toHaveAttribute('href', '/compte#bgg')
  })
})
