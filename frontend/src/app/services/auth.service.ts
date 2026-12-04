import {API_URL} from '../api.config';
import {inject, Injectable, signal} from '@angular/core';
import {HttpClient} from '@angular/common/http';
import {Router} from '@angular/router';
import {Observable, throwError} from 'rxjs';
import {finalize, map, shareReplay, tap} from 'rxjs/operators';

interface LoginResponse {
  token: string;
  refresh_token?: string;
}

interface MeResponse {
  email: string;
  pseudo: string;
  roles: string[];
}

@Injectable({providedIn: 'root'})
export class AuthService {
  private http = inject(HttpClient);
  private router = inject(Router);

  private apiUrl = `${API_URL}/api`;

  private loggedIn = signal<boolean>(!!localStorage.getItem('token'));
  private roles = signal<string[]>([]);
  private pseudo = signal<string | null>(null);
  readonly pseudoSignal = this.pseudo.asReadonly();

  // vrai dès qu'on connait le statut connecté + rôle, le guard attend ce signal avant d'autoriser une page
  private profilCharge = signal<boolean>(!this.loggedIn());
  readonly profilChargeSignal = this.profilCharge.asReadonly();

  constructor() {
    // si token déjà present (page rafraîchie, nouvel onglet), recharge le profil tout de suite
    if (this.loggedIn()) {
      this.chargerProfil();
    }
  }

  isLoggedIn(): boolean {
    return this.loggedIn();
  }

  isAdmin(): boolean {
    return this.roles().includes('ROLE_ADMIN');
  }

  isGestionnaire(): boolean {
    return this.roles().includes('ROLE_GESTIONNAIRE') || this.isAdmin();
  }

  getPseudo(): string | null {
    return this.pseudo();
  }

  login(email: string, password: string) {
    return this.http.post<LoginResponse>(`${this.apiUrl}/login`, {email, password}).pipe(
      tap((response) => {
        this.enregistrerJetons(response);
        this.loggedIn.set(true);
        this.chargerProfil();
      })
    );
  }

  private enregistrerJetons(reponse: LoginResponse): void {
    localStorage.setItem('token', reponse.token);
    if (reponse.refresh_token) {
      localStorage.setItem('refresh_token', reponse.refresh_token);
    }
  }

  // Demande un nouveau jeton avec le jeton de renouvellement.
  // Un seul renouvellement à la fois : le jeton ne sert qu'une fois, donc
  // les requêtes qui échouent en même temps partagent la même demande.
  private renouvellement$: Observable<string> | null = null;

  rafraichir(): Observable<string> {
    if (this.renouvellement$) {
      return this.renouvellement$;
    }

    const refreshToken = localStorage.getItem('refresh_token');
    if (!refreshToken) {
      return throwError(() => new Error('Pas de jeton de renouvellement'));
    }

    this.renouvellement$ = this.http
      .post<LoginResponse>(`${this.apiUrl}/token/refresh`, {refresh_token: refreshToken})
      .pipe(
        tap((reponse) => this.enregistrerJetons(reponse)),
        map((reponse) => reponse.token),
        finalize(() => (this.renouvellement$ = null)),
        shareReplay({bufferSize: 1, refCount: true})
      );

    return this.renouvellement$;
  }

  // Le renouvellement a échoué : on déconnecte et on renvoie vers la connexion
  sessionExpiree(): void {
    this.logout();
    this.router.navigate(['/connexion'], {
      state: {messageSession: 'Ta session a expiré. Reconnecte-toi pour continuer.'},
    });
  }

  chargerProfil(): void {
    this.http.get<MeResponse>(`${this.apiUrl}/me`).subscribe({
      next: (me) => {
        this.roles.set(me.roles);
        this.pseudo.set(me.pseudo);
        this.profilCharge.set(true);
      },
      error: () => {
        this.logout();
        this.profilCharge.set(true);
      }
    });
  }

  // clic sur "Déconnexion" : on prévient le serveur avant de supprimer le jeton
  // (l'appel part tout de suite avec le jeton, il a besoin d'être connecté)
  deconnecter(): void {
    if (localStorage.getItem('token')) {
      this.http.post(`${this.apiUrl}/jeu/hors-ligne`, {}).subscribe({error: () => {}});
    }
    this.logout();
  }

  logout(): void {
    // on supprime aussi le jeton de renouvellement côté serveur
    const refreshToken = localStorage.getItem('refresh_token');
    if (refreshToken) {
      this.http.post(`${this.apiUrl}/token/invalider`, {refresh_token: refreshToken}).subscribe({error: () => {}});
    }
    localStorage.removeItem('token');
    localStorage.removeItem('refresh_token');
    this.loggedIn.set(false);
    this.roles.set([]);
    this.pseudo.set(null);
  }
}
