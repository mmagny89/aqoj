import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import LikedGamesQuestionnaire from './LikedGamesQuestionnaire'
import { addToLibrary, clearGameFeedback, getReferenceGames, removeFromLibrary, setGameFeedback } from '../api'

vi.mock('../api', () => ({
  getReferenceGames: vi.fn(),
  setGameFeedback: vi.fn(),
  clearGameFeedback: vi.fn(),
  addToLibrary: vi.fn(),
  removeFromLibrary: vi.fn(),
}))

const jeu = (id, extra = {}) => ({ id, name: `Jeu ${id}`, image: null, families: [], owned: false, liked: false, ...extra })
const ouvrir = () => render(<MemoryRouter><LikedGamesQuestionnaire /></MemoryRouter>)
const aime = (id) => screen.getByRole('button', { name: `Je l’ai aimé — Jeu ${id}` })

describe('LikedGamesQuestionnaire', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    getReferenceGames.mockResolvedValue(Array.from({ length: 12 }, (_, i) => jeu(i + 1)))
    setGameFeedback.mockResolvedValue({})
    clearGameFeedback.mockResolvedValue(null)
    addToLibrary.mockResolvedValue({ owned: true })
    removeFromLibrary.mockResolvedValue(null)
  })

  // F20-S01 (et critère « à 3 jeux aimés le message apparaît, à 2 non »)
  it('pose played_liked, compte les jeux aimés et annonce les recommandations à partir de 3', async () => {
    ouvrir()
    await screen.findByText('Jeu 1')

    await userEvent.click(aime(1))
    await userEvent.click(aime(2))
    expect(await screen.findByText('2 jeux aimés')).toBeInTheDocument()
    expect(screen.queryByText(/Vos recommandations sont prêtes/)).not.toBeInTheDocument()

    await userEvent.click(aime(3))
    expect(await screen.findByText(/Vos recommandations sont prêtes/)).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Voir mes recommandations' })).toHaveAttribute('href', '/')
    expect(setGameFeedback).toHaveBeenCalledWith(3, 'played_liked')
  })

  // F20-S02
  it('retire le verdict en décochant', async () => {
    getReferenceGames.mockResolvedValue([jeu(1, { liked: true })])
    ouvrir()
    await screen.findByText('1 jeu aimé')

    await userEvent.click(aime(1))

    expect(await screen.findByText('0 jeu aimé')).toBeInTheDocument()
    expect(clearGameFeedback).toHaveBeenCalledWith(1)
  })

  // F20-S04 : deux bascules indépendantes
  it('« Je l’ai » ne pose aucun verdict et « Je l’ai aimé » n’ajoute rien à la ludothèque', async () => {
    ouvrir()
    await screen.findByText('Jeu 1')

    await userEvent.click(screen.getByRole('button', { name: 'Je l’ai — Jeu 1' }))
    expect(addToLibrary).toHaveBeenCalledWith(1)
    expect(setGameFeedback).not.toHaveBeenCalled()

    await userEvent.click(aime(2))
    expect(setGameFeedback).toHaveBeenCalledWith(2, 'played_liked')
    expect(addToLibrary).toHaveBeenCalledTimes(1)
  })

  // F20-S06
  it('n’affiche aucune section quand la liste est vide', async () => {
    getReferenceGames.mockResolvedValue([])
    const { container } = ouvrir()
    await vi.waitFor(() => expect(getReferenceGames).toHaveBeenCalled())

    expect(container).toBeEmptyDOMElement()
  })

  // F20-S07 et S08 (message du plafond rendu tel que l'API le dit)
  it('remet la bascule en arrière et dit pourquoi quand l’API échoue', async () => {
    setGameFeedback.mockRejectedValue(new Error('Trop de modifications en peu de temps.'))
    ouvrir()
    await screen.findByText('Jeu 1')

    await userEvent.click(aime(1))

    expect(await screen.findByRole('alert')).toHaveTextContent('Trop de modifications')
    expect(aime(1)).toHaveAttribute('aria-pressed', 'false')
    expect(screen.getByText('0 jeu aimé')).toBeInTheDocument()
  })

  // F20-S09 (partie vérifiable en test : libellés et état exposés ; cibles et 390 px à la main)
  it('étiquette chaque bascule du nom du jeu et expose son état', async () => {
    getReferenceGames.mockResolvedValue([jeu(1, { liked: true })])
    ouvrir()

    expect(await screen.findByRole('button', { name: 'Je l’ai aimé — Jeu 1' })).toHaveAttribute('aria-pressed', 'true')
    expect(screen.getByRole('button', { name: 'Je l’ai — Jeu 1' })).toHaveAttribute('aria-pressed', 'false')
  })
})
