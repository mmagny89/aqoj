import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import GuestsPanel, { guestsBody, useGuests } from './GuestsPanel'
import { getGroupMembers, getReferenceGames } from '../api'

vi.mock('../api', () => ({
  getReferenceGames: vi.fn(),
  getGroupMembers: vi.fn(),
  setGameFeedback: vi.fn(() => Promise.resolve()),
  clearGameFeedback: vi.fn(() => Promise.resolve()),
}))

const references = Array.from({ length: 7 }, (_, i) => ({ id: i + 1, name: `Repère ${i + 1}`, image: null, families: i === 0 ? ['cooperatif', 'enquete'] : [] }))
function Harness() {
  const state = useGuests()
  return (
    <>
      <GuestsPanel state={state} />
      <output aria-label="corps">{JSON.stringify(guestsBody(state.guests))}</output>
    </>
  )
}
const body = () => JSON.parse(screen.getByLabelText('corps').textContent)

const renderPage = async () => {
  render(<Harness />)
  await screen.findByRole('button', { name: /Par des jeux/ })
}

// Les jeux de l'invité se choisissent dans une fenêtre : on l'ouvre, on touche des illustrations, on la ferme.
const chooseGames = async (user, ...ids) => {
  await user.click(screen.getByRole('button', { name: /Par des jeux/ }))
  for (const id of ids) await user.click(screen.getByRole('button', { name: `Aimé — Repère ${id}` }))
  await user.click(screen.getByRole('button', { name: 'Terminer' }))
}

describe('GuestsPanel (F24-S12)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    getReferenceGames.mockResolvedValue(references)
    getGroupMembers.mockResolvedValue({ items: [] })
  })

  it('ajoute et retire des invités, huit au plus', async () => {
    const user = userEvent.setup()
    await renderPage()

    for (let i = 0; i < 7; i++) await user.click(screen.getByRole('button', { name: /Ajouter un invité/ }))
    expect(screen.getByRole('button', { name: /Ajouter un invité/ })).toBeDisabled()
    expect(screen.getByRole('button', { name: /^Invité 8/ })).toHaveFocus()

    await user.click(screen.getByRole('button', { name: 'Retirer l’invité 8' }))
    expect(screen.queryByRole('button', { name: /^Invité 8/ })).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: /^Invité 7/ })).toHaveFocus()
  })

  it('limite à six jeux par invité, au clavier', async () => {
    const user = userEvent.setup()
    await renderPage()
    await user.click(screen.getByRole('button', { name: /Par des jeux/ }))

    for (let i = 1; i <= 6; i++) {
      screen.getByRole('button', { name: `Aimé — Repère ${i}` }).focus()
      await user.keyboard('{Enter}')
    }
    expect(screen.getByRole('button', { name: 'Aimé — Repère 7' })).toBeDisabled()
    await user.click(screen.getByRole('button', { name: 'Terminer' }))
    expect(screen.getByRole('button', { name: /Invité 1.*6 jeux aimés/ })).toBeInTheDocument()
  })

  it('décrit chaque invité par des jeux ou par un membre, un invité sans choix reste « goûts inconnus »', async () => {
    const user = userEvent.setup()
    await renderPage()

    await chooseGames(user, 1)
    await user.click(screen.getByRole('button', { name: /Ajouter un invité/ }))
    expect(screen.getByRole('button', { name: /Invité 2.*Goûts inconnus/ })).toBeInTheDocument()
    await chooseGames(user, 2)

    expect(body()).toEqual([{ gameIds: [1] }, { gameIds: [2] }])
  })

  it('choisit un membre de la plateforme comme invité, sans ses jeux', async () => {
    getGroupMembers.mockResolvedValue({ items: [{ id: 42, name: 'Camille' }, { id: 43, name: 'Noé' }] })
    const user = userEvent.setup()
    await renderPage()

    await user.click(await screen.findByRole('button', { name: 'Camille' }))
    expect(screen.getByRole('button', { name: /Camille.*Membre/ })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Aimé — Repère 1' })).not.toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /Ajouter un invité/ }))
    const liste = await screen.findByRole('list', { name: 'Membres' })
    expect(within(liste).getByRole('button', { name: /Camille/ })).toBeDisabled()
    await user.click(within(liste).getByRole('button', { name: /Noé/ }))

    expect(body()).toEqual([{ memberId: 42 }, { memberId: 43 }])
  })

  it('explique comment être proposable quand personne ne l’est encore', async () => {
    await renderPage()
    expect(await screen.findByText(/Personne n’est encore proposable/)).toBeInTheDocument()
  })

  it('affiche la famille de chaque jeu repère', async () => {
    await renderPage()
    await userEvent.setup().click(screen.getByRole('button', { name: /Par des jeux/ }))
    const jeu = screen.getByRole('button', { name: 'Aimé — Repère 1' })
    expect(within(jeu).getByText('Coopératif')).toBeInTheDocument()
    expect(within(jeu).queryByText('Enquête')).not.toBeInTheDocument()
    expect(jeu).toHaveAccessibleDescription('Coopératif')
  })
})
