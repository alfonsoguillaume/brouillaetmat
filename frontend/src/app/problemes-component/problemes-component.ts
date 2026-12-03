import {Component, OnInit, signal, ViewChild} from '@angular/core';
import {RouterLink} from '@angular/router';
import {PlateauComponent} from '../plateau-component/plateau-component';
import {Probleme, ProblemesService} from '../services/problemes.service';

@Component({
  selector: 'app-problemes-component',
  standalone: true,
  imports: [RouterLink, PlateauComponent],
  templateUrl: './problemes-component.html',
  styleUrl: './problemes-component.css',
})
export class ProblemesComponent implements OnInit {
  constructor(private problemesService: ProblemesService) {}

  @ViewChild(PlateauComponent) plateau?: PlateauComponent;

  readonly niveaux = [
    {numero: 1, nom: 'Très facile'},
    {numero: 2, nom: 'Facile'},
    {numero: 3, nom: 'Moyen'},
    {numero: 4, nom: 'Difficile'},
    {numero: 5, nom: 'Très difficile'},
  ];

  // tout en signal : l'écran se met à jour tout seul
  niveau = signal(1);
  probleme = signal<Probleme | null>(null);
  monTour = signal(false);
  reussi = signal(false);
  chargement = signal(true);
  message = signal('');
  erreur = signal('');

  // numéro du coup attendu dans la solution (donné par le serveur)
  private etape = 1;

  ngOnInit(): void {
    this.charger();
  }

  choisirNiveau(numero: number): void {
    this.niveau.set(numero);
    this.probleme.set(null);
    this.charger();
  }

  // charge un nouveau problème du niveau choisi (sans redonner le même)
  charger(): void {
    this.chargement.set(true);
    this.erreur.set('');
    this.message.set('');
    this.reussi.set(false);
    this.monTour.set(false);

    const dernier = this.probleme()?.id ?? null;
    this.problemesService.suivant(this.niveau(), dernier).subscribe({
      next: (probleme) => {
        this.etape = probleme.etape;
        this.probleme.set(probleme);
        this.monTour.set(true);
        this.chargement.set(false);
      },
      error: (err) => {
        this.erreur.set(err.error?.message ?? 'Impossible de charger un problème, réessaie plus tard.');
        this.chargement.set(false);
      },
    });
  }

  // phrase au-dessus du plateau : "mat en N coups" si le thème le dit
  consigne(p: Probleme): string {
    const qui = p.je_suis_blanc ? 'Les blancs jouent' : 'Les noirs jouent';
    const mat = p.themes.find(t => /^mateIn\d+$/.test(t));
    if (mat) {
      const n = parseInt(mat.replace('mateIn', ''), 10);
      return `${qui} et font mat en ${n} coup${n > 1 ? 's' : ''}.`;
    }
    return `${qui} : trouve le meilleur coup.`;
  }

  // le joueur a joué : le serveur dit si c'est le bon coup
  onCoupJoue(coup: { from: string; to: string; promotion: string }): void {
    const probleme = this.probleme();
    if (!probleme) {
      return;
    }
    this.monTour.set(false);

    this.problemesService.verifier(probleme.id, this.etape, coup.from, coup.to, coup.promotion).subscribe({
      next: (res) => {
        if (!res.correct) {
          this.message.set("Ce n'est pas le bon coup. Essaie encore.");
          this.plateau?.annulerDernierCoup();
          this.monTour.set(true);
          return;
        }

        if (res.termine) {
          this.message.set('');
          this.reussi.set(true);
          return;
        }

        // bon coup : l'adversaire répond après une courte pause, puis c'est à nouveau au joueur
        this.message.set('Bien joué ! Continue.');
        this.etape = res.etape;
        setTimeout(() => {
          if (res.reponse) {
            this.plateau?.jouerCoupAdverse(res.reponse.from, res.reponse.to, res.reponse.promotion);
          }
          this.monTour.set(true);
        }, 600);
      },
      error: () => {
        this.message.set('Une erreur est survenue, réessaie.');
        this.plateau?.annulerDernierCoup();
        this.monTour.set(true);
      },
    });
  }
}
