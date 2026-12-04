<?php

namespace App\Controller;

use App\Entity\Classement;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use PChess\Chess\Chess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

// Parties contre l'ordinateur. Le moteur tourne dans le navigateur ; le serveur
// garde le niveau de chaque joueur et vérifie la partie avant de le changer.
// Ces parties ne touchent JAMAIS au classement Elo du club.
class OrdinateurController extends AbstractController
{
    private const NIVEAU_MAX = 10;

    // niveau du joueur. Première fois : déduit de son Elo (800 pts -> niveau 4)
    private function niveauDe(Utilisateur $moi, EntityManagerInterface $em): int
    {
        $niveau = $moi->getNiveauOrdinateur();
        if ($niveau !== null) {
            return $niveau;
        }

        $classement = $em->getRepository(Classement::class)->findOneBy(['utilisateur_id' => $moi]);
        $elo = $classement?->getValeurElo() ?? 800;

        return max(1, min(self::NIVEAU_MAX, (int) round(($elo - 200) / 150)));
    }

    // position sans les compteurs de coups : 2 positions identiques = même clé
    private function clePosition(Chess $echiquier): string
    {
        return implode(' ', array_slice(explode(' ', $echiquier->fen()), 0, 4));
    }

    #[Route('/api/ordinateur/niveau', name: 'api_ordinateur_niveau', methods: ['GET'])]
    public function niveau(EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        return $this->json(['niveau' => $this->niveauDe($moi, $em), 'niveau_max' => self::NIVEAU_MAX]);
    }

    // Fin de partie : le navigateur envoie les coups et le niveau joué, le serveur les rejoue,
    // trouve lui-même le résultat, puis monte ou baisse le niveau conseillé (voir règles plus bas).
    #[Route('/api/ordinateur/resultat', name: 'api_ordinateur_resultat', methods: ['POST'])]
    public function resultat(Request $request, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $data = json_decode($request->getContent(), true);
        $couleur = $data['couleur'] ?? null;
        $coups = $data['coups'] ?? null;
        $abandon = ($data['abandon'] ?? false) === true;
        // niveau choisi par le joueur pour cette partie
        $niveauJoue = $data['niveau'] ?? null;

        if (!in_array($couleur, ['blanc', 'noir'], true) || !is_array($coups) || count($coups) > 600
            || !is_int($niveauJoue) || $niveauJoue < 1 || $niveauJoue > self::NIVEAU_MAX) {
            return $this->json(['message' => 'Données invalides.'], 400);
        }

        // on rejoue toute la partie depuis le début : coup interdit = refusé
        $echiquier = new Chess();
        // positions déjà vues (sans les compteurs de coups), pour la triple répétition
        $positions = [$this->clePosition($echiquier) => 1];
        $troisFois = false;
        foreach ($coups as $uci) {
            if (!is_string($uci) || preg_match('/^[a-h][1-8][a-h][1-8][qrbn]?$/', $uci) !== 1) {
                return $this->json(['message' => 'Coup invalide.'], 400);
            }
            $coup = $echiquier->move([
                'from' => substr($uci, 0, 2),
                'to' => substr($uci, 2, 2),
                'promotion' => strlen($uci) === 5 ? $uci[4] : null,
            ]);
            if ($coup === null) {
                return $this->json(['message' => 'Coup interdit dans cette partie.'], 400);
            }

            $cle = $this->clePosition($echiquier);
            $positions[$cle] = ($positions[$cle] ?? 0) + 1;
            if ($positions[$cle] >= 3) {
                $troisFois = true;
            }
        }

        // résultat vu par le serveur : 'blanc', 'noir' ou 'nul'
        if ($echiquier->inCheckmate()) {
            // celui qui vient de jouer a maté
            $gagnant = count($coups) % 2 === 1 ? 'blanc' : 'noir';
        } elseif ($troisFois || $echiquier->inDraw()) {
            $gagnant = 'nul';
        } elseif ($abandon) {
            $gagnant = $couleur === 'blanc' ? 'noir' : 'blanc';
        } else {
            return $this->json(['message' => 'La partie n\'est pas terminée.'], 400);
        }

        // le niveau conseillé de départ (pas forcément celui joué)
        $avant = $this->niveauDe($moi, $em);

        if ($gagnant === 'nul') {
            $resultat = 'nul';
            $apres = $avant;
        } elseif ($gagnant === $couleur) {
            $resultat = 'victoire';
            // monte seulement si on a joué au niveau conseillé ou plus haut
            $apres = $niveauJoue >= $avant ? min(self::NIVEAU_MAX, $niveauJoue + 1) : $avant;
        } else {
            $resultat = 'defaite';
            // perdre contre un niveau plus haut que le conseillé ne fait pas baisser ;
            // sinon on repart un cran sous le niveau perdu
            $apres = $niveauJoue > $avant ? $avant : max(1, $niveauJoue - 1);
        }

        $moi->setNiveauOrdinateur($apres);
        $em->flush();

        return $this->json(['resultat' => $resultat, 'niveau_avant' => $avant, 'niveau_apres' => $apres]);
    }
}
