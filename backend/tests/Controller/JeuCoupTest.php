<?php

namespace App\Tests\Controller;

use App\Entity\Classement;
use App\Tests\ApiTestCase;

// Le serveur doit refuser les faux coups, même envoyés sans passer par l'échiquier
class JeuCoupTest extends ApiTestCase
{
    private function coup(int $partieId, string $jeton, string $depart, string $arrivee, array $en_plus = []): array
    {
        return $this->appel('POST', '/api/jeu/' . $partieId . '/coup', $jeton, ['from' => $depart, 'to' => $arrivee] + $en_plus);
    }

    // Coup légal du joueur dont c'est le tour : accepté, la position change
    public function testCoupLegalAccepte(): void
    {
        $blanc = $this->creerMembre();
        $noir = $this->creerMembre();
        $partie = $this->creerPartie($blanc, $noir);
        $jetonBlanc = $this->seConnecter($blanc);

        $this->coup($partie->getId(), $jetonBlanc, 'e2', 'e4');

        $this->assertResponseStatusCodeSame(200);
        $apres = $this->rechargerPartie($partie->getId());
        $this->assertSame('noir', $apres->getTrait());
        $this->assertSame(['e4'], $apres->getCoups());
    }

    // Coup interdit (un pion ne saute pas 3 cases) : refusé, la position ne change pas
    public function testCoupInterditRefuse(): void
    {
        $blanc = $this->creerMembre();
        $noir = $this->creerMembre();
        $partie = $this->creerPartie($blanc, $noir);
        $jetonBlanc = $this->seConnecter($blanc);

        $this->coup($partie->getId(), $jetonBlanc, 'e2', 'e5');

        $this->assertResponseStatusCodeSame(400);
        $apres = $this->rechargerPartie($partie->getId());
        $this->assertSame(self::POSITION_DE_DEPART, $apres->getFen());
        $this->assertSame('blanc', $apres->getTrait());
    }

    // Bouger une pièce de l'adversaire : refusé
    public function testBougerUnePieceAdverseRefuse(): void
    {
        $blanc = $this->creerMembre();
        $noir = $this->creerMembre();
        $partie = $this->creerPartie($blanc, $noir);
        $jetonBlanc = $this->seConnecter($blanc);

        $this->coup($partie->getId(), $jetonBlanc, 'e7', 'e5');

        $this->assertResponseStatusCodeSame(400);
    }

    // Partir d'une case vide : refusé
    public function testPartirDUneCaseVideRefuse(): void
    {
        $blanc = $this->creerMembre();
        $noir = $this->creerMembre();
        $partie = $this->creerPartie($blanc, $noir);
        $jetonBlanc = $this->seConnecter($blanc);

        $this->coup($partie->getId(), $jetonBlanc, 'e4', 'e5');

        $this->assertResponseStatusCodeSame(400);
    }

    // Cases qui n'existent pas : refusé
    public function testCasesInvalidesRefusees(): void
    {
        $blanc = $this->creerMembre();
        $noir = $this->creerMembre();
        $partie = $this->creerPartie($blanc, $noir);
        $jetonBlanc = $this->seConnecter($blanc);

        $this->coup($partie->getId(), $jetonBlanc, 'z9', 'e4');

        $this->assertResponseStatusCodeSame(400);
    }

    // Le serveur ignore une fausse position envoyée par le navigateur
    public function testFaussePositionEnvoyeeIgnoree(): void
    {
        $blanc = $this->creerMembre();
        $noir = $this->creerMembre();
        $partie = $this->creerPartie($blanc, $noir);
        $jetonBlanc = $this->seConnecter($blanc);

        // position truquée : le roi blanc seul, tout est permis
        $this->coup($partie->getId(), $jetonBlanc, 'e2', 'e5', ['fen' => '8/8/8/8/8/8/8/4K3 w - - 0 1']);

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame(self::POSITION_DE_DEPART, $this->rechargerPartie($partie->getId())->getFen());
    }

    // Jouer quand ce n'est pas son tour : refusé
    public function testPasSonTourRefuse(): void
    {
        $blanc = $this->creerMembre();
        $noir = $this->creerMembre();
        $partie = $this->creerPartie($blanc, $noir);
        $jetonNoir = $this->seConnecter($noir);

        $this->coup($partie->getId(), $jetonNoir, 'e7', 'e5');

        $this->assertResponseStatusCodeSame(409);
    }

    // Un membre qui ne joue pas cette partie ne peut pas y toucher
    public function testMembreEtrangerALaPartieRefuse(): void
    {
        $blanc = $this->creerMembre();
        $noir = $this->creerMembre();
        $intrus = $this->creerMembre();
        $partie = $this->creerPartie($blanc, $noir);
        $jetonIntrus = $this->seConnecter($intrus);

        $this->coup($partie->getId(), $jetonIntrus, 'e2', 'e4');

        $this->assertResponseStatusCodeSame(403);
    }

    // Sans connexion : refusé
    public function testSansConnexionRefuse(): void
    {
        $partie = $this->creerPartie($this->creerMembre(), $this->creerMembre());

        $this->appel('POST', '/api/jeu/' . $partie->getId() . '/coup', null, ['from' => 'e2', 'to' => 'e4']);

        $this->assertResponseStatusCodeSame(401);
    }

    // Mat du berger raté ("mat du fou") : la partie se termine, l'Elo est compté une seule fois
    public function testMatTermineLaPartieEtLEloEstCompteUneFois(): void
    {
        $blanc = $this->creerMembre();
        $noir = $this->creerMembre();
        $partie = $this->creerPartie($blanc, $noir, true);
        $id = $partie->getId();
        $jetonBlanc = $this->seConnecter($blanc);
        $jetonNoir = $this->seConnecter($noir);

        $this->coup($id, $jetonBlanc, 'f2', 'f3');
        $this->assertResponseStatusCodeSame(200);
        $this->coup($id, $jetonNoir, 'e7', 'e5');
        $this->assertResponseStatusCodeSame(200);
        $this->coup($id, $jetonBlanc, 'g2', 'g4');
        $this->assertResponseStatusCodeSame(200);
        $this->coup($id, $jetonNoir, 'd8', 'h4');
        $this->assertResponseStatusCodeSame(200);

        $fin = $this->rechargerPartie($id);
        $this->assertSame('terminee', $fin->getStatut());
        $this->assertSame('noir', $fin->getResultat());

        // deux joueurs à 800 : le gagnant monte de 16, le perdant descend de 16
        $repo = $this->em()->getRepository(Classement::class);
        $this->assertSame(816, $repo->findOneBy(['utilisateur_id' => $noir->getId()])->getValeurElo());
        $this->assertSame(784, $repo->findOneBy(['utilisateur_id' => $blanc->getId()])->getValeurElo());

        // partie finie : plus aucun coup possible
        $this->coup($id, $jetonBlanc, 'a2', 'a3');
        $this->assertResponseStatusCodeSame(409);
    }
}
