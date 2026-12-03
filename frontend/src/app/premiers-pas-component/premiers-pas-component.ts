import {Component, signal} from '@angular/core';
import {RouterLink} from '@angular/router';
import {LeconPlateauComponent} from '../lecon-plateau-component/lecon-plateau-component';
import {Exercice, LECONS, Lecon} from './lecons';

@Component({
  selector: 'app-premiers-pas-component',
  standalone: true,
  imports: [RouterLink, LeconPlateauComponent],
  templateUrl: './premiers-pas-component.html',
  styleUrl: './premiers-pas-component.css',
})
export class PremiersPasComponent {
  readonly lecons = LECONS;

  // tout en signal : l'écran se met à jour tout seul
  lecon = signal<Lecon | null>(null);
  numero = signal(0); // exercice en cours
  reussi = signal(false);
  message = signal('');

  ouvrir(lecon: Lecon): void {
    this.lecon.set(lecon);
    this.numero.set(0);
    this.reussi.set(false);
    this.message.set('');
  }

  retourListe(): void {
    this.lecon.set(null);
  }

  exercice(): Exercice | null {
    return this.lecon()?.exercices[this.numero()] ?? null;
  }

  estDernier(): boolean {
    const l = this.lecon();
    return !!l && this.numero() >= l.exercices.length - 1;
  }

  // réponse du plateau : bon ou pas
  onResultat(bon: boolean): void {
    if (bon) {
      this.reussi.set(true);
      this.message.set('');
      return;
    }
    const indice = this.exercice()?.indice;
    this.message.set(indice ? `Pas tout à fait. ${indice}` : 'Pas tout à fait, essaie encore.');
  }

  suivant(): void {
    this.numero.update(n => n + 1);
    this.reussi.set(false);
    this.message.set('');
  }
}
