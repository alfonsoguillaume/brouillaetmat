<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Description (texte alternatif) des photos d'articles
final class Version20261204120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute article.photo_description';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article ADD photo_description VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article DROP photo_description');
    }
}
