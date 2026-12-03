import {API_URL} from '../api.config';
import {inject, Injectable} from '@angular/core';
import {HttpClient} from '@angular/common/http';

export interface Probleme {
  id: number;
  fen: string;
  je_suis_blanc: boolean;
  dernier_coup: { from: string; to: string };
  difficulte: number;
  themes: string[];
  nb_coups: number;
  etape: number;
}

export interface ResultatVerification {
  correct: boolean;
  termine: boolean;
  reponse: { from: string; to: string; promotion: string | null } | null;
  etape: number;
}

@Injectable({providedIn: 'root'})
export class ProblemesService {
  private http = inject(HttpClient);
  private apiUrl = `${API_URL}/api/problemes`;

  suivant(niveau: number, exclure: number | null) {
    const suite = exclure ? `&exclure=${exclure}` : '';
    return this.http.get<Probleme>(`${this.apiUrl}/suivant?niveau=${niveau}${suite}`);
  }

  verifier(id: number, etape: number, from: string, to: string, promotion: string | null) {
    return this.http.post<ResultatVerification>(`${this.apiUrl}/${id}/verifier`, {etape, from, to, promotion});
  }
}
