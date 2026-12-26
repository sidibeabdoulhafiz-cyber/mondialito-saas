{{-- Icônes des menus (tracés de Mondialito Sports), toujours décoratives : le mot est à côté. --}}
@php
    $traces = [
        'Accueil' => 'M3 11.5 12 4l9 7.5M5.5 9.5V20h5v-5h3v5h5V9.5',
        'Tournoi' => 'M3 11.5 12 4l9 7.5M5.5 10v9.5h13V10',
        'Tous les tournois' => 'M4 5h7v6H4zM13 5h7v6h-7zM4 13h7v6H4zM13 13h7v6h-7z',
        'Matchs' => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4',
        'Classement' => 'M4 6h2M9 6h11M4 12h2M9 12h11M4 18h2M9 18h11',
        'Règles' => 'M6 3h9l4 4v14H6zM9 11h7M9 15h7',
        'Actualités' => 'M4 5h13v14H6a2 2 0 0 1-2-2V5Zm13 4h3v8a2 2 0 0 1-2 2M8 9h5M8 13h5',
        'Tournois' => 'M7 4h10v3a5 5 0 0 1-10 0V4Zm5 8v4m-4 4h8M7 6H4v1a3 3 0 0 0 3 3m10-4h3v1a3 3 0 0 1-3 3',
        'Billetterie' => 'M4 7h16v3a2 2 0 0 0 0 4v3H4v-3a2 2 0 0 0 0-4V7Zm10 0v10',
        'Votes' => 'M5 12h14v8H5zM9 12V4h6v8M8 16h8',
        'Statistiques' => 'M4 20V10m6 10V4m6 16v-7m4 7H2',
        'Matchs' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm0 4.5 3.3 2.4-1.3 3.9h-4l-1.3-3.9L12 7.5Z',
        'Palmarès' => 'M12 15a5 5 0 0 0 5-5V4H7v6a5 5 0 0 0 5 5Zm0 0v5m-4 0h8',
        'Historique' => 'M3 12a9 9 0 1 0 3-6.7L3 8m0-5v5h5m4-1v5l3 2',
        'Guide' => 'M4 5.5A1.5 1.5 0 0 1 5.5 4H11v16H5.5A1.5 1.5 0 0 1 4 18.5v-13ZM13 4h5.5A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5H13V4Z',
        'Contact' => 'M4 6h16v12H4zM4 7l8 6 8-6',
        'Compte' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
        'Plus' => 'M5 12h.01M12 12h.01M19 12h.01',
    ];
@endphp
<svg class="icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $nom === 'Plus' ? 3 : 1.9 }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $traces[$nom] ?? $traces['Tournois'] }}"/></svg>
