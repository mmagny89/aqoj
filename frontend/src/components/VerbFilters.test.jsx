import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'
import VerbFilters from './VerbFilters'

function Harness({ onChange }) {
  const [selected, setSelected] = useState([])
  const toggle = (key) => setSelected(prev => {
    const next = prev.includes(key) ? prev.filter(k => k !== key) : [...prev, key]
    onChange?.(next)
    return next
  })
  return <VerbFilters selected={selected} onToggle={toggle} />
}

describe('VerbFilters', () => {
  // F03-S02 : repliés au chargement, dépliés par le clavier
  it('est replié au chargement et se déplie au clavier (Entrée)', async () => {
    render(<Harness />)
    const bouton = screen.getByRole('button', { name: /Filtres avancés/ })

    expect(bouton).toHaveAttribute('aria-expanded', 'false')
    expect(screen.queryByRole('button', { name: 'Placer ses ouvriers' })).not.toBeInTheDocument()

    await userEvent.tab()
    expect(bouton).toHaveFocus()
    await userEvent.keyboard('{Enter}')

    expect(bouton).toHaveAttribute('aria-expanded', 'true')
    expect(screen.getAllByRole('button', { pressed: false })).toHaveLength(13)
  })

  // F03-S04 : double clic sur un filtre = état cohérent (retour à l'état initial, compteur à jour)
  it('revient à l’état initial après un double clic sur un verbe', async () => {
    const onChange = vi.fn()
    render(<Harness onChange={onChange} />)
    await userEvent.click(screen.getByRole('button', { name: /Filtres avancés/ }))
    const verbe = screen.getByRole('button', { name: 'Poser des tuiles' })

    await userEvent.dblClick(verbe)

    expect(verbe).toHaveAttribute('aria-pressed', 'false')
    expect(screen.getByRole('button', { name: /Filtres avancés/ })).not.toHaveTextContent('(')
    expect(onChange).toHaveBeenLastCalledWith([])
  })

  it('compte les verbes retenus dans le bouton, même replié', async () => {
    render(<Harness />)
    const bouton = screen.getByRole('button', { name: /Filtres avancés/ })
    await userEvent.click(bouton)
    await userEvent.click(screen.getByRole('button', { name: 'Bluffer et déduire' }))
    await userEvent.click(bouton)

    expect(bouton).toHaveAttribute('aria-expanded', 'false')
    expect(bouton).toHaveTextContent('(1)')
  })
})
