import {API_URL} from '../api.config';
import {inject, Injectable} from '@angular/core';
import {HttpClient} from '@angular/common/http';

export interface NiveauOrdinateur {
  niveau: number;
  niveau_max: number;
}

export interface ResultatOrdinateur {
  resultat: 'victoire' | 'defaite' | 'nul';
  niveau_avant: number;
  niveau_apres: number;
}

@Injectable({providedIn: 'root'})
export class OrdinateurService {
  private http = inject(HttpClient);
  private apiUrl = `${API_URL}/api/ordinateur`;

  niveau() {
    return this.http.get<NiveauOrdinateur>(`${this.apiUrl}/niveau`);
  }

  // coups en notation UCI (ex: "e2e4"), le serveur rejoue la partie pour vérifier
  resultat(couleur: 'blanc' | 'noir', coups: string[], abandon: boolean, niveau: number) {
    return this.http.post<ResultatOrdinateur>(`${this.apiUrl}/resultat`, {couleur, coups, abandon, niveau});
  }
}
