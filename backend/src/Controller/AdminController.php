<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Service\EmailUniciteService;
use App\Service\LongueurTexteService;
use App\Service\PseudoUniciteService;
use App\Service\TelephoneService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Gesdinet\JWTRefreshTokenBundle\Model\RevokeRefreshTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class AdminController extends AbstractController
{
    // Liste des comptes en attente de validation. Route déjà protégée (security.yaml)
    #[Route('/api/admin/inscriptions', name: 'api_admin_inscriptions_liste', methods: ['GET'])]
    public function listeInscriptionsEnAttente(EntityManagerInterface $em): JsonResponse
    {
        $utilisateurs = $em->getRepository(Utilisateur::class)->findBy([
            'statut_inscription' => 'en_attente',
        ]);

        $resultat = array_map(function (Utilisateur $utilisateur) {
            return [
                'id' => $utilisateur->getId(),
                'nom' => $utilisateur->getNom(),
                'prenom' => $utilisateur->getPrenom(),
                'pseudo' => $utilisateur->getPseudo(),
                'email' => $utilisateur->getEmail(),
                'date_naissance' => $utilisateur->getDateNaissance()->format('Y-m-d'),
                'telephone' => $utilisateur->getTelephone(),
                'email_tuteur' => $utilisateur->getEmailTuteur(),
            ];
        }, $utilisateurs);

        return $this->json($resultat);
    }

    // Valide un compte
    #[Route('/api/admin/inscriptions/{id<\d+>}/valider', name: 'api_admin_inscription_valider', methods: ['PATCH'])]
    public function validerInscription(int $id, EntityManagerInterface $em): JsonResponse
    {
        $utilisateur = $em->getRepository(Utilisateur::class)->find($id);

        if (!$utilisateur) {
            return $this->json(['message' => 'Utilisateur introuvable.'], 404);
        }

        // seule une inscription encore en attente peut être validée
        if ($utilisateur->getStatutInscription() !== 'en_attente') {
            return $this->json(['message' => 'Cette inscription a déjà été traitée.'], 409);
        }

        $utilisateur->setStatutInscription('valide');
        $em->flush();

        return $this->json(['message' => 'Compte validé.']);
    }

    // Refuse un compte, supprime la demande définitivement
    #[Route('/api/admin/inscriptions/{id<\d+>}/refuser', name: 'api_admin_inscription_refuser', methods: ['DELETE'])]
    public function refuserInscription(int $id, EntityManagerInterface $em): JsonResponse
    {
        $utilisateur = $em->getRepository(Utilisateur::class)->find($id);

        if (!$utilisateur) {
            return $this->json(['message' => 'Utilisateur introuvable.'], 404);
        }

        // seule une inscription encore en attente peut être refusée (sinon on supprimerait un vrai membre)
        if ($utilisateur->getStatutInscription() !== 'en_attente') {
            return $this->json(['message' => 'Cette inscription a déjà été traitée.'], 409);
        }

        $em->remove($utilisateur);
        $em->flush();

        return $this->json(['message' => 'Demande refusée et supprimée.']);
    }

    // Membres valides/bloqués (en_attente géré par la liste au-dessus)
    #[Route('/api/admin/membres', name: 'api_admin_membres_liste', methods: ['GET'])]
    public function listeMembres(EntityManagerInterface $em): JsonResponse
    {
        $utilisateurs = $em->getRepository(Utilisateur::class)->findMembresGeres();

        $resultat = array_map(function (Utilisateur $utilisateur) {
            return [
                'id' => $utilisateur->getId(),
                'nom' => $utilisateur->getNom(),
                'prenom' => $utilisateur->getPrenom(),
                'pseudo' => $utilisateur->getPseudo(),
                'email' => $utilisateur->getEmail(),
                'telephone' => $utilisateur->getTelephone(),
                'email_tuteur' => $utilisateur->getEmailTuteur(),
                'role' => $utilisateur->getRole(),
                'statut_inscription' => $utilisateur->getStatutInscription(),
                'commentaire' => $utilisateur->getCommentaire(),
            ];
        }, $utilisateurs);

        return $this->json($resultat);
    }

    /**
     * Récupère un membre modifiable, refuse les comptes admin (même pour un autre admin)
     *
     * @return Utilisateur|JsonResponse erreur directe si introuvable ou admin
     */
    private function recupererMembreModifiable(int $id, EntityManagerInterface $em): Utilisateur|JsonResponse
    {
        $utilisateur = $em->getRepository(Utilisateur::class)->find($id);

        if (!$utilisateur) {
            return $this->json(['message' => 'Utilisateur introuvable.'], 404);
        }

        if ($utilisateur->getRole() === 'admin') {
            return $this->json(['message' => 'Impossible de modifier un compte administrateur.'], 403);
        }

        return $utilisateur;
    }

    // Modifie un membre (mêmes champs/règles que /api/profil, mais pour un autre utilisateur)
    #[Route('/api/admin/membres/{id<\d+>}', name: 'api_admin_membre_modifier', methods: ['PATCH'])]
    public function modifierMembre(int $id, Request $request, EntityManagerInterface $em, PseudoUniciteService $pseudoUniciteService, EmailUniciteService $emailUniciteService, TelephoneService $telephoneService, LongueurTexteService $longueurTexteService): JsonResponse
    {
        $utilisateur = $this->recupererMembreModifiable($id, $em);
        if ($utilisateur instanceof JsonResponse) {
            return $utilisateur;
        }

        $data = json_decode($request->getContent(), true);

        $champsRequis = ['nom', 'prenom', 'pseudo', 'email'];
        foreach ($champsRequis as $champ) {
            if (empty($data[$champ])) {
                return $this->json(['message' => "Le champ \"$champ\" est obligatoire."], 400);
            }
        }

        $erreurLongueur = $longueurTexteService->erreur($data, ['nom' => 255, 'prenom' => 255, 'pseudo' => 191, 'email' => 191, 'email_tuteur' => 255]);
        if ($erreurLongueur !== null) {
            return $this->json(['message' => $erreurLongueur], 400);
        }

        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            return $this->json(['message' => 'Le format de l\'email est invalide.'], 400);
        }

        if ($data['email'] !== $utilisateur->getEmail() && !$emailUniciteService->estDisponible($data['email'])) {
            return $this->json(['message' => 'Cet email est déjà utilisé.'], 409);
        }

        if ($data['pseudo'] !== $utilisateur->getPseudo() && !$pseudoUniciteService->estDisponible($data['pseudo'])) {
            return $this->json(['message' => 'Ce pseudo est déjà utilisé.'], 409);
        }

        if (!empty($data['telephone']) && !$telephoneService->estValide($data['telephone'])) {
            return $this->json(['message' => 'Le numéro de téléphone doit contenir 10 chiffres et commencer par 0.'], 400);
        }

        if (!empty($data['email_tuteur']) && !filter_var($data['email_tuteur'], FILTER_VALIDATE_EMAIL)) {
            return $this->json(['message' => 'Le format de l\'email du tuteur légal est invalide.'], 400);
        }

        // un membre mineur doit toujours avoir l'email de son tuteur légal
        if ((new \DateTime())->diff($utilisateur->getDateNaissance())->y < 18 && empty($data['email_tuteur'])) {
            return $this->json(['message' => 'L\'email du tuteur légal est obligatoire pour un membre mineur.'], 400);
        }

        $utilisateur->setNom($data['nom']);
        $utilisateur->setPrenom($data['prenom']);
        $utilisateur->setPseudo($data['pseudo']);
        $utilisateur->setEmail($data['email']);
        $utilisateur->setTelephone($data['telephone'] ?? null);
        $utilisateur->setEmailTuteur($data['email_tuteur'] ?? null);
        $utilisateur->setCommentaire($data['commentaire'] ?? null);

        $em->flush();

        return $this->json(['message' => 'Membre mis à jour.']);
    }

    // Change le rôle (membre/gestionnaire/admin)
    #[Route('/api/admin/membres/{id<\d+>}/role', name: 'api_admin_membre_role', methods: ['PATCH'])]
    public function changerRole(int $id, Request $request, EntityManagerInterface $em): JsonResponse
    {
        $utilisateur = $this->recupererMembreModifiable($id, $em);
        if ($utilisateur instanceof JsonResponse) {
            return $utilisateur;
        }

        $data = json_decode($request->getContent(), true);
        $rolesAutorises = ['membre', 'gestionnaire', 'admin'];

        if (empty($data['role']) || !in_array($data['role'], $rolesAutorises, true)) {
            return $this->json(['message' => 'Rôle invalide.'], 400);
        }

        $utilisateur->setRole($data['role']);
        $em->flush();

        return $this->json(['message' => 'Rôle mis à jour.']);
    }

    // Bloque un membre, ne pourra plus se connecter (UtilisateurChecker)
    #[Route('/api/admin/membres/{id<\d+>}/bloquer', name: 'api_admin_membre_bloquer', methods: ['PATCH'])]
    public function bloquerMembre(int $id, EntityManagerInterface $em, RevokeRefreshTokenManagerInterface $jetonsRenouvellement): JsonResponse
    {
        $utilisateur = $this->recupererMembreModifiable($id, $em);
        if ($utilisateur instanceof JsonResponse) {
            return $utilisateur;
        }

        $utilisateur->setStatutInscription('bloque');
        $em->flush();

        // supprime ses jetons de renouvellement
        $jetonsRenouvellement->revokeAllForUser($utilisateur);

        return $this->json(['message' => 'Membre bloqué.']);
    }

    // Débloque un membre
    #[Route('/api/admin/membres/{id<\d+>}/debloquer', name: 'api_admin_membre_debloquer', methods: ['PATCH'])]
    public function debloquerMembre(int $id, EntityManagerInterface $em): JsonResponse
    {
        $utilisateur = $this->recupererMembreModifiable($id, $em);
        if ($utilisateur instanceof JsonResponse) {
            return $utilisateur;
        }

        $utilisateur->setStatutInscription('valide');
        $em->flush();

        return $this->json(['message' => 'Membre débloqué.']);
    }

    // Supprime un membre. S'il a des données liées (parties, articles, prêts...),
    // on l'anonymise à la place : ses données perso sont effacées, le reste est gardé
    #[Route('/api/admin/membres/{id<\d+>}', name: 'api_admin_membre_supprimer', methods: ['DELETE'])]
    public function supprimerMembre(
        int                                 $id,
        EntityManagerInterface              $em,
        ManagerRegistry                     $registry,
        UserPasswordHasherInterface         $passwordHasher,
        RevokeRefreshTokenManagerInterface  $jetonsRenouvellement
    ): JsonResponse
    {
        $utilisateur = $this->recupererMembreModifiable($id, $em);
        if ($utilisateur instanceof JsonResponse) {
            return $utilisateur;
        }

        // coupe d'abord toutes ses connexions
        $jetonsRenouvellement->revokeAllForUser($utilisateur);

        try {
            $em->remove($utilisateur);
            $em->flush();

            return $this->json(['message' => 'Membre supprimé.']);
        } catch (\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException $e) {
            // l'erreur ferme le gestionnaire Doctrine : on en rouvre un et on recharge le membre
            $registry->resetManager();
            $em = $registry->getManager();
            $utilisateur = $em->getRepository(Utilisateur::class)->find($id);
        }

        // anonymisation : plus aucune donnée perso, compte inutilisable
        $utilisateur->setNom('Membre');
        $utilisateur->setPrenom('supprimé');
        $utilisateur->setPseudo('Membre supprimé ' . $id);
        $utilisateur->setEmail('supprime-' . $id . '@supprime.invalid');
        $utilisateur->setTelephone(null);
        $utilisateur->setEmailTuteur(null);
        $utilisateur->setCommentaire(null);
        $utilisateur->setDateNaissance(new \DateTime('1900-01-01'));
        $utilisateur->setNouvelEmailEnAttente(null);
        $utilisateur->setTokenChangementEmail(null);
        $utilisateur->setTokenChangementEmailExpireLe(null);
        $utilisateur->setTokenReinitialisation(null);
        $utilisateur->setTokenReinitialisationExpireLe(null);
        $utilisateur->setDerniereActivite(null);
        // mot de passe aléatoire que personne ne connaît
        $utilisateur->setMotDePasse($passwordHasher->hashPassword($utilisateur, bin2hex(random_bytes(32))));
        $utilisateur->setStatutInscription('supprime');
        $em->flush();

        return $this->json(['message' => 'Membre anonymisé : ses données personnelles sont effacées, ses parties et ses articles sont conservés.']);
    }
}
