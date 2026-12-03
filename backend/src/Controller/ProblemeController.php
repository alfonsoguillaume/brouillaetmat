<?php

namespace App\Controller;

use App\Entity\Probleme;
use App\Repository\ProblemeRepository;
use PChess\Chess\Chess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

// Problèmes d'échecs. Connecté = suffisant.
// La solution n'est JAMAIS envoyée d'un coup au navigateur : il propose un coup,
// le serveur répond juste/faux et donne la réponse de l'adversaire.
class ProblemeController extends AbstractController
{
    // niveau 1 à 5 -> difficulté mini (incluse) et maxi (exclue)
    private const NIVEAUX = [
        1 => [0, 800],
        2 => [800, 1200],
        3 => [1200, 1600],
        4 => [1600, 2000],
        5 => [2000, 4000],
    ];

    // "e2e4" ou "e7e8q" -> ['from' => 'e2', 'to' => 'e4', 'promotion' => null|'q']
    private function lireCoupUci(string $uci): array
    {
        return [
            'from' => substr($uci, 0, 2),
            'to' => substr($uci, 2, 2),
            'promotion' => strlen($uci) === 5 ? $uci[4] : null,
        ];
    }

    // Un problème au hasard du niveau demandé (?niveau=1..5, ?exclure=id du dernier)
    #[Route('/api/problemes/suivant', name: 'api_probleme_suivant', methods: ['GET'])]
    public function suivant(Request $request, ProblemeRepository $repo): JsonResponse
    {
        $niveau = $request->query->getInt('niveau', 1);
        if (!isset(self::NIVEAUX[$niveau])) {
            return $this->json(['message' => 'Niveau invalide.'], 400);
        }
        $exclure = $request->query->getInt('exclure', 0) ?: null;

        [$min, $max] = self::NIVEAUX[$niveau];
        $probleme = $repo->unAuHasard($min, $max, $exclure);
        if (!$probleme) {
            return $this->json(['message' => 'Aucun problème à ce niveau.'], 404);
        }

        $coups = explode(' ', $probleme->getCoups());
        $premier = $this->lireCoupUci($coups[0]);

        // le joueur voit la position APRES le premier coup de l'adversaire
        $echiquier = new Chess($probleme->getFen());
        if ($echiquier->move($premier) === null) {
            return $this->json(['message' => 'Problème invalide.'], 500);
        }
        $traitBlanc = explode(' ', $echiquier->fen())[1] === 'w';

        return $this->json([
            'id' => $probleme->getId(),
            'fen' => $echiquier->fen(),
            'je_suis_blanc' => $traitBlanc,
            'dernier_coup' => ['from' => $premier['from'], 'to' => $premier['to']],
            'difficulte' => $probleme->getDifficulte(),
            'themes' => $probleme->getThemes() ? explode(' ', $probleme->getThemes()) : [],
            'nb_coups' => intdiv(count($coups), 2),
            // numéro du coup que le joueur doit trouver en premier
            'etape' => 1,
        ]);
    }

    // Vérifie un coup du joueur. Le navigateur envoie l'étape (1, 3, 5...) et le coup joué.
    // Réponse : juste ou faux, et si juste, la réponse de l'adversaire.
    #[Route('/api/problemes/{id<\d+>}/verifier', name: 'api_probleme_verifier', methods: ['POST'])]
    public function verifier(int $id, Request $request, ProblemeRepository $repo): JsonResponse
    {
        $probleme = $repo->find($id);
        if (!$probleme) {
            return $this->json(['message' => 'Problème introuvable.'], 404);
        }

        $data = json_decode($request->getContent(), true);
        $etape = $data['etape'] ?? null;
        $depart = $data['from'] ?? null;
        $arrivee = $data['to'] ?? null;
        $promotion = $data['promotion'] ?? null;

        $coups = explode(' ', $probleme->getCoups());
        $caseValide = static fn ($c) => is_string($c) && preg_match('/^[a-h][1-8]$/', $c) === 1;
        if (!is_int($etape) || $etape < 1 || $etape % 2 === 0 || $etape >= count($coups)
            || !$caseValide($depart) || !$caseValide($arrivee)
            || ($promotion !== null && !in_array($promotion, ['q', 'r', 'b', 'n'], true))) {
            return $this->json(['message' => 'Coup invalide.'], 400);
        }

        // on rejoue les coups déjà faits pour retrouver la position de cette étape
        $echiquier = new Chess($probleme->getFen());
        for ($i = 0; $i < $etape; $i++) {
            $echiquier->move($this->lireCoupUci($coups[$i]));
        }

        $attendu = $this->lireCoupUci($coups[$etape]);
        $coupJoue = $echiquier->move([
            'from' => $depart,
            'to' => $arrivee,
            'promotion' => $promotion,
        ]);

        // bon coup = celui de la solution, ou n'importe quel coup qui mate
        $memeCoup = $depart === $attendu['from'] && $arrivee === $attendu['to']
            && ($attendu['promotion'] === null || $promotion === $attendu['promotion']);
        $bonCoup = $coupJoue !== null && ($memeCoup || $echiquier->inCheckmate());

        if (!$bonCoup) {
            return $this->json(['correct' => false, 'termine' => false, 'reponse' => null, 'etape' => $etape]);
        }

        // dernier coup de la solution, ou mat : le problème est réussi
        if ($etape === count($coups) - 1 || $echiquier->inCheckmate()) {
            return $this->json(['correct' => true, 'termine' => true, 'reponse' => null, 'etape' => $etape]);
        }

        $reponse = $this->lireCoupUci($coups[$etape + 1]);

        return $this->json([
            'correct' => true,
            'termine' => false,
            'reponse' => $reponse,
            'etape' => $etape + 2,
        ]);
    }
}
