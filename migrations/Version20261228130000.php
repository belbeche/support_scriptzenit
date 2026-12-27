<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** La version précédente cherchait le guide avec son lien déjà changé : il avait gardé son ancien texte. */
final class Version20261228130000 extends AbstractMigration
{
    private const SUIVRE_AVANT = <<<'MD'
Chaque réponse vous est envoyée par e-mail et reste dans votre espace sur axishumain.fr.

## Pour un site en ligne

Ouvrez [Demander de l’aide](https://support.axishumain.fr/mes-demandes/nouvelle). Vos demandes récentes et nos réponses sont sur cette page. Pour ajouter quelque chose, envoyez une nouvelle demande sur le même sujet.

## Pour un devis ou un projet

Ouvrez [vos tickets](https://axishumain.fr/voir-tickets/aide) et choisissez la demande. Tout l’échange est là, daté, et vous pouvez répondre.

Si la demande était terminée, votre réponse la rouvre.

## Je n’ai pas reçu d’e-mail

Regardez dans les indésirables, puis ouvrez votre espace : la réponse y est affichée même si l’e-mail s’est perdu.
MD;

    private const SUIVRE = <<<'MD'
Toutes vos demandes sont dans [Mes demandes](https://support.axishumain.fr/mes-demandes), sur ce site. Vous vous connectez avec votre compte AxisHumain, le même que sur axishumain.fr.

## Lire notre réponse

Chaque réponse s’affiche dans la demande et part aussi à votre adresse e-mail. Le lien de l’e-mail ouvre la bonne demande.

## Continuer la conversation

Ouvrez la demande, écrivez votre message en bas, envoyez. Si la demande était terminée, votre message la rouvre.

## Ce que veut dire chaque état

- **Reçue, réponse à venir** : nous l’avons, la date limite de notre réponse est affichée.
- **Nous avons répondu** : à vous de lire, et de continuer si besoin.
- **Nous lisons votre message** : vous avez écrit après notre réponse.
- **Terminée** : c’est fait. Vous pouvez encore écrire.

## Je n’ai pas reçu d’e-mail

Regardez dans les indésirables, puis ouvrez [Mes demandes](https://support.axishumain.fr/mes-demandes) : la réponse y est affichée même si l’e-mail s’est perdu.
MD;

    public function getDescription(): string
    {
        return 'Le guide « Suivre ma demande » dit que tout se passe sur le support.';
    }

    public function up(Schema $schema): void
    {
        // Un guide réécrit depuis la console garde son texte.
        $this->addSql('UPDATE guide SET contenu = ?, maj_le = UTC_TIMESTAMP() WHERE slug = ? AND TRIM(TRAILING CHAR(10) FROM contenu) = ?', [self::lf(self::SUIVRE), 'suivre-ma-demande', self::lf(self::SUIVRE_AVANT)]);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE guide SET contenu = ? WHERE slug = ? AND contenu = ?', [self::lf(self::SUIVRE_AVANT), 'suivre-ma-demande', self::lf(self::SUIVRE)]);
    }

    /** Sous Windows, Git peut donner des fins de ligne que la base n'a pas. */
    private static function lf(string $x): string
    {
        return str_replace("\r\n", "\n", $x);
    }
}
