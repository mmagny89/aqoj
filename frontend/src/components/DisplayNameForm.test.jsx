import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import DisplayNameForm from './DisplayNameForm'
import { putDisplayName } from '../api'

const updateUser = vi.fn()
vi.mock('../context/AuthContext', () => ({ useAuth: () => ({ user: { displayName: 'Rox' }, updateUser }) }))
vi.mock('../api', () => ({ putDisplayName: vi.fn() }))

describe('DisplayNameForm', () => {
  beforeEach(() => vi.clearAllMocks())

  it('part du nom du compte, l’enregistre et met la session à jour', async () => {
    putDisplayName.mockResolvedValue({ displayName: 'Roxane' })
    render(<DisplayNameForm />)
    const champ = screen.getByLabelText(/Nom affiché/)
    expect(champ).toHaveValue('Rox')

    await userEvent.clear(champ)
    await userEvent.type(champ, '  Roxane ')
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))

    expect(putDisplayName).toHaveBeenCalledWith('Roxane')
    expect(updateUser).toHaveBeenCalledWith({ displayName: 'Roxane' })
    expect(await screen.findByText('Nom enregistré.')).toBeInTheDocument()
  })

  it('affiche le refus du serveur', async () => {
    putDisplayName.mockRejectedValue(new Error('Le nom affiché doit compter de 2 à 30 caractères'))
    render(<DisplayNameForm />)
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('2 à 30')
  })
})
