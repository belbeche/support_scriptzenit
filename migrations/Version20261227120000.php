<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261227120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Les tables du support : agents, guides, demandes, liaison.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE agent (id INT AUTO_INCREMENT NOT NULL, mot_de_passe VARCHAR(255) NOT NULL, courriel VARCHAR(180) NOT NULL, nom VARCHAR(120) NOT NULL, UNIQUE INDEX UNIQ_268B9C9D44FB41C9 (courriel), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE dossier (id INT AUTO_INCREMENT NOT NULL, objet VARCHAR(200) NOT NULL, projet VARCHAR(200) DEFAULT NULL, etat VARCHAR(20) NOT NULL, priorite VARCHAR(40) NOT NULL, client_nom VARCHAR(200) NOT NULL, client_courriel VARCHAR(180) DEFAULT NULL, cree_le DATETIME NOT NULL, echeance DATETIME DEFAULT NULL, dernier_le DATETIME NOT NULL, source VARCHAR(12) NOT NULL, ref CHAR(36) NOT NULL, INDEX IDX_3D48E03755CAF76234E1BF8B (etat, dernier_le), INDEX IDX_3D48E0376A1D710C (client_courriel), UNIQUE INDEX UNIQ_3D48E0375F8A7F73146F3EA3 (source, ref), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE envoi (id INT AUTO_INCREMENT NOT NULL, cle CHAR(36) NOT NULL, cree_le DATETIME NOT NULL, essais INT NOT NULL, prochain_le DATETIME NOT NULL, erreur VARCHAR(255) DEFAULT NULL, bloque TINYINT NOT NULL, type VARCHAR(12) NOT NULL, contenu LONGTEXT NOT NULL, agent VARCHAR(120) NOT NULL, dossier_id INT NOT NULL, UNIQUE INDEX UNIQ_CA7E356641401D17 (cle), INDEX IDX_CA7E3566611C0C56 (dossier_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE guide (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(160) NOT NULL, slug VARCHAR(160) NOT NULL, resume VARCHAR(255) NOT NULL, contenu LONGTEXT NOT NULL, publie TINYINT NOT NULL, rang INT NOT NULL, maj_le DATETIME NOT NULL, theme_id INT NOT NULL, UNIQUE INDEX UNIQ_CA9EC735989D9B62 (slug), INDEX IDX_CA9EC73559027487 (theme_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE message (id INT AUTO_INCREMENT NOT NULL, auteur VARCHAR(12) NOT NULL, nom VARCHAR(200) NOT NULL, contenu LONGTEXT NOT NULL, le DATETIME DEFAULT NULL, rang INT NOT NULL, ref VARCHAR(36) NOT NULL, dossier_id INT NOT NULL, UNIQUE INDEX UNIQ_B6BD307F611C0C56146F3EA3 (dossier_id, ref), INDEX IDX_B6BD307F611C0C56 (dossier_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE note (id INT AUTO_INCREMENT NOT NULL, le DATETIME NOT NULL, agent VARCHAR(120) NOT NULL, contenu LONGTEXT NOT NULL, dossier_id INT NOT NULL, INDEX IDX_CFBDFA14611C0C56 (dossier_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE suivi (id INT NOT NULL, curseur INT NOT NULL, lu_le DATETIME DEFAULT NULL, complet_le DATETIME DEFAULT NULL, erreur VARCHAR(255) DEFAULT NULL, erreur_le DATETIME DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE theme (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(120) NOT NULL, slug VARCHAR(120) NOT NULL, rang INT NOT NULL, UNIQUE INDEX UNIQ_9775E708989D9B62 (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE envoi ADD CONSTRAINT FK_CA7E3566611C0C56 FOREIGN KEY (dossier_id) REFERENCES dossier (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE guide ADD CONSTRAINT FK_CA9EC73559027487 FOREIGN KEY (theme_id) REFERENCES theme (id)');
        $this->addSql('ALTER TABLE message ADD CONSTRAINT FK_B6BD307F611C0C56 FOREIGN KEY (dossier_id) REFERENCES dossier (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE note ADD CONSTRAINT FK_CFBDFA14611C0C56 FOREIGN KEY (dossier_id) REFERENCES dossier (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE envoi DROP FOREIGN KEY FK_CA7E3566611C0C56');
        $this->addSql('ALTER TABLE guide DROP FOREIGN KEY FK_CA9EC73559027487');
        $this->addSql('ALTER TABLE message DROP FOREIGN KEY FK_B6BD307F611C0C56');
        $this->addSql('ALTER TABLE note DROP FOREIGN KEY FK_CFBDFA14611C0C56');
        $this->addSql('DROP TABLE agent');
        $this->addSql('DROP TABLE dossier');
        $this->addSql('DROP TABLE envoi');
        $this->addSql('DROP TABLE guide');
        $this->addSql('DROP TABLE message');
        $this->addSql('DROP TABLE note');
        $this->addSql('DROP TABLE suivi');
        $this->addSql('DROP TABLE theme');
    }
}
