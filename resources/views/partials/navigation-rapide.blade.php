{{-- Le navigateur prépare la page suivante dès qu'on vise son lien (Chrome, Android). Ni page privée, ni lien compté, ni fichier. --}}
<script type="speculationrules" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
{!! json_encode(['prefetch' => [['source' => 'document', 'eagerness' => 'moderate', 'where' => ['and' => [
    ['href_matches' => '/*'],
    ['not' => ['href_matches' => ['/a/*', '/annonce/*', '/achats/*', '/affiliation/*', '/parrainage/*', '/licence/*', '/visuels/*', '/organisateur', '/organisateur/*', '/espace', '/espace/*', '/plateforme', '/plateforme/*', '/*.pdf', '/*.jpg', '/*.xml']]],
    ['not' => ['selector_matches' => '[target=_blank], [download], [rel~=nofollow]']],
]]]]], JSON_UNESCAPED_SLASHES) !!}
</script>
