<?php

namespace App\Service;

// jeton à usage unique (reset mdp, changement email), 32 octets aléatoires
class GenerateurTokenService
{
    public function generer(): string
    {
        return bin2hex(random_bytes(32));
    }

    // empreinte du jeton (calcul à sens unique) : c'est elle qui est gardée en base,
    // le jeton lui-même n'existe que dans l'email
    public function hacher(string $token): string
    {
        return hash('sha256', $token);
    }
}
