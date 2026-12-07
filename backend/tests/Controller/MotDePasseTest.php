<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Tests\ApiTestCase;

class MotDePasseTest extends ApiTestCase
{
    private const NOUVEAU = 'NouveauMotDePasse456!';

    // ----- Changement depuis le profil -----

    // Mauvais mot de passe actuel : refusé
    public function testChangementAvecMauvaisAncienMotDePasse(): void
    {
        $jeton = $this->seConnecter($this->creerMembre());

        $this->appel('PATCH', '/api/profil/mot-de-passe', $jeton, [
            'mot_de_passe_actuel' => 'Faux',
            'nouveau_mot_de_passe' => self::NOUVEAU,
        ]);

        $this->assertResponseStatusCodeSame(400);
    }

    // Nouveau mot de passe trop faible : refusé
    public function testChangementVersMotDePasseFaible(): void
    {
        $jeton = $this->seConnecter($this->creerMembre());

        $this->appel('PATCH', '/api/profil/mot-de-passe', $jeton, [
            'mot_de_passe_actuel' => self::MOT_DE_PASSE,
            'nouveau_mot_de_passe' => 'court',
        ]);

        $this->assertResponseStatusCodeSame(400);
    }

    // Changement réussi : l'ancien mot de passe ne marche plus, le nouveau marche
    public function testChangementReussi(): void
    {
        $membre = $this->creerMembre();
        $jeton = $this->seConnecter($membre);

        $this->appel('PATCH', '/api/profil/mot-de-passe', $jeton, [
            'mot_de_passe_actuel' => self::MOT_DE_PASSE,
            'nouveau_mot_de_passe' => self::NOUVEAU,
        ]);
        $this->assertResponseStatusCodeSame(200);

        $this->appel('POST', '/api/login', null, ['email' => $membre->getEmail(), 'password' => self::MOT_DE_PASSE]);
        $this->assertResponseStatusCodeSame(401);

        $this->appel('POST', '/api/login', null, ['email' => $membre->getEmail(), 'password' => self::NOUVEAU]);
        $this->assertResponseStatusCodeSame(200);
    }

    // 5 essais ratés : encore 400. Le 6e : bloqué (429)
    public function testTropDEssaisDuMotDePasseActuel(): void
    {
        $jeton = $this->seConnecter($this->creerMembre());
        $corps = ['mot_de_passe_actuel' => 'Faux', 'nouveau_mot_de_passe' => self::NOUVEAU];

        for ($i = 1; $i <= 5; $i++) {
            $this->appel('PATCH', '/api/profil/mot-de-passe', $jeton, $corps);
            $this->assertResponseStatusCodeSame(400, 'Essai ' . $i);
        }

        $this->appel('PATCH', '/api/profil/mot-de-passe', $jeton, $corps);
        $this->assertResponseStatusCodeSame(429);
    }

    // ----- Réinitialisation (lien reçu par email) -----

    private function membreAvecLien(string $jetonEnClair, string $expiration = '+1 hour'): Utilisateur
    {
        $membre = $this->creerMembre();
        // en base, seule l'empreinte du jeton est gardée
        $membre->setTokenReinitialisation(hash('sha256', $jetonEnClair));
        $membre->setTokenReinitialisationExpireLe(new \DateTime($expiration));
        $this->em()->flush();

        return $membre;
    }

    // Le lien marche une fois, pas deux
    public function testLienDeReinitialisationUtilisableUneSeuleFois(): void
    {
        $membre = $this->membreAvecLien('jeton-de-test');
        $corps = ['nouveau_mot_de_passe' => self::NOUVEAU];

        $this->appel('POST', '/api/reinitialiser-mot-de-passe/jeton-de-test', null, $corps);
        $this->assertResponseStatusCodeSame(200);

        $this->appel('POST', '/api/reinitialiser-mot-de-passe/jeton-de-test', null, $corps);
        $this->assertResponseStatusCodeSame(404);

        $this->appel('POST', '/api/login', null, ['email' => $membre->getEmail(), 'password' => self::NOUVEAU]);
        $this->assertResponseStatusCodeSame(200);
    }

    // Avoir lu la base ne suffit pas : l'empreinte n'est pas un lien valable
    public function testEmpreinteEnBaseNeServiraPasDeLien(): void
    {
        $this->membreAvecLien('jeton-de-test');
        $empreinte = hash('sha256', 'jeton-de-test');

        $this->appel('POST', '/api/reinitialiser-mot-de-passe/' . $empreinte, null, ['nouveau_mot_de_passe' => self::NOUVEAU]);

        $this->assertResponseStatusCodeSame(404);
    }

    // Lien expiré : refusé
    public function testLienExpire(): void
    {
        $this->membreAvecLien('jeton-de-test', '-1 hour');

        $this->appel('POST', '/api/reinitialiser-mot-de-passe/jeton-de-test', null, ['nouveau_mot_de_passe' => self::NOUVEAU]);

        $this->assertResponseStatusCodeSame(410);
    }

    // Lien inconnu : refusé
    public function testLienInconnu(): void
    {
        $this->appel('POST', '/api/reinitialiser-mot-de-passe/nimportequoi', null, ['nouveau_mot_de_passe' => self::NOUVEAU]);

        $this->assertResponseStatusCodeSame(404);
    }

    // Mot de passe faible via le lien : refusé, et le lien reste utilisable
    public function testReinitialisationAvecMotDePasseFaible(): void
    {
        $this->membreAvecLien('jeton-de-test');

        $this->appel('POST', '/api/reinitialiser-mot-de-passe/jeton-de-test', null, ['nouveau_mot_de_passe' => 'court']);
        $this->assertResponseStatusCodeSame(400);

        $this->appel('POST', '/api/reinitialiser-mot-de-passe/jeton-de-test', null, ['nouveau_mot_de_passe' => self::NOUVEAU]);
        $this->assertResponseStatusCodeSame(200);
    }
}
