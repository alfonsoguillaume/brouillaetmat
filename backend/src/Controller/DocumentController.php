<?php

namespace App\Controller;

use App\Entity\Document;
use App\Entity\Dossier;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

// Routes réservées aux admins (security.yaml)
class DocumentController extends AbstractController
{
    // hors de public/, inaccessible par URL directe
    // seul passage possible: route /telecharger (vérifie le rôle)
    private const DOSSIER_DOCUMENTS = __DIR__ . '/../../var/uploads/documents';
    private const TYPES_AUTORISES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'image/jpeg',
        'image/png',
    ];
    private const TAILLE_MAX_OCTETS = 10 * 1024 * 1024; // 10 Mo

    // Documents d'un dossier (?dossier_id=5), ou racine si rien fourni
    #[Route('/api/documents', name: 'api_documents_liste', methods: ['GET'])]
    public function liste(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $dossierId = $request->query->get('dossier_id');

        $qb = $em->getRepository(Document::class)->createQueryBuilder('d')
            ->orderBy('d.date_ajout', 'DESC');

        if ($dossierId) {
            $qb->where('d.dossier_id = :dossierId')->setParameter('dossierId', $dossierId);
        } else {
            $qb->where('d.dossier_id IS NULL');
        }

        $documents = $qb->getQuery()->getResult();

        $resultat = array_map(fn(Document $document) => [
            'id' => $document->getId(),
            'nom' => $document->getNom(),
            'fichier' => $document->getFichier(),
            'date_ajout' => $document->getDateAjout()->format('Y-m-d H:i:s'),
            'ajoute_par' => $document->getAjouteParId()?->getPrenom() . ' ' . $document->getAjouteParId()?->getNom(),
        ], $documents);

        return $this->json($resultat);
    }

    // Liste des dossiers + nombre de documents
    #[Route('/api/documents/dossiers', name: 'api_dossiers_liste', methods: ['GET'])]
    public function listeDossiers(EntityManagerInterface $em): JsonResponse
    {
        $dossiers = $em->getRepository(Dossier::class)->findBy([], ['nom' => 'ASC']);

        $resultat = array_map(fn(Dossier $dossier) => [
            'id' => $dossier->getId(),
            'nom' => $dossier->getNom(),
            'nombre_documents' => $dossier->getDocuments()->count(),
        ], $dossiers);

        return $this->json($resultat);
    }

    // Crée un dossier vide
    #[Route('/api/documents/dossiers', name: 'api_dossier_creer', methods: ['POST'])]
    public function creerDossier(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (empty($data['nom'])) {
            return $this->json(['message' => 'Le nom du dossier est obligatoire.'], 400);
        }

        if (!is_string($data['nom']) || mb_strlen($data['nom']) > 255) {
            return $this->json(['message' => 'Le nom du dossier ne doit pas dépasser 255 caractères.'], 400);
        }

        /** @var Utilisateur $utilisateur */
        $utilisateur = $this->getUser();

        $dossier = new Dossier();
        $dossier->setNom($data['nom']);
        $dossier->setDateCreation(new \DateTime());
        $dossier->setCreeParId($utilisateur);

        $em->persist($dossier);
        $em->flush();

        return $this->json(['message' => 'Dossier créé.', 'id' => $dossier->getId()], 201);
    }

    // Supprime un dossier ET son contenu (fichiers inclus)
    // confirmation déjà faite côté Angular avant d'arriver ici
    #[Route('/api/documents/dossiers/{id<\d+>}', name: 'api_dossier_supprimer', methods: ['DELETE'])]
    public function supprimerDossier(int $id, EntityManagerInterface $em): JsonResponse
    {
        $dossier = $em->getRepository(Dossier::class)->find($id);
        if (!$dossier) {
            return $this->json(['message' => 'Dossier introuvable.'], 404);
        }

        foreach ($dossier->getDocuments() as $document) {
            $cheminFichier = self::DOSSIER_DOCUMENTS . '/' . $document->getFichier();
            if (file_exists($cheminFichier)) {
                unlink($cheminFichier);
            }
            $em->remove($document);
        }

        $em->remove($dossier);
        $em->flush();

        return $this->json(['message' => 'Dossier et son contenu supprimés.']);
    }

    // Ajoute un document (multipart: nom + fichier)
    #[Route('/api/documents', name: 'api_document_ajouter', methods: ['POST'])]
    public function ajouter(Request $request, EntityManagerInterface $em, SluggerInterface $slugger): JsonResponse
    {
        $nom = $request->request->get('nom');
        $fichier = $request->files->get('fichier');

        if (empty($nom)) {
            return $this->json(['message' => 'Le nom du document est obligatoire.'], 400);
        }

        if (mb_strlen($nom) > 255) {
            return $this->json(['message' => 'Le nom du document ne doit pas dépasser 255 caractères.'], 400);
        }

        if (!$fichier) {
            return $this->json(['message' => 'Un fichier est obligatoire.'], 400);
        }

        if (!in_array($fichier->getMimeType(), self::TYPES_AUTORISES, true)) {
            return $this->json(['message' => 'Format de fichier non autorisé (PDF, Word, Excel ou image uniquement).'], 400);
        }

        if ($fichier->getSize() > self::TAILLE_MAX_OCTETS) {
            return $this->json(['message' => 'Le fichier ne doit pas dépasser 10 Mo.'], 400);
        }

        $nomOriginal = pathinfo($fichier->getClientOriginalName(), PATHINFO_FILENAME);
        $nomSecurise = $slugger->slug($nomOriginal);
        $nouveauNom = $nomSecurise . '-' . uniqid() . '.' . $fichier->guessExtension();

        try {
            $fichier->move(self::DOSSIER_DOCUMENTS, $nouveauNom);
        } catch (FileException $e) {
            return $this->json(['message' => 'Erreur lors de l\'enregistrement du fichier.'], 500);
        }

        /** @var Utilisateur $utilisateur */
        $utilisateur = $this->getUser();

        $document = new Document();
        $document->setNom($nom);
        $document->setFichier($nouveauNom);
        $document->setDateAjout(new \DateTime());
        $document->setAjouteParId($utilisateur);

        $dossierId = $request->request->get('dossier_id');
        if ($dossierId) {
            $dossier = $em->getRepository(Dossier::class)->find($dossierId);
            if ($dossier) {
                $document->setDossierId($dossier);
            }
        }

        $em->persist($document);
        $em->flush();

        return $this->json(['message' => 'Document ajouté.', 'id' => $document->getId()], 201);
    }

    // Sert le fichier, rôle déjà vérifié par le firewall
    // seul moyen d'accéder au contenu
    #[Route('/api/documents/{id<\d+>}/telecharger', name: 'api_document_telecharger', methods: ['GET'])]
    public function telecharger(int $id, EntityManagerInterface $em): Response
    {
        $document = $em->getRepository(Document::class)->find($id);
        if (!$document) {
            return $this->json(['message' => 'Document introuvable.'], 404);
        }

        $chemin = self::DOSSIER_DOCUMENTS . '/' . $document->getFichier();
        if (!file_exists($chemin)) {
            return $this->json(['message' => 'Fichier introuvable sur le serveur.'], 404);
        }

        // nom du fichier téléchargé : sans / ni \ (sinon erreur), version simple en secours pour les vieux navigateurs
        $nomTelechargement = str_replace(['/', '\\'], '-', $document->getNom())
            . '.' . pathinfo($document->getFichier(), PATHINFO_EXTENSION);

        $reponse = new BinaryFileResponse($chemin);
        $reponse->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $nomTelechargement,
            preg_replace('/[^A-Za-z0-9._ -]/', '_', $nomTelechargement)
        );

        return $reponse;
    }

    // Supprime un document (+ fichier sur le disque)
    #[Route('/api/documents/{id<\d+>}', name: 'api_document_supprimer', methods: ['DELETE'])]
    public function supprimer(int $id, EntityManagerInterface $em): JsonResponse
    {
        $document = $em->getRepository(Document::class)->find($id);
        if (!$document) {
            return $this->json(['message' => 'Document introuvable.'], 404);
        }

        $cheminFichier = self::DOSSIER_DOCUMENTS . '/' . $document->getFichier();
        if (file_exists($cheminFichier)) {
            unlink($cheminFichier);
        }

        $em->remove($document);
        $em->flush();

        return $this->json(['message' => 'Document supprimé.']);
    }
}
