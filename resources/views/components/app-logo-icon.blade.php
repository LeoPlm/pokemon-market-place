{{--
  Pictogramme du site : deux cartes superposées, la carte de devant percée d'un rond.
  Hérite de la couleur du texte (fill-current) ; le rond est un trou (fill-rule evenodd), il laisse voir le fond.
--}}
<svg {{ $attributes }} viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
  <rect x="4" y="6" width="16" height="22" rx="3" transform="rotate(-12 12 17)" opacity="0.45" />
  <path fill-rule="evenodd"
    d="M15 4h10a3 3 0 0 1 3 3v16a3 3 0 0 1-3 3H15a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3Zm5 7.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z" />
</svg>
