import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import Explainers from './Explainers'
import { putExplain, deleteExplain } from '../api'

vi.mock('../api', () => ({ putExplain: vi.fn(), deleteExplain: vi.fn() }))

const ouvrir = (ui) => render(<MemoryRouter>{ui}</MemoryRouter>)
const none = { names: [], others: 0 }
const caseLabel = /Je veux bien expliquer ce jeu/

describe('Explainers', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    putExplain.mockImplementation(async () => ({ gameId: 1, volunteer: true, displayName: 'Pat' }))
    deleteExplain.mockResolvedValue(null)
  })

  // F18-S10 : aucun volontaire, pas de bloc
  it('n’affiche rien sans volontaire pour un jeu non possédé', () => {
    const { container } = render(<MemoryRouter><Explainers gameId={1} owned={false} explainers={none} explain={null} /></MemoryRouter>)
    expect(container).toBeEmptyDOMElement()
  })

  // F18-S10 : 25 volontaires, l'API en rend 20 + « 5 »
  it('liste les noms puis « et N autres »', () => {
    const names = Array.from({ length: 20 }, (_, i) => `Membre ${String(i + 1).padStart(2, '0')}`)
    ouvrir(<Explainers gameId={1} owned={false} explainers={{ names, others: 5 }} explain={null} />)
    const items = screen.getAllByRole('listitem')
    expect(items[0]).toHaveTextContent('Membre 01')
    expect(items.at(-2)).toHaveTextContent('Membre 20')
    expect(items.at(-1)).toHaveTextContent('et 5 autres')
    expect(screen.queryByRole('checkbox')).toBeNull()
  })

  it('accorde « et 1 autre » au singulier', () => {
    ouvrir(<Explainers gameId={1} owned={false} explainers={{ names: ['Zoé'], others: 1 }} explain={null} />)
    expect(screen.getAllByRole('listitem').at(-1)).toHaveTextContent(/^et 1 autre$/)
  })

  // F18-S11 : case décochée par défaut, avec libellé, atteignable au clavier
  it('propose une case décochée avec son libellé pour un jeu possédé', async () => {
    ouvrir(<Explainers gameId={1} owned explainers={none} explain={{ volunteer: false, displayName: 'Pat' }} />)
    const box = screen.getByRole('checkbox', { name: caseLabel })
    expect(box).not.toBeChecked()
    await userEvent.tab()
    expect(box).toHaveFocus()
  })

  // F18-S01 : cocher enregistre aussitôt, sous le nom du compte
  it('cocher enregistre le volontariat sous le nom du compte', async () => {
    ouvrir(<Explainers gameId={7} owned explainers={none} explain={{ volunteer: false, displayName: 'Pat' }} />)
    expect(screen.getByText(/« Pat »/)).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Modifier mon nom' })).toHaveAttribute('href', '/compte#profil')

    await userEvent.click(screen.getByRole('checkbox', { name: caseLabel }))

    expect(putExplain).toHaveBeenCalledWith(7)
    expect(screen.getByRole('checkbox', { name: caseLabel })).toBeChecked()
  })

  // F18-S12 : refus de l'API affiché (ex. nom du compte absent)
  it('affiche le refus de l’API et ne coche pas', async () => {
    putExplain.mockRejectedValue(new Error('Renseignez d’abord votre nom affiché dans Mon compte.'))
    ouvrir(<Explainers gameId={1} owned explainers={none} explain={{ volunteer: false, displayName: null }} />)
    await userEvent.click(screen.getByRole('checkbox', { name: caseLabel }))

    expect(await screen.findByRole('alert')).toHaveTextContent('nom affiché dans Mon compte')
    expect(screen.getByRole('checkbox', { name: caseLabel })).not.toBeChecked()
  })

  // F18-S01 : décochée, le volontariat est retiré
  it('décocher retire le volontariat', async () => {
    ouvrir(<Explainers gameId={3} owned explainers={none} explain={{ volunteer: true, displayName: 'Alice' }} />)
    const box = screen.getByRole('checkbox', { name: caseLabel })
    expect(box).toBeChecked()

    await userEvent.click(box)

    expect(deleteExplain).toHaveBeenCalledWith(3)
    expect(box).not.toBeChecked()
  })

  // F18-S03 : jeu non possédé, pas de case
  it('n’offre pas la case pour un jeu non possédé', () => {
    ouvrir(<Explainers gameId={1} owned={false} explainers={{ names: ['Zoé'], others: 0 }} explain={null} />)
    expect(screen.queryByRole('checkbox')).toBeNull()
  })
})
