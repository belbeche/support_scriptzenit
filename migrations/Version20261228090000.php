<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Ne change que la phrase d'origine : un guide réécrit depuis la console garde son texte. */
final class Version20261228090000 extends AbstractMigration
{
    private const PHRASES = [
        'le délai annoncé est de 48 heures.' => 'le délai annoncé est d’un jour ouvré.',
        'Nous répondons sous 48 heures.' => 'Nous répondons sous un jour ouvré.',
    ];

    public function getDescription(): string
    {
        return 'Guides déjà en ligne : une question reçoit sa réponse sous un jour ouvré.';
    }

    public function up(Schema $schema): void
    {
        foreach (self::PHRASES as $avant => $apres) {
            $this->remplacer($avant, $apres);
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::PHRASES as $avant => $apres) {
            $this->remplacer($apres, $avant);
        }
    }

    private function remplacer(string $avant, string $apres): void
    {
        $this->addSql('UPDATE guide SET contenu = REPLACE(contenu, ?, ?), maj_le = UTC_TIMESTAMP() WHERE contenu LIKE ?', [$avant, $apres, '%'.$avant.'%']);
    }
}
