<?php

namespace App\Tests\Controller;

use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ConnexionTest extends ApiTestCase
{
    // Bon mot de passe : la connexion donne un jeton
    public function testBonMotDePasseDonneUnJeton(): void
    {
        $membre = $this->creerMembre();

        $reponse = $this->appel('POST', '/api/login', null, [
            'email' => $membre->getEmail(),
            'password' => self::MOT_DE_PASSE,
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertNotEmpty($reponse['token']);
    }

    // Mauvais mot de passe : refusé
    public function testMauvaisMotDePasseRefuse(): void
    {
        $membre = $this->creerMembre();

        $this->appel('POST', '/api/login', null, [
            'email' => $membre->getEmail(),
            'password' => 'MauvaisMotDePasse',
        ]);

        $this->assertResponseStatusCodeSame(401);
    }

    // Email inconnu : refusé
    public function testEmailInconnuRefuse(): void
    {
        $this->appel('POST', '/api/login', null, [
            'email' => 'personne@exemple.fr',
            'password' => self::MOT_DE_PASSE,
        ]);

        $this->assertResponseStatusCodeSame(401);
    }

    // Compte bloqué, supprimé ou en attente : refusé même avec le bon mot de passe
    #[DataProvider('statutsRefuses')]
    public function testCompteNonValideRefuse(string $statut): void
    {
        $membre = $this->creerMembre('membre', $statut);

        $this->appel('POST', '/api/login', null, [
            'email' => $membre->getEmail(),
            'password' => self::MOT_DE_PASSE,
        ]);

        $this->assertResponseStatusCodeSame(401);
    }

    public static function statutsRefuses(): array
    {
        return [
            'bloqué' => ['bloque'],
            'supprimé' => ['supprime'],
            'en attente' => ['en_attente'],
        ];
    }
}
