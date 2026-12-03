<?php

namespace App\Command;

use App\Entity\Probleme;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

// Importe les problèmes du fichier CSV choisi dans la table probleme.
// Peut être relancée sans risque : un problème déjà présent est ignoré.
//
// usage: php bin/console app:importer-problemes donnees/problemes_selection.csv
#[AsCommand(
    name: 'app:importer-problemes',
    description: 'Importe des problèmes d\'échecs (CSV Lichess) dans la base'
)]
class ImporterProblemesCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('fichier', InputArgument::REQUIRED, 'Chemin du fichier CSV');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $chemin = $input->getArgument('fichier');
        if (!is_file($chemin) || ($fichier = fopen($chemin, 'r')) === false) {
            $io->error('Fichier introuvable : ' . $chemin);

            return Command::FAILURE;
        }

        // identifiants déjà en base
        $existants = array_flip(array_column(
            $this->em->createQuery('SELECT p.identifiant_lichess AS id FROM ' . Probleme::class . ' p')->getArrayResult(),
            'id'
        ));

        fgetcsv($fichier, 0, ',', '"', ''); // ligne des titres
        $ajoutes = 0;
        $ignores = 0;

        while (($ligne = fgetcsv($fichier, 0, ',', '"', '')) !== false) {
            if (count($ligne) < 5) {
                continue;
            }
            [$identifiant, $fen, $coups, $difficulte, $themes] = $ligne;

            // il faut au moins le coup de l'adversaire et une réponse du joueur
            if (isset($existants[$identifiant]) || count(explode(' ', $coups)) < 2) {
                $ignores++;
                continue;
            }

            $probleme = (new Probleme())
                ->setIdentifiantLichess($identifiant)
                ->setFen($fen)
                ->setCoups($coups)
                ->setDifficulte((int) $difficulte)
                ->setThemes($themes !== '' ? $themes : null);
            $this->em->persist($probleme);
            $existants[$identifiant] = true;
            $ajoutes++;
        }
        fclose($fichier);

        $this->em->flush();
        $io->success(sprintf('%d problèmes ajoutés, %d ignorés.', $ajoutes, $ignores));

        return Command::SUCCESS;
    }
}
