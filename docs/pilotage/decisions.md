# Décisions

- **2026-12-15** — Seuils (Familial 1–2,5 ; Stratégie ≥ 3 ; Rapide ≤ 30 min), 3 familles au plus par jeu, semi-coopératif non compté Coopératif, univers « Crime et espionnage », Sports masqué, règles des familles en code et correspondances en admin : validés.
- **2026-12-15** — Goûts déjà déclarés : remis à zéro (pas de production).
- **2026-12-15** — Modèle Engelstein supprimé, remplacé par 13 verbes d'action classés depuis la donnée BGG brute (F04). Raison : fourre-tout (`resolution`, `uncertainty`, `scoring`), quatre familles hors modèle, vocabulaire de concepteur.
- **2026-12-15** — Rattachement des mécaniques aux 13 verbes (§4 de la table) validé ; fiches F00 à F06 validées.
- **2026-12-15** — Fiche d'un jeu : `isSolo` et `isCampaign` s'affichent en étiquettes « Jouable en solo » et « Campagne » (rangée Format), seule exception à « familles et univers seulement » ; `mechanicsByFamily` et `primaryFamilies` retirés de l'API. Le filtre par univers d'Explorer passe par `categories[]` côté serveur.
- **2026-12-15** — Recalage des poids de la similarité reporté : les poids actuels (verbes 30, catégories 20, mécaniques 15, complexité 15, joueurs 10, durée 10) restent en service ; l'outil `app:similarity:compare` est prêt pour plus tard.
- **2026-12-15** — Ludothèque sans BGG ni MyLudo (cahier `cahier-ludotheque-manuelle.md` validé) : un retrait « Je ne l'ai plus » supprime la ligne même d'origine importée (un réimport la remet, l'interface le dit) ; grille « Lesquels as-tu ? » classée d'abord par ludothèque de l'asso puis par nombre de membres, comptage anonyme, seuil de 3 membres ; plafond de 120 écritures par heure et par membre ; les imports sont additifs (constaté) et seul `clearLibrary` supprimait les saisies, corrigé par l'origine (F07).
