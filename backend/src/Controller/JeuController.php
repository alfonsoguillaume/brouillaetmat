<?php

namespace App\Controller;

use App\Entity\Classement;
use App\Entity\MatchEnLigne;
use App\Entity\Partie;
use App\Entity\Utilisateur;
use App\Service\TournoiService;
use Doctrine\ORM\EntityManagerInterface;
use PChess\Chess\Chess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

// Proposer/accepter/refuser une partie, voir sa partie en cours.
// Connecté = suffisant, pas de rôle particulier requis.
class JeuController extends AbstractController
{
    public function __construct(private TournoiService $tournoiService)
    {
    }

    // Classement Elo du membre, créé à 800 pts si pas encore de ligne
    private function obtenirOuCreerClassement(Utilisateur $utilisateur, EntityManagerInterface $em): Classement
    {
        $classement = $em->getRepository(Classement::class)->findOneBy(['utilisateur_id' => $utilisateur]);

        if (!$classement) {
            $classement = new Classement();
            $classement->setUtilisateurId($utilisateur);
            $classement->setValeurElo(800);
            $classement->setDateMaj(new \DateTime());
            $em->persist($classement);
        }

        return $classement;
    }

    // Formule Elo classique, K=32 (au lieu de 16-24 en compet officielle,
    // pour que ça bouge plus vite vu qu'on est un club loisir)
    private function mettreAJourElo(Partie $partie, string $resultat, EntityManagerInterface $em): void
    {
        $blanc = $partie->getJoueurBlancId();
        $noir = $partie->getJoueurNoirId();
        if (!$blanc || !$noir) {
            return;
        }

        $classementBlanc = $this->obtenirOuCreerClassement($blanc, $em);
        $classementNoir = $this->obtenirOuCreerClassement($noir, $em);

        $eloBlanc = $classementBlanc->getValeurElo();
        $eloNoir = $classementNoir->getValeurElo();

        $scoreBlanc = match ($resultat) {
            'blanc' => 1.0,
            'noir' => 0.0,
            default => 0.5,
        };
        $scoreNoir = 1.0 - $scoreBlanc;

        // score attendu = proba de victoire selon l'écart de elo
        $attenduBlanc = 1 / (1 + (10 ** (($eloNoir - $eloBlanc) / 400)));
        $attenduNoir = 1 - $attenduBlanc;

        $k = 32;
        $nouvelEloBlanc = (int)round($eloBlanc + $k * ($scoreBlanc - $attenduBlanc));
        $nouvelEloNoir = (int)round($eloNoir + $k * ($scoreNoir - $attenduNoir));

        $classementBlanc->setValeurElo($nouvelEloBlanc);
        $classementBlanc->setDateMaj(new \DateTime());
        $classementNoir->setValeurElo($nouvelEloNoir);
        $classementNoir->setDateMaj(new \DateTime());
    }

    // Point unique pour terminer une partie (mat, temps écoulé, déco).
    // Évite de dupliquer le calcul Elo trois fois.
    // Une seule fin possible par partie : si deux demandes arrivent en même temps,
    // la deuxième ne fait rien (Elo et tournoi comptés une seule fois)
    private function marquerTerminee(Partie $partie, string $resultat, EntityManagerInterface $em): void
    {
        $em->wrapInTransaction(function () use ($partie, $resultat, $em) {
            // réservation : la base passe la partie à "terminee" seulement si elle est encore "en_cours"
            $lignesModifiees = $em->createQuery(
                'UPDATE ' . Partie::class . ' p SET p.statut = :termine, p.resultat = :resultat
                 WHERE p.id = :id AND p.statut = :enCours'
            )
                ->setParameter('termine', 'terminee')
                ->setParameter('resultat', $resultat)
                ->setParameter('id', $partie->getId())
                ->setParameter('enCours', 'en_cours')
                ->execute();

            if ($lignesModifiees === 0) {
                // déjà terminée par une autre demande : on reprend l'état réel, rien d'autre à faire
                $em->refresh($partie);

                return;
            }

            $partie->setStatut('terminee');
            $partie->setResultat($resultat);

            if ($partie->isClassee()) {
                $this->mettreAJourElo($partie, $resultat, $em);
            }

            // match de tournoi : le résultat va au tournoi (jamais à l'Elo, la partie n'est pas classée)
            $this->envoyerResultatAuTournoi($partie, $resultat);

            $em->flush();
        });
    }

    // Enregistre le résultat d'une partie de tournoi dans le classement du tournoi
    private function envoyerResultatAuTournoi(Partie $partie, string $resultat): void
    {
        $matchEnLigne = $partie->getMatchEnLigne();
        if (!$matchEnLigne) {
            return;
        }

        // joueur1 du match = plus petit identifiant, pas forcément le blanc
        $joueur1EstBlanc = $partie->getJoueurBlancId()?->getId() === $matchEnLigne->getJoueur1Id()?->getId();
        if ($resultat === 'nul') {
            $resultatMatch = 'nul';
        } elseif (($resultat === 'blanc') === $joueur1EstBlanc) {
            $resultatMatch = 'joueur1';
        } else {
            $resultatMatch = 'joueur2';
        }

        $this->tournoiService->enregistrerMatch(
            $matchEnLigne->getTournoisId(),
            $matchEnLigne->getJoueur1Id(),
            $matchEnLigne->getJoueur2Id(),
            $resultatMatch
        );
    }

    // Abandon immédiat, pas de confirmation adversaire (contrairement au nul)
    #[Route('/api/jeu/{id<\d+>}/abandonner', name: 'api_jeu_abandonner', methods: ['POST'])]
    public function abandonner(int $id, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $partie = $em->getRepository(Partie::class)->find($id);
        if (!$partie) {
            return $this->json(['message' => 'Partie introuvable.'], 404);
        }

        $estBlanc = $partie->getJoueurBlancId()?->getId() === $moi->getId();
        $estNoir = $partie->getJoueurNoirId()?->getId() === $moi->getId();
        if (!$estBlanc && !$estNoir) {
            return $this->json(['message' => 'Cette partie ne vous concerne pas.'], 403);
        }

        if ($partie->getStatut() !== 'en_cours') {
            return $this->json($this->formaterPartie($partie, $moi));
        }

        $this->marquerTerminee($partie, $estBlanc ? 'noir' : 'blanc', $em);

        return $this->json($this->formaterPartie($partie, $moi));
    }

    // Propose nulle, en attente de réponse adversaire
    #[Route('/api/jeu/{id<\d+>}/proposer-nul', name: 'api_jeu_proposer_nul', methods: ['POST'])]
    public function proposerNul(int $id, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $partie = $em->getRepository(Partie::class)->find($id);
        if (!$partie) {
            return $this->json(['message' => 'Partie introuvable.'], 404);
        }

        $estBlanc = $partie->getJoueurBlancId()?->getId() === $moi->getId();
        $estNoir = $partie->getJoueurNoirId()?->getId() === $moi->getId();
        if (!$estBlanc && !$estNoir) {
            return $this->json(['message' => 'Cette partie ne vous concerne pas.'], 403);
        }

        if ($partie->getStatut() !== 'en_cours') {
            return $this->json(['message' => 'Cette partie n\'est pas en cours.'], 409);
        }

        if ($partie->getNulProposePar() !== null) {
            return $this->json(['message' => 'Une proposition de nulle est déjà en attente.'], 409);
        }

        $partie->setNulProposePar($estBlanc ? 'blanc' : 'noir');
        $em->flush();

        return $this->json($this->formaterPartie($partie, $moi));
    }

    // Répond à une proposition de nulle, seul l'adversaire peut répondre
    #[Route('/api/jeu/{id<\d+>}/repondre-nul', name: 'api_jeu_repondre_nul', methods: ['POST'])]
    public function repondreNul(int $id, Request $request, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $partie = $em->getRepository(Partie::class)->find($id);
        if (!$partie) {
            return $this->json(['message' => 'Partie introuvable.'], 404);
        }

        $estBlanc = $partie->getJoueurBlancId()?->getId() === $moi->getId();
        $estNoir = $partie->getJoueurNoirId()?->getId() === $moi->getId();
        if (!$estBlanc && !$estNoir) {
            return $this->json(['message' => 'Cette partie ne vous concerne pas.'], 403);
        }

        $maCouleur = $estBlanc ? 'blanc' : 'noir';
        if ($partie->getNulProposePar() === null) {
            return $this->json(['message' => 'Aucune proposition de nulle en attente.'], 409);
        }
        if ($partie->getNulProposePar() === $maCouleur) {
            return $this->json(['message' => 'Vous ne pouvez pas répondre à votre propre proposition.'], 403);
        }

        $data = json_decode($request->getContent(), true);
        $accepter = $data['accepter'] ?? false;

        if ($accepter) {
            $partie->setNulProposePar(null);
            $this->marquerTerminee($partie, 'nul', $em);
        } else {
            $partie->setNulProposePar(null);
            $em->flush();
        }

        return $this->json($this->formaterPartie($partie, $moi));
    }

    // Partie active d'un utilisateur (en_attente/en_cours).
    // Règle: une seule partie active par membre.
    private function partieActivePour(Utilisateur $utilisateur, EntityManagerInterface $em): ?Partie
    {
        return $em->getRepository(Partie::class)->partieActivePour($utilisateur);
    }

    private function estEnLigne(Utilisateur $utilisateur): bool
    {
        return $utilisateur->estEnLigne();
    }

    // Signal de présence, envoyé en continu par le header.
    // Même principe que le signal pendant une partie, mais pour tout le site.
    #[Route('/api/jeu/signal-presence', name: 'api_jeu_signal_presence', methods: ['POST'])]
    public function signalPresence(EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();
        $moi->setDerniereActivite(new \DateTime());
        $em->flush();

        return $this->json(['message' => 'Signal reçu.']);
    }

    // Le membre clique sur "Se déconnecter" : hors ligne tout de suite, sans attendre la fin du délai
    #[Route('/api/jeu/hors-ligne', name: 'api_jeu_hors_ligne', methods: ['POST'])]
    public function passerHorsLigne(EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();
        $moi->setDerniereActivite(null);
        $em->flush();

        return $this->json(['message' => 'Hors ligne.']);
    }

    // Liste des membres à défier : seulement les membres connectés (une partie se joue en direct).
    // 'occupe' = déjà dans une partie, affiché grisé côté site.
    #[Route('/api/jeu/membres', name: 'api_jeu_membres', methods: ['GET'])]
    public function membresDisponibles(EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $membres = $em->getRepository(Utilisateur::class)->findAdversairesDisponibles($moi->getId());

        $connectes = array_values(array_filter($membres, fn(Utilisateur $u) => $this->estEnLigne($u)));

        $resultat = array_map(fn(Utilisateur $u) => [
            'id' => $u->getId(),
            'nom' => $u->getNom(),
            'prenom' => $u->getPrenom(),
            'en_ligne' => true,
            'occupe' => $this->partieActivePour($u, $em) !== null,
        ], $connectes);

        return $this->json($resultat);
    }

    // Classement Elo, tous les membres validés inclus
    // (800 pts par défaut si jamais joué, pas de ligne en base)
    #[Route('/api/jeu/classement', name: 'api_jeu_classement', methods: ['GET'])]
    public function classement(EntityManagerInterface $em): JsonResponse
    {
        $membres = $em->getRepository(Utilisateur::class)->findMembresValides();

        $resultat = array_map(function (Utilisateur $u) use ($em) {
            $classement = $em->getRepository(Classement::class)->findOneBy(['utilisateur_id' => $u]);

            return [
                'nom' => $u->getNom(),
                'prenom' => $u->getPrenom(),
                'elo' => $classement?->getValeurElo() ?? 800,
                'en_ligne' => $this->estEnLigne($u),
            ];
        }, $membres);

        usort($resultat, fn(array $a, array $b) => $b['elo'] <=> $a['elo']);

        return $this->json($resultat);
    }

    // Partie active de l'utilisateur connecté, ou null
    #[Route('/api/jeu/ma-partie', name: 'api_jeu_ma_partie', methods: ['GET'])]
    public function maPartie(EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $partie = $this->partieActivePour($moi, $em);
        if (!$partie) {
            return $this->json(null);
        }

        return $this->json($this->formaterPartie($partie, $moi));
    }

    private function formaterPartie(Partie $partie, Utilisateur $moi): array
    {
        $blanc = $partie->getJoueurBlancId();
        $noir = $partie->getJoueurNoirId();
        $tournoi = $partie->getMatchEnLigne()?->getTournoisId();

        return [
            'id' => $partie->getId(),
            'statut' => $partie->getStatut(),
            'classee' => $partie->isClassee(),
            // rempli si c'est un match de tournoi
            'tournoi' => $tournoi ? ['id' => $tournoi->getId(), 'nom' => $tournoi->getNom()] : null,
            'duree_secondes' => $partie->getDureeSecondes(),
            'joueur_blanc' => ['id' => $blanc?->getId(), 'nom' => $blanc?->getNom(), 'prenom' => $blanc?->getPrenom()],
            'joueur_noir' => ['id' => $noir?->getId(), 'nom' => $noir?->getNom(), 'prenom' => $noir?->getPrenom()],
            // pour le frontend: est-ce moi qui ai proposé (j'attends) ou dois-je répondre
            'je_suis_blanc' => $blanc?->getId() === $moi->getId(),
            // null tant que pas en_cours (pas de plateau avant acceptation)
            'fen' => $partie->getFen(),
            'coups' => $partie->getCoups(),
            'trait' => $partie->getTrait(),
            'resultat' => $partie->getResultat(),
            'temps_restant_blanc' => $partie->getTempsRestantBlanc(),
            'temps_restant_noir' => $partie->getTempsRestantNoir(),
            // format ISO, facile à parser en Angular avec new Date()
            'dernier_coup_le' => $partie->getDernierCoupLe()?->format('c'),
            'dernier_signal_blanc' => $partie->getDernierSignalBlanc()?->format('c'),
            'dernier_signal_noir' => $partie->getDernierSignalNoir()?->format('c'),
            'nul_propose_par' => $partie->getNulProposePar(),
        ];
    }

    // Propose une partie à un membre
    #[Route('/api/jeu/proposer', name: 'api_jeu_proposer', methods: ['POST'])]
    public function proposer(Request $request, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        if ($this->partieActivePour($moi, $em)) {
            return $this->json(['message' => 'Vous avez déjà une partie en attente ou en cours.'], 409);
        }

        $data = json_decode($request->getContent(), true);
        if (empty($data['adversaire_id'])) {
            return $this->json(['message' => 'Choisissez un adversaire.'], 400);
        }

        $adversaire = $em->getRepository(Utilisateur::class)->find($data['adversaire_id']);
        if (!$adversaire) {
            return $this->json(['message' => 'Adversaire introuvable.'], 404);
        }

        if ($adversaire->getId() === $moi->getId()) {
            return $this->json(['message' => 'Vous ne pouvez pas vous défier vous-même.'], 400);
        }

        // une partie se joue en direct : inutile d'inviter quelqu'un de hors ligne
        if (!$adversaire->estEnLigne()) {
            return $this->json(['message' => $adversaire->getPrenom() . ' n\'est pas connecté pour le moment.'], 409);
        }

        if ($this->partieActivePour($adversaire, $em)) {
            return $this->json(['message' => 'Ce membre a déjà une partie en attente ou en cours.'], 409);
        }

        $partie = new Partie();
        $partie->setJoueurBlancId($moi);
        $partie->setJoueurNoirId($adversaire);
        $partie->setDate(new \DateTime());
        $partie->setClassee(!empty($data['classee']));
        // partie classée : toujours 10 min pour tout le monde ; libre : durée choisie (0 = sans limite)
        $duree = $data['duree'] ?? 600;
        if ($partie->isClassee() || !in_array($duree, [0, 300, 600, 900, 1800, 3600], true)) {
            $duree = 600;
        }
        $partie->setDureeSecondes($duree);
        // couleur : au hasard obligatoire en partie classée, au choix en partie libre
        $couleur = $data['couleur'] ?? 'hasard';
        if ($partie->isClassee() || !in_array($couleur, ['blanc', 'noir', 'hasard'], true)) {
            $couleur = 'hasard';
        }
        $partie->setCouleurProposeur($couleur);
        $partie->setStatut('en_attente');

        $em->persist($partie);
        $em->flush();

        return $this->json(['message' => 'Invitation envoyée.', 'id' => $partie->getId()], 201);
    }

    // Un des deux joueurs lance son match de tournoi en ligne (l'admin l'a prévu en ligne).
    // Crée une invitation comme pour une partie libre, mais liée au match : pas d'Elo, couleurs au hasard.
    #[Route('/api/jeu/tournoi/{id<\d+>}/lancer', name: 'api_jeu_tournoi_lancer', methods: ['POST'])]
    public function lancerMatchTournoi(int $id, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $matchEnLigne = $em->getRepository(MatchEnLigne::class)->find($id);
        if (!$matchEnLigne) {
            return $this->json(['message' => 'Match introuvable.'], 404);
        }

        $joueur1 = $matchEnLigne->getJoueur1Id();
        $joueur2 = $matchEnLigne->getJoueur2Id();
        if ($moi->getId() !== $joueur1->getId() && $moi->getId() !== $joueur2->getId()) {
            return $this->json(['message' => 'Ce match ne vous concerne pas.'], 403);
        }
        $adversaire = $moi->getId() === $joueur1->getId() ? $joueur2 : $joueur1;

        $tournoi = $matchEnLigne->getTournoisId();
        if ($tournoi->getStatut() !== 'en_cours') {
            return $this->json(['message' => 'Ce tournoi n\'est plus en cours.'], 409);
        }

        if ($this->tournoiService->matchDejaJoue($tournoi, $moi->getId(), $adversaire->getId())) {
            return $this->json(['message' => 'Ce match a déjà été joué.'], 409);
        }

        // une demande ou une partie existe déjà pour ce match
        foreach ($em->getRepository(Partie::class)->findBy(['match_en_ligne' => $matchEnLigne]) as $existante) {
            if (in_array($existante->getStatut(), ['en_attente', 'en_cours', 'refusee'], true)) {
                return $this->json(['message' => 'Une demande de partie existe déjà pour ce match.'], 409);
            }
        }

        if ($this->partieActivePour($moi, $em)) {
            return $this->json(['message' => 'Vous avez déjà une partie en attente ou en cours.'], 409);
        }

        if (!$adversaire->estEnLigne()) {
            return $this->json(['message' => $adversaire->getPrenom() . ' n\'est pas connecté pour le moment.'], 409);
        }

        if ($this->partieActivePour($adversaire, $em)) {
            return $this->json(['message' => 'Ce membre a déjà une partie en attente ou en cours.'], 409);
        }

        // le proposeur est blanc jusqu'à l'acceptation, les couleurs sont tirées à ce moment-là
        $partie = new Partie();
        $partie->setJoueurBlancId($moi);
        $partie->setJoueurNoirId($adversaire);
        $partie->setDate(new \DateTime());
        $partie->setClassee(false);
        $partie->setDureeSecondes($matchEnLigne->getDureeSecondes());
        $partie->setCouleurProposeur('hasard');
        $partie->setMatchEnLigne($matchEnLigne);
        $partie->setStatut('en_attente');

        $em->persist($partie);
        $em->flush();

        return $this->json(['message' => 'Demande envoyée.', 'id' => $partie->getId()], 201);
    }

    // Accepte invitation, démarre la partie (durée choisie à la proposition)
    #[Route('/api/jeu/{id<\d+>}/accepter', name: 'api_jeu_accepter', methods: ['POST'])]
    public function accepter(int $id, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $partie = $em->getRepository(Partie::class)->find($id);
        if (!$partie) {
            return $this->json(['message' => 'Invitation introuvable.'], 404);
        }

        if ($partie->getJoueurNoirId()?->getId() !== $moi->getId()) {
            return $this->json(['message' => 'Seul le joueur défié peut accepter cette invitation.'], 403);
        }

        if ($partie->getStatut() !== 'en_attente') {
            return $this->json(['message' => 'Cette invitation n\'est plus en attente.'], 409);
        }

        // les couleurs sont données ici : celui qui a proposé est blanc jusqu'à l'acceptation
        $couleur = $partie->getCouleurProposeur();
        if ($couleur === 'hasard') {
            $couleur = random_int(0, 1) === 0 ? 'blanc' : 'noir';
        }
        if ($couleur === 'noir') {
            $proposeur = $partie->getJoueurBlancId();
            $partie->setJoueurBlancId($partie->getJoueurNoirId());
            $partie->setJoueurNoirId($proposeur);
        }

        // position de départ, format FEN
        $partie->setFen('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1');
        $partie->setCoups([]);
        $partie->setTrait('blanc');
        // sans limite : pas de temps stocké
        $dureeDepart = $partie->getDureeSecondes() > 0 ? $partie->getDureeSecondes() : null;
        $partie->setTempsRestantBlanc($dureeDepart);
        $partie->setTempsRestantNoir($dureeDepart);
        // +5s de marge, le temps que le plateau se charge avant le décompte
        $partie->setDernierCoupLe((new \DateTime())->modify('+5 seconds'));
        $partie->setDernierSignalBlanc(new \DateTime());
        $partie->setDernierSignalNoir(new \DateTime());
        $partie->setStatut('en_cours');

        $em->flush();

        return $this->json(['message' => 'Partie commencée.']);
    }

    // 4 cas selon qui appelle et le statut de la partie :
    // 1. proposeur annule son invitation en_attente -> supprimée direct
    // 2. adversaire refuse -> passe en "refusee" (pas supprimée tout de suite)
    // 3. proposeur ferme le message de refus -> supprimée
    // 4. nettoyage d'une partie terminee une fois vue
    #[Route('/api/jeu/{id<\d+>}', name: 'api_jeu_annuler_invitation', methods: ['DELETE'])]
    public function annulerInvitation(int $id, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $partie = $em->getRepository(Partie::class)->find($id);
        if (!$partie) {
            // déjà supprimée, probablement par l'adversaire en premier. Pas une erreur.
            return $this->json(['message' => 'Déjà supprimée.']);
        }

        $estProposeur = $partie->getJoueurBlancId()?->getId() === $moi->getId();
        $estImplique = $estProposeur || $partie->getJoueurNoirId()?->getId() === $moi->getId();
        if (!$estImplique) {
            return $this->json(['message' => 'Cette partie ne vous concerne pas.'], 403);
        }

        if ($partie->getStatut() === 'en_attente') {
            if ($estProposeur) {
                // cas 1 : j'annule ma propre invitation
                $em->remove($partie);
                $em->flush();
                return $this->json(['message' => 'Invitation annulée.']);
            }

            // cas 2 : je refuse une invitation reçue
            $partie->setStatut('refusee');
            $em->flush();
            return $this->json(['message' => 'Invitation refusée.']);
        }

        if ($partie->getStatut() === 'refusee') {
            // cas 3 : seul le proposeur peut fermer ce message
            if (!$estProposeur) {
                return $this->json(['message' => 'Cette action ne vous concerne pas.'], 403);
            }
            $em->remove($partie);
            $em->flush();
            return $this->json(['message' => 'Supprimée.']);
        }

        if ($partie->getStatut() !== 'terminee') {
            return $this->json(['message' => 'Impossible d\'annuler une partie en cours.'], 409);
        }

        // cas 4 : je ferme le résultat. Je note seulement MA fermeture,
        // l'adversaire garde le résultat jusqu'à ce qu'il ferme aussi.
        if ($partie->getJoueurBlancId()?->getId() === $moi->getId()) {
            $partie->setFermeeParBlanc(true);
        } else {
            $partie->setFermeeParNoir(true);
        }

        if ($partie->isFermeeParBlanc() && $partie->isFermeeParNoir()) {
            $em->remove($partie);
        }
        $em->flush();

        return $this->json(['message' => 'Supprimée.']);
    }

    // Joue un coup. Le navigateur envoie seulement départ, arrivée (et promotion).
    // Le serveur rejoue le coup sur SA position : coup interdit = refusé
    #[Route('/api/jeu/{id<\d+>}/coup', name: 'api_jeu_jouer_coup', methods: ['POST'])]
    public function jouerCoup(int $id, Request $request, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $partie = $em->getRepository(Partie::class)->find($id);
        if (!$partie) {
            return $this->json(['message' => 'Partie introuvable.'], 404);
        }

        if ($partie->getStatut() !== 'en_cours') {
            return $this->json(['message' => 'Cette partie n\'est pas en cours.'], 409);
        }

        $estBlanc = $partie->getJoueurBlancId()?->getId() === $moi->getId();
        $estNoir = $partie->getJoueurNoirId()?->getId() === $moi->getId();
        if (!$estBlanc && !$estNoir) {
            return $this->json(['message' => 'Cette partie ne vous concerne pas.'], 403);
        }

        $maCouleur = $estBlanc ? 'blanc' : 'noir';
        if ($partie->getTrait() !== $maCouleur) {
            return $this->json(['message' => 'Ce n\'est pas votre tour.'], 409);
        }

        $data = json_decode($request->getContent(), true);
        $depart = $data['from'] ?? null;
        $arrivee = $data['to'] ?? null;
        $promotion = $data['promotion'] ?? null;
        $caseValide = static fn ($c) => is_string($c) && preg_match('/^[a-h][1-8]$/', $c) === 1;
        if (!$caseValide($depart) || !$caseValide($arrivee)
            || ($promotion !== null && !in_array($promotion, ['q', 'r', 'b', 'n'], true))) {
            return $this->json(['message' => 'Coup invalide.'], 400);
        }

        // position gardée par le serveur, jamais celle du navigateur
        $echiquier = new Chess($partie->getFen());
        $coupJoue = $echiquier->move(['from' => $depart, 'to' => $arrivee, 'promotion' => $promotion]);
        if ($coupJoue === null) {
            return $this->json(['message' => 'Coup interdit.'], 400);
        }

        // temps réel écoulé depuis le dernier coup, déduit du chrono de celui qui joue
        $maintenant = new \DateTime();
        $dernierCoup = $partie->getDernierCoupLe() ?? $maintenant;
        $secondesEcoulees = $maintenant->getTimestamp() - $dernierCoup->getTimestamp();

        $tempsAvant = $estBlanc ? $partie->getTempsRestantBlanc() : $partie->getTempsRestantNoir();
        $sansLimite = $partie->getDureeSecondes() === 0;
        $nouveauTemps = $sansLimite ? null : ($tempsAvant ?? 600) - $secondesEcoulees;

        if (!$sansLimite && $nouveauTemps <= 0) {
            // temps déjà écoulé, coup ignoré, partie perdue au chrono
            if ($estBlanc) {
                $partie->setTempsRestantBlanc(0);
            } else {
                $partie->setTempsRestantNoir(0);
            }
            $this->marquerTerminee($partie, $estBlanc ? 'noir' : 'blanc', $em);

            return $this->json($this->formaterPartie($partie, $moi));
        }

        if ($estBlanc) {
            $partie->setTempsRestantBlanc($nouveauTemps);
        } else {
            $partie->setTempsRestantNoir($nouveauTemps);
        }

        $coups = $partie->getCoups() ?? [];
        $coups[] = $coupJoue->san;

        $partie->setFen($echiquier->fen());
        $partie->setCoups($coups);
        $partie->setTrait($maCouleur === 'blanc' ? 'noir' : 'blanc');
        $partie->setDernierCoupLe($maintenant);

        // jouer un coup = preuve de présence, met à jour le signal aussi
        if ($estBlanc) {
            $partie->setDernierSignalBlanc($maintenant);
        } else {
            $partie->setDernierSignalNoir($maintenant);
        }

        // fin de partie décidée par le serveur (mat, pat, nulle), jamais par le navigateur
        $fin = $this->resultatFinDePartie($echiquier, $coups, $maCouleur);
        if ($fin !== null) {
            $this->marquerTerminee($partie, $fin, $em);
        } else {
            $em->flush();
        }

        return $this->json($this->formaterPartie($partie, $moi));
    }

    // Regarde si la partie est finie après le coup. Renvoie 'blanc', 'noir', 'nul' ou null.
    private function resultatFinDePartie(Chess $echiquier, array $coups, string $joueurDuCoup): ?string
    {
        if ($echiquier->inCheckmate()) {
            return $joueurDuCoup;
        }
        if ($echiquier->inDraw()) {
            return 'nul';
        }

        // triple répétition : la bibliothèque la voit un coup trop tard,
        // on compte nous-mêmes les positions en rejouant la partie depuis le début
        $rejoue = new Chess();
        $cle = static fn (Chess $c): string => implode(' ', array_slice(explode(' ', $c->fen()), 0, 4));
        $vues = [$cle($rejoue) => 1];
        foreach ($coups as $san) {
            if ($rejoue->move($san) === null) {
                return null;
            }
            $k = $cle($rejoue);
            $vues[$k] = ($vues[$k] ?? 0) + 1;
            if ($vues[$k] >= 3) {
                return 'nul';
            }
        }
        return null;
    }

    // signal de présence, dit "je suis là". Met à jour le signal de sa propre couleur seulement
    #[Route('/api/jeu/{id<\d+>}/signal', name: 'api_jeu_signal', methods: ['POST'])]
    public function signal(int $id, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $partie = $em->getRepository(Partie::class)->find($id);
        if (!$partie || $partie->getStatut() !== 'en_cours') {
            return $this->json(['message' => 'Rien à signaler.']);
        }

        $estBlanc = $partie->getJoueurBlancId()?->getId() === $moi->getId();
        $estNoir = $partie->getJoueurNoirId()?->getId() === $moi->getId();
        if (!$estBlanc && !$estNoir) {
            return $this->json(['message' => 'Cette partie ne vous concerne pas.'], 403);
        }

        if ($estBlanc) {
            $partie->setDernierSignalBlanc(new \DateTime());
        } else {
            $partie->setDernierSignalNoir(new \DateTime());
        }
        $em->flush();

        return $this->json(['message' => 'Signal reçu.']);
    }

    // signale adversaire déco (pas de signal depuis 20s)
    // revérifié côté serveur avant de faire gagner
    #[Route('/api/jeu/{id<\d+>}/deconnexion', name: 'api_jeu_deconnexion', methods: ['POST'])]
    public function declarerDeconnexion(int $id, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $partie = $em->getRepository(Partie::class)->find($id);
        if (!$partie) {
            return $this->json(['message' => 'Partie introuvable.'], 404);
        }

        $estBlanc = $partie->getJoueurBlancId()?->getId() === $moi->getId();
        $estNoir = $partie->getJoueurNoirId()?->getId() === $moi->getId();
        if (!$estBlanc && !$estNoir) {
            return $this->json(['message' => 'Cette partie ne vous concerne pas.'], 403);
        }

        if ($partie->getStatut() !== 'en_cours') {
            return $this->json($this->formaterPartie($partie, $moi));
        }

        // signal de l'adversaire, pas le sien
        $dernierSignalAdversaire = $estBlanc ? $partie->getDernierSignalNoir() : $partie->getDernierSignalBlanc();
        $reference = $dernierSignalAdversaire ?? $partie->getDernierCoupLe() ?? new \DateTime();
        $secondesDepuisSignal = (new \DateTime())->getTimestamp() - $reference->getTimestamp();

        if ($secondesDepuisSignal < 20) {
            // fausse alerte, pas vraiment déco
            return $this->json($this->formaterPartie($partie, $moi));
        }

        $gagnant = $estBlanc ? 'blanc' : 'noir';
        $this->marquerTerminee($partie, $gagnant, $em);

        return $this->json($this->formaterPartie($partie, $moi));
    }

    // signale temps écoulé. N'importe quel joueur peut l'appeler
    // (utile si l'autre a fermé l'onglet)
    // revérifié côté serveur, jamais confiance au navigateur
    #[Route('/api/jeu/{id<\d+>}/temps-ecoule', name: 'api_jeu_temps_ecoule', methods: ['POST'])]
    public function tempsEcoule(int $id, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $partie = $em->getRepository(Partie::class)->find($id);
        if (!$partie) {
            return $this->json(['message' => 'Partie introuvable.'], 404);
        }

        $estImplique = $partie->getJoueurBlancId()?->getId() === $moi->getId()
            || $partie->getJoueurNoirId()?->getId() === $moi->getId();
        if (!$estImplique) {
            return $this->json(['message' => 'Cette partie ne vous concerne pas.'], 403);
        }

        if ($partie->getStatut() !== 'en_cours') {
            // déjà terminée (mat ou autre signal juste avant), pas une erreur
            return $this->json($this->formaterPartie($partie, $moi));
        }

        if ($partie->getDureeSecondes() === 0) {
            // sans limite de temps, rien à signaler
            return $this->json($this->formaterPartie($partie, $moi));
        }

        $couleurAuTrait = $partie->getTrait();
        $tempsStocke = $couleurAuTrait === 'blanc' ? $partie->getTempsRestantBlanc() : $partie->getTempsRestantNoir();
        $dernierCoup = $partie->getDernierCoupLe() ?? new \DateTime();
        $secondesEcoulees = (new \DateTime())->getTimestamp() - $dernierCoup->getTimestamp();
        $tempsReel = ($tempsStocke ?? 600) - $secondesEcoulees;

        if ($tempsReel > 0) {
            // fausse alerte, horloge du navigateur en avance
            return $this->json($this->formaterPartie($partie, $moi));
        }

        $gagnant = $couleurAuTrait === 'blanc' ? 'noir' : 'blanc';
        if ($couleurAuTrait === 'blanc') {
            $partie->setTempsRestantBlanc(0);
        } else {
            $partie->setTempsRestantNoir(0);
        }
        $this->marquerTerminee($partie, $gagnant, $em);

        return $this->json($this->formaterPartie($partie, $moi));
    }

    // Ne termine plus rien : le serveur termine la partie dans jouerCoup().
    // Renvoie l'état si la partie est déjà terminée, sinon refuse (409).
    #[Route('/api/jeu/{id<\d+>}/terminer', name: 'api_jeu_terminer', methods: ['POST'])]
    public function terminer(int $id, Request $request, EntityManagerInterface $em): JsonResponse
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $partie = $em->getRepository(Partie::class)->find($id);
        if (!$partie) {
            return $this->json(['message' => 'Partie introuvable.'], 404);
        }

        $estImplique = $partie->getJoueurBlancId()?->getId() === $moi->getId()
            || $partie->getJoueurNoirId()?->getId() === $moi->getId();
        if (!$estImplique) {
            return $this->json(['message' => 'Cette partie ne vous concerne pas.'], 403);
        }

        if ($partie->getStatut() === 'terminee') {
            return $this->json($this->formaterPartie($partie, $moi));
        }

        // le résultat ne vient plus du navigateur : le serveur termine la partie lui-même après chaque coup
        return $this->json(['message' => 'La fin de partie est décidée par le serveur.'], 409);
    }
}
