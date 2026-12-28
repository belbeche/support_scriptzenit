# Support AxisHumain

Le site d'aide d'[axishumain.fr](https://axishumain.fr), en deux parties :

- **le public** : des guides, une recherche, les délais de réponse et la bonne porte pour écrire ;
- **la console** (`/console`) : l'équipe lit les demandes faites sur axishumain.fr et y répond.

Symfony 7.4, PHP 8.2 ou plus, MySQL ou MariaDB. Pas de Node, rien à compiler.

## Lancer en local

```bash
composer install
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate
php bin/console app:aide:importer
php bin/console app:agent vous@exemple.fr "Votre prénom"
php -S 127.0.0.1:8012 -t public
```

Le mot de passe s'affiche une seule fois. Changez-le dans « Mon compte ».

## L'espace des clients

`/mes-demandes` : le client y lit nos réponses, continue la conversation et fait une nouvelle demande. Il utilise son compte axishumain.fr ; aucun mot de passe de client ne passe ici.

1. `/entrer` tire un « état » au sort et envoie vers axishumain.fr.
2. Le client s'y connecte et revient sur `/entree` avec un code valable une minute et une fois (`src/Client/Entree.php`).
3. Ce que le client écrit part aussitôt sur axishumain.fr, qui garde l'original, puis sa copie est rangée ici. Si axishumain.fr ne répond pas, son texte reste dans le formulaire.

Une demande est à celui dont le numéro de compte (`dossier.client_ref`) correspond, jamais à une adresse e-mail. Le client ne voit ni les notes ni les réponses pas encore parties.

## Les rubriques et les guides

Une rubrique par outil d'axishumain.fr, plus trois rubriques générales. Les textes de départ sont dans `contenu/` : `themes.yaml` pour les rubriques, `guides/NN-adresse.md` pour les guides.

`app:aide:importer` ajoute ce qui manque et met à jour ce qui a changé dans `contenu/`. Un texte repris dans la console n'est jamais remplacé, sauf avec `--forcer`. On peut la relancer sans risque.

## La liaison avec axishumain.fr

axishumain.fr garde l'original de chaque demande. Le support en tient une copie de travail.

1. Une demande bouge sur axishumain.fr : il note le numéro de l'événement et fait signe (`POST /liaison/signe`).
2. Le support vient lire ce qui a changé depuis son dernier numéro.
3. L'agent répond : la réponse est d'abord enregistrée ici, puis envoyée avec une clé unique. Si axishumain.fr est en panne, elle repart plus tard, sans jamais arriver en double.
4. La page « Plateforme » de la console montre l'état d'axishumain.fr : audit, sites, incidents, tâches. On peut y vérifier les sites, faire refaire les pages, renvoyer les courriels et mettre en pause cinq tâches sans risque. Le reste se règle dans l'administration d'axishumain.fr.
5. Une tâche planifiée rattrape les signes perdus, et relit tout une fois par jour. Une demande effacée là-bas est effacée ici.

Chaque appel est signé, daté et ne sert qu'une fois. Ni téléphone, ni adresse, ni montant ne passent.

| Commande | Rôle |
|---|---|
| `app:liaison:synchroniser` | envoie ce qui attend, puis relève les nouveautés |
| `app:liaison:synchroniser --complet` | relit toutes les demandes |
| `app:agent courriel "Nom"` | crée un agent, ou change son mot de passe |
| `app:agent courriel --retirer` | retire un agent |
| `app:aide:importer` | importe les rubriques et les guides de `contenu/` |
| `app:aide:importer --essai` | montre ce qui changerait, sans rien enregistrer |
| `app:aide:importer --forcer` | remplace aussi ce qui a été modifié dans la console |

`src/Liaison/Signature.php` est le jumeau de `src/Support/Signature.php` dans portfolio_wee : on change les deux ensemble.

## Tests

```bash
php bin/console doctrine:database:create --env=test --if-not-exists
php bin/phpunit
```

Mise en ligne : [MISE-EN-LIGNE.md](MISE-EN-LIGNE.md). Ce qui n'allait pas avant : [AUDIT.md](AUDIT.md).
