import {ChangeDetectorRef, Component, inject, OnDestroy, OnInit} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {Router, RouterLink} from '@angular/router';
import {ClassementEntry, JeuService, MembreJeu, PartieActive} from '../services/jeu.service';
import {PlateauComponent} from '../plateau-component/plateau-component';
import {ModaleDirective} from '../directives/modale.directive';
import {CliquableDirective} from '../directives/cliquable.directive';

@Component({
  selector: 'app-jouer-component',
  standalone: true,
  imports: [ModaleDirective, CliquableDirective, FormsModule, RouterLink, PlateauComponent],
  templateUrl: './jouer-component.html',
  styleUrl: './jouer-component.css',
})
export class JouerComponent implements OnInit, OnDestroy {
  private jeuService = inject(JeuService);
  private cdr = inject(ChangeDetectorRef);
  private router = inject(Router);

  // fenêtre "jouer contre quelqu'un"
  modaleAdversaireOuverte = false;

  chargementInitial = true;
  maPartie: PartieActive | null = null;
  membres: MembreJeu[] = [];

  // rafraîchissement auto, détecte invitation acceptée/coup joué/partie finie sans recharger la page
  private intervalId: ReturnType<typeof setInterval> | null = null;

  // minuteur séparé, juste visuel, contacte le serveur que si le temps tombe à 0
  private intervalChrono: ReturnType<typeof setInterval> | null = null;
  private signalementTempsEcouleEnvoye = false;

  // signal de présence au serveur, toutes les 5s pendant une partie
  private intervalSignal: ReturnType<typeof setInterval> | null = null;
  private signalementDeconnexionEnvoye = false;

  ngOnInit(): void {
    this.chargerMembres();
    this.chargerMaPartie(true);
    this.chargerClassement();

    this.intervalId = setInterval(() => {
      this.chargerMaPartie(false);
      // liste des adversaires à jour pendant que la fenêtre est ouverte
      if (this.modaleAdversaireOuverte) {
        this.chargerMembres();
      }
    }, 3000);

    this.intervalChrono = setInterval(() => {
      this.verifierChrono();
      this.verifierDeconnexionAdversaire();
    }, 1000);

    this.intervalSignal = setInterval(() => {
      this.envoyerSignal();
    }, 5000);
  }

  ngOnDestroy(): void {
    if (this.intervalId) {
      clearInterval(this.intervalId);
    }
    if (this.intervalChrono) {
      clearInterval(this.intervalChrono);
    }
    if (this.intervalSignal) {
      clearInterval(this.intervalSignal);
    }
  }

  private chargerMaPartie(premierChargement: boolean): void {
    this.jeuService.maPartie().subscribe({
      next: (data) => {
        this.maPartie = data;
        if (premierChargement) {
          this.chargementInitial = false;
        }
        this.cdr.detectChanges();
      },
      error: (err) => {
        console.warn('Échec du rafraîchissement de la partie :', err);
      }
    });
  }

  private chargerMembres(): void {
    this.jeuService.membresDisponibles().subscribe({
      next: (data) => {
        this.membres = data;
        // le membre choisi s'est déconnecté ou est entré en partie : on le retire du choix
        const choisi = data.find(m => m.id.toString() === this.adversaireChoisi);
        if (this.adversaireChoisi && (!choisi || choisi.occupe)) {
          this.adversaireChoisi = '';
        }
        this.cdr.detectChanges();
      }
    });
  }

  // ---------- Classement ----------

  classementListe: ClassementEntry[] = [];

  private chargerClassement(): void {
    this.jeuService.classement().subscribe({
      next: (data) => {
        this.classementListe = data;
        this.cdr.detectChanges();
      }
    });
  }

  // trait = 'blanc' ou 'noir' côté backend, comparé à sa couleur
  estMonTour(): boolean {
    if (!this.maPartie || !this.maPartie.trait) {
      return false;
    }
    return this.maPartie.trait === (this.maPartie.je_suis_blanc ? 'blanc' : 'noir');
  }

  // ---------- Chronomètre ----------

  // temps en base mis à jour qu'à chaque coup, recalcul du temps réel
  // entre-temps pour celui qui a le trait (l'autre chrono ne tourne pas)
  private calculerTempsRestant(couleur: 'blanc' | 'noir'): number {
    if (!this.maPartie) {
      return 600;
    }

    const stocke = couleur === 'blanc' ? this.maPartie.temps_restant_blanc : this.maPartie.temps_restant_noir;
    const valeurStockee = stocke ?? 600;

    if (this.maPartie.trait !== couleur || !this.maPartie.dernier_coup_le) {
      return valeurStockee;
    }

    const ecouleSecondes = (Date.now() - new Date(this.maPartie.dernier_coup_le).getTime()) / 1000;
    return Math.max(0, Math.round(valeurStockee - ecouleSecondes));
  }

  tempsAfficheBlanc(): string {
    return this.formaterTemps(this.calculerTempsRestant('blanc'));
  }

  tempsAfficheNoir(): string {
    return this.formaterTemps(this.calculerTempsRestant('noir'));
  }

  private formaterTemps(secondes: number): string {
    const minutes = Math.floor(secondes / 60);
    const reste = secondes % 60;
    return `${minutes}:${reste.toString().padStart(2, '0')}`;
  }

  private verifierChrono(): void {
    if (!this.maPartie || this.maPartie.statut !== 'en_cours' || !this.maPartie.trait || this.maPartie.duree_secondes === 0) {
      return;
    }

    // Rafraîchit juste l'affichage du compte à rebours à l'écran.
    this.cdr.detectChanges();

    if (this.signalementTempsEcouleEnvoye) {
      return;
    }

    const tempsAuTrait = this.calculerTempsRestant(this.maPartie.trait as 'blanc' | 'noir');
    if (tempsAuTrait <= 0) {
      // n'importe quel joueur peut signaler ça, utile si l'autre a fermé l'onglet
      this.signalementTempsEcouleEnvoye = true;
      this.jeuService.tempsEcoule(this.maPartie.id).subscribe({
        next: () => {
          this.signalementTempsEcouleEnvoye = false;
          this.chargerMaPartie(false);
        },
        error: () => {
          this.signalementTempsEcouleEnvoye = false;
        },
      });
    }
  }

  // ---------- Détection de déconnexion ----------

  private envoyerSignal(): void {
    if (!this.maPartie || this.maPartie.statut !== 'en_cours') {
      return;
    }
    this.jeuService.signal(this.maPartie.id).subscribe();
  }

  private verifierDeconnexionAdversaire(): void {
    if (!this.maPartie || this.maPartie.statut !== 'en_cours' || this.signalementDeconnexionEnvoye) {
      return;
    }

    // signal de l'adversaire, pas le mien. Si rien depuis 20s, on signale au serveur
    const signalAdversaire = this.maPartie.je_suis_blanc
      ? this.maPartie.dernier_signal_noir
      : this.maPartie.dernier_signal_blanc;

    if (!signalAdversaire) {
      return;
    }

    const secondesDepuisSignal = (Date.now() - new Date(signalAdversaire).getTime()) / 1000;
    if (secondesDepuisSignal < 20) {
      return;
    }

    this.signalementDeconnexionEnvoye = true;
    this.jeuService.declarerDeconnexion(this.maPartie.id).subscribe({
      next: () => {
        this.signalementDeconnexionEnvoye = false;
        this.chargerMaPartie(false);
      },
      error: () => {
        this.signalementDeconnexionEnvoye = false;
      },
    });
  }

  // ---------- Proposer une partie ----------

  modaleCreationOuverte = false; // conservé pour compat, non utilisé ici
  adversaireChoisi = '';
  classeeChoisi = true;
  couleurChoisie = 'hasard'; // blanc, noir ou hasard
  dureeChoisie = 600; // en secondes, 0 = sans limite
  durees = [
    {valeur: 300, texte: '5 min'},
    {valeur: 600, texte: '10 min'},
    {valeur: 900, texte: '15 min'},
    {valeur: 1800, texte: '30 min'},
    {valeur: 3600, texte: '1 h'},
    {valeur: 0, texte: 'Sans limite'},
  ];
  messageErreurProposition = '';
  propositionEnCours = false;

  // ouvre la fenêtre avec une liste fraîche
  ouvrirModaleAdversaire(): void {
    this.chargerMembres();
    this.modaleAdversaireOuverte = true;
  }

  onAdversaireChange(valeur: string, menu: HTMLDetailsElement): void {
    this.adversaireChoisi = valeur;
    menu.open = false; // referme le menu après le choix
  }

  texteAdversaireChoisi(): string {
    if (!this.adversaireChoisi) {
      return 'Choisir un membre';
    }
    const m = this.membres.find(x => x.id.toString() === this.adversaireChoisi);
    return m ? `${m.prenom} ${m.nom}` : 'Choisir un membre';
  }

  proposerPartie(): void {
    if (this.propositionEnCours) {
      return;
    }

    this.messageErreurProposition = '';

    if (!this.adversaireChoisi) {
      this.messageErreurProposition = 'Choisissez un adversaire.';
      this.cdr.detectChanges();
      return;
    }

    this.propositionEnCours = true;

    this.jeuService.proposer(+this.adversaireChoisi, this.classeeChoisi, this.classeeChoisi ? 600 : this.dureeChoisie, this.classeeChoisi ? 'hasard' : this.couleurChoisie).subscribe({
      next: () => {
        this.propositionEnCours = false;
        this.adversaireChoisi = '';
        this.modaleAdversaireOuverte = false;
        this.chargerMaPartie(false);
      },
      error: (err) => {
        this.propositionEnCours = false;
        this.messageErreurProposition = err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.';
        this.cdr.detectChanges();
      },
    });
  }

  // ---------- Accepter une invitation reçue ----------

  accepterEnCours = false;
  messageErreurAcceptation = '';

  accepterInvitation(): void {
    if (!this.maPartie || this.accepterEnCours) {
      return;
    }

    this.accepterEnCours = true;
    this.messageErreurAcceptation = '';

    this.jeuService.accepter(this.maPartie.id).subscribe({
      next: () => {
        this.accepterEnCours = false;
        this.chargerMaPartie(false);
      },
      error: (err) => {
        this.accepterEnCours = false;
        this.messageErreurAcceptation = err.error?.message ?? 'Une erreur est survenue, réessaie plus tard.';
        this.cdr.detectChanges();
      },
    });
  }

  // ---------- Refuser / annuler une invitation ----------

  confirmationAnnulationEnCours = false;

  demanderConfirmationAnnulation(): void {
    this.confirmationAnnulationEnCours = true;
  }

  annulerConfirmationAnnulation(): void {
    this.confirmationAnnulationEnCours = false;
  }

  confirmerAnnulation(): void {
    if (!this.maPartie) {
      return;
    }

    this.jeuService.annulerInvitation(this.maPartie.id).subscribe({
      next: () => {
        this.confirmationAnnulationEnCours = false;
        this.chargerMaPartie(false);
      }
    });
  }

  // ---------- Invitation refusée par l'adversaire (vue du proposeur) ----------

  // nom de l'adversaire, peu importe sa couleur (pour le message de refus)
  nomAdversaire(): string {
    if (!this.maPartie) {
      return '';
    }
    const adversaire = this.maPartie.je_suis_blanc ? this.maPartie.joueur_noir : this.maPartie.joueur_blanc;
    return `${adversaire.prenom} ${adversaire.nom}`;
  }

  fermerMessageRefus(): void {
    if (!this.maPartie) {
      return;
    }
    // même route que l'annulation, le backend supprime définitivement si statut refusee
    this.jeuService.annulerInvitation(this.maPartie.id).subscribe({
      next: () => {
        this.maPartie = null;
        this.cdr.detectChanges();
      }
    });
  }

  // ---------- Jouer un coup ----------

  onCoupJoue(evenement: {
    from: string;
    to: string;
    promotion: string;
    finPartie: { resultat: 'blanc' | 'noir' | 'nul'; motif: string } | null
  }): void {
    if (!this.maPartie) {
      return;
    }

    this.jeuService.jouerCoup(this.maPartie.id, evenement.from, evenement.to, evenement.promotion).subscribe({
      next: () => {
        // le serveur a déjà terminé la partie si besoin, on recharge l'état
        this.chargerMaPartie(false);
      },
      error: () => {
        this.chargerMaPartie(false);
      },
    });
  }

  // ---------- Fin de partie détectée en RECEVANT le coup adverse ----------

  onPartieTerminee(evenement: { resultat: 'blanc' | 'noir' | 'nul'; motif: string }): void {
    if (!this.maPartie) {
      return;
    }
    // le serveur a déjà terminé la partie, on recharge juste l'état
    this.chargerMaPartie(false);
  }

  // ---------- Affichage du résultat (état serveur, visible même après rechargement) ----------

  texteResultat(): string {
    if (!this.maPartie || this.maPartie.resultat === null) {
      return '';
    }
    if (this.maPartie.resultat === 'nul') {
      return 'Match nul';
    }
    const jaiGagne = (this.maPartie.resultat === 'blanc' && this.maPartie.je_suis_blanc)
      || (this.maPartie.resultat === 'noir' && !this.maPartie.je_suis_blanc);
    return jaiGagne ? 'Victoire !' : 'Défaite';
  }

  // type de partie affiché sous le nom de l'adversaire
  typePartie(): string {
    if (this.maPartie?.tournoi) {
      return 'Match de tournoi (sans Elo)';
    }
    return this.maPartie?.classee ? 'Partie classée' : 'Partie libre (non classée)';
  }

  // fin d'un match de tournoi : on ferme le résultat puis on retourne sur la page Tournois
  retourAuTournoi(): void {
    if (!this.maPartie) {
      return;
    }
    this.jeuService.annulerInvitation(this.maPartie.id).subscribe({
      next: () => this.router.navigate(['/tournois']),
      error: () => this.router.navigate(['/tournois']),
    });
  }

  fermerPartieTerminee(): void {
    if (!this.maPartie) {
      return;
    }
    this.jeuService.annulerInvitation(this.maPartie.id).subscribe({
      next: () => {
        this.maPartie = null;
        this.chargerClassement();
        this.cdr.detectChanges();
      },
      error: () => {
        this.maPartie = null;
        this.chargerClassement();
        this.cdr.detectChanges();
      },
    });
  }

  // ---------- Abandonner ----------

  confirmationAbandonEnCours = false;

  demanderConfirmationAbandon(): void {
    this.confirmationAbandonEnCours = true;
  }

  annulerConfirmationAbandon(): void {
    this.confirmationAbandonEnCours = false;
  }

  confirmerAbandon(): void {
    if (!this.maPartie) {
      return;
    }
    this.jeuService.abandonner(this.maPartie.id).subscribe({
      next: () => {
        this.confirmationAbandonEnCours = false;
        this.chargerMaPartie(false);
      }
    });
  }

  // ---------- Proposer / répondre à une nulle ----------

  propositionNulEnCours = false;

  proposerNul(): void {
    if (!this.maPartie || this.propositionNulEnCours) {
      return;
    }
    this.propositionNulEnCours = true;

    this.jeuService.proposerNul(this.maPartie.id).subscribe({
      next: () => {
        this.propositionNulEnCours = false;
        this.chargerMaPartie(false);
      },
      error: () => {
        this.propositionNulEnCours = false;
      },
    });
  }

  // "C'est MOI qui ai proposé" vs "l'adversaire me propose, à moi de répondre"
  jaiProposeNul(): boolean {
    if (!this.maPartie || !this.maPartie.nul_propose_par) {
      return false;
    }
    return this.maPartie.nul_propose_par === (this.maPartie.je_suis_blanc ? 'blanc' : 'noir');
  }

  repondreNul(accepter: boolean): void {
    if (!this.maPartie) {
      return;
    }
    this.jeuService.repondreNul(this.maPartie.id, accepter).subscribe({
      next: () => {
        this.chargerMaPartie(false);
      }
    });
  }
}
