// Leçons de "Premiers pas". Pour en ajouter une : ajouter un bloc dans LECONS.
// 'deplacer' : le joueur bouge une pièce vers une case cible
// 'case'     : le joueur clique sur la bonne case

export interface Exercice {
  type: 'deplacer' | 'case';
  fen: string;
  consigne: string;
  cibles: string[];
  // position affichée après la bonne réponse (facultatif)
  fenFinal?: string;
  indice?: string;
}

export interface Lecon {
  id: string;
  titre: string;
  icone: string;
  resume: string;
  explication: string[];
  exercices: Exercice[];
}

const DEPART = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

export const LECONS: Lecon[] = [
  {
    id: 'depart',
    titre: 'Placer les pièces au départ',
    icone: '♟️',
    resume: 'Où se range chaque pièce avant la partie.',
    explication: [
      "L'échiquier a 64 cases. Les blancs sont en bas, les noirs en haut.",
      "Les 8 pions sont sur la 2e rangée (blancs) et la 7e rangée (noirs). Les autres pièces sont derrière eux.",
      "Dans les coins : les tours. À côté : les cavaliers. Puis les fous. La dame se place sur la case de sa couleur, le roi prend la case qui reste.",
    ],
    exercices: [
      {
        type: 'case',
        fen: '8/8/8/8/8/8/8/8 w - - 0 1',
        consigne: 'Clique sur une case où se place un pion blanc.',
        cibles: ['a2', 'b2', 'c2', 'd2', 'e2', 'f2', 'g2', 'h2'],
        fenFinal: '8/8/8/8/8/8/PPPPPPPP/8 w - - 0 1',
        indice: 'Les pions blancs sont sur la 2e rangée, juste devant les autres pièces.',
      },
      {
        type: 'case',
        fen: 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/1NBQKBN1 w - - 0 1',
        consigne: 'Clique sur une case où se place une tour blanche.',
        cibles: ['a1', 'h1'],
        fenFinal: DEPART,
        indice: 'Les tours sont dans les coins.',
      },
      {
        type: 'case',
        fen: 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/R1BQKB1R w - - 0 1',
        consigne: 'Clique sur une case où se place un cavalier blanc.',
        cibles: ['b1', 'g1'],
        fenFinal: DEPART,
        indice: 'Les cavaliers sont à côté des tours.',
      },
      {
        type: 'case',
        fen: 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RN1QK1NR w - - 0 1',
        consigne: 'Clique sur une case où se place un fou blanc.',
        cibles: ['c1', 'f1'],
        fenFinal: DEPART,
        indice: 'Les fous sont à côté des cavaliers.',
      },
      {
        type: 'case',
        fen: 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNB1KBNR w - - 0 1',
        consigne: 'Clique sur la case où se place la dame blanche.',
        cibles: ['d1'],
        fenFinal: DEPART,
        indice: 'La dame blanche est sur une case blanche : "la dame aime sa couleur".',
      },
      {
        type: 'case',
        fen: 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQ1BNR w - - 0 1',
        consigne: 'Clique sur la case où se place le roi blanc.',
        cibles: ['e1'],
        fenFinal: DEPART,
        indice: 'Le roi est à côté de la dame, sur la colonne e.',
      },
      {
        type: 'case',
        fen: 'rnb1kbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1',
        consigne: 'Et pour les noirs : clique sur la case de la dame noire.',
        cibles: ['d8'],
        fenFinal: DEPART,
        indice: 'Les noirs sont en face des blancs : la dame noire est sur la colonne d, sur sa couleur (case noire).',
      },
    ],
  },
  {
    id: 'roi',
    titre: 'Le roi',
    icone: '♔',
    resume: "Il avance d'une seule case, dans toutes les directions.",
    explication: [
      "Le roi est la pièce la plus importante : si on le perd, la partie est finie.",
      "Il se déplace d'une seule case, devant, derrière, sur le côté ou en diagonale.",
    ],
    exercices: [
      {
        type: 'deplacer',
        fen: '7k/8/8/8/3K4/8/8/8 w - - 0 1',
        consigne: 'Amène le roi sur la case marquée (en diagonale).',
        cibles: ['e5'],
      },
      {
        type: 'deplacer',
        fen: '7k/8/8/8/8/8/8/4K3 w - - 0 1',
        consigne: 'Amène le roi sur la case marquée (sur le côté).',
        cibles: ['d1'],
      },
      {
        type: 'deplacer',
        fen: '7k/8/8/8/8/3K4/8/8 w - - 0 1',
        consigne: 'Amène le roi sur la case marquée (vers l\'arrière).',
        cibles: ['d2'],
      },
    ],
  },
  {
    id: 'tour',
    titre: 'La tour',
    icone: '♖',
    resume: 'Elle va tout droit, en ligne ou en colonne.',
    explication: [
      "La tour se déplace en ligne droite : vers l'avant, l'arrière ou sur les côtés, d'autant de cases qu'on veut.",
      "Elle ne saute pas par-dessus les autres pièces. Si elle arrive sur une pièce adverse, elle la prend.",
    ],
    exercices: [
      {
        type: 'deplacer',
        fen: '7k/8/8/8/3R4/8/8/K7 w - - 0 1',
        consigne: 'Amène la tour sur la case marquée (vers l\'avant).',
        cibles: ['d7'],
      },
      {
        type: 'deplacer',
        fen: '7k/8/8/8/3R4/8/8/K7 w - - 0 1',
        consigne: 'Amène la tour sur la case marquée (sur le côté).',
        cibles: ['h4'],
      },
      {
        type: 'deplacer',
        fen: '7k/3p4/8/8/3R4/8/8/K7 w - - 0 1',
        consigne: 'Prends le pion noir avec la tour.',
        cibles: ['d7'],
      },
    ],
  },
  {
    id: 'fou',
    titre: 'Le fou',
    icone: '♗',
    resume: 'Il va en diagonale, toujours sur la même couleur de case.',
    explication: [
      "Le fou se déplace en diagonale, d'autant de cases qu'on veut.",
      "Il reste toujours sur des cases de la même couleur : on a donc un fou des cases blanches et un fou des cases noires.",
    ],
    exercices: [
      {
        type: 'deplacer',
        fen: '7k/8/8/8/3B4/8/8/K7 w - - 0 1',
        consigne: 'Amène le fou sur la case marquée.',
        cibles: ['a7'],
      },
      {
        type: 'deplacer',
        fen: '7k/8/8/8/3B4/8/8/K7 w - - 0 1',
        consigne: 'Amène le fou sur la case marquée (vers l\'arrière).',
        cibles: ['g1'],
      },
      {
        type: 'deplacer',
        fen: '7k/8/1p6/8/3B4/8/8/K7 w - - 0 1',
        consigne: 'Prends le pion noir avec le fou.',
        cibles: ['b6'],
      },
    ],
  },
  {
    id: 'dame',
    titre: 'La dame',
    icone: '♕',
    resume: 'La plus forte : elle va comme une tour et comme un fou.',
    explication: [
      "La dame se déplace en ligne droite et en diagonale, d'autant de cases qu'on veut.",
      "C'est la pièce la plus puissante, mais attention à ne pas la perdre trop vite.",
    ],
    exercices: [
      {
        type: 'deplacer',
        fen: '7k/8/8/8/3Q4/8/8/K7 w - - 0 1',
        consigne: 'Amène la dame sur la case marquée (en ligne droite).',
        cibles: ['d7'],
      },
      {
        type: 'deplacer',
        fen: '7k/8/8/8/3Q4/8/8/K7 w - - 0 1',
        consigne: 'Amène la dame sur la case marquée (en diagonale).',
        cibles: ['a7'],
      },
      {
        type: 'deplacer',
        fen: '7k/8/8/8/3Q4/8/5p2/K7 w - - 0 1',
        consigne: 'Prends le pion noir avec la dame.',
        cibles: ['f2'],
      },
    ],
  },
  {
    id: 'cavalier',
    titre: 'Le cavalier',
    icone: '♘',
    resume: 'Il saute en forme de L.',
    explication: [
      "Le cavalier se déplace en \"L\" : deux cases dans une direction, puis une case sur le côté (ou une case, puis deux sur le côté : c'est le même L, dans l'autre sens).",
      "C'est la seule pièce qui peut sauter par-dessus les autres.",
    ],
    exercices: [
      {
        type: 'deplacer',
        fen: '7k/8/8/8/3N4/8/8/K7 w - - 0 1',
        consigne: 'Amène le cavalier sur la case marquée.',
        cibles: ['e6'],
      },
      {
        type: 'deplacer',
        fen: '7k/8/8/8/3N4/8/8/K7 w - - 0 1',
        consigne: 'Amène le cavalier sur la case marquée (vers l\'arrière).',
        cibles: ['c2'],
      },
      {
        type: 'deplacer',
        fen: '7k/8/4p3/8/3N4/8/8/K7 w - - 0 1',
        consigne: 'Prends le pion noir avec le cavalier.',
        cibles: ['e6'],
      },
    ],
  },
  {
    id: 'pion',
    titre: 'Le pion',
    icone: '♙',
    resume: 'Il avance tout droit, mais prend en diagonale.',
    explication: [
      "Le pion avance d'une case vers l'avant. Il ne recule jamais.",
      "Pour son premier coup, il peut avancer de une ou de deux cases.",
      "Il ne prend pas devant lui : il prend une pièce adverse placée en diagonale, devant lui.",
    ],
    exercices: [
      {
        type: 'deplacer',
        fen: '7k/8/8/8/8/8/4P3/K7 w - - 0 1',
        consigne: 'Premier coup du pion : avance de deux cases.',
        cibles: ['e4'],
      },
      {
        type: 'deplacer',
        fen: '7k/8/8/8/4P3/8/8/K7 w - - 0 1',
        consigne: "Le pion a déjà bougé : avance d'une case.",
        cibles: ['e5'],
      },
      {
        type: 'deplacer',
        fen: '7k/8/8/3p4/4P3/8/8/K7 w - - 0 1',
        consigne: 'Prends le pion noir (en diagonale).',
        cibles: ['d5'],
      },
    ],
  },
  {
    id: 'speciaux',
    titre: 'Les coups spéciaux',
    icone: '✨',
    resume: 'Le roque, la prise en passant, la promotion.',
    explication: [
      "Le roque : le roi avance de deux cases vers une tour, et la tour passe de l'autre côté du roi. Il faut que le roi et la tour n'aient jamais bougé, et qu'il n'y ait rien entre eux.",
      "La prise en passant : si un pion adverse avance de deux cases et se retrouve à côté de ton pion, tu peux le prendre tout de suite, comme s'il n'avait avancé que d'une case.",
      "La promotion : un pion qui arrive au bout de l'échiquier se change en dame (ou en tour, fou, cavalier).",
    ],
    exercices: [
      {
        type: 'deplacer',
        fen: 'r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1',
        consigne: 'Fais le petit roque : déplace le roi de deux cases vers la droite.',
        cibles: ['g1'],
        indice: 'Le roi va de e1 à g1, la tour saute de l\'autre côté.',
      },
      {
        type: 'deplacer',
        fen: 'r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1',
        consigne: 'Fais le grand roque : déplace le roi de deux cases vers la gauche.',
        cibles: ['c1'],
        indice: 'Le roi va de e1 à c1.',
      },
      {
        type: 'deplacer',
        fen: '7k/8/8/3pP3/8/8/8/K7 w - d6 0 1',
        consigne: 'Le pion noir vient d\'avancer de deux cases. Prends-le en passant.',
        cibles: ['d6'],
        indice: 'Ton pion va sur la case derrière le pion noir (d6).',
      },
      {
        type: 'deplacer',
        fen: '7k/4P3/8/8/8/8/8/K7 w - - 0 1',
        consigne: 'Amène le pion au bout de l\'échiquier : il devient une dame.',
        cibles: ['e8'],
      },
    ],
  },
  {
    id: 'mat',
    titre: "L'échec et le mat",
    icone: '♚',
    resume: "Attaquer le roi, puis le piéger.",
    explication: [
      "Échec : le roi est attaqué. Il doit se protéger tout de suite.",
      "Échec et mat : le roi est attaqué et ne peut plus s'en sortir. La partie est gagnée.",
    ],
    exercices: [
      {
        type: 'deplacer',
        fen: '4k3/8/8/8/8/8/8/R3K3 w - - 0 1',
        consigne: 'Mets le roi noir en échec avec la tour.',
        cibles: ['a8'],
      },
      {
        type: 'deplacer',
        fen: '6k1/5ppp/8/8/8/8/8/R5K1 w - - 0 1',
        consigne: 'Mat en 1 coup : le roi noir est bloqué par ses propres pions.',
        cibles: ['a8'],
        indice: 'La tour va tout au bout de la colonne a.',
      },
      {
        type: 'deplacer',
        fen: 'k7/8/1K6/8/8/8/8/6Q1 w - - 0 1',
        consigne: 'Mat en 1 coup avec la dame.',
        cibles: ['g8'],
        indice: 'Ton roi garde déjà les cases a7 et b7.',
      },
    ],
  },
];
