<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table probleme (problèmes d\'échecs)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE probleme (id INT AUTO_INCREMENT NOT NULL, identifiant_lichess VARCHAR(10) NOT NULL, fen LONGTEXT NOT NULL, coups VARCHAR(255) NOT NULL, difficulte INT NOT NULL, themes VARCHAR(255) DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE probleme');
    }
}
