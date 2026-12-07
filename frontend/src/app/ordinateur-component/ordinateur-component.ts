import {Component, inject, OnDestroy, OnInit, signal, ViewChild} from '@angular/core';
import {RouterLink} from '@angular/router';
import {Chess} from 'chess.js';
import {PlateauComponent} from '../plateau-component/plateau-component';
import {MoteurService} from '../services/moteur.service';
import {OrdinateurService, ResultatOrdinateur} from '../services/ordinateur.service';

@Component({
  selector: 'app-ordinateur-component',
  standalone: true,
  imports: [RouterLink, PlateauComponent],
  templateUrl: './ordinateur-component.html',
  styleUrl: './ordinateur-component.css',
})
export class OrdinateurComponent implements OnInit, OnDestroy {
  private ordinateurService = inject(OrdinateurService);
  private moteur = inject(MoteurService);

  @ViewChild(PlateauComponent) plateau?: PlateauComponent;

  // tout en signal : l'écran se met à jour tout seul
  etat = signal<'choix' | 'jeu' | 'fini'>('choix');
  // niveau conseillé (gardé par le serveur) et niveau choisi pour la partie
  niveau = signal(0);
  niveauChoisi = signal(0);
  // niveau contre lequel la partie vient d'être jouée (pour le message de fin)
  niveauJoue = signal(0);
  niveauMax = signal(10);
  jeSuisBlanc = signal(true);
  monTour = signal(false);
  reflexion = signal(false);
  confirmerAbandon = signal(false);
  enregistrement = signal(false);
  resultat = signal<ResultatOrdinateur | null>(null);
  erreur = signal('');

  // la partie en cours, tenue ici pour savoir quand elle est finie
  private chess = new Chess();
  private coupsUci: string[] = [];
  private quitte = false;

  ngOnInit(): void {
    this.ordinateurService.niveau().subscribe({
      next: (reponse) => {
        this.niveau.set(reponse.niveau);
        this.niveauChoisi.set(reponse.niveau);
        this.niveauMax.set(reponse.niveau_max);
      },
      error: () => this.erreur.set('Impossible de charger ton niveau, réessaie plus tard.'),
    });
  }

  ngOnDestroy(): void {
    this.quitte = true;
    this.moteur.arreter();
  }

  // liste 1..niveauMax pour les boutons de choix
  niveaux(): number[] {
    return Array.from({length: this.niveauMax()}, (_, i) => i + 1);
  }

  choisirNiveau(numero: number): void {
    this.niveauChoisi.set(numero);
  }

  commencer(couleur: 'blanc' | 'noir' | 'hasard'): void {
    const blanc = couleur === 'hasard' ? Math.random() < 0.5 : couleur === 'blanc';

    this.chess = new Chess();
    this.coupsUci = [];
    this.resultat.set(null);
    this.erreur.set('');
    this.confirmerAbandon.set(false);
    this.jeSuisBlanc.set(blanc);
    this.monTour.set(blanc);
    this.etat.set('jeu');

    // les noirs commencent par regarder jouer l'ordinateur
    if (!blanc) {
      this.jouerOrdinateur();
    }
  }

  // le joueur vient de jouer
  onCoupJoue(coup: { from: string; to: string; promotion: string }): void {
    this.monTour.set(false);

    const joue = this.chess.move({from: coup.from, to: coup.to, promotion: coup.promotion});
    if (!joue) {
      return;
    }
    this.coupsUci.push(coup.from + coup.to + (joue.promotion ?? ''));

    if (this.chess.isGameOver()) {
      this.finir(false);
      return;
    }
    this.jouerOrdinateur();
  }

  private async jouerOrdinateur(): Promise<void> {
    this.reflexion.set(true);
    const coup = await this.moteur.choisirCoup(this.chess.fen(), this.niveauChoisi());

    // le joueur a pu quitter la page ou abandonner pendant la réflexion
    if (this.quitte || this.etat() !== 'jeu') {
      return;
    }
    this.reflexion.set(false);

    if (!coup) {
      this.finir(false);
      return;
    }

    // le plateau n'existe pas tout de suite quand l'ordinateur ouvre la partie
    for (let i = 0; i < 20 && !this.plateau; i++) {
      await new Promise((resolve) => setTimeout(resolve, 50));
    }

    this.chess.move({from: coup.from, to: coup.to, promotion: coup.promotion ?? undefined});
    this.coupsUci.push(coup.from + coup.to + (coup.promotion ?? ''));
    this.plateau?.jouerCoupAdverse(coup.from, coup.to, coup.promotion);

    if (this.chess.isGameOver()) {
      this.finir(false);
      return;
    }
    this.monTour.set(true);
  }

  demanderAbandon(): void {
    this.confirmerAbandon.set(true);
  }

  annulerAbandon(): void {
    this.confirmerAbandon.set(false);
  }

  abandonner(): void {
    this.confirmerAbandon.set(false);
    this.finir(true);
  }

  // fin de partie : le serveur rejoue les coups, trouve le résultat et change le niveau
  private finir(abandon: boolean): void {
    this.monTour.set(false);
    this.reflexion.set(false);
    this.etat.set('fini');
    this.enregistrement.set(true);

    const couleur = this.jeSuisBlanc() ? 'blanc' : 'noir';
    this.niveauJoue.set(this.niveauChoisi());
    this.ordinateurService.resultat(couleur, this.coupsUci, abandon, this.niveauChoisi()).subscribe({
      next: (reponse) => {
        this.resultat.set(reponse);
        this.niveau.set(reponse.niveau_apres);
        this.niveauChoisi.set(reponse.niveau_apres);
        this.enregistrement.set(false);
      },
      error: (err) => {
        this.erreur.set(err.error?.message ?? 'Le résultat n\'a pas pu être enregistré.');
        this.enregistrement.set(false);
      },
    });
  }

  titreResultat(): string {
    const r = this.resultat();
    if (!r) {
      return '';
    }
    return r.resultat === 'victoire' ? 'Victoire !' : r.resultat === 'defaite' ? 'Défaite' : 'Match nul';
  }

  texteNiveau(): string {
    const r = this.resultat();
    if (!r) {
      return '';
    }
    if (r.niveau_apres > r.niveau_avant) {
      return `L'ordinateur passe au niveau ${r.niveau_apres}.`;
    }
    if (r.niveau_apres < r.niveau_avant) {
      return `L'ordinateur redescend au niveau ${r.niveau_apres}.`;
    }
    // niveau inchangé : le message spécial seulement si on a vraiment battu le niveau maximum
    if (r.resultat === 'victoire' && this.niveauJoue() === this.niveauMax()) {
      return `Tu as battu le niveau maximum !`;
    }
    return `L'ordinateur reste au niveau ${r.niveau_apres}.`;
  }

  rejouer(): void {
    this.etat.set('choix');
    this.resultat.set(null);
    this.erreur.set('');
  }
}
