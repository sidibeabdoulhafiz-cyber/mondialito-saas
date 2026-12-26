{{-- Grande image en tête d'une page ; décorative : le titre dit déjà de quoi il s'agit. --}}
@if ($url)
    <img class="image-tete" src="{{ $url }}" alt="" width="1600" height="900" fetchpriority="high" decoding="async">
    @push('meta')
        <meta property="og:image" content="{{ $url }}">
    @endpush
@endif
