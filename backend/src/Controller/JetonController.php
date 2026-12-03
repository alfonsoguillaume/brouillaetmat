<?php

namespace App\Controller;

use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

// Déconnexion : supprime le jeton de renouvellement en base.
// Route publique : le jeton envoyé sert de preuve, et un jeton inconnu ne fait rien.
class JetonController extends AbstractController
{
    #[Route('/api/token/invalider', name: 'api_token_invalider', methods: ['POST'])]
    public function invalider(Request $request, RefreshTokenManagerInterface $gestionnaire): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $jeton = $data['refresh_token'] ?? null;

        if (is_string($jeton) && $jeton !== '') {
            $refreshToken = $gestionnaire->get($jeton);
            if ($refreshToken !== null) {
                $gestionnaire->delete($refreshToken);
            }
        }

        return $this->json(['message' => 'Déconnecté.']);
    }
}
