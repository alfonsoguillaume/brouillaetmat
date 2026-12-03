<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Couleur voulue par celui qui propose (blanc, noir, hasard)
final class Version20261203180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute partie.couleur_proposeur';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE partie ADD couleur_proposeur VARCHAR(10) NOT NULL DEFAULT 'blanc'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE partie DROP couleur_proposeur');
    }
}
