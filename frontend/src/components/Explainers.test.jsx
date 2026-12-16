import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import Explainers from './Explainers'
import { putExplain, deleteExplain } from '../api'

vi.mock('../api', () => ({ putExplain: vi.fn(), deleteExplain: vi.fn() }))

const none = { names: [], others: 0 }
const caseLabel = /Je veux bien expliquer ce jeu/

describe('Explainers', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    putExplain.mockImplementation(async (_id, displayName) => ({ gameId: 1, volunteer: true, displayName }))
    deleteExplain.mockResolvedValue(null)
  })

  // F18-S10 : aucun volontaire, pas de bloc
  it('n’affiche rien sans volontaire pour un jeu non possédé', () => {
    const { container } = render(<Explainers gameId={1} owned={false} explainers={none} explain={null} />)
    expect(container).toBeEmptyDOMElement()
  })

  // F18-S10 : 25 volontaires, l'API en rend 20 + « 5 »
  it('liste les noms puis « et N autres »', () => {
    const names = Array.from({ length: 20 }, (_, i) => `Membre ${String(i + 1).padStart(2, '0')}`)
    render(<Explainers gameId={1} owned={false} explainers={{ names, others: 5 }} explain={null} />)
    const items = screen.getAllByRole('listitem')
    expect(items[0]).toHaveTextContent('Membre 01')
    expect(items.at(-2)).toHaveTextContent('Membre 20')
    expect(items.at(-1)).toHaveTextContent('et 5 autres')
    expect(screen.queryByRole('checkbox')).toBeNull()
  })

  it('accorde « et 1 autre » au singulier', () => {
    render(<Explainers gameId={1} owned={false} explainers={{ names: ['Zoé'], others: 1 }} explain={null} />)
    expect(screen.getAllByRole('listitem').at(-1)).toHaveTextContent(/^et 1 autre$/)
  })

  // F18-S11 : case décochée par défaut, avec libellé, atteignable au clavier
  it('propose une case décochée avec son libellé pour un jeu possédé', async () => {
    render(<Explainers gameId={1} owned explainers={none} explain={{ volunteer: false, displayName: 'Pat' }} />)
    const box = screen.getByRole('checkbox', { name: caseLabel })
    expect(box).not.toBeChecked()
    expect(screen.queryByLabelText(/Nom affiché/)).toBeNull()
    await userEvent.tab()
    expect(box).toHaveFocus()
  })

  // F18-S01 / F18-S11 : cocher ouvre le nom pré-rempli, Entrée l'enregistre
  it('coche, pré-remplit le nom et l’enregistre au clavier', async () => {
    render(<Explainers gameId={7} owned explainers={none} explain={{ volunteer: false, displayName: 'Pat' }} />)
    await userEvent.click(screen.getByRole('checkbox', { name: caseLabel }))
    const field = screen.getByLabelText(/Nom affiché/)
    expect(field).toHaveValue('Pat')
    expect(putExplain).not.toHaveBeenCalled()

    await userEvent.clear(field)
    await userEvent.type(field, 'Patricia{Enter}')

    expect(putExplain).toHaveBeenCalledWith(7, 'Patricia')
    expect(await screen.findByText('Enregistré')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Modifier mon nom' })).toBeInTheDocument()
  })

  // F18-S12 : refus de l'API affiché, lié au champ
  it('affiche le refus de l’API et le relie au champ', async () => {
    putExplain.mockRejectedValue(new Error('Le nom affiché doit compter de 2 à 30 caractères.'))
    render(<Explainers gameId={1} owned explainers={none} explain={{ volunteer: false, displayName: '' }} />)
    await userEvent.click(screen.getByRole('checkbox', { name: caseLabel }))
    await userEvent.type(screen.getByLabelText(/Nom affiché/), 'A')
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))

    const alert = await screen.findByRole('alert')
    expect(alert).toHaveTextContent('2 à 30 caractères')
    expect(screen.getByLabelText(/Nom affiché/)).toHaveAttribute('aria-describedby', alert.id)
  })

  // F18-S01 : décochée, le volontariat est retiré
  it('décocher retire le volontariat', async () => {
    render(<Explainers gameId={3} owned explainers={none} explain={{ volunteer: true, displayName: 'Alice' }} />)
    const box = screen.getByRole('checkbox', { name: caseLabel })
    expect(box).toBeChecked()

    await userEvent.click(box)

    expect(deleteExplain).toHaveBeenCalledWith(3)
    expect(box).not.toBeChecked()
    expect(screen.queryByLabelText(/Nom affiché/)).toBeNull()
  })

  it('décocher sans avoir enregistré n’appelle pas l’API', async () => {
    render(<Explainers gameId={3} owned explainers={none} explain={{ volunteer: false, displayName: '' }} />)
    await userEvent.click(screen.getByRole('checkbox', { name: caseLabel }))
    await userEvent.click(screen.getByRole('checkbox', { name: caseLabel }))
    expect(deleteExplain).not.toHaveBeenCalled()
  })

  // F18-S03 : jeu non possédé, pas de case
  it('n’offre pas la case pour un jeu non possédé', () => {
    render(<Explainers gameId={1} owned={false} explainers={{ names: ['Zoé'], others: 0 }} explain={null} />)
    expect(screen.queryByRole('checkbox')).toBeNull()
  })
})
