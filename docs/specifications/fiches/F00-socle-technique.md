# F00 — Socle technique

Statut : validée · Taille : S · Dépend de : —

Projet existant : le socle est en service en local (Symfony 8.2, PostgreSQL 18, FrankenPHP worker, React 19 + Vite + Tailwind v4). Ce chantier n'y touche pas.

## Passage sur la bibliothèque
| Besoin | Statut | Élément / écart |
|---|---|---|
| Stack, base, front | fourni | socle `setup-symfony.sh` déjà posé ; aucun changement |
| Migrations | fourni | SQL à la main, `IF NOT EXISTS` (`app/CLAUDE.md`) |
| Tests | fourni | `make test-only`, `make test-ui-cible`, `make merger` |
| CI | fourni | `qualite.yml` |
| Nouvelle dépendance | sans objet | aucune |

## Écarts
- Aucun pour ce chantier. Les écarts connus du projet (service `worker`, `libretranslate`) sont dans `README.docker.md`.

## Critères d'acceptation
- [ ] `make check` vert avant le lot 1 (état de départ propre)

## À trancher
- Rien.
