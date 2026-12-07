import {HttpInterceptorFn} from '@angular/common/http';
import {inject, Injector} from '@angular/core';
import {catchError, switchMap, throwError} from 'rxjs';
import {API_URL} from '../api.config';
import {AuthService} from '../services/auth.service';

export const authInterceptor: HttpInterceptorFn = (req, next) => {
  // le jeton ne part que vers notre API, jamais vers un autre site
  if (!req.url.startsWith(API_URL)) {
    return next(req);
  }

  // pris au dernier moment : AuthService fait lui-même des requêtes, ça créerait une boucle
  const injector = inject(Injector);

  // connexion et renouvellement : pas de jeton dans l'en-tête
  if (req.url.includes('/api/login') || req.url.includes('/api/token/')) {
    return next(req);
  }

  const avecJeton = (jeton: string | null) =>
    jeton ? req.clone({setHeaders: {Authorization: `Bearer ${jeton}`}}) : req;

  const jetonUtilise = localStorage.getItem('token');

  return next(avecJeton(jetonUtilise)).pipe(
    catchError((erreur) => {
      // seule une erreur 401 d'un membre connecté nous intéresse (jeton expiré)
      if (erreur.status !== 401 || !jetonUtilise) {
        return throwError(() => erreur);
      }

      // un autre appel a déjà renouvelé le jeton entre-temps : on réessaie avec le nouveau
      const jetonActuel = localStorage.getItem('token');
      if (jetonActuel && jetonActuel !== jetonUtilise) {
        return next(avecJeton(jetonActuel));
      }

      // sinon on renouvelle, puis on rejoue la requête
      const authService = injector.get(AuthService);
      return authService.rafraichir().pipe(
        switchMap((nouveauJeton) => next(avecJeton(nouveauJeton))),
        catchError((erreurRenouvellement) => {
          authService.sessionExpiree();
          return throwError(() => erreurRenouvellement);
        })
      );
    })
  );
};
