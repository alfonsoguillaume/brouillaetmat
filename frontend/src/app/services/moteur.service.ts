import {Injectable} from '@angular/core';
import {Chess} from 'chess.js';

export interface CoupUci {
  from: string;
  to: string;
  promotion: string | null;
}

// Réglages par niveau (1 à 10) :
// - hasard : part des coups joués au hasard (pour les niveaux faibles)
// - skill : force de Stockfish de 0 à 20
// - profondeur ou tempsMs : combien de temps il réfléchit
interface Reglage {
  hasard: number;
  skill: number;
  profondeur?: number;
  tempsMs?: number;
}

const REGLAGES: Reglage[] = [
  {hasard: 1, skill: 0, profondeur: 1},      // 1
  {hasard: 0.6, skill: 0, profondeur: 1},    // 2
  {hasard: 0.35, skill: 0, profondeur: 1},   // 3
  {hasard: 0.15, skill: 0, profondeur: 2},   // 4
  {hasard: 0, skill: 0, profondeur: 3},      // 5
  {hasard: 0, skill: 3, profondeur: 5},      // 6
  {hasard: 0, skill: 7, profondeur: 8},      // 7
  {hasard: 0, skill: 11, profondeur: 10},    // 8
  {hasard: 0, skill: 15, tempsMs: 500},      // 9
  {hasard: 0, skill: 20, tempsMs: 1000},     // 10
];

// Stockfish tourne dans un "worker" (un petit programme à part dans le navigateur),
// pour ne pas figer la page pendant qu'il réfléchit
@Injectable({providedIn: 'root'})
export class MoteurService {
  private worker: Worker | null = null;
  // fonction appelée à chaque ligne reçue du moteur
  private ecoute: ((ligne: string) => void) | null = null;

  // attend la première ligne du moteur qui correspond au motif
  private attendre(motif: RegExp): Promise<string> {
    return new Promise((resolve) => {
      this.ecoute = (ligne) => {
        if (motif.test(ligne)) {
          this.ecoute = null;
          resolve(ligne);
        }
      };
    });
  }

  private async demarrer(): Promise<Worker> {
    if (this.worker) {
      return this.worker;
    }

    const worker = new Worker('/stockfish/stockfish-19-lite-single.js');
    worker.onmessage = (ev) => this.ecoute?.(typeof ev.data === 'string' ? ev.data : '');
    this.worker = worker;

    const uciOk = this.attendre(/^uciok/);
    worker.postMessage('uci');
    await uciOk;

    const pret = this.attendre(/^readyok/);
    worker.postMessage('isready');
    await pret;

    return worker;
  }

  private async demanderAuMoteur(fen: string, reglage: Reglage): Promise<string> {
    const worker = await this.demarrer();

    worker.postMessage(`setoption name Skill Level value ${reglage.skill}`);
    worker.postMessage(`position fen ${fen}`);

    const reponse = this.attendre(/^bestmove/);
    worker.postMessage(reglage.profondeur ? `go depth ${reglage.profondeur}` : `go movetime ${reglage.tempsMs}`);

    const ligne = await Promise.race([
      reponse,
      new Promise<string>((_, rejet) => setTimeout(() => rejet(new Error('Moteur trop lent')), 15000)),
    ]);
    return ligne.split(' ')[1];
  }

  private pause(ms: number): Promise<void> {
    return new Promise((resolve) => setTimeout(resolve, ms));
  }

  private lireUci(uci: string): CoupUci {
    return {from: uci.slice(0, 2), to: uci.slice(2, 4), promotion: uci.length === 5 ? uci[4] : null};
  }

  // Le coup de l'ordinateur pour cette position, selon le niveau
  async choisirCoup(fen: string, niveau: number): Promise<CoupUci | null> {
    const reglage = REGLAGES[Math.min(Math.max(niveau, 1), REGLAGES.length) - 1];
    const legaux = new Chess(fen).moves({verbose: true});
    if (legaux.length === 0) {
      return null;
    }

    // petite pause pour que ça ne soit pas instantané
    const attente = this.pause(500 + Math.random() * 500);

    const auHasard = (): CoupUci => {
      const coup = legaux[Math.floor(Math.random() * legaux.length)];
      return {from: coup.from, to: coup.to, promotion: coup.promotion ?? null};
    };

    let coup: CoupUci;
    if (Math.random() < reglage.hasard) {
      coup = auHasard();
    } else {
      try {
        coup = this.lireUci(await this.demanderAuMoteur(fen, reglage));
      } catch {
        // moteur indisponible : on joue au hasard plutôt que de bloquer la partie
        coup = auHasard();
      }
    }

    await attente;
    return coup;
  }

  arreter(): void {
    this.worker?.terminate();
    this.worker = null;
    this.ecoute = null;
  }
}
