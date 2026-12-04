<?php

namespace App\Controller;

use App\Entity\MatchEnLigne;
use App\Entity\MatchTournoi;
use App\Entity\Participation;
use App\Entity\Partie;
use App\Entity\Tournois;
use App\Entity\Utilisateur;
use App\Service\LongueurTexteService;
use App\Service\TournoiService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

// GET ouvert à tout membre connecté. POST/PATCH/DELETE réservé aux admins
// (pas les gestionnaires, contrairement aux articles/bibliothèque)
class TournoisController extends AbstractController
{
    // ---------- Liste et détail ----------

    #[Route('/api/tournois', name: 'api_tournois_liste', methods: ['GET'])]
    public function liste(EntityManagerInterface $em): JsonResponse
    {
        $tournois = $em->getRepository(Tournois::class)->createQueryBuilder('t')
            ->where('t.statut NOT IN (:statutsArchives)')
            ->setParameter('statutsArchives', ['annule', 'termine'])
            ->orderBy('t.date', 'DESC')
            ->getQuery()
            ->getResult();

        $resultat = array_map(function (Tournois $t) use ($em) {
            $nombreParticipants = $em->getRepository(Participation::class)->count(['tournois_id' => $t]);

            return [
                'id' => $t->getId(),
                'nom' => $t->getNom(),
                'date' => $t->getDate()->format('Y-m-d'),
                'statut' => $t->getStatut(),
                'nombre_participants' => $nombreParticipants,
            ];
        }, $tournois);

        return $this->json($resultat);
    }

    // Archives: tournois annulés/terminés, avec motif et date
    #[Route('/api/tournois/annules', name: 'api_tournois_annules_liste', methods: ['GET'])]
    public function listeAnnules(EntityManagerInterface $em): JsonResponse
    {
        $tournois = $em->getRepository(Tournois::class)->createQueryBuilder('t')
            ->where('t.statut IN (:statutsArchives)')
            ->setParameter('statutsArchives', ['annule', 'termine'])
            ->orderBy('t.date', 'DESC')
            ->getQuery()
            ->getResult();

        $resultat = array_map(fn(Tournois $t) => [
            'id' => $t->getId(),
            'nom' => $t->getNom(),
            'date' => $t->getDate()->format('Y-m-d'),
            'statut' => $t->getStatut(),
            'motif_annulation' => $t->getMotifAnnulation(),
            'date_annulation' => $t->getDateAnnulation()?->format('Y-m-d'),
        ], $tournois);

        return $this->json($resultat);
    }

    #[Route('/api/tournois/{id<\d+>}', name: 'api_tournoi_detail', methods: ['GET'])]
    public function detail(int $id, EntityManagerInterface $em): JsonResponse
    {
        $tournoi = $em->getRepository(Tournois::class)->find($id);
        if (!$tournoi) {
            return $this->json(['message' => 'Tournoi introuvable.'], 404);
        }

        $participations = $em->getRepository(Participation::class)->findBy(['tournois_id' => $tournoi]);

        $participants = array_map(fn(Participation $p) => [
            'utilisateur_id' => $p->getUtilisateurId()?->getId(),
            'nom' => $p->getUtilisateurId()?->getNom(),
            'prenom' => $p->getUtilisateurId()?->getPrenom(),
            'resultat' => $p->getResultat(),
        ], $participations);

        return $this->json([
            'id' => $tournoi->getId(),
            'nom' => $tournoi->getNom(),
            'date' => $tournoi->getDate()->format('Y-m-d'),
            'statut' => $tournoi->getStatut(),
            'participants' => $participants,
        ]);
    }

    // Membres validés, version light pour le menu d'inscription
    #[Route('/api/tournois/membres-disponibles', name: 'api_tournois_membres', methods: ['GET'])]
    public function membresDisponibles(EntityManagerInterface $em): JsonResponse
    {
        $membres = $em->getRepository(Utilisateur::class)->findBy(['statut_inscription' => 'valide'], ['nom' => 'ASC']);

        $resultat = array_map(fn(Utilisateur $u) => [
            'id' => $u->getId(),
            'nom' => $u->getNom(),
            'prenom' => $u->getPrenom(),
        ], $membres);

        return $this->json($resultat);
    }

    // ---------- Créer / modifier / supprimer un tournoi ----------

    #[Route('/api/tournois', name: 'api_tournoi_creer', methods: ['POST'])]
    public function creer(Request $request, EntityManagerInterface $em, LongueurTexteService $longueurTexteService): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (empty($data['nom']) || empty($data['date'])) {
            return $this->json(['message' => 'Le nom et la date sont obligatoires.'], 400);
        }

        $erreurLongueur = $longueurTexteService->erreur($data, ['nom' => 255]);
        if ($erreurLongueur !== null) {
            return $this->json(['message' => $erreurLongueur], 400);
        }

        try {
            $dateTournoi = new \DateTime($data['date']);
        } catch (\Throwable $e) {
            return $this->json(['message' => 'La date du tournoi est invalide.'], 400);
        }

        if ($dateTournoi < new \DateTime('today')) {
            return $this->json(['message' => 'La date du tournoi ne peut pas être dans le passé.'], 400);
        }

        $tournoi = new Tournois();
        $tournoi->setNom($data['nom']);
        $tournoi->setDate($dateTournoi);
        $tournoi->setStatut('planifie');

        $em->persist($tournoi);
        $em->flush();

        return $this->json(['message' => 'Tournoi créé.', 'id' => $tournoi->getId()], 201);
    }

    #[Route('/api/tournois/{id<\d+>}', name: 'api_tournoi_modifier', methods: ['PATCH'])]
    public function modifier(int $id, Request $request, EntityManagerInterface $em, LongueurTexteService $longueurTexteService): JsonResponse
    {
        $tournoi = $em->getRepository(Tournois::class)->find($id);
        if (!$tournoi) {
            return $this->json(['message' => 'Tournoi introuvable.'], 404);
        }

        $data = json_decode($request->getContent(), true);

        if (empty($data['nom']) || empty($data['date'])) {
            return $this->json(['message' => 'Le nom et la date sont obligatoires.'], 400);
        }

        $erreurLongueur = $longueurTexteService->erreur($data, ['nom' => 255]);
        if ($erreurLongueur !== null) {
            return $this->json(['message' => $erreurLongueur], 400);
        }

        try {
            $dateTournoi = new \DateTime($data['date']);
        } catch (\Throwable $e) {
            return $this->json(['message' => 'La date du tournoi est invalide.'], 400);
        }

        if ($dateTournoi < new \DateTime('today')) {
            return $this->json(['message' => 'La date du tournoi ne peut pas être dans le passé.'], 400);
        }

        $tournoi->setNom($data['nom']);
        $tournoi->setDate($dateTournoi);
        $em->flush();

        return $this->json(['message' => 'Tournoi mis à jour.']);
    }

    // Liste complète des matchs round-robin, croisée avec les matchs déjà saisis
    #[Route('/api/tournois/{id<\d+>}/matchs', name: 'api_tournoi_matchs_liste', methods: ['GET'])]
    public function listeMatchs(int $id, EntityManagerInterface $em): JsonResponse
    {
        $tournoi = $em->getRepository(Tournois::class)->find($id);
        if (!$tournoi) {
            return $this->json(['message' => 'Tournoi introuvable.'], 404);
        }

        $participations = $em->getRepository(Participation::class)->findBy(['tournois_id' => $tournoi]);
        $joueurs = array_map(fn(Participation $p) => $p->getUtilisateurId(), $participations);

        // matchs déjà joués, indexés par clé min-max (peu importe qui était joueur1/2)
        $dejaJoues = [];
        foreach ($em->getRepository(MatchTournoi::class)->findBy(['tournois_id' => $tournoi]) as $match) {
            $idA = $match->getJoueur1Id()->getId();
            $idB = $match->getJoueur2Id()->getId();
            $cle = min($idA, $idB) . '-' . max($idA, $idB);
            $dejaJoues[$cle] = $match;
        }

        // matchs que l'admin a choisi de jouer en ligne, indexés par paire
        $enLigne = [];
        foreach ($em->getRepository(MatchEnLigne::class)->findBy(['tournois_id' => $tournoi]) as $ml) {
            $enLigne[TournoiService::cle($ml->getJoueur1Id()->getId(), $ml->getJoueur2Id()->getId())] = $ml;
        }

        $resultat = [];
        $nombreJoueurs = count($joueurs);
        for ($i = 0; $i < $nombreJoueurs; $i++) {
            for ($j = $i + 1; $j < $nombreJoueurs; $j++) {
                $joueurA = $joueurs[$i];
                $joueurB = $joueurs[$j];
                $cle = min($joueurA->getId(), $joueurB->getId()) . '-' . max($joueurA->getId(), $joueurB->getId());
                $match = $dejaJoues[$cle] ?? null;
                $matchEnLigne = $enLigne[$cle] ?? null;

                // partie liée encore ouverte (invitation envoyée ou en cours)
                $statutPartie = null;
                if ($matchEnLigne) {
                    foreach ($em->getRepository(Partie::class)->findBy(['match_en_ligne' => $matchEnLigne]) as $partie) {
                        if (in_array($partie->getStatut(), ['en_attente', 'en_cours', 'refusee'], true)) {
                            $statutPartie = $partie->getStatut();
                        }
                    }
                }

                $resultat[] = [
                    'joueur1_id' => $joueurA->getId(),
                    'joueur1_nom' => $joueurA->getPrenom() . ' ' . $joueurA->getNom(),
                    'joueur2_id' => $joueurB->getId(),
                    'joueur2_nom' => $joueurB->getPrenom() . ' ' . $joueurB->getNom(),
                    'joue' => $match !== null,
                    'en_ligne' => $matchEnLigne !== null,
                    'duree_secondes' => $matchEnLigne?->getDureeSecondes(),
                    'partie_statut' => $statutPartie,
                    'resultat' => $match?->getResultat(),
                ];
            }
        }

        return $this->json($resultat);
    }

    // Enregistre un résultat, met à jour les points (victoire=1, nul=0,5, défaite=0)
    #[Route('/api/tournois/{id<\d+>}/matchs', name: 'api_tournoi_match_saisir', methods: ['POST'])]
    public function saisirMatch(int $id, Request $request, EntityManagerInterface $em, TournoiService $tournoiService): JsonResponse
    {
        $tournoi = $em->getRepository(Tournois::class)->find($id);
        if (!$tournoi) {
            return $this->json(['message' => 'Tournoi introuvable.'], 404);
        }

        if ($tournoi->getStatut() !== 'en_cours') {
            return $this->json(['message' => 'Le tournoi doit être en cours pour saisir un résultat.'], 409);
        }

        $data = json_decode($request->getContent(), true);
        $joueur1Id = $data['joueur1_id'] ?? null;
        $joueur2Id = $data['joueur2_id'] ?? null;
        $resultat = $data['resultat'] ?? null;

        if (empty($joueur1Id) || empty($joueur2Id) || !in_array($resultat, ['joueur1', 'joueur2', 'nul'], true)) {
            return $this->json(['message' => 'Sélectionnez les 2 joueurs et un résultat valide.'], 400);
        }

        if ($joueur1Id === $joueur2Id) {
            return $this->json(['message' => 'Choisissez deux joueurs différents.'], 400);
        }

        $joueur1 = $em->getRepository(Utilisateur::class)->find($joueur1Id);
        $joueur2 = $em->getRepository(Utilisateur::class)->find($joueur2Id);

        $participation1 = $em->getRepository(Participation::class)->findOneBy(['tournois_id' => $tournoi, 'utilisateur_id' => $joueur1]);
        $participation2 = $em->getRepository(Participation::class)->findOneBy(['tournois_id' => $tournoi, 'utilisateur_id' => $joueur2]);

        if (!$joueur1 || !$joueur2 || !$participation1 || !$participation2) {
            return $this->json(['message' => 'Les deux joueurs doivent être inscrits à ce tournoi.'], 400);
        }

        // empêche de rejouer la même paire deux fois
        foreach ($em->getRepository(MatchTournoi::class)->findBy(['tournois_id' => $tournoi]) as $matchExistant) {
            $idExistantA = $matchExistant->getJoueur1Id()->getId();
            $idExistantB = $matchExistant->getJoueur2Id()->getId();
            $memePaire = (in_array((int)$joueur1Id, [$idExistantA, $idExistantB], true))
                && (in_array((int)$joueur2Id, [$idExistantA, $idExistantB], true));
            if ($memePaire) {
                return $this->json(['message' => 'Ce match a déjà été joué.'], 409);
            }
        }

        // match prévu en ligne : refus si la partie est en cours, sinon on supprime l'invitation en attente
        $matchEnLigne = $this->trouverMatchEnLigne($tournoi, (int)$joueur1Id, (int)$joueur2Id, $em);
        if ($matchEnLigne) {
            $parties = $em->getRepository(Partie::class)->findBy(['match_en_ligne' => $matchEnLigne]);
            foreach ($parties as $partie) {
                if ($partie->getStatut() === 'en_cours') {
                    return $this->json(['message' => 'Ce match est en cours de jeu en ligne, il doit se terminer en ligne.'], 409);
                }
            }
            foreach ($parties as $partie) {
                if (in_array($partie->getStatut(), ['en_attente', 'refusee'], true)) {
                    $em->remove($partie);
                }
            }
        }

        // points, enregistrement et fin automatique du tournoi
        $tournoiService->enregistrerMatch($tournoi, $joueur1, $joueur2, $resultat);

        return $this->detail($id, $em);
    }

    // ---------- Matchs joués en ligne ----------

    // durées permises, en secondes (0 = sans limite)
    private const DUREES_PERMISES = [0, 300, 600, 900, 1800, 3600];

    private function trouverMatchEnLigne(Tournois $tournoi, int $idA, int $idB, EntityManagerInterface $em): ?MatchEnLigne
    {
        return $em->getRepository(MatchEnLigne::class)->createQueryBuilder('m')
            ->where('m.tournois_id = :tournoi AND m.joueur1_id = :petit AND m.joueur2_id = :grand')
            ->setParameter('tournoi', $tournoi)
            ->setParameter('petit', min($idA, $idB))
            ->setParameter('grand', max($idA, $idB))
            ->getQuery()
            ->getOneOrNullResult();
    }

    // Admin : passe un match en ligne (ou change sa durée) tant que personne n'a envoyé de demande
    #[Route('/api/tournois/{id<\d+>}/matchs/en-ligne', name: 'api_tournoi_match_en_ligne', methods: ['POST'])]
    public function passerMatchEnLigne(int $id, Request $request, EntityManagerInterface $em, TournoiService $tournoiService): JsonResponse
    {
        $tournoi = $em->getRepository(Tournois::class)->find($id);
        if (!$tournoi) {
            return $this->json(['message' => 'Tournoi introuvable.'], 404);
        }

        if ($tournoi->getStatut() !== 'en_cours') {
            return $this->json(['message' => 'Le tournoi doit être en cours.'], 409);
        }

        $data = json_decode($request->getContent(), true);
        $idA = $data['joueur1_id'] ?? null;
        $idB = $data['joueur2_id'] ?? null;
        $duree = $data['duree'] ?? null;
        if (!is_int($idA) || !is_int($idB) || $idA === $idB) {
            return $this->json(['message' => 'Choisissez deux joueurs différents.'], 400);
        }
        if (!in_array($duree, self::DUREES_PERMISES, true)) {
            return $this->json(['message' => 'Durée invalide.'], 400);
        }

        // joueur1 = plus petit identifiant, toujours
        $petit = $em->getRepository(Utilisateur::class)->find(min($idA, $idB));
        $grand = $em->getRepository(Utilisateur::class)->find(max($idA, $idB));
        if (!$petit || !$grand
            || !$em->getRepository(Participation::class)->findOneBy(['tournois_id' => $tournoi, 'utilisateur_id' => $petit])
            || !$em->getRepository(Participation::class)->findOneBy(['tournois_id' => $tournoi, 'utilisateur_id' => $grand])) {
            return $this->json(['message' => 'Les deux joueurs doivent être inscrits à ce tournoi.'], 400);
        }

        if ($tournoiService->matchDejaJoue($tournoi, $idA, $idB)) {
            return $this->json(['message' => 'Ce match a déjà été joué.'], 409);
        }

        $matchEnLigne = $this->trouverMatchEnLigne($tournoi, $idA, $idB, $em);
        if ($matchEnLigne) {
            // durée changée seulement si aucune demande n'est partie
            foreach ($em->getRepository(Partie::class)->findBy(['match_en_ligne' => $matchEnLigne]) as $partie) {
                if (in_array($partie->getStatut(), ['en_attente', 'en_cours', 'refusee'], true)) {
                    return $this->json(['message' => 'Une demande de partie est déjà partie pour ce match.'], 409);
                }
            }
        } else {
            $matchEnLigne = new MatchEnLigne();
            $matchEnLigne->setTournoisId($tournoi);
            $matchEnLigne->setJoueur1Id($petit);
            $matchEnLigne->setJoueur2Id($grand);
            $em->persist($matchEnLigne);
        }

        $matchEnLigne->setDureeSecondes($duree);
        $em->flush();

        return $this->json(['message' => 'Match à jouer en ligne.']);
    }

    // Admin : remet un match en physique. Impossible une fois la partie commencée.
    #[Route('/api/tournois/{id<\d+>}/matchs/en-ligne/{a<\d+>}/{b<\d+>}', name: 'api_tournoi_match_physique', methods: ['DELETE'])]
    public function repasserMatchEnPhysique(int $id, int $a, int $b, EntityManagerInterface $em): JsonResponse
    {
        $tournoi = $em->getRepository(Tournois::class)->find($id);
        if (!$tournoi) {
            return $this->json(['message' => 'Tournoi introuvable.'], 404);
        }

        $matchEnLigne = $this->trouverMatchEnLigne($tournoi, $a, $b, $em);
        if (!$matchEnLigne) {
            return $this->json(['message' => 'Ce match est déjà en physique.']);
        }

        $parties = $em->getRepository(Partie::class)->findBy(['match_en_ligne' => $matchEnLigne]);
        foreach ($parties as $partie) {
            if (in_array($partie->getStatut(), ['en_cours', 'terminee'], true)) {
                return $this->json(['message' => 'La partie a commencé : elle doit se terminer en ligne.'], 409);
            }
        }

        // invitation en attente ou refusée : supprimée avec le passage en physique
        foreach ($parties as $partie) {
            $em->remove($partie);
        }
        $em->remove($matchEnLigne);
        $em->flush();

        return $this->json(['message' => 'Match remis en physique.']);
    }

    // Les matchs en ligne que je dois jouer, avec l'état de l'adversaire et de la demande
    #[Route('/api/tournois/mes-matchs-en-ligne', name: 'api_tournois_mes_matchs_en_ligne', methods: ['GET'])]
    public function mesMatchsEnLigne(EntityManagerInterface $em, TournoiService $tournoiService): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $matchs = $em->getRepository(MatchEnLigne::class)->createQueryBuilder('m')
            ->join('m.tournois_id', 't')
            ->where('(m.joueur1_id = :moi OR m.joueur2_id = :moi)')
            ->andWhere('t.statut = :statut')
            ->setParameter('moi', $moi)
            ->setParameter('statut', 'en_cours')
            ->getQuery()
            ->getResult();

        $partieRepo = $em->getRepository(Partie::class);
        $maPartieActive = $partieRepo->partieActivePour($moi);

        $resultat = [];
        foreach ($matchs as $m) {
            $adversaire = $m->getJoueur1Id()->getId() === $moi->getId() ? $m->getJoueur2Id() : $m->getJoueur1Id();
            $tournoi = $m->getTournoisId();

            // match déjà joué : plus rien à faire
            if ($tournoiService->matchDejaJoue($tournoi, $moi->getId(), $adversaire->getId())) {
                continue;
            }

            $partieLiee = null;
            foreach ($partieRepo->findBy(['match_en_ligne' => $m]) as $partie) {
                if (in_array($partie->getStatut(), ['en_attente', 'en_cours', 'refusee'], true)) {
                    $partieLiee = $partie;
                }
            }

            // pourquoi on ne peut pas lancer (null = on peut)
            $raison = null;
            if ($partieLiee === null) {
                if (!$adversaire->estEnLigne()) {
                    $raison = 'adversaire_hors_ligne';
                } elseif ($maPartieActive !== null) {
                    $raison = 'ma_partie_en_cours';
                } elseif ($partieRepo->partieActivePour($adversaire) !== null) {
                    $raison = 'adversaire_occupe';
                }
            }

            $resultat[] = [
                'match_id' => $m->getId(),
                'tournoi_id' => $tournoi->getId(),
                'tournoi_nom' => $tournoi->getNom(),
                'duree_secondes' => $m->getDureeSecondes(),
                'adversaire' => [
                    'id' => $adversaire->getId(),
                    'nom' => $adversaire->getNom(),
                    'prenom' => $adversaire->getPrenom(),
                    'en_ligne' => $adversaire->estEnLigne(),
                ],
                'partie' => $partieLiee === null ? null : [
                    'id' => $partieLiee->getId(),
                    'statut' => $partieLiee->getStatut(),
                    // en attente : le proposeur est toujours le joueur blanc
                    'je_suis_proposeur' => $partieLiee->getStatut() === 'en_cours'
                        ? null
                        : $partieLiee->getJoueurBlancId()?->getId() === $moi->getId(),
                ],
                'peut_lancer' => $partieLiee === null && $raison === null,
                'raison' => $raison,
            ];
        }

        return $this->json($resultat);
    }

    // Termine un tournoi, classement déjà calculé au fil des matchs (rien à recalculer)
    #[Route('/api/tournois/{id<\d+>}/terminer', name: 'api_tournoi_terminer', methods: ['POST'])]
    public function terminerTournoi(int $id, EntityManagerInterface $em): JsonResponse
    {
        $tournoi = $em->getRepository(Tournois::class)->find($id);
        if (!$tournoi) {
            return $this->json(['message' => 'Tournoi introuvable.'], 404);
        }

        if ($tournoi->getStatut() !== 'en_cours') {
            return $this->json(['message' => 'Seul un tournoi en cours peut être terminé.'], 409);
        }

        $tournoi->setStatut('termine');
        $em->flush();

        return $this->json(['message' => 'Tournoi terminé.']);
    }

    // Annule un tournoi (pas supprimé, reste dans les archives avec le motif)
    #[Route('/api/tournois/{id<\d+>}/annuler', name: 'api_tournoi_annuler', methods: ['POST'])]
    public function annuler(int $id, Request $request, EntityManagerInterface $em): JsonResponse
    {
        $tournoi = $em->getRepository(Tournois::class)->find($id);
        if (!$tournoi) {
            return $this->json(['message' => 'Tournoi introuvable.'], 404);
        }

        if ($tournoi->getStatut() === 'annule') {
            return $this->json(['message' => 'Ce tournoi est déjà annulé.'], 409);
        }

        $data = json_decode($request->getContent(), true);
        if (empty($data['motif'])) {
            return $this->json(['message' => 'Le motif d\'annulation est obligatoire.'], 400);
        }

        $tournoi->setStatut('annule');
        $tournoi->setMotifAnnulation($data['motif']);
        $tournoi->setDateAnnulation(new \DateTime());
        $em->flush();

        return $this->json(['message' => 'Tournoi annulé.']);
    }

    // ---------- Inscriptions (avant lancement uniquement) ----------

    #[Route('/api/tournois/{id<\d+>}/participants', name: 'api_tournoi_inscrire', methods: ['POST'])]
    public function inscrireParticipant(int $id, Request $request, EntityManagerInterface $em): JsonResponse
    {
        $tournoi = $em->getRepository(Tournois::class)->find($id);
        if (!$tournoi) {
            return $this->json(['message' => 'Tournoi introuvable.'], 404);
        }

        if ($tournoi->getStatut() !== 'planifie') {
            return $this->json(['message' => 'Ce tournoi est déjà lancé, impossible d\'inscrire un nouveau membre.'], 409);
        }

        $data = json_decode($request->getContent(), true);
        if (empty($data['utilisateur_id'])) {
            return $this->json(['message' => 'Le membre est obligatoire.'], 400);
        }

        $utilisateur = $em->getRepository(Utilisateur::class)->find($data['utilisateur_id']);
        if (!$utilisateur) {
            return $this->json(['message' => 'Membre introuvable.'], 404);
        }

        $dejaInscrit = $em->getRepository(Participation::class)->findOneBy([
            'tournois_id' => $tournoi,
            'utilisateur_id' => $utilisateur,
        ]);
        if ($dejaInscrit) {
            return $this->json(['message' => 'Ce membre est déjà inscrit à ce tournoi.'], 409);
        }

        $participation = new Participation();
        $participation->setTournoisId($tournoi);
        $participation->setUtilisateurId($utilisateur);

        $em->persist($participation);
        $em->flush();

        return $this->json(['message' => 'Membre inscrit.'], 201);
    }

    #[Route('/api/tournois/{id<\d+>}/participants/{utilisateurId<\d+>}', name: 'api_tournoi_desinscrire', methods: ['DELETE'])]
    public function desinscrireParticipant(int $id, int $utilisateurId, EntityManagerInterface $em): JsonResponse
    {
        $tournoi = $em->getRepository(Tournois::class)->find($id);
        if (!$tournoi) {
            return $this->json(['message' => 'Tournoi introuvable.'], 404);
        }

        if ($tournoi->getStatut() !== 'planifie') {
            return $this->json(['message' => 'Ce tournoi est déjà lancé, impossible de désinscrire un membre.'], 409);
        }

        $utilisateur = $em->getRepository(Utilisateur::class)->find($utilisateurId);
        $participation = $em->getRepository(Participation::class)->findOneBy([
            'tournois_id' => $tournoi,
            'utilisateur_id' => $utilisateur,
        ]);

        if (!$participation) {
            return $this->json(['message' => 'Inscription introuvable.'], 404);
        }

        $em->remove($participation);
        $em->flush();

        return $this->json(['message' => 'Membre désinscrit.']);
    }

    // ---------- Lancement ----------

    #[Route('/api/tournois/{id<\d+>}/lancer', name: 'api_tournoi_lancer', methods: ['POST'])]
    public function lancer(int $id, EntityManagerInterface $em): JsonResponse
    {
        $tournoi = $em->getRepository(Tournois::class)->find($id);
        if (!$tournoi) {
            return $this->json(['message' => 'Tournoi introuvable.'], 404);
        }

        if ($tournoi->getStatut() !== 'planifie') {
            return $this->json(['message' => 'Ce tournoi est déjà lancé.'], 409);
        }

        $nombreParticipants = $em->getRepository(Participation::class)->count(['tournois_id' => $tournoi]);
        if ($nombreParticipants < 2) {
            return $this->json(['message' => 'Il faut au moins 2 membres inscrits pour lancer le tournoi.'], 400);
        }

        $tournoi->setStatut('en_cours');
        $em->flush();

        return $this->json(['message' => 'Tournoi lancé. Les inscriptions sont maintenant verrouillées.']);
    }
}
