import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import RuleVideo from './RuleVideo'

const video = { youtubeId: 'abc123XYZ_-', title: 'Ludochrono - Azul' }

describe('RuleVideo', () => {
  // F17-S01
  it('affiche le bouton quand le jeu a une vidéo', () => {
    render(<RuleVideo video={video} />)
    expect(screen.getByRole('button', { name: /Voir la règle en vidéo/ })).toBeInTheDocument()
  })

  // F17-S02 : avant le clic, ni cadre, ni image, ni requête réseau
  it('n’insère ni iframe, ni image, et n’émet aucune requête avant le clic', () => {
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const { container } = render(<RuleVideo video={video} />)
    expect(container.querySelector('iframe')).toBeNull()
    expect(container.querySelector('img')).toBeNull()
    expect(container.innerHTML).not.toMatch(/youtube|ytimg/i)
    expect(fetchSpy).not.toHaveBeenCalled()
    fetchSpy.mockRestore()
  })

  // F17-S03 : au clic, iframe nocookie avec titre
  it('insère au clic le cadre youtube-nocookie avec son titre', async () => {
    const { container } = render(<RuleVideo video={video} />)
    await userEvent.click(screen.getByRole('button', { name: /Voir la règle en vidéo/ }))

    const frame = container.querySelector('iframe')
    expect(frame).toHaveAttribute('title', 'Ludochrono - Azul')
    expect(frame.getAttribute('src')).toMatch(/^https:\/\/www\.youtube-nocookie\.com\/embed\/abc123XYZ_-/)
    expect(container.querySelector('img')).toBeNull()
  })

  // F17-S10 : utilisable au clavier
  it('se lance au clavier (Entrée) depuis le bouton', async () => {
    const { container } = render(<RuleVideo video={video} />)
    await userEvent.tab()
    expect(screen.getByRole('button', { name: /Voir la règle en vidéo/ })).toHaveFocus()
    await userEvent.keyboard('{Enter}')
    expect(container.querySelector('iframe')).not.toBeNull()
  })

  // F17-S04
  it('n’affiche rien sans vidéo', () => {
    const { container, rerender } = render(<RuleVideo video={null} />)
    expect(container).toBeEmptyDOMElement()
    rerender(<RuleVideo video={undefined} />)
    expect(container).toBeEmptyDOMElement()
  })

  it('ouvre la vidéo dans une fenêtre, que Échap ferme en retirant le cadre', async () => {
    const { container } = render(<RuleVideo video={video} />)
    await userEvent.click(screen.getByRole('button', { name: /Voir la règle en vidéo/ }))

    expect(screen.getByRole('dialog', { name: 'La règle en vidéo' })).toContainElement(container.querySelector('iframe'))
    await userEvent.keyboard('{Escape}')
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(container.querySelector('iframe')).toBeNull()
  })
})
