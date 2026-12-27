# Audit de l'ancien support, et ce qu'il est devenu

L'ancien site était un blog avec forum (Symfony 5.4). Il ne s'installait plus et n'avait aucun lien avec les demandes des clients. Il a été réécrit. L'ancien code reste dans l'historique Git (commit `0f393fd`).

## Ce qui n'allait pas

| Gravité | Constat | Aujourd'hui |
|---|---|---|
| Grave | Publier un article ne vérifiait aucun rôle | Toute la console exige un compte d'agent |
| Grave | Suppressions par simple lien, sans jeton | Formulaires protégés par un jeton |
| Grave | Les brouillons de tout le monde étaient visibles | Un brouillon n'est visible que de l'équipe |
| Moyen | `dump()` et `dd()` oubliés : pages cassées ou données affichées | Retirés |
| Moyen | Retirer un « j'aime » pouvait effacer celui d'un autre | Fonction retirée |
| Moyen | Tous les inscrits chargés pour afficher l'accueil | L'accueil ne lit que les guides |
| Moyen | Aucune migration, aucun test | Une migration, 15 tests |
| Moyen | Paquets abandonnés, incompatibles avec PHP 8.4 | Symfony 7.4, aucune alerte `composer audit` |

## Ce qui a été retiré, volontairement

Inscription publique, forum, commentaires, « j'aime », lettre d'information. Les clients ont déjà un compte sur axishumain.fr : leur en demander un second n'aidait personne.

## À savoir

- Les anciens articles n'ont pas été repris : leur base n'était pas dans le projet. S'ils existent encore quelque part, leur texte peut devenir des guides.
- La connexion se bloque un quart d'heure après cinq essais ratés. Il n'y a pas encore de code à usage unique pour les agents.
