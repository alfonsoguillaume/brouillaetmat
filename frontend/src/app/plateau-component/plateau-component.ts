import {
  AfterViewInit,
  Component,
  ElementRef,
  EventEmitter,
  Input,
  OnChanges,
  Output,
  SimpleChanges,
  ViewChild,
  signal
} from '@angular/core';
import {Chessground} from '@lichess-org/chessground';
import type {Api} from '@lichess-org/chessground/api';
import type {Config} from '@lichess-org/chessground/config';
import type {Key} from '@lichess-org/chessground/types';
import {Chess} from 'chess.js';

const POSITION_DEPART = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

type ResultatFin = { resultat: 'blanc' | 'noir' | 'nul'; motif: string };

@Component({
  selector: 'app-plateau',
  standalone: true,
  imports: [],
  templateUrl: './plateau-component.html',
  styleUrl: './plateau-component.css',
})
export class PlateauComponent implements AfterViewInit, OnChanges {
  @ViewChild('boardElement') boardElement!: ElementRef<HTMLElement>;

  @Input() fen: string = POSITION_DEPART;
  @Input() jeSuisBlanc: boolean = true;
  @Input() monTour: boolean = false;

  // dernier coup à surligner (ex: coup de l'adversaire au début d'un problème)
  @Input() dernierCoup: [string, string] | null = null;

  // coup + fin de partie dans le même évènement, pour éviter que les 2 requêtes se chevauchent
  @Output() coupJoue = new EventEmitter<{ from: string; to: string; promotion: string; finPartie: ResultatFin | null }>();

  // pour le coup reçu de l'adversaire, déjà enregistré côté serveur
  @Output() partieTerminee = new EventEmitter<ResultatFin>();

  private api: Api | null = null;
  private chess = new Chess();

  ngAfterViewInit(): void {
    this.chess.load(this.fen);
    this.api = Chessground(this.boardElement.nativeElement, this.construireConfig());

    const fin = this.detecterFinDePartie();
    if (fin) {
      this.partieTerminee.emit(fin);
    }
  }

  ngOnChanges(changes: SimpleChanges): void {
    if (!this.api) {
      return;
    }

    if (changes['fen'] && !changes['fen'].firstChange) {
      this.chess.load(this.fen);

      const fin = this.detecterFinDePartie();
      if (fin) {
        this.partieTerminee.emit(fin);
      }
    }

    this.api.set(this.construireConfig());
  }

  private construireConfig(): Config {
    const dests = this.monTour ? this.calculerDestinations() : new Map();

    return {
      fen: this.fen,
      orientation: this.jeSuisBlanc ? 'white' : 'black',
      turnColor: this.chess.turn() === 'w' ? 'white' : 'black',
      check: this.chess.inCheck(),
      lastMove: this.dernierCoup ? (this.dernierCoup as Key[]) : undefined,
      movable: {
        free: false,
        color: this.monTour ? (this.jeSuisBlanc ? 'white' : 'black') : undefined,
        dests,
        events: {
          after: (orig: Key, dest: Key) => this.onDeplacement(orig, dest),
        },
      },
    };
  }

  private calculerDestinations(): Map<Key, Key[]> {
    const dests = new Map<Key, Key[]>();
    const coupsLegaux = this.chess.moves({verbose: true});

    for (const coup of coupsLegaux) {
      const departs = dests.get(coup.from as Key) ?? [];
      departs.push(coup.to as Key);
      dests.set(coup.from as Key, departs);
    }

    return dests;
  }

  // choix de la pièce quand un pion arrive au bout (null = pas de choix en cours)
  choixPromotion = signal<{ from: Key; to: Key } | null>(null);

  private onDeplacement(orig: Key, dest: Key): void {
    // pion qui arrive sur la dernière rangée : on demande la pièce
    const estPromotion = this.chess
      .moves({verbose: true})
      .some(c => c.from === orig && c.to === dest && c.promotion);
    if (estPromotion) {
      this.choixPromotion.set({from: orig, to: dest});
      return;
    }

    this.jouer(orig, dest, 'q');
  }

  // clic sur une des 4 pièces proposées
  choisirPromotion(piece: string): void {
    const choix = this.choixPromotion();
    if (!choix) {
      return;
    }
    const {from, to} = choix;
    this.choixPromotion.set(null);
    this.jouer(from, to, piece);
  }

  private jouer(orig: Key, dest: Key, promotion: string): void {
    const resultat = this.chess.move({from: orig, to: dest, promotion});
    if (!resultat) {
      return;
    }

    const nouveauFen = this.chess.fen();
    // on garde la nouvelle position, sinon un changement d'entrée remet l'ancienne
    this.fen = nouveauFen;
    const finPartie = this.detecterFinDePartie();

    // finPartie inclus dans le même évènement
    this.coupJoue.emit({from: orig, to: dest, promotion, finPartie});

    this.api?.set({
      fen: nouveauFen,
      check: this.chess.inCheck(),
      movable: {color: undefined, dests: new Map()},
    });
  }

  // ---------- Pour les problèmes : le parent pilote le plateau ----------

  // coup faux : on remet la position d'avant
  annulerDernierCoup(): void {
    if (!this.chess.undo()) {
      return;
    }
    this.fen = this.chess.fen();
    this.dernierCoup = null;
    this.api?.set(this.construireConfig());
  }

  // joue la réponse de l'adversaire
  jouerCoupAdverse(from: string, to: string, promotion: string | null): void {
    const coup = this.chess.move({from, to, promotion: promotion ?? undefined});
    if (!coup) {
      return;
    }
    this.fen = this.chess.fen();
    this.dernierCoup = [from, to];
    this.api?.set(this.construireConfig());
  }

  // chess.js détecte déjà les fins de partie, on vérifie juste
  private detecterFinDePartie(): ResultatFin | null {
    if (this.chess.isCheckmate()) {
      const gagnant = this.chess.turn() === 'w' ? 'noir' : 'blanc';
      return {resultat: gagnant, motif: 'Échec et mat'};
    }
    if (this.chess.isStalemate()) {
      return {resultat: 'nul', motif: 'Pat'};
    }
    if (this.chess.isThreefoldRepetition()) {
      return {resultat: 'nul', motif: 'Répétition de position'};
    }
    if (this.chess.isInsufficientMaterial()) {
      return {resultat: 'nul', motif: 'Matériel insuffisant pour mater'};
    }
    if (this.chess.isDraw()) {
      return {resultat: 'nul', motif: 'Règle des 50 coups'};
    }
    return null;
  }
}
