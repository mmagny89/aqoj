import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import GroupProfileForm from './GroupProfileForm'
import { getGroupProfile, putGroupProfile } from '../api'

vi.mock('../api', () => ({ getGroupProfile: vi.fn(), putGroupProfile: vi.fn() }))

describe('GroupProfileForm', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    getGroupProfile.mockResolvedValue({ displayName: 'Rox', refused: false })
  })

  it('s’enregistre en cochant la case, sans bouton', async () => {
    putGroupProfile.mockResolvedValue({ displayName: 'Rox', refused: true })
    render(<GroupProfileForm />)
    const case_ = await screen.findByRole('checkbox', { name: 'Ne pas me proposer comme invité' })
    expect(screen.queryByRole('button', { name: 'Enregistrer' })).toBeNull()

    await userEvent.click(case_)

    expect(putGroupProfile).toHaveBeenCalledWith({ refused: true })
    expect(await screen.findByText('Vous n’êtes plus proposé comme invité.')).toBeInTheDocument()
    expect(case_).toBeChecked()
  })

  it('revient en arrière si le serveur refuse', async () => {
    putGroupProfile.mockRejectedValue(new Error('Trop de demandes'))
    render(<GroupProfileForm />)
    const case_ = await screen.findByRole('checkbox')
    await userEvent.click(case_)

    expect(await screen.findByRole('alert')).toHaveTextContent('Trop de demandes')
    expect(case_).not.toBeChecked()
  })
})
