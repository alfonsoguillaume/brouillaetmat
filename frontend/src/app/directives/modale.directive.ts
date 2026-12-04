import {AfterViewInit, Directive, ElementRef, EventEmitter, inject, OnDestroy, Output} from '@angular/core';

// Rend une fenêtre (modale) utilisable au clavier :
// - le focus entre dans la fenêtre à l'ouverture et revient où il était à la fermeture
// - Tab reste dans la fenêtre
// - Échap la ferme (si (appModaleFermer) est donné)
// À mettre sur le fond de la fenêtre. Exemple : <div class="modale-overlay" appModale (appModaleFermer)="fermer()">
@Directive({
  selector: '[appModale]',
  standalone: true,
  host: {
    role: 'dialog',
    'aria-modal': 'true',
    tabindex: '-1',
    style: 'outline: none',
    '(keydown)': 'surTouche($event)',
  },
})
export class ModaleDirective implements AfterViewInit, OnDestroy {
  @Output() appModaleFermer = new EventEmitter<void>();

  private element = inject<ElementRef<HTMLElement>>(ElementRef);
  private precedent: HTMLElement | null = null;

  ngAfterViewInit(): void {
    const fenetre = this.element.nativeElement;
    this.precedent = document.activeElement instanceof HTMLElement ? document.activeElement : null;

    // nom de la fenêtre pour les lecteurs d'écran : son premier titre ou texte
    const titre = fenetre.querySelector('h2, h3, p');
    const texte = titre?.textContent?.trim();
    if (texte) {
      fenetre.setAttribute('aria-label', texte.slice(0, 100));
    }

    fenetre.focus({preventScroll: true});
  }

  ngOnDestroy(): void {
    // on remet le focus là où il était, si l'élément est toujours à l'écran
    if (this.precedent && this.precedent.isConnected) {
      this.precedent.focus({preventScroll: true});
    }
  }

  surTouche(evenement: KeyboardEvent): void {
    if (evenement.key === 'Escape') {
      evenement.stopPropagation();
      this.appModaleFermer.emit();
      return;
    }

    if (evenement.key !== 'Tab') {
      return;
    }

    // Tab ne sort pas de la fenêtre : on boucle entre le premier et le dernier élément
    const fenetre = this.element.nativeElement;
    const focalisables = Array.from(
      fenetre.querySelectorAll<HTMLElement>(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), summary, [tabindex]:not([tabindex="-1"])'
      )
    ).filter(e => e.offsetParent !== null || e === document.activeElement);

    if (focalisables.length === 0) {
      evenement.preventDefault();
      return;
    }

    const premier = focalisables[0];
    const dernier = focalisables[focalisables.length - 1];
    const actif = document.activeElement;

    if (evenement.shiftKey && (actif === premier || actif === fenetre)) {
      evenement.preventDefault();
      dernier.focus();
    } else if (!evenement.shiftKey && actif === dernier) {
      evenement.preventDefault();
      premier.focus();
    }
  }
}
