# Mettre le support en ligne

L'ordre compte : tant que le secret n'est pas posé, la liaison est éteinte et rien ne change pour les clients.

## 1. axishumain.fr

1. Déployer les fichiers de la liaison (liste dans `LIAISON-SUPPORT.md` de portfolio_wee).
2. Lancer la migration `Version20270114090000`.
3. Poser `SUPPORT_COMPTE`, `SUPPORT_URL`, puis `SUPPORT_SECRET`.

## 2. Le support

1. Créer le site avec `/public` comme racine, PHP 8.4, et sa base de données.
2. Poser les variables :

| Variable | Valeur |
|---|---|
| `APP_ENV` | `prod` |
| `APP_SECRET` | un texte tiré au sort |
| `DEFAULT_URI` | l'adresse publique, avec `https://` |
| `HOTE_AUTORISE` | le nom d'hôte, par exemple `^support\.axishumain\.fr$` |
| `DATABASE_URL` | la base du support |
| `LIAISON_URL` | `https://axishumain.fr` |
| `LIAISON_SECRET` | le même texte que `SUPPORT_SECRET` |

Pour tirer un secret : `php -r "echo bin2hex(random_bytes(32));"`

3. Installer :

```bash
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console app:guides:installer
php bin/console asset-map:compile
php bin/console cache:clear
php bin/console app:agent vous@axishumain.fr "Votre prénom"
php bin/console app:liaison:synchroniser --complet
```

4. Une seule tâche planifiée, toutes les cinq minutes : `php bin/console app:liaison:synchroniser --env=prod`

## 3. Vérifier

- La console affiche « Lu à l'instant ».
- Une demande d'essai faite sur axishumain.fr arrive en quelques secondes.
- Une réponse de l'agent s'affiche dans l'espace du client.

Si la console dit « axishumain.fr a répondu 403 » : le pare-feu (Cloudflare ou l'hébergeur) bloque les appels entre les deux sites. Autoriser l'adresse `/api/support/v1/`, qui a sa propre signature.

La page « Plateforme » demande la version d'axishumain.fr qui a `/api/support/v1/gestion`. Avant cela, elle l'explique et le reste de la console marche.

## Revenir en arrière

Videz `SUPPORT_SECRET` sur axishumain.fr : la liaison s'éteint aussitôt. Les demandes et les réponses déjà faites restent sur axishumain.fr.
