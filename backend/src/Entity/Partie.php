<?php

namespace App\Entity;

use App\Repository\PartieRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PartieRepository::class)]
class Partie
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Utilisateur $joueur_blanc_id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Utilisateur $joueur_noir_id = null;

    // rempli juste avant suppression, pour que le frontend affiche le résultat avant que ça disparaisse
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $resultat = null;

    #[ORM\Column]
    private ?\DateTime $date = null;

    #[ORM\Column]
    private ?bool $classee = null;

    // 'en_attente', 'en_cours', 'terminee' ou 'refusee'
    #[ORM\Column(length: 15)]
    private ?string $statut = null;

    // position du plateau en FEN, permet de recharger l'état sans rejouer les coups
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $fen = null;

    // liste des coups joués (ex: ["e4", "e5"]), pour l'historique
    // Types::JSON = converti auto par Doctrine
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $coups = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $trait = null;

    // durée de départ en secondes par joueur, 0 = sans limite
    #[ORM\Column(options: ['default' => 600])]
    private int $duree_secondes = 600;

    // rempli si la partie est un match de tournoi (pas d'Elo, résultat envoyé au tournoi)
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?MatchEnLigne $match_en_ligne = null;

    // couleur voulue par celui qui propose : blanc, noir ou hasard
    #[ORM\Column(length: 10, options: ['default' => 'blanc'])]
    private string $couleur_proposeur = 'blanc';

    #[ORM\Column(nullable: true)]
    private ?int $temps_restant_blanc = null;

    #[ORM\Column(nullable: true)]
    private ?int $temps_restant_noir = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTime $dernier_coup_le = null;

    // signal de présence de chaque joueur, pour détecter une déconnexion
    #[ORM\Column(nullable: true)]
    private ?\DateTime $dernier_signal_blanc = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTime $dernier_signal_noir = null;

    // 'blanc' ou 'noir' si une nulle est proposée et en attente de réponse, null sinon
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $nul_propose_par = null;

    // true quand le joueur a cliqué sur "Fermer" après la fin de la partie
    // la ligne n'est supprimée que quand les deux ont fermé
    #[ORM\Column(options: ['default' => false])]
    private bool $fermee_par_blanc = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $fermee_par_noir = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(int $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getJoueurBlancId(): ?Utilisateur
    {
        return $this->joueur_blanc_id;
    }

    public function setJoueurBlancId(?Utilisateur $joueur_blanc_id): static
    {
        $this->joueur_blanc_id = $joueur_blanc_id;

        return $this;
    }

    public function getJoueurNoirId(): ?Utilisateur
    {
        return $this->joueur_noir_id;
    }

    public function setJoueurNoirId(?Utilisateur $joueur_noir_id): static
    {
        $this->joueur_noir_id = $joueur_noir_id;

        return $this;
    }

    public function getResultat(): ?string
    {
        return $this->resultat;
    }

    public function setResultat(?string $resultat): static
    {
        $this->resultat = $resultat;

        return $this;
    }

    public function getDate(): ?\DateTime
    {
        return $this->date;
    }

    public function setDate(\DateTime $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function isClassee(): ?bool
    {
        return $this->classee;
    }

    public function setClassee(bool $classee): static
    {
        $this->classee = $classee;

        return $this;
    }

    public function getStatut(): ?string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getFen(): ?string
    {
        return $this->fen;
    }

    public function setFen(?string $fen): static
    {
        $this->fen = $fen;

        return $this;
    }

    public function getCoups(): ?array
    {
        return $this->coups;
    }

    public function setCoups(?array $coups): static
    {
        $this->coups = $coups;

        return $this;
    }

    public function getTrait(): ?string
    {
        return $this->trait;
    }

    public function setTrait(?string $trait): static
    {
        $this->trait = $trait;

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

    public function getMatchEnLigne(): ?MatchEnLigne
    {
        return $this->match_en_ligne;
    }

    public function setMatchEnLigne(?MatchEnLigne $match_en_ligne): static
    {
        $this->match_en_ligne = $match_en_ligne;

        return $this;
    }

    public function getCouleurProposeur(): string
    {
        return $this->couleur_proposeur;
    }

    public function setCouleurProposeur(string $couleur_proposeur): static
    {
        $this->couleur_proposeur = $couleur_proposeur;

        return $this;
    }

    public function getTempsRestantBlanc(): ?int
    {
        return $this->temps_restant_blanc;
    }

    public function setTempsRestantBlanc(?int $temps_restant_blanc): static
    {
        $this->temps_restant_blanc = $temps_restant_blanc;

        return $this;
    }

    public function getTempsRestantNoir(): ?int
    {
        return $this->temps_restant_noir;
    }

    public function setTempsRestantNoir(?int $temps_restant_noir): static
    {
        $this->temps_restant_noir = $temps_restant_noir;

        return $this;
    }

    public function getDernierCoupLe(): ?\DateTime
    {
        return $this->dernier_coup_le;
    }

    public function setDernierCoupLe(?\DateTime $dernier_coup_le): static
    {
        $this->dernier_coup_le = $dernier_coup_le;

        return $this;
    }

    public function getDernierSignalBlanc(): ?\DateTime
    {
        return $this->dernier_signal_blanc;
    }

    public function setDernierSignalBlanc(?\DateTime $dernier_signal_blanc): static
    {
        $this->dernier_signal_blanc = $dernier_signal_blanc;

        return $this;
    }

    public function getDernierSignalNoir(): ?\DateTime
    {
        return $this->dernier_signal_noir;
    }

    public function setDernierSignalNoir(?\DateTime $dernier_signal_noir): static
    {
        $this->dernier_signal_noir = $dernier_signal_noir;

        return $this;
    }

    public function getNulProposePar(): ?string
    {
        return $this->nul_propose_par;
    }

    public function setNulProposePar(?string $nul_propose_par): static
    {
        $this->nul_propose_par = $nul_propose_par;

        return $this;
    }

    public function isFermeeParBlanc(): bool
    {
        return $this->fermee_par_blanc;
    }

    public function setFermeeParBlanc(bool $fermee): static
    {
        $this->fermee_par_blanc = $fermee;

        return $this;
    }

    public function isFermeeParNoir(): bool
    {
        return $this->fermee_par_noir;
    }

    public function setFermeeParNoir(bool $fermee): static
    {
        $this->fermee_par_noir = $fermee;

        return $this;
    }
}
