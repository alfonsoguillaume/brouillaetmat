<?php

namespace App\Service;

use App\Entity\MatchTournoi;
use App\Entity\Participation;
use App\Entity\Tournois;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

// Règles communes aux tournois : résultat d'un match (saisi par l'admin
// ou venu d'une partie en ligne), points, fin automatique du tournoi.
class TournoiService
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    // clé identique quel que soit l'ordre des deux joueurs
    public static function cle(int $a, int $b): string
    {
        return min($a, $b) . '-' . max($a, $b);
    }

    public function matchDejaJoue(Tournois $tournoi, int $idA, int $idB): bool
    {
        $cle = self::cle($idA, $idB);
        foreach ($this->em->getRepository(MatchTournoi::class)->findBy(['tournois_id' => $tournoi]) as $match) {
            if (self::cle($match->getJoueur1Id()->getId(), $match->getJoueur2Id()->getId()) === $cle) {
                return true;
            }
        }
        return false;
    }

    // Enregistre le résultat (victoire=1, nul=0,5, défaite=0).
    // Renvoie false si rien n'a été enregistré (tournoi pas en cours, match déjà joué, joueur non inscrit).
    public function enregistrerMatch(Tournois $tournoi, Utilisateur $joueur1, Utilisateur $joueur2, string $resultat): bool
    {
        if ($tournoi->getStatut() !== 'en_cours' || !in_array($resultat, ['joueur1', 'joueur2', 'nul'], true)) {
            return false;
        }

        $participation1 = $this->em->getRepository(Participation::class)->findOneBy(['tournois_id' => $tournoi, 'utilisateur_id' => $joueur1]);
        $participation2 = $this->em->getRepository(Participation::class)->findOneBy(['tournois_id' => $tournoi, 'utilisateur_id' => $joueur2]);
        if (!$participation1 || !$participation2) {
            return false;
        }

        if ($this->matchDejaJoue($tournoi, $joueur1->getId(), $joueur2->getId())) {
            return false;
        }

        $match = new MatchTournoi();
        $match->setTournoisId($tournoi);
        $match->setJoueur1Id($joueur1);
        $match->setJoueur2Id($joueur2);
        $match->setResultat($resultat);
        $match->setDateSaisie(new \DateTime());
        $this->em->persist($match);

        [$pointsJoueur1, $pointsJoueur2] = match ($resultat) {
            'joueur1' => [1.0, 0.0],
            'joueur2' => [0.0, 1.0],
            'nul' => [0.5, 0.5],
        };

        $participation1->setResultat((string)((float)($participation1->getResultat() ?? 0) + $pointsJoueur1));
        $participation2->setResultat((string)((float)($participation2->getResultat() ?? 0) + $pointsJoueur2));

        // flush avant de vérifier la fin, sinon ce match ne serait pas encore visible en base
        $this->em->flush();

        if ($this->tousLesMatchsJoues($tournoi)) {
            $tournoi->setStatut('termine');
            $this->em->flush();
        }

        return true;
    }

    // vrai si chaque paire a joué une fois (vérifie chaque paire, pas juste le total de lignes)
    public function tousLesMatchsJoues(Tournois $tournoi): bool
    {
        $participations = $this->em->getRepository(Participation::class)->findBy(['tournois_id' => $tournoi]);
        $joueurs = array_map(fn(Participation $p) => $p->getUtilisateurId(), $participations);

        $nombreJoueurs = count($joueurs);
        if ($nombreJoueurs < 2) {
            // moins de 2 participants, rien à terminer automatiquement
            return false;
        }

        $dejaJoues = [];
        foreach ($this->em->getRepository(MatchTournoi::class)->findBy(['tournois_id' => $tournoi]) as $match) {
            $dejaJoues[self::cle($match->getJoueur1Id()->getId(), $match->getJoueur2Id()->getId())] = true;
        }

        for ($i = 0; $i < $nombreJoueurs; $i++) {
            for ($j = $i + 1; $j < $nombreJoueurs; $j++) {
                if (!isset($dejaJoues[self::cle($joueurs[$i]->getId(), $joueurs[$j]->getId())])) {
                    // cette paire n'a pas joué, pas terminé
                    return false;
                }
            }
        }

        return true;
    }
}
