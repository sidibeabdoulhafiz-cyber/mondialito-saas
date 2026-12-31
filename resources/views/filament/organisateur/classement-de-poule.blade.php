{{-- Classement d'une poule ; sous chaque équipe, la raison de sa place. --}}
<table class="ms-classement">
    <thead>
        <tr><th scope="col"><span class="fi-sr-only">Rang</span></th><th scope="col">Équipe</th><th scope="col"><abbr title="Points">Pts</abbr></th><th scope="col"><abbr title="Matchs joués">J</abbr></th><th scope="col"><abbr title="Différence de buts">Diff.</abbr></th></tr>
    </thead>
    <tbody>
        @foreach ($lignes as $ligne)
            <tr>
                <td>{{ $ligne['rang'] }}</td>
                <th scope="row">{{ $ligne['equipe']->nom }}</th>
                <td><strong>{{ $ligne['points'] }}</strong></td>
                <td>{{ $ligne['joues'] }}</td>
                <td>{{ sprintf('%+d', $ligne['difference_buts']) }}</td>
            </tr>
            @if ($ligne['explication'])
                <tr class="ms-raison"><td></td><td colspan="4">{{ $ligne['explication'] }}</td></tr>
            @endif
        @endforeach
    </tbody>
</table>
