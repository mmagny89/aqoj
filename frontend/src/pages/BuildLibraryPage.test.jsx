import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import BuildLibraryPage from './BuildLibraryPage'
import { addToLibrary, getLibrarySuggestions, getReferenceGames, removeFromLibrary, searchGames } from '../api'

vi.mock('../api', () => ({
  getLibrarySuggestions: vi.fn(),
  searchGames: vi.fn(),
  addToLibrary: vi.fn(),
  removeFromLibrary: vi.fn(),
  getReferenceGames: vi.fn(),
  setGameFeedback: vi.fn(),
  clearGameFeedback: vi.fn(),
}))

const jeu = (id, extra = {}) => ({ id, name: `Jeu ${id}`, minPlayers: 2, maxPlayers: 4, owned: false, owners: null, inAssociation: false, ...extra })
const grille = (n, extra = {}) => ({ items: Array.from({ length: n }, (_, i) => jeu(i + 1)), page: 1, hasMore: false, ownedCount: 0, ...extra })

const ouvrir = () => render(<MemoryRouter><BuildLibraryPage /></MemoryRouter>)
const compteur = () => screen.getByText(/dans ma ludothèque$/)

describe('BuildLibraryPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    addToLibrary.mockResolvedValue({ owned: true })
    removeFromLibrary.mockResolvedValue(null)
    getLibrarySuggestions.mockResolvedValue(grille(6))
    getReferenceGames.mockResolvedValue([])
  })

  // F09-S10 : cinq jeux cochés de suite, sans rechargement, compteur à jour, cartes toujours là
  it('coche cinq jeux de suite sans recharger la grille et met le compteur à jour', async () => {
    ouvrir()
    await screen.findByText('Jeu 1')

    for (let i = 0; i < 5; i += 1) {
      await userEvent.click(screen.getAllByRole('button', { name: 'Je l’ai' })[0])
    }

    expect(await screen.findByText('5 jeux dans ma ludothèque')).toBeInTheDocument()
    expect(addToLibrary).toHaveBeenCalledTimes(5)
    expect(getLibrarySuggestions).toHaveBeenCalledTimes(1)
    expect(screen.getAllByRole('button', { name: 'Je ne l’ai plus' })).toHaveLength(5)
    expect(screen.getByText('Jeu 1')).toBeInTheDocument()
  })

  // F09-S09 : cocher, décocher, recocher le même jeu : le compteur reste exact
  it('garde un compteur exact quand le même jeu est coché, décoché puis recoché', async () => {
    ouvrir()
    await screen.findByText('Jeu 1')
    const carte = () => screen.getAllByRole('listitem')[0]

    await userEvent.click(within(carte()).getByRole('button', { name: 'Je l’ai' }))
    expect(await screen.findByText('1 jeu dans ma ludothèque')).toBeInTheDocument()
    await userEvent.click(within(carte()).getByRole('button', { name: 'Je ne l’ai plus' }))
    expect(await screen.findByText('0 jeu dans ma ludothèque')).toBeInTheDocument()
    await userEvent.click(within(carte()).getByRole('button', { name: 'Je l’ai' }))

    expect(await screen.findByText('1 jeu dans ma ludothèque')).toBeInTheDocument()
  })

  // F09-S12 : échec de l'API, la carte revient à l'état précédent avec un message, le compteur ne bouge pas
  it('remet la carte dans son état et explique l’échec quand l’API refuse', async () => {
    addToLibrary.mockRejectedValue(new Error('Trop de modifications de votre ludothèque en peu de temps.'))
    ouvrir()
    await screen.findByText('Jeu 1')

    await userEvent.click(screen.getAllByRole('button', { name: 'Je l’ai' })[0])

    expect(await screen.findByRole('alert')).toHaveTextContent('Trop de modifications')
    expect(screen.getAllByRole('button', { name: 'Je l’ai' })).toHaveLength(6)
    expect(compteur()).toHaveTextContent('0 jeu dans ma ludothèque')
  })

  // F09-S11 : recherche, trois ajouts, la saisie et la liste restent
  it('permet d’ajouter trois résultats de recherche sans perdre la saisie', async () => {
    searchGames.mockResolvedValue([jeu(11), jeu(12), jeu(13, { isExpansion: true })])
    ouvrir()
    await screen.findByText('Jeu 1')

    const champ = screen.getByRole('searchbox', { name: /Nom du jeu/ })
    await userEvent.type(champ, 'azul')
    const resultats = await screen.findByRole('list', { name: 'Résultats de la recherche' })
    expect(searchGames).toHaveBeenCalledWith({ q: 'azul' })

    for (let i = 0; i < 3; i += 1) {
      await userEvent.click(within(resultats).getAllByRole('button', { name: 'Je l’ai' })[0])
    }

    expect(await screen.findByText('3 jeux dans ma ludothèque')).toBeInTheDocument()
    expect(champ).toHaveValue('azul')
    expect(screen.getByRole('list', { name: 'Résultats de la recherche' })).toBeInTheDocument()
    expect(within(resultats).getAllByRole('button', { name: 'Je ne l’ai plus' })).toHaveLength(3)
  })

  // F09-S01 : la page suivante s'ajoute à la grille ; F09-S08 : plus de bouton quand hasMore est faux
  it('ajoute la page suivante sans retirer les cartes déjà cochées', async () => {
    getLibrarySuggestions
      .mockResolvedValueOnce(grille(2, { hasMore: true }))
      .mockResolvedValueOnce({ items: [jeu(3), jeu(4)], page: 2, hasMore: false, ownedCount: 0 })
    ouvrir()
    await screen.findByText('Jeu 1')
    await userEvent.click(screen.getAllByRole('button', { name: 'Je l’ai' })[0])

    await userEvent.click(screen.getByRole('button', { name: 'Voir plus de jeux' }))

    expect(await screen.findByText('Jeu 4')).toBeInTheDocument()
    expect(getLibrarySuggestions).toHaveBeenLastCalledWith(2)
    expect(screen.getAllByRole('button', { name: 'Je ne l’ai plus' })).toHaveLength(1)
    expect(screen.queryByRole('button', { name: 'Voir plus de jeux' })).not.toBeInTheDocument()
  })

  // F09-S03 : tout est déjà possédé
  it('affiche un message quand il n’y a plus rien à cocher', async () => {
    getLibrarySuggestions.mockResolvedValue({ items: [], page: 1, hasMore: false, ownedCount: 40 })
    ouvrir()

    expect(await screen.findByText(/Tous les jeux que nous connaissons sont déjà dans votre ludothèque/)).toBeInTheDocument()
    expect(compteur()).toHaveTextContent('40 jeux dans ma ludothèque')
  })

  it('accueille un membre sans aucun jeu par un texte, pas une page vide', async () => {
    ouvrir()

    expect(await screen.findByRole('heading', { name: 'Bienvenue dans votre ludothèque' })).toBeInTheDocument()
  })

  it('n’affiche aucun bouton de scan : l’emplacement est réservé', async () => {
    ouvrir()
    await screen.findByText('Jeu 1')

    expect(screen.queryByText(/code-barres|scanner/i)).not.toBeInTheDocument()
  })
})
