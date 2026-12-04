<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Matchs de tournoi joués en ligne
final class Version20261204090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute match_en_ligne et partie.match_en_ligne_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE match_en_ligne (id INT AUTO_INCREMENT NOT NULL, duree_secondes INT DEFAULT 600 NOT NULL, tournois_id_id INT NOT NULL, joueur1_id_id INT NOT NULL, joueur2_id_id INT NOT NULL, INDEX IDX_97D00A24B328FDC (tournois_id_id), INDEX IDX_97D00A24C74E55FF (joueur1_id_id), INDEX IDX_97D00A24F6A64F62 (joueur2_id_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE match_en_ligne ADD CONSTRAINT FK_97D00A24B328FDC FOREIGN KEY (tournois_id_id) REFERENCES tournois (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE match_en_ligne ADD CONSTRAINT FK_97D00A24C74E55FF FOREIGN KEY (joueur1_id_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE match_en_ligne ADD CONSTRAINT FK_97D00A24F6A64F62 FOREIGN KEY (joueur2_id_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE partie ADD match_en_ligne_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE partie ADD CONSTRAINT FK_59B1F3D253911C5 FOREIGN KEY (match_en_ligne_id) REFERENCES match_en_ligne (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_59B1F3D253911C5 ON partie (match_en_ligne_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE partie DROP FOREIGN KEY FK_59B1F3D253911C5');
        $this->addSql('DROP INDEX IDX_59B1F3D253911C5 ON partie');
        $this->addSql('ALTER TABLE partie DROP match_en_ligne_id');
        $this->addSql('DROP TABLE match_en_ligne');
    }
}
