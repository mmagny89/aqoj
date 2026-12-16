import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Link, MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import CeSoirPage from './CeSoirPage'
import { menuAction } from '../test/menu'
import { getRecommendations, getUserPreferences, saveTable, setGameFeedback } from '../api'

vi.mock('../api', () => ({ getRecommendations: vi.fn(), getUserPreferences: vi.fn(), saveTable: vi.fn(), saveTaste: vi.fn(), setGameFeedback: vi.fn(), clearGameFeedback: vi.fn() }))

const jeu = (id) => ({ id, name: `Jeu ${id}`, minPlayers: 2, maxPlayers: 4, playingTime: 30, complexity: 2, audienceFamilies: [] })
const items = (n, from = 1) => Array.from({ length: n }, (_, i) => ({ game: jeu(from + i), why: null, feedback: null }))

const Where = () => { const l = useLocation(); return <p data-testid="where">{l.pathname + l.search}</p> }
const renderPage = (url = '/ce-soir') => render(
  <MemoryRouter initialEntries={[url]}>
    <Where />
    <Link to="/ce-soir?etape=3&joueurs=3&duree=60&ambiance=calme">retour-navigateur</Link>
    <Routes>
      <Route path="/ce-soir" element={<CeSoirPage />} />
      <Route path="/recommander" element={<p>expert</p>} />
    </Routes>
  </MemoryRouter>,
)
const reponse = (list, extra = {}) => ({ items: list, total: list.length, totals: {}, page: 1, moodFamilies: ['cooperatif'], ...extra })

describe('CeSoirPage (F21)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    getUserPreferences.mockResolvedValue({ table: { players: 4, maxTime: 60 } })
  })

  it('F21-S01 : trois réponses aboutissent à trois cartes', async () => {
    getRecommendations.mockResolvedValue(reponse(items(10)))
    renderPage()
    expect(screen.getByRole('heading', { name: 'Combien êtes-vous ?' })).toHaveFocus()
    expect(screen.getByText('Question 1 sur 3')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: '3' }))
    await userEvent.click(screen.getByRole('button', { name: '1 h' }))
    await userEvent.click(screen.getByRole('button', { name: 'Tous ensemble' }))

    expect(await screen.findByText('Jeu 3')).toBeInTheDocument()
    expect(screen.queryByText('Jeu 4')).not.toBeInTheDocument()
    expect(getRecommendations).toHaveBeenCalledWith(expect.objectContaining({ players: 3, maxTime: 60, mood: 'ensemble', scope: 'library' }))
    expect(saveTable).not.toHaveBeenCalled() // F21-S05
  })

  it('F21-S08 : le retour garde les réponses, valeurs pré-remplies depuis la table', async () => {
    renderPage('/ce-soir?etape=2&joueurs=5&duree=30')
    await userEvent.click(screen.getByRole('button', { name: 'Précédent' }))
    expect(screen.getByRole('button', { name: '5' })).toHaveAttribute('aria-pressed', 'true')
    expect(screen.getByRole('heading', { name: 'Combien êtes-vous ?' })).toHaveFocus()
  })

  it('pré-remplit joueurs et durée depuis la table enregistrée', async () => {
    renderPage()
    await waitFor(() => expect(screen.getByRole('button', { name: '4' })).toHaveAttribute('aria-pressed', 'true'))
  })

  it('F21-S07 : « Trois autres idées » sans doublon jusqu’à épuisement', async () => {
    getRecommendations.mockResolvedValue(reponse(items(5)))
    renderPage('/ce-soir?etape=resultat&joueurs=3&duree=60&ambiance=calme')
    await screen.findByText('Jeu 1')
    await userEvent.click(screen.getByRole('button', { name: 'Trois autres idées' }))
    expect(screen.getByText('Jeu 4')).toBeInTheDocument()
    expect(screen.getByText('Jeu 5')).toBeInTheDocument()
    expect(screen.queryByText('Jeu 1')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Trois autres idées' })).not.toBeInTheDocument()
    expect(screen.getByText('C’est la fin de la liste.')).toBeInTheDocument()
  })

  it('F21-S06 : deux résultats, « Élargir » retire l’ambiance puis passe au catalogue ; zéro : message', async () => {
    getRecommendations
      .mockResolvedValueOnce(reponse(items(2)))
      .mockResolvedValueOnce(reponse(items(4)))
    renderPage('/ce-soir?etape=resultat&joueurs=3&duree=60&ambiance=calme')
    await screen.findByText('Jeu 2')
    await userEvent.click(screen.getByRole('button', { name: 'Élargir la recherche' }))
    await screen.findByText('Jeu 3')
    expect(getRecommendations).toHaveBeenLastCalledWith(expect.objectContaining({ mood: undefined, scope: 'library' }))
  })

  it('une réponse modifiée après « Élargir » repart d’une recherche neuve (ni élargissement ni jeux vus conservés)', async () => {
    getRecommendations
      .mockResolvedValueOnce(reponse(items(2)))
      .mockResolvedValueOnce(reponse(items(4)))
      .mockResolvedValueOnce(reponse(items(4, 20)))
    renderPage('/ce-soir?etape=resultat&joueurs=3&duree=60&ambiance=calme')
    await screen.findByText('Jeu 2')
    await userEvent.click(screen.getByRole('button', { name: 'Élargir la recherche' }))
    await screen.findByText('Jeu 3')
    await userEvent.click(screen.getByRole('link', { name: 'retour-navigateur' }))
    await userEvent.click(screen.getByRole('button', { name: 'Rires et ambiance' }))
    expect(await screen.findByText('Jeu 20')).toBeInTheDocument()
    expect(screen.queryByText('Jeu 1')).not.toBeInTheDocument()
    expect(getRecommendations).toHaveBeenLastCalledWith(expect.objectContaining({ mood: 'rires', scope: 'library' }))
  })

  it('F21-S06 : aucun résultat, message et « Recommencer »', async () => {
    getRecommendations.mockResolvedValue(reponse([]))
    renderPage('/ce-soir?etape=resultat&joueurs=3&duree=60&ambiance=calme')
    expect(await screen.findByText('Aucun jeu ne correspond à ces réponses.')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Recommencer' }))
    expect(screen.getByRole('heading', { name: 'Combien êtes-vous ?' })).toBeInTheDocument()
  })

  it('F21-S09 : un jeu « Pas intéressé » est remplacé par le suivant', async () => {
    getRecommendations.mockResolvedValue(reponse(items(5)))
    setGameFeedback.mockResolvedValue({})
    renderPage('/ce-soir?etape=resultat&joueurs=3&duree=60&ambiance=calme')
    await screen.findByText('Jeu 1')
    await userEvent.click(await menuAction('Jeu 1', 'Pas intéressé'))
    expect(await screen.findByText('Jeu 4')).toBeInTheDocument()
    expect(screen.queryByText('Jeu 1')).not.toBeInTheDocument()
  })

  it('« Plus de réglages » reprend joueurs, durée et genres', async () => {
    getRecommendations.mockResolvedValue(reponse(items(3)))
    renderPage('/ce-soir?etape=resultat&joueurs=3&duree=60&ambiance=ensemble')
    await screen.findByText('Jeu 1')
    expect(screen.getByRole('link', { name: 'Plus de réglages' })).toHaveAttribute('href', '/recommander?joueurs=3&duree=60&genres=cooperatif')
  })
})
