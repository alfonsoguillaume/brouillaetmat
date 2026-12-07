<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Tests\ApiTestCase;

class AccesTest extends ApiTestCase
{
    // Sans jeton : refusé
    public function testSansJetonRefuse(): void
    {
        $this->appel('GET', '/api/me');

        $this->assertResponseStatusCodeSame(401);
    }

    // Faux jeton : refusé
    public function testFauxJetonRefuse(): void
    {
        $this->appel('GET', '/api/me', 'ceci.nest.pasunjeton');

        $this->assertResponseStatusCodeSame(401);
    }

    // Membre connecté : accès à son profil
    public function testMembreVoitSonCompte(): void
    {
        $membre = $this->creerMembre();
        $jeton = $this->seConnecter($membre);

        $reponse = $this->appel('GET', '/api/me', $jeton);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame($membre->getEmail(), $reponse['email']);
    }

    // Un simple membre ne peut pas entrer dans l'administration
    public function testMembreRefuseSurAdministration(): void
    {
        $jeton = $this->seConnecter($this->creerMembre('membre'));

        $this->appel('GET', '/api/admin/membres', $jeton);

        $this->assertResponseStatusCodeSame(403);
    }

    // Un gestionnaire non plus (réservé aux admins)
    public function testGestionnaireRefuseSurAdministration(): void
    {
        $jeton = $this->seConnecter($this->creerMembre('gestionnaire'));

        $this->appel('GET', '/api/admin/membres', $jeton);

        $this->assertResponseStatusCodeSame(403);
    }

    // Un admin y entre
    public function testAdminAccepteSurAdministration(): void
    {
        $jeton = $this->seConnecter($this->creerMembre('admin'));

        $this->appel('GET', '/api/admin/membres', $jeton);

        $this->assertResponseStatusCodeSame(200);
    }

    // Un simple membre ne peut pas créer un article (gestionnaire minimum)
    public function testMembreNePeutPasCreerUnArticle(): void
    {
        $jeton = $this->seConnecter($this->creerMembre('membre'));

        $this->appel('POST', '/api/articles', $jeton, ['titre' => 'Test', 'contenu' => 'Test']);

        $this->assertResponseStatusCodeSame(403);
    }

    // Le jeton d'un membre devenu bloqué ne marche plus tout de suite
    public function testMembreBloqueApresConnexionPerdLAcces(): void
    {
        $membre = $this->creerMembre();
        $jeton = $this->seConnecter($membre);
        $this->appel('GET', '/api/me', $jeton);
        $this->assertResponseStatusCodeSame(200);

        // l'admin le bloque : le statut change en base, le jeton reste valide 1 heure
        $em = $this->em();
        $em->find(Utilisateur::class, $membre->getId())->setStatutInscription('bloque');
        $em->flush();

        $this->appel('GET', '/api/me', $jeton);

        $this->assertResponseStatusCodeSame(401);
    }
}
