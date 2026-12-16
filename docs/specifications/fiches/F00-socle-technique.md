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

## Complément — Scan du code-barres (2026-12-16)
Statut du complément : validé (2026-12-16) · Cahier : `cahier-scan-code-barres.md`.

| Besoin | Statut | Élément / écart |
|---|---|---|
| Lecture du code-barres | écart | `barcode-detector` 3.2.6 (ponyfill sur `zxing-wasm` 3.1.9, MIT), chargé à la demande, `.wasm` auto-hébergé (l'URL par défaut est jsDelivr : à remplacer). Écarté : `@zxing/library`, en maintenance seule. |
| CSP | écart | `script-src 'self' 'wasm-unsafe-eval'` (compile du WebAssembly, n'autorise pas `eval`) |
| Caméra | écart | `Permissions-Policy` : `camera=(self)`. Le Caddyfile de la bibliothèque garde `camera=()` : écart propre au projet, rien à absorber |
| HTTPS sur téléphone | écart | accès en HTTPS depuis le réseau local, certificat accepté par le téléphone ; méthode à fixer dans la fiche, sans toucher aux overrides de production |
| Migration, tests, CI, débit | fourni | SQL à la main, `make test-only` / `make merger`, `qualite.yml`, limiteurs Symfony |

### Critères d'acceptation
- [ ] Aucune requête vers un domaine tiers à l'ouverture du scanner
- [ ] Aucune violation CSP dans la console
- [ ] La caméra s'ouvre sur iPhone (Safari) et Android (Chrome) en HTTPS
