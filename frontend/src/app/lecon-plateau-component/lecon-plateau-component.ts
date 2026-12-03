import {
  AfterViewInit,
  Component,
  ElementRef,
  EventEmitter,
  Input,
  OnChanges,
  Output,
  SimpleChanges,
  ViewChild
} from '@angular/core';
import {Chessground} from '@lichess-org/chessground';
import type {Api} from '@lichess-org/chessground/api';
import type {Config} from '@lichess-org/chessground/config';
import type {Key} from '@lichess-org/chessground/types';
import {Chess} from 'chess.js';
import {Exercice} from '../premiers-pas-component/lecons';

// plateau pour un exercice de leçon : le parent donne l'exercice, on dit juste si c'est bon ou pas
@Component({
  selector: 'app-lecon-plateau',
  standalone: true,
  imports: [],
  templateUrl: './lecon-plateau-component.html',
  styleUrl: './lecon-plateau-component.css',
})
export class LeconPlateauComponent implements AfterViewInit, OnChanges {
  @ViewChild('plateau') plateau!: ElementRef<HTMLElement>;

  @Input({required: true}) exercice!: Exercice;
  @Output() resultat = new EventEmitter<boolean>();

  private api: Api | null = null;
  // plus de réponse possible une fois l'exercice réussi
  private termine = false;

  ngAfterViewInit(): void {
    this.api = Chessground(this.plateau.nativeElement, this.construireConfig());
  }

  ngOnChanges(changes: SimpleChanges): void {
    if (this.api && changes['exercice']) {
      this.termine = false;
      this.api.set(this.construireConfig());
    }
  }

  private construireConfig(): Config {
    const e = this.exercice;
    const config: Config = {
      fen: e.fen,
      orientation: 'white',
      turnColor: 'white',
      lastMove: undefined,
      drawable: {autoShapes: []},
      movable: {color: undefined, dests: new Map()},
      events: {},
    };

    if (e.type === 'deplacer') {
      // cases cibles entourées de vert
      config.drawable = {autoShapes: e.cibles.map(c => ({orig: c as Key, brush: 'green'}))};
      config.movable = {
        free: false,
        color: 'white',
        dests: this.calculerDestinations(e.fen),
        events: {after: (orig: Key, dest: Key) => this.surDeplacement(orig, dest)},
      };
    } else {
      config.events = {select: (cle: Key) => this.surClic(cle)};
    }

    return config;
  }

  // coups permis par chess.js
  private calculerDestinations(fen: string): Map<Key, Key[]> {
    const dests = new Map<Key, Key[]>();
    const chess = new Chess(fen);
    for (const coup of chess.moves({verbose: true})) {
      const departs = dests.get(coup.from as Key) ?? [];
      departs.push(coup.to as Key);
      dests.set(coup.from as Key, departs);
    }
    return dests;
  }

  private surDeplacement(orig: Key, dest: Key): void {
    if (this.termine) {
      return;
    }

    if (!this.exercice.cibles.includes(dest)) {
      // mauvaise case : la pièce revient à sa place
      this.api?.set(this.construireConfig());
      this.resultat.emit(false);
      return;
    }

    // bonne case : on garde la position (promotion en dame)
    const chess = new Chess(this.exercice.fen);
    chess.move({from: orig, to: dest, promotion: 'q'});
    this.termine = true;
    this.api?.set({
      fen: chess.fen(),
      check: chess.inCheck(),
      movable: {color: undefined, dests: new Map()},
      drawable: {autoShapes: []},
    });
    this.resultat.emit(true);
  }

  private surClic(cle: Key): void {
    if (this.termine) {
      return;
    }

    if (!this.exercice.cibles.includes(cle)) {
      this.resultat.emit(false);
      return;
    }

    this.termine = true;
    this.api?.set({
      fen: this.exercice.fenFinal ?? this.exercice.fen,
      drawable: {autoShapes: [{orig: cle, brush: 'green'}]},
    });
    this.resultat.emit(true);
  }
}
