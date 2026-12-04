<?php

namespace App\Service;

// vérifie que les champs envoyés sont du texte et pas trop longs (sinon la base refuse et c'est une erreur 500)
class LongueurTexteService
{
    /**
     * @param array $data    champs envoyés par le navigateur
     * @param array $limites nom du champ => nombre de caractères maximum
     * @return string|null message d'erreur, ou null si tout est bon
     */
    public function erreur(array $data, array $limites): ?string
    {
        foreach ($limites as $champ => $maximum) {
            if (!isset($data[$champ])) {
                continue;
            }

            if (!is_string($data[$champ])) {
                return "Le champ \"$champ\" n'est pas valide.";
            }

            if (mb_strlen($data[$champ]) > $maximum) {
                return "Le champ \"$champ\" ne doit pas dépasser $maximum caractères.";
            }
        }

        return null;
    }
}
