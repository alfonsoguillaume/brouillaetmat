<?php

namespace App\Tests;

use App\Entity\Partie;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

// Base commune des tests : base vidée avant chaque test, faux membres, appels à l'API
abstract class ApiTestCase extends WebTestCase
{
    protected const MOT_DE_PASSE = 'BonMotDePasse123!';
    protected const POSITION_DE_DEPART = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->viderBase();
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    // Vide toutes les tables, mais seulement dans la base de test
    private function viderBase(): void
    {
        $connexion = $this->em()->getConnection();
        $nomBase = (string) $connexion->fetchOne('SELECT DATABASE()');
        if (!str_ends_with($nomBase, '_test')) {
            self::fail('Arrêt : ce n\'est pas la base de test (' . $nomBase . ').');
        }

        $connexion->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($connexion->createSchemaManager()->listTableNames() as $table) {
            $connexion->executeStatement('DELETE FROM `' . $table . '`');
        }
        $connexion->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }

    // Crée un faux membre (rôle : membre, gestionnaire ou admin)
    protected function creerMembre(string $role = 'membre', string $statut = 'valide', string $motDePasse = self::MOT_DE_PASSE): Utilisateur
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $identifiant = uniqid();

        $membre = new Utilisateur();
        $membre->setNom('Test');
        $membre->setPrenom('Membre');
        $membre->setEmail('test-' . $identifiant . '@exemple.fr');
        $membre->setPseudo('test-' . $identifiant);
        $membre->setRole($role);
        $membre->setStatutInscription($statut);
        $membre->setDateNaissance(new \DateTime('1990-01-01'));
        $membre->setConsentementParental(false);
        $membre->setMotDePasse($hasher->hashPassword($membre, $motDePasse));

        $this->em()->persist($membre);
        $this->em()->flush();

        return $membre;
    }

    // Crée une partie en cours (blanc joue en premier, sans limite de temps)
    protected function creerPartie(Utilisateur $blanc, Utilisateur $noir, bool $classee = false): Partie
    {
        $partie = new Partie();
        $partie->setJoueurBlancId($blanc);
        $partie->setJoueurNoirId($noir);
        $partie->setDate(new \DateTime());
        $partie->setClassee($classee);
        $partie->setStatut('en_cours');
        $partie->setFen(self::POSITION_DE_DEPART);
        $partie->setCoups([]);
        $partie->setTrait('blanc');
        $partie->setDureeSecondes(0);
        $partie->setDernierCoupLe(new \DateTime());

        $this->em()->persist($partie);
        $this->em()->flush();

        return $partie;
    }

    // Recharge une partie depuis la base (état réel après les appels)
    protected function rechargerPartie(int $id): Partie
    {
        $em = $this->em();
        $em->clear();

        return $em->find(Partie::class, $id);
    }

    // Appel de l'API. Une fausse adresse IP à chaque appel, pour ne pas être freiné par la limite de connexions
    protected function appel(string $methode, string $url, ?string $jeton = null, array $corps = []): array
    {
        $serveur = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254),
        ];
        if ($jeton !== null) {
            $serveur['HTTP_AUTHORIZATION'] = 'Bearer ' . $jeton;
        }

        $this->client->request(
            $methode,
            $url,
            server: $serveur,
            content: $corps ? json_encode($corps) : null,
        );

        return json_decode($this->client->getResponse()->getContent(), true) ?? [];
    }

    // Connexion réelle : renvoie le jeton
    protected function seConnecter(Utilisateur $membre, string $motDePasse = self::MOT_DE_PASSE): string
    {
        $reponse = $this->appel('POST', '/api/login', null, [
            'email' => $membre->getEmail(),
            'password' => $motDePasse,
        ]);
        $this->assertResponseIsSuccessful();

        return $reponse['token'];
    }
}
