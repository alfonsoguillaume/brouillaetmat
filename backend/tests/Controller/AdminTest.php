<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Tests\ApiTestCase;

class AdminTest extends ApiTestCase
{
    private function jetonAdmin(): string
    {
        return $this->seConnecter($this->creerMembre('admin'));
    }

    private function statutEnBase(int $id): ?string
    {
        $em = $this->em();
        $em->clear();

        return $em->find(Utilisateur::class, $id)?->getStatutInscription();
    }

    // Valider une inscription en attente : accepté
    public function testValiderUneInscriptionEnAttente(): void
    {
        $nouveau = $this->creerMembre('membre', 'en_attente');
        $jeton = $this->jetonAdmin();

        $this->appel('PATCH', '/api/admin/inscriptions/' . $nouveau->getId() . '/valider', $jeton);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame('valide', $this->statutEnBase($nouveau->getId()));
    }

    // Valider un compte déjà traité (ex. bloqué) : refusé, le statut ne change pas
    public function testValiderUnCompteDejaTraiteRefuse(): void
    {
        $bloque = $this->creerMembre('membre', 'bloque');
        $jeton = $this->jetonAdmin();

        $this->appel('PATCH', '/api/admin/inscriptions/' . $bloque->getId() . '/valider', $jeton);

        $this->assertResponseStatusCodeSame(409);
        $this->assertSame('bloque', $this->statutEnBase($bloque->getId()));
    }

    // Bloquer un membre : il ne peut plus se connecter
    public function testBloquerUnMembre(): void
    {
        $membre = $this->creerMembre();
        $jeton = $this->jetonAdmin();

        $this->appel('PATCH', '/api/admin/membres/' . $membre->getId() . '/bloquer', $jeton);
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame('bloque', $this->statutEnBase($membre->getId()));

        $this->appel('POST', '/api/login', null, [
            'email' => $membre->getEmail(),
            'password' => self::MOT_DE_PASSE,
        ]);
        $this->assertResponseStatusCodeSame(401);
    }

    // On ne peut pas bloquer un admin
    public function testBloquerUnAdminRefuse(): void
    {
        $autreAdmin = $this->creerMembre('admin');
        $jeton = $this->jetonAdmin();

        $this->appel('PATCH', '/api/admin/membres/' . $autreAdmin->getId() . '/bloquer', $jeton);

        $this->assertResponseStatusCodeSame(403);
        $this->assertSame('valide', $this->statutEnBase($autreAdmin->getId()));
    }

    // Supprimer un membre sans données liées : il disparaît vraiment
    public function testSupprimerUnMembreSansDonnees(): void
    {
        $membre = $this->creerMembre();
        $id = $membre->getId();
        $jeton = $this->jetonAdmin();

        $this->appel('DELETE', '/api/admin/membres/' . $id, $jeton);

        $this->assertResponseStatusCodeSame(200);
        $this->assertNull($this->statutEnBase($id));
    }

    // Supprimer un membre qui a une partie : anonymisé (données perso effacées, partie gardée)
    public function testSupprimerUnMembreAvecPartieLAnonymise(): void
    {
        $membre = $this->creerMembre();
        $adversaire = $this->creerMembre();
        $this->creerPartie($membre, $adversaire);
        $id = $membre->getId();
        $jeton = $this->jetonAdmin();

        $this->appel('DELETE', '/api/admin/membres/' . $id, $jeton);
        $this->assertResponseStatusCodeSame(200);

        $em = $this->em();
        $em->clear();
        $anonyme = $em->find(Utilisateur::class, $id);
        $this->assertNotNull($anonyme);
        $this->assertSame('supprime', $anonyme->getStatutInscription());
        $this->assertSame('supprime-' . $id . '@supprime.invalid', $anonyme->getEmail());
        $this->assertSame('Membre', $anonyme->getNom());
    }
}
