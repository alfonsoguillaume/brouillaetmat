import {ChangeDetectorRef, Component, inject, OnDestroy} from '@angular/core';
import {Router} from '@angular/router';
import {DatePipe} from '@angular/common';
import {FormBuilder, FormGroup, ReactiveFormsModule, Validators} from '@angular/forms';
import {
  MatchEnLigneJoueur,
  MatchPlanifie,
  MembreLeger,
  ParticipantTournoi,
  TournoiArchive,
  TournoiDetail,
  TournoiListe,
  TournoisService,
} from '../services/tournois.service';
import {AuthService} from '../services/auth.service';
import {JeuService} from '../services/jeu.service';
import {ModaleDirective} from '../directives/modale.directive';
import {CliquableDirective} from '../directives/cliquable.directive';

@Component({
  selector: 'app-tournois-component',
  standalone: true,
  imports: [ModaleDirective, CliquableDirective, DatePipe, ReactiveFormsModule],
  templateUrl: './tournois-component.html',
  styleUrl: './tournois-component.css',
})
export class TournoisComponent implements OnDestroy {
  private tournoisService = inject(TournoisService);
  private authService = inject(AuthService);
  private fb = inject(FormBuilder);
  private cdr = inject(ChangeDetectorRef);
  private jeuService = inject(JeuService);
  private router = inject(Router);

  tournois: TournoiListe[] = [];
  tournoisArchive: TournoiArchive[] = [];
  membresDisponibles: MembreLeger[] = [];

  // date du jour en YYYY-MM-DD, empêche de choisir une date passée
  dateMin = new Date().toISOString().split('T')[0];

  constructor() {
    this.chargerTournois();
    this.chargerArchive();
    this.chargerMembresDisponibles();

    // matchs en ligne : rafraîchi régulièrement (demande reçue, adversaire connecté...)
    this.chargerMesMatchsEnLigne();
    this.intervalMatchs = setInterval(() => {
      this.chargerMesMatchsEnLigne();
      // liste des matchs ouverte par l'admin : à jour aussi
      if (this.tournoiSelectionne?.statut === 'en_cours') {
        this.chargerMatchsPlanifies(this.tournoiSelectionne.id);
      }
    }, 4000);
  }

  ngOnDestroy(): void {
    if (this.intervalMatchs) {
      clearInterval(this.intervalMatchs);
    }
  }

  estAdmin(): boolean {
    return this.authService.isAdmin();
  }

  private chargerTournois(): void {
    this.tournoisService.liste().subscribe({
      next: (data) => {
        this.tournois = data;
        this.cdr.detectChanges();
      }
    });
  }

  private chargerArchive(): void {
    this.tournoisService.listeAnnules().subscribe({
      next: (data) => {
        this.tournoisArchive = data;
        this.cdr.detectChanges();
      }
    });
  }

  // ---------- Détail d'un tournoi archivé (annulé ou terminé) ----------

  archiveSelectionnee: TournoiArchive | null = null;
  // rempli que si terminé, classement final via la même route de détail
  archiveDetailComplet: TournoiDetail | null = null;

  ouvrirDetailArchive(t: TournoiArchive): void {
    this.archiveSelectionnee = t;
    this.archiveDetailComplet = null;

    if (t.statut === 'termine') {
      this.tournoisService.detail(t.id).subscribe({
        next: (data) => {
          this.archiveDetailComplet = data;
          this.cdr.detectChanges();
        }
      });
    }
  }

  fermerDetailArchive(): void {
    this.archiveSelectionnee = null;
    this.archiveDetailComplet = null;
  }

  // classement trié du meilleur au moins bon
  get classementTrie(): ParticipantTournoi[] {
    if (!this.archiveDetailComplet) {
      return [];
    }
    return [...this.archiveDetailComplet.participants].sort(
      (a, b) => parseFloat(b.resultat ?? '0') - parseFloat(a.resultat ?? '0')
    );
  }

  // même tri pour la modale d'un tournoi actif (utile s'il passe à termine pendant qu'on regarde)
  get classementTrieActif(): ParticipantTournoi[] {
    if (!this.tournoiSelectionne) {
      return [];
    }
    return [...this.tournoiSelectionne.participants].sort(
      (a, b) => parseFloat(b.resultat ?? '0') - parseFloat(a.resultat ?? '0')
    );
  }

  private chargerMembresDisponibles(): void {
    this.tournoisService.membresDisponibles().subscribe({
      next: (data) => {
        this.membresDisponibles = data;
        this.cdr.detectChanges();
      }
    });
  }

  // ---------- Création d'un tournoi ----------

  modaleCreationOuverte = false;
  messagesErreursCreation: string[] = [];
  creationEnCours = false;

  creationForm: FormGroup = this.fb.group({
    nom: ['', Validators.required],
    date: ['', Validators.required],
  });

  ouvrirModaleCreation(): void {
    this.creationForm.reset();
    this.messagesErreursCreation = [];
    this.modaleCreationOuverte = true;
  }

  fermerModaleCreation(): void {
    this.modaleCreationOuverte = false;
  }

  creerTournoi(): void {
    if (this.creationEnCours) {
      return;
    }

    this.messagesErreursCreation = [];

    const messages: string[] = [];
    if (this.creationForm.get('nom')?.errors?.['required']) {
      messages.push('Remplissez le nom du tournoi.');
    }
    if (this.creationForm.get('date')?.errors?.['required']) {
      messages.push('Choisissez une date.');
    }
    if (messages.length > 0) {
      this.messagesErreursCreation = messages;
      this.cdr.detectChanges();
      return;
    }

    const {nom, date} = this.creationForm.value;

    if (date < this.dateMin) {
      this.messagesErreursCreation = ['La date du tournoi ne peut pas être dans le passé.'];
      this.cdr.detectChanges();
      return;
    }

    this.creationEnCours = true;

    this.tournoisService.creer(nom, date).subscribe({
      next: () => {
        this.creationEnCours = false;
        this.fermerModaleCreation();
        this.chargerTournois();
        this.cdr.detectChanges();
      },
      error: (err) => {
        this.creationEnCours = false;
        this.messagesErreursCreation = [err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.'];
        this.cdr.detectChanges();
      },
    });
  }

  // ---------- Détail d'un tournoi ----------

  tournoiSelectionne: TournoiDetail | null = null;
  modeEditionInfos = false;
  messagesErreursEdition: string[] = [];
  editionEnCours = false;

  editionForm: FormGroup = this.fb.group({
    nom: ['', Validators.required],
    date: ['', Validators.required],
  });

  ouvrirDetail(tournoi: TournoiListe): void {
    this.tournoisService.detail(tournoi.id).subscribe({
      next: (data) => {
        this.tournoiSelectionne = data;
        this.modeEditionInfos = false;
        this.messageErreurParticipant = '';
        this.participantChoisi = '';
        this.cdr.detectChanges();

        if (data.statut === 'en_cours') {
          this.chargerMatchsPlanifies(tournoi.id);
        }
      }
    });
  }

  matchsPlanifies: MatchPlanifie[] = [];

  private chargerMatchsPlanifies(tournoiId: number): void {
    this.tournoisService.listeMatchs(tournoiId).subscribe({
      next: (data) => {
        this.matchsPlanifies = data;
        this.cdr.detectChanges();
      }
    });
  }

  fermerDetail(): void {
    this.tournoiSelectionne = null;
    this.modeEditionInfos = false;
    this.matchsPlanifies = [];
  }

  private rechargerDetail(): void {
    if (!this.tournoiSelectionne) {
      return;
    }
    this.tournoisService.detail(this.tournoiSelectionne.id).subscribe({
      next: (data) => {
        this.tournoiSelectionne = data;
        this.cdr.detectChanges();
      }
    });
  }

  // ---------- Modifier nom/date ----------

  basculerModeEdition(): void {
    if (!this.tournoiSelectionne) {
      return;
    }
    this.editionForm.setValue({
      nom: this.tournoiSelectionne.nom,
      date: this.tournoiSelectionne.date,
    });
    this.messagesErreursEdition = [];
    this.modeEditionInfos = true;
  }

  annulerEditionForm(): void {
    this.modeEditionInfos = false;
  }

  enregistrerEdition(): void {
    if (!this.tournoiSelectionne || this.editionEnCours) {
      return;
    }

    this.messagesErreursEdition = [];

    const messages: string[] = [];
    if (this.editionForm.get('nom')?.errors?.['required']) {
      messages.push('Remplissez le nom du tournoi.');
    }
    if (this.editionForm.get('date')?.errors?.['required']) {
      messages.push('Choisissez une date.');
    }
    if (messages.length > 0) {
      this.messagesErreursEdition = messages;
      this.cdr.detectChanges();
      return;
    }

    const {nom, date} = this.editionForm.value;

    if (date < this.dateMin) {
      this.messagesErreursEdition = ['La date du tournoi ne peut pas être dans le passé.'];
      this.cdr.detectChanges();
      return;
    }

    this.editionEnCours = true;

    this.tournoisService.modifier(this.tournoiSelectionne.id, nom, date).subscribe({
      next: () => {
        this.editionEnCours = false;
        this.modeEditionInfos = false;
        this.rechargerDetail();
        this.chargerTournois();
      },
      error: (err) => {
        this.editionEnCours = false;
        this.messagesErreursEdition = [err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.'];
        this.cdr.detectChanges();
      },
    });
  }

  // ---------- Gestion des participants (avant lancement) ----------

  participantChoisi = '';
  messageErreurParticipant = '';

  get participantsDisponiblesPourAjout(): MembreLeger[] {
    if (!this.tournoiSelectionne) {
      return [];
    }
    const idsDejaInscrits = this.tournoiSelectionne.participants.map(p => p.utilisateur_id);
    return this.membresDisponibles.filter(m => !idsDejaInscrits.includes(m.id));
  }

  onParticipantChange(valeur: string): void {
    this.participantChoisi = valeur;
  }

  ajouterParticipant(): void {
    if (!this.tournoiSelectionne || !this.participantChoisi) {
      return;
    }

    this.messageErreurParticipant = '';

    this.tournoisService.inscrireParticipant(this.tournoiSelectionne.id, +this.participantChoisi).subscribe({
      next: () => {
        this.participantChoisi = '';
        this.rechargerDetail();
        this.chargerTournois();
      },
      error: (err) => {
        this.messageErreurParticipant = err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.';
        this.cdr.detectChanges();
      },
    });
  }

  confirmationRetraitEnCours: ParticipantTournoi | null = null;

  demanderConfirmationRetrait(participant: ParticipantTournoi): void {
    this.confirmationRetraitEnCours = participant;
  }

  annulerConfirmationRetrait(): void {
    this.confirmationRetraitEnCours = null;
  }

  confirmerRetrait(): void {
    if (!this.tournoiSelectionne || !this.confirmationRetraitEnCours) {
      return;
    }

    this.tournoisService.desinscrireParticipant(
      this.tournoiSelectionne.id,
      this.confirmationRetraitEnCours.utilisateur_id
    ).subscribe({
      next: () => {
        this.confirmationRetraitEnCours = null;
        this.rechargerDetail();
        this.chargerTournois();
      }
    });
  }

  // ---------- Lancement ----------

  confirmationLancementEnCours = false;

  demanderConfirmationLancement(): void {
    this.confirmationLancementEnCours = true;
  }

  annulerConfirmationLancement(): void {
    this.confirmationLancementEnCours = false;
  }

  confirmerLancement(): void {
    if (!this.tournoiSelectionne) {
      return;
    }

    this.tournoisService.lancer(this.tournoiSelectionne.id).subscribe({
      next: () => {
        this.confirmationLancementEnCours = false;
        this.rechargerDetail();
        this.chargerTournois();
      },
      error: (err) => {
        this.confirmationLancementEnCours = false;
        this.messageErreurParticipant = err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.';
        this.cdr.detectChanges();
      },
    });
  }

  // ---------- Matchs en ligne : côté admin ----------

  readonly durees = [
    {valeur: 300, texte: '5 min'},
    {valeur: 600, texte: '10 min'},
    {valeur: 900, texte: '15 min'},
    {valeur: 1800, texte: '30 min'},
    {valeur: 3600, texte: '1 h'},
    {valeur: 0, texte: 'Sans limite'},
  ];

  // durée choisie par l'admin pour chaque match (clé = joueur1-joueur2)
  private dureesChoisies: Record<string, number> = {};
  messageErreurEnLigne = '';

  private cleMatch(m: MatchPlanifie): string {
    return `${m.joueur1_id}-${m.joueur2_id}`;
  }

  dureePour(m: MatchPlanifie): number {
    return this.dureesChoisies[this.cleMatch(m)] ?? m.duree_secondes ?? 600;
  }

  choisirDuree(m: MatchPlanifie, valeur: string): void {
    this.dureesChoisies[this.cleMatch(m)] = Number(valeur);
  }

  passerEnLigne(m: MatchPlanifie): void {
    if (!this.tournoiSelectionne) {
      return;
    }
    const tournoiId = this.tournoiSelectionne.id;
    this.messageErreurEnLigne = '';

    this.tournoisService.passerEnLigne(tournoiId, m.joueur1_id, m.joueur2_id, this.dureePour(m)).subscribe({
      next: () => this.chargerMatchsPlanifies(tournoiId),
      error: (err) => {
        this.messageErreurEnLigne = err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.';
        this.cdr.detectChanges();
      },
    });
  }

  repasserEnPhysique(m: MatchPlanifie): void {
    if (!this.tournoiSelectionne) {
      return;
    }
    const tournoiId = this.tournoiSelectionne.id;
    this.messageErreurEnLigne = '';

    this.tournoisService.repasserEnPhysique(tournoiId, m.joueur1_id, m.joueur2_id).subscribe({
      next: () => this.chargerMatchsPlanifies(tournoiId),
      error: (err) => {
        this.messageErreurEnLigne = err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.';
        this.chargerMatchsPlanifies(tournoiId);
      },
    });
  }

  texteDuree(secondes: number | null): string {
    if (secondes === null) {
      return '';
    }
    if (secondes === 0) {
      return 'sans limite de temps';
    }
    return secondes >= 3600 ? `${secondes / 3600} h` : `${secondes / 60} min`;
  }

  texteEtatPartie(statut: string | null): string {
    switch (statut) {
      case 'en_attente':
        return 'demande envoyée';
      case 'en_cours':
        return 'partie en cours';
      case 'refusee':
        return 'demande refusée';
      default:
        return '';
    }
  }

  // ---------- Matchs en ligne : côté joueur ----------

  mesMatchsEnLigne: MatchEnLigneJoueur[] = [];
  messageErreurLancement = '';
  private intervalMatchs: ReturnType<typeof setInterval> | null = null;
  // dernier état connu de chaque partie : détecte "demande acceptée" pour envoyer sur la page Jouer
  private statutsPrecedents = new Map<number, string>();

  private chargerMesMatchsEnLigne(): void {
    this.tournoisService.mesMatchsEnLigne().subscribe({
      next: (data) => {
        for (const m of data) {
          const avant = this.statutsPrecedents.get(m.match_id);
          const maintenant = m.partie?.statut ?? '';
          // la demande vient d'être acceptée : on rejoint la partie
          if (avant === 'en_attente' && maintenant === 'en_cours') {
            this.router.navigate(['/jouer']);
            return;
          }
          this.statutsPrecedents.set(m.match_id, maintenant);
        }
        this.mesMatchsEnLigne = data;
        this.cdr.detectChanges();
      },
      // erreur réseau passagère : on garde l'affichage actuel
      error: () => {},
    });
  }

  // demande reçue : l'adversaire veut lancer le match
  get demandeRecue(): MatchEnLigneJoueur | null {
    return this.mesMatchsEnLigne.find(m => m.partie?.statut === 'en_attente' && m.partie.je_suis_proposeur === false) ?? null;
  }

  lancerMatch(m: MatchEnLigneJoueur): void {
    this.messageErreurLancement = '';
    this.jeuService.lancerMatchTournoi(m.match_id).subscribe({
      next: () => this.chargerMesMatchsEnLigne(),
      error: (err) => {
        this.messageErreurLancement = err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.';
        this.chargerMesMatchsEnLigne();
      },
    });
  }

  // annuler ma demande, refuser la demande reçue, ou fermer le message de refus : même route côté serveur
  retirerDemande(m: MatchEnLigneJoueur): void {
    if (!m.partie) {
      return;
    }
    this.jeuService.annulerInvitation(m.partie.id).subscribe({
      next: () => this.chargerMesMatchsEnLigne(),
      error: () => this.chargerMesMatchsEnLigne(),
    });
  }

  accepterDemande(m: MatchEnLigneJoueur): void {
    if (!m.partie) {
      return;
    }
    this.messageErreurLancement = '';
    this.jeuService.accepter(m.partie.id).subscribe({
      next: () => this.router.navigate(['/jouer']),
      error: (err) => {
        this.messageErreurLancement = err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.';
        this.chargerMesMatchsEnLigne();
      },
    });
  }

  allerJouer(): void {
    this.router.navigate(['/jouer']);
  }

  texteRaison(m: MatchEnLigneJoueur): string {
    switch (m.raison) {
      case 'adversaire_hors_ligne':
        return `${m.adversaire.prenom} n'est pas connecté pour le moment.`;
      case 'ma_partie_en_cours':
        return 'Termine ta partie en cours avant de lancer ce match.';
      case 'adversaire_occupe':
        return `${m.adversaire.prenom} est déjà dans une partie.`;
      default:
        return '';
    }
  }

  // ---------- Saisie des résultats de match ----------

  joueur1Choisi = '';
  joueur2Choisi = '';
  resultatChoisi: 'joueur1' | 'joueur2' | 'nul' | '' = '';
  messageErreurMatch = '';
  saisieMatchEnCours = false;

  onJoueur1Change(valeur: string): void {
    this.joueur1Choisi = valeur;
  }

  onJoueur2Change(valeur: string): void {
    this.joueur2Choisi = valeur;
  }

  onResultatChange(valeur: string): void {
    this.resultatChoisi = valeur as 'joueur1' | 'joueur2' | 'nul' | '';
  }

  saisirMatch(): void {
    if (!this.tournoiSelectionne || this.saisieMatchEnCours) {
      return;
    }

    this.messageErreurMatch = '';

    if (!this.joueur1Choisi || !this.joueur2Choisi || !this.resultatChoisi) {
      this.messageErreurMatch = 'Choisissez les 2 joueurs et un résultat.';
      this.cdr.detectChanges();
      return;
    }

    if (this.joueur1Choisi === this.joueur2Choisi) {
      this.messageErreurMatch = 'Choisissez deux joueurs différents.';
      this.cdr.detectChanges();
      return;
    }

    this.saisieMatchEnCours = true;

    this.tournoisService.saisirMatch(
      this.tournoiSelectionne.id,
      +this.joueur1Choisi,
      +this.joueur2Choisi,
      this.resultatChoisi
    ).subscribe({
      next: (data) => {
        this.saisieMatchEnCours = false;
        this.joueur1Choisi = '';
        this.joueur2Choisi = '';
        this.resultatChoisi = '';
        this.tournoiSelectionne = data;
        this.chargerMatchsPlanifies(data.id);
        if (data.statut === 'termine') {
          // vient de se terminer tout seul, rafraîchit les listes en fond
          this.chargerTournois();
          this.chargerArchive();
        }
        this.cdr.detectChanges();
      },
      error: (err) => {
        this.saisieMatchEnCours = false;
        this.messageErreurMatch = err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.';
        this.cdr.detectChanges();
      },
    });
  }

  // ---------- Terminer le tournoi ----------

  confirmationTerminerEnCours = false;

  demanderConfirmationTerminer(): void {
    this.confirmationTerminerEnCours = true;
  }

  annulerConfirmationTerminer(): void {
    this.confirmationTerminerEnCours = false;
  }

  confirmerTerminer(): void {
    if (!this.tournoiSelectionne) {
      return;
    }

    this.tournoisService.terminerTournoi(this.tournoiSelectionne.id).subscribe({
      next: () => {
        this.confirmationTerminerEnCours = false;
        this.fermerDetail();
        this.chargerTournois();
        this.chargerArchive();
        this.cdr.detectChanges();
      }
    });
  }

  // ---------- Annulation du tournoi (avec motif, conservé en archive) ----------

  modaleAnnulationOuverte = false;
  motifAnnulation = '';
  messageErreurAnnulation = '';
  annulationEnCours = false;

  ouvrirModaleAnnulation(): void {
    this.motifAnnulation = '';
    this.messageErreurAnnulation = '';
    this.modaleAnnulationOuverte = true;
  }

  fermerModaleAnnulation(): void {
    this.modaleAnnulationOuverte = false;
  }

  onMotifAnnulationChange(valeur: string): void {
    this.motifAnnulation = valeur;
  }

  confirmerAnnulation(): void {
    if (!this.tournoiSelectionne || this.annulationEnCours) {
      return;
    }

    if (!this.motifAnnulation.trim()) {
      this.messageErreurAnnulation = "Indiquez le motif de l'annulation.";
      this.cdr.detectChanges();
      return;
    }

    this.messageErreurAnnulation = '';
    this.annulationEnCours = true;

    this.tournoisService.annuler(this.tournoiSelectionne.id, this.motifAnnulation.trim()).subscribe({
      next: () => {
        this.annulationEnCours = false;
        this.modaleAnnulationOuverte = false;
        this.fermerDetail();
        this.chargerTournois();
        this.chargerArchive();
        this.cdr.detectChanges();
      },
      error: (err) => {
        this.annulationEnCours = false;
        this.messageErreurAnnulation = err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.';
        this.cdr.detectChanges();
      },
    });
  }
}
