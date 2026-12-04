<?php


namespace App\Controller;

use App\Entity\Article;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

class ArticleController extends AbstractController
{
    private const DOSSIER_PHOTOS = __DIR__ . '/../../public/uploads/articles';
    private const TYPES_AUTORISES = ['image/jpeg', 'image/png', 'image/webp'];
    private const TAILLE_MAX_OCTETS = 5 * 1024 * 1024; // 5 Mo

    // Liste des articles, plus récent au plus ancien. Route publique,
    // flou de la photo géré côté Angular
    #[Route('/api/articles', name: 'api_articles_liste', methods: ['GET'])]
    public function liste(EntityManagerInterface $em): JsonResponse
    {
        $articles = $em->getRepository(Article::class)->findBy([], ['date_creation' => 'DESC']);

        $resultat = array_map(fn(Article $article) => $this->formaterArticle($article), $articles);

        return $this->json($resultat);
    }

    // Détail d'un article
    #[Route('/api/articles/{id<\d+>}', name: 'api_article_detail', methods: ['GET'])]
    public function detail(int $id, EntityManagerInterface $em): JsonResponse
    {
        $article = $em->getRepository(Article::class)->find($id);

        if (!$article) {
            return $this->json(['message' => 'Article introuvable.'], 404);
        }

        return $this->json($this->formaterArticle($article));
    }

    // Crée un article (gestionnaires). Multipart à cause de la photo
    #[Route('/api/articles', name: 'api_article_creer', methods: ['POST'])]
    public function creer(Request $request, EntityManagerInterface $em, SluggerInterface $slugger): JsonResponse
    {
        $titre = $request->request->get('titre');
        $contenu = $request->request->get('contenu');

        if (empty($titre) || empty($contenu)) {
            return $this->json(['message' => 'Le titre et le contenu sont obligatoires.'], 400);
        }

        if (mb_strlen($titre) > 255) {
            return $this->json(['message' => 'Le titre ne doit pas dépasser 255 caractères.'], 400);
        }

        /** @var Utilisateur $utilisateur */
        $utilisateur = $this->getUser();

        $article = new Article();
        $article->setTitre($titre);
        $article->setContenu($contenu);
        $article->setDateCreation(new \DateTime());
        $article->setAuteurId($utilisateur);

        $fichierPhoto = $request->files->get('photo');
        if ($fichierPhoto) {
            $description = $this->lireDescriptionPhoto($request);
            if ($description instanceof JsonResponse) {
                return $description;
            }
            $resultat = $this->enregistrerPhoto($fichierPhoto, $slugger);
            if ($resultat instanceof JsonResponse) {
                return $resultat;
            }
            $article->setPhoto($resultat);
            $article->setPhotoDescription($description);
        }

        $em->persist($article);
        $em->flush();

        return $this->json(['message' => 'Article publié.', 'id' => $article->getId()], 201);
    }

    // Modifie un article (gestionnaires)
    #[Route('/api/articles/{id<\d+>}', name: 'api_article_modifier', methods: ['POST'])]
    public function modifier(int $id, Request $request, EntityManagerInterface $em, SluggerInterface $slugger): JsonResponse
    {
        $article = $em->getRepository(Article::class)->find($id);
        if (!$article) {
            return $this->json(['message' => 'Article introuvable.'], 404);
        }

        $titre = $request->request->get('titre');
        $contenu = $request->request->get('contenu');

        if (empty($titre) || empty($contenu)) {
            return $this->json(['message' => 'Le titre et le contenu sont obligatoires.'], 400);
        }

        if (mb_strlen($titre) > 255) {
            return $this->json(['message' => 'Le titre ne doit pas dépasser 255 caractères.'], 400);
        }

        /** @var Utilisateur $utilisateur */
        $utilisateur = $this->getUser();

        $article->setTitre($titre);
        $article->setContenu($contenu);
        $article->setModificateurId($utilisateur);
        $article->setDateModification(new \DateTime());

        $fichierPhoto = $request->files->get('photo');

        // description obligatoire dès qu'il y a une photo (nouvelle ou déjà là)
        if ($fichierPhoto || $article->getPhoto()) {
            $description = $this->lireDescriptionPhoto($request);
            if ($description instanceof JsonResponse) {
                return $description;
            }
            $article->setPhotoDescription($description);
        }

        if ($fichierPhoto) {
            $resultat = $this->enregistrerPhoto($fichierPhoto, $slugger);
            if ($resultat instanceof JsonResponse) {
                return $resultat;
            }
            $this->supprimerAnciennePhoto($article->getPhoto());
            $article->setPhoto($resultat);
        }

        $em->flush();

        return $this->json(['message' => 'Article mis à jour.']);
    }

    // Supprime un article (+ photo si elle existe)
    #[Route('/api/articles/{id<\d+>}', name: 'api_article_supprimer', methods: ['DELETE'])]
    public function supprimer(int $id, EntityManagerInterface $em): JsonResponse
    {
        $article = $em->getRepository(Article::class)->find($id);
        if (!$article) {
            return $this->json(['message' => 'Article introuvable.'], 404);
        }

        $this->supprimerAnciennePhoto($article->getPhoto());

        $em->remove($article);
        $em->flush();

        return $this->json(['message' => 'Article supprimé.']);
    }

    // Article -> tableau JSON, avec juste le nom de l'auteur/modificateur
    private function formaterArticle(Article $article): array
    {
        return [
            'id' => $article->getId(),
            'titre' => $article->getTitre(),
            'contenu' => $article->getContenu(),
            'photo' => $article->getPhoto(),
            'photo_description' => $article->getPhotoDescription(),
            'date_creation' => $article->getDateCreation()->format('Y-m-d H:i:s'),
            'auteur' => $article->getAuteurId()?->getPrenom() . ' ' . $article->getAuteurId()?->getNom(),
            'modificateur' => $article->getModificateurId()
                ? $article->getModificateurId()->getPrenom() . ' ' . $article->getModificateurId()->getNom()
                : null,
            'date_modification' => $article->getDateModification()?->format('Y-m-d H:i:s'),
        ];
    }

    // Lit la description de la photo : obligatoire, 255 caractères maximum
    private function lireDescriptionPhoto(Request $request): string|JsonResponse
    {
        $description = trim((string) $request->request->get('photo_description', ''));

        if ($description === '') {
            return $this->json(['message' => 'La description de la photo est obligatoire.'], 400);
        }
        if (mb_strlen($description) > 255) {
            return $this->json(['message' => 'La description de la photo ne doit pas dépasser 255 caractères.'], 400);
        }

        return $description;
    }

    // Valide et enregistre la photo, renvoie le nom généré ou une erreur
    private function enregistrerPhoto($fichier, SluggerInterface $slugger): string|JsonResponse
    {
        if (!in_array($fichier->getMimeType(), self::TYPES_AUTORISES, true)) {
            return $this->json(['message' => 'La photo doit être au format JPEG, PNG ou WebP.'], 400);
        }

        if ($fichier->getSize() > self::TAILLE_MAX_OCTETS) {
            return $this->json(['message' => 'La photo ne doit pas dépasser 5 Mo.'], 400);
        }

        $nomOriginal = pathinfo($fichier->getClientOriginalName(), PATHINFO_FILENAME);
        $nomSecurise = $slugger->slug($nomOriginal);
        $nouveauNom = $nomSecurise . '-' . uniqid() . '.' . $fichier->guessExtension();

        try {
            $fichier->move(self::DOSSIER_PHOTOS, $nouveauNom);
        } catch (FileException $e) {
            return $this->json(['message' => 'Erreur lors de l\'enregistrement de la photo.'], 500);
        }

        return $nouveauNom;
    }

    private function supprimerAnciennePhoto(?string $nomFichier): void
    {
        if ($nomFichier && file_exists(self::DOSSIER_PHOTOS . '/' . $nomFichier)) {
            unlink(self::DOSSIER_PHOTOS . '/' . $nomFichier);
        }
    }
}
