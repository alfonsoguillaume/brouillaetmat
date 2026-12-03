<?php

namespace App\Entity;

use App\Repository\ProblemeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

// Problème d'échecs, importé de la base Lichess (voir app:importer-problemes)
#[ORM\Entity(repositoryClass: ProblemeRepository::class)]
class Probleme
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // identifiant chez Lichess, évite d'importer 2 fois le même problème
    #[ORM\Column(length: 10)]
    private ?string $identifiant_lichess = null;

    // position AVANT le premier coup de l'adversaire
    #[ORM\Column(type: Types::TEXT)]
    private ?string $fen = null;

    // coups en notation UCI séparés par un espace (ex: "h6g5 e2e8")
    // le 1er est joué par l'adversaire, puis le joueur, l'adversaire, etc.
    #[ORM\Column(length: 255)]
    private ?string $coups = null;

    // difficulté chiffrée (même échelle que l'Elo)
    #[ORM\Column]
    private ?int $difficulte = null;

    // thèmes séparés par un espace (ex: "mate mateIn1")
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $themes = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentifiantLichess(): ?string
    {
        return $this->identifiant_lichess;
    }

    public function setIdentifiantLichess(string $identifiant_lichess): static
    {
        $this->identifiant_lichess = $identifiant_lichess;

        return $this;
    }

    public function getFen(): ?string
    {
        return $this->fen;
    }

    public function setFen(string $fen): static
    {
        $this->fen = $fen;

        return $this;
    }

    public function getCoups(): ?string
    {
        return $this->coups;
    }

    public function setCoups(string $coups): static
    {
        $this->coups = $coups;

        return $this;
    }

    public function getDifficulte(): ?int
    {
        return $this->difficulte;
    }

    public function setDifficulte(int $difficulte): static
    {
        $this->difficulte = $difficulte;

        return $this;
    }

    public function getThemes(): ?string
    {
        return $this->themes;
    }

    public function setThemes(?string $themes): static
    {
        $this->themes = $themes;

        return $this;
    }
}
