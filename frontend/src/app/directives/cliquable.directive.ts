import {Directive, ElementRef, inject, Input} from '@angular/core';

// Rend un élément cliquable utilisable au clavier : Tab pour y aller, Entrée ou Espace pour l'activer.
// À mettre sur un élément qui a déjà un (click). Exemple : <div appCliquable (click)="...">
// Le rôle par défaut est "button" ; on peut donner autre chose : appCliquable="option"
@Directive({
  selector: '[appCliquable]',
  standalone: true,
  host: {
    '[attr.tabindex]': '0',
    '[attr.role]': 'role || "button"',
    '(keydown.enter)': 'activer($event)',
    '(keydown.space)': 'activer($event)',
  },
})
export class CliquableDirective {
  @Input('appCliquable') role = '';

  private element = inject<ElementRef<HTMLElement>>(ElementRef);

  activer(evenement: Event): void {
    // seulement si c'est l'élément lui-même qui a le focus (pas un bouton à l'intérieur)
    if (evenement.target !== this.element.nativeElement) {
      return;
    }
    evenement.preventDefault();
    this.element.nativeElement.click();
  }
}
