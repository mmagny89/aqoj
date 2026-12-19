import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import InfoTip from './InfoTip'

describe('InfoTip', () => {
  it('s’ouvre au survol, au clavier et au clic, se ferme avec Échap', async () => {
    render(<InfoTip label="À propos">Explication</InfoTip>)
    const bouton = screen.getByRole('button', { name: 'À propos' })
    expect(screen.queryByRole('tooltip')).toBeNull()

    await userEvent.hover(bouton)
    expect(screen.getByRole('tooltip')).toHaveTextContent('Explication')
    await userEvent.unhover(bouton)
    expect(screen.queryByRole('tooltip')).toBeNull()

    await userEvent.tab()
    expect(screen.getByRole('tooltip')).toBeInTheDocument()
    await userEvent.keyboard('{Escape}')
    expect(screen.queryByRole('tooltip')).toBeNull()

    await userEvent.click(bouton)
    await userEvent.unhover(bouton)
    expect(screen.getByRole('tooltip')).toBeInTheDocument()
    expect(bouton).toHaveAttribute('aria-expanded', 'true')
    await userEvent.click(document.body)
    expect(screen.queryByRole('tooltip')).toBeNull()
  })
})
