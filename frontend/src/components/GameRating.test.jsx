import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import GameRating from './GameRating'
import StarRating from './StarRating'

vi.mock('../api', () => ({ putGameRating: vi.fn(), deleteGameRating: vi.fn() }))
import { deleteGameRating, putGameRating } from '../api'

const ouvrir = () => userEvent.click(screen.getByRole('button', { name: /^(Noter ce jeu|Ma note : .* Modifier)$/ }))
const etoile = (n) => screen.getByRole('radio', { name: `${n} sur 10` })

describe('GameRating', () => {
  beforeEach(() => vi.clearAllMocks())

  // F30-S03 : un, deux, trois touchers sur la 7e étoile (état tenu par le parent, comme dans la fiche)
  it('F30-S03 : un toucher pose 7, un deuxième 6,5, un troisième revient à 7', async () => {
    putGameRating.mockImplementation(async (_id, rating) => ({ rating, source: 'member' }))
    render(<GameRating gameId={3} />)
    await ouvrir()
    expect(screen.getByText('Pas encore noté')).toBeInTheDocument()

    await userEvent.click(etoile(7))
    expect(putGameRating).toHaveBeenLastCalledWith(3, 7)
    expect(await screen.findByText('Ma note : 7 sur 10')).toBeInTheDocument()
    await userEvent.click(etoile(7))
    expect(putGameRating).toHaveBeenLastCalledWith(3, 6.5)
    expect(await screen.findByText('Ma note : 6,5 sur 10')).toBeInTheDocument()
    await userEvent.click(etoile(7))
    expect(putGameRating).toHaveBeenLastCalledWith(3, 7)
    expect(await screen.findByText('Ma note : 7 sur 10')).toBeInTheDocument()
  })

  // F30-S03 : étoiles 1 et 10, pas de 0,5
  it('F30-S03 : étoiles 1 et 10, et la première n’a pas de demie', async () => {
    putGameRating.mockImplementation(async (_id, rating) => ({ rating, source: 'member' }))
    render(<GameRating gameId={3} />)
    await ouvrir()
    await userEvent.click(etoile(1))
    expect(await screen.findByText('Ma note : 1 sur 10')).toBeInTheDocument()
    await userEvent.click(etoile(1))
    expect(putGameRating).toHaveBeenCalledTimes(1)
    await userEvent.click(etoile(10))
    expect(putGameRating).toHaveBeenLastCalledWith(3, 10)
  })

  // F30-S03 : clavier
  it('F30-S03 : flèches ± 0,5, Début 1, Fin 10, jamais sous 1', async () => {
    const onChange = vi.fn()
    const { rerender } = render(<StarRating value={7} onChange={onChange} />)
    etoile(7).focus()
    await userEvent.keyboard('{ArrowRight}')
    expect(onChange).toHaveBeenLastCalledWith(7.5)
    await userEvent.keyboard('{ArrowLeft}')
    expect(onChange).toHaveBeenLastCalledWith(6.5)
    await userEvent.keyboard('{End}')
    expect(onChange).toHaveBeenLastCalledWith(10)
    await userEvent.keyboard('{Home}')
    expect(onChange).toHaveBeenLastCalledWith(1)
    rerender(<StarRating value={1} onChange={onChange} />)
    etoile(1).focus()
    await userEvent.keyboard('{ArrowLeft}')
    expect(onChange).toHaveBeenLastCalledWith(1)
  })

  it('F30-S03 : une seule étoile dans l’ordre de tabulation, la choisie', () => {
    render(<StarRating value={6.5} onChange={() => {}} />)
    const tabulables = screen.getAllByRole('radio').filter((r) => r.tabIndex === 0)
    expect(tabulables).toEqual([etoile(7)])
    expect(etoile(7)).toHaveAttribute('aria-checked', 'true')
  })

  // F30-S04
  it('F30-S04 : un échec rend l’ancienne valeur et le dit', async () => {
    putGameRating.mockRejectedValue(new TypeError('Failed to fetch'))
    render(<GameRating gameId={3} rating={7} source="member" />)
    await ouvrir()
    await userEvent.click(etoile(4))
    expect(await screen.findByRole('alert')).toHaveTextContent('n’a pas pu être enregistrée')
    expect(screen.getByText('Ma note : 7 sur 10')).toBeInTheDocument()
  })

  it('F30-S04 : le plafond atteint affiche le message du serveur', async () => {
    putGameRating.mockRejectedValue(Object.assign(new Error('Trop de notes enregistrées en peu de temps.'), { status: 429 }))
    render(<GameRating gameId={3} rating={7} source="member" />)
    await ouvrir()
    await userEvent.click(etoile(4))
    expect(await screen.findByRole('alert')).toHaveTextContent('Trop de notes enregistrées')
    expect(screen.getByText('Ma note : 7 sur 10')).toBeInTheDocument()
  })

  // F30-S06
  it('F30-S06 : une note importée est affichée avec son origine, sans bouton Supprimer', async () => {
    render(<GameRating gameId={3} rating={7.5} source="import" />)
    await ouvrir()
    expect(screen.getByText('Ma note : 7,5 sur 10')).toBeInTheDocument()
    expect(screen.getByText(/importée de votre ludothèque/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Supprimer ma note' })).not.toBeInTheDocument()
  })

  it('F30-S06 : remplacer la note importée la remplace à l’affichage', async () => {
    putGameRating.mockResolvedValue({ rating: 9, source: 'member' })
    render(<GameRating gameId={3} rating={7.5} source="import" />)
    await ouvrir()
    await userEvent.click(etoile(9))
    expect(await screen.findByText('Ma note : 9 sur 10')).toBeInTheDocument()
    expect(screen.queryByText(/importée de votre/)).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Supprimer ma note' })).toBeInTheDocument()
  })

  // F30-S08
  it('F30-S08 : supprimer la note saisie fait revenir la note importée', async () => {
    deleteGameRating.mockResolvedValue({ rating: 7.5, source: 'import' })
    render(<GameRating gameId={3} rating={4} source="member" />)
    await ouvrir()
    await userEvent.click(screen.getByRole('button', { name: 'Supprimer ma note' }))
    expect(deleteGameRating).toHaveBeenCalledWith(3)
    expect(await screen.findByText('Ma note : 7,5 sur 10')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Supprimer ma note' })).not.toBeInTheDocument()
  })

  it('F30-S08 : sans import, la suppression revient à « Pas encore noté »', async () => {
    deleteGameRating.mockResolvedValue({ rating: null, source: null })
    render(<GameRating gameId={3} rating={4} source="member" />)
    await ouvrir()
    await userEvent.click(screen.getByRole('button', { name: 'Supprimer ma note' }))
    expect(await screen.findByText('Pas encore noté')).toBeInTheDocument()
  })
})
