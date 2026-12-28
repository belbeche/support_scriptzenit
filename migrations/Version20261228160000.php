<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Une rubrique par outil d'axishumain.fr, et de quoi savoir ce que l'import a posé. */
final class Version20261228160000 extends AbstractMigration
{
    /** Les quatre rubriques de départ : l'import peut les compléter, sauf si elles ont été renommées dans la console. */
    private const DEPART = ['urgences' => 'Quand ça ne marche plus', 'mon-site' => 'Modifier mon site', 'mon-compte' => 'Mon compte et mes factures', 'mes-demandes' => 'Mes demandes'];

    public function getDescription(): string
    {
        return 'Rubriques des produits et suivi de l’import.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE theme ADD resume VARCHAR(255) DEFAULT '' NOT NULL, ADD produit TINYINT(1) DEFAULT 0 NOT NULL, ADD lien VARCHAR(255) DEFAULT NULL, ADD importe VARCHAR(40) DEFAULT NULL");
        $this->addSql('ALTER TABLE guide ADD importe VARCHAR(40) DEFAULT NULL');
        // Le même calcul que Theme::empreinte().
        foreach (self::DEPART as $slug => $titre) {
            $this->addSql('UPDATE theme SET importe = SHA1(CONCAT_WS(CHAR(10), titre, resume, \'\', produit, rang)) WHERE slug = ? AND titre = ?', [$slug, $titre]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE theme DROP resume, DROP produit, DROP lien, DROP importe');
        $this->addSql('ALTER TABLE guide DROP importe');
    }
}
