import {API_URL} from '../api.config';
import {inject, Injectable} from '@angular/core';
import {HttpClient} from '@angular/common/http';

export interface TournoiListe {
  id: number;
  nom: string;
  date: string;
  statut: string;
  nombre_participants: number;
}

export interface ParticipantTournoi {
  utilisateur_id: number;
  nom: string;
  prenom: string;
  resultat: string | null;
}

export interface TournoiDetail {
  id: number;
  nom: string;
  date: string;
  statut: string;
  participants: ParticipantTournoi[];
}

export interface MembreLeger {
  id: number;
  nom: string;
  prenom: string;
}

export interface TournoiArchive {
  id: number;
  nom: string;
  date: string;
  statut: string;
  motif_annulation: string | null;
  date_annulation: string | null;
}

export interface MatchPlanifie {
  joueur1_id: number;
  joueur1_nom: string;
  joueur2_id: number;
  joueur2_nom: string;
  joue: boolean;
  en_ligne: boolean;
  duree_secondes: number | null; // 0 = sans limite
  partie_statut: string | null; // en_attente, en_cours ou refusee
  resultat: string | null;
}

// un de mes matchs de tournoi à jouer en ligne
export interface MatchEnLigneJoueur {
  match_id: number;
  tournoi_id: number;
  tournoi_nom: string;
  duree_secondes: number;
  adversaire: { id: number; nom: string; prenom: string; en_ligne: boolean };
  partie: { id: number; statut: string; je_suis_proposeur: boolean | null } | null;
  peut_lancer: boolean;
  raison: 'adversaire_hors_ligne' | 'ma_partie_en_cours' | 'adversaire_occupe' | null;
}

@Injectable({providedIn: 'root'})
export class TournoisService {
  private http = inject(HttpClient);
  private apiUrl = `${API_URL}/api/tournois`;

  liste() {
    return this.http.get<TournoiListe[]>(this.apiUrl);
  }

  detail(id: number) {
    return this.http.get<TournoiDetail>(`${this.apiUrl}/${id}`);
  }

  membresDisponibles() {
    return this.http.get<MembreLeger[]>(`${this.apiUrl}/membres-disponibles`);
  }

  creer(nom: string, date: string) {
    return this.http.post<{ message: string; id: number }>(this.apiUrl, {nom, date});
  }

  modifier(id: number, nom: string, date: string) {
    return this.http.patch<{ message: string }>(`${this.apiUrl}/${id}`, {nom, date});
  }

  annuler(id: number, motif: string) {
    return this.http.post<{ message: string }>(`${this.apiUrl}/${id}/annuler`, {motif});
  }

  listeAnnules() {
    return this.http.get<TournoiArchive[]>(`${this.apiUrl}/annules`);
  }

  inscrireParticipant(tournoiId: number, utilisateurId: number) {
    return this.http.post<{ message: string }>(`${this.apiUrl}/${tournoiId}/participants`, {
      utilisateur_id: utilisateurId,
    });
  }

  desinscrireParticipant(tournoiId: number, utilisateurId: number) {
    return this.http.delete<{ message: string }>(`${this.apiUrl}/${tournoiId}/participants/${utilisateurId}`);
  }

  lancer(id: number) {
    return this.http.post<{ message: string }>(`${this.apiUrl}/${id}/lancer`, {});
  }

  saisirMatch(tournoiId: number, joueur1Id: number, joueur2Id: number, resultat: 'joueur1' | 'joueur2' | 'nul') {
    return this.http.post<TournoiDetail>(`${this.apiUrl}/${tournoiId}/matchs`, {
      joueur1_id: joueur1Id,
      joueur2_id: joueur2Id,
      resultat,
    });
  }

  listeMatchs(tournoiId: number) {
    return this.http.get<MatchPlanifie[]>(`${this.apiUrl}/${tournoiId}/matchs`);
  }

  // admin : passe un match en ligne (ou change sa durée)
  passerEnLigne(tournoiId: number, joueur1Id: number, joueur2Id: number, duree: number) {
    return this.http.post<{ message: string }>(`${this.apiUrl}/${tournoiId}/matchs/en-ligne`, {
      joueur1_id: joueur1Id,
      joueur2_id: joueur2Id,
      duree,
    });
  }

  // admin : remet un match en physique
  repasserEnPhysique(tournoiId: number, joueur1Id: number, joueur2Id: number) {
    return this.http.delete<{ message: string }>(`${this.apiUrl}/${tournoiId}/matchs/en-ligne/${joueur1Id}/${joueur2Id}`);
  }

  mesMatchsEnLigne() {
    return this.http.get<MatchEnLigneJoueur[]>(`${this.apiUrl}/mes-matchs-en-ligne`);
  }

  terminerTournoi(id: number) {
    return this.http.post<{ message: string }>(`${this.apiUrl}/${id}/terminer`, {});
  }
}
