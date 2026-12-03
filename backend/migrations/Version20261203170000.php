<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Durée de la partie choisie à la proposition (0 = sans limite)
final class Version20261203170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute partie.duree_secondes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE partie ADD duree_secondes INT NOT NULL DEFAULT 600');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE partie DROP duree_secondes');
    }
}
