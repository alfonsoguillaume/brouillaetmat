<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Partie : fermeture du résultat par chaque joueur';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE partie ADD fermee_par_blanc TINYINT(1) DEFAULT 0 NOT NULL, ADD fermee_par_noir TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE partie DROP fermee_par_blanc, DROP fermee_par_noir');
    }
}
