<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

// Match de tournoi que l'admin a choisi de faire jouer en ligne.
// Pas de ligne ici = match en physique (résultat saisi par l'admin).
// joueur1 = celui qui a le plus petit identifiant.
#[ORM\Entity]
class MatchEnLigne
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Tournois $tournois_id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Utilisateur $joueur1_id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Utilisateur $joueur2_id = null;

    // temps par joueur en secondes, 0 = sans limite
    #[ORM\Column(options: ['default' => 600])]
    private int $duree_secondes = 600;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTournoisId(): ?Tournois
    {
        return $this->tournois_id;
    }

    public function setTournoisId(?Tournois $tournois_id): static
    {
        $this->tournois_id = $tournois_id;

        return $this;
    }

    public function getJoueur1Id(): ?Utilisateur
    {
        return $this->joueur1_id;
    }

    public function setJoueur1Id(?Utilisateur $joueur1_id): static
    {
        $this->joueur1_id = $joueur1_id;

        return $this;
    }

    public function getJoueur2Id(): ?Utilisateur
    {
        return $this->joueur2_id;
    }

    public function setJoueur2Id(?Utilisateur $joueur2_id): static
    {
        $this->joueur2_id = $joueur2_id;

        return $this;
    }

    public function getDureeSecondes(): int
    {
        return $this->duree_secondes;
    }

    public function setDureeSecondes(int $duree_secondes): static
    {
        $this->duree_secondes = $duree_secondes;

        return $this;
    }
}
