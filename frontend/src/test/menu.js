import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

/* Ouvre le menu « ⋯ » d'une carte de jeu (`GameActions`), puis rend le bouton d'action demandé. */
export async function menuAction(gameName, label) {
  await userEvent.click(screen.getByRole('button', { name: `Plus d’actions : ${gameName}` }))
  return screen.getByRole('button', { name: `${label} : ${gameName}` })
}
