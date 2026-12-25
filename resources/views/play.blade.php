{{-- The play control: a native audio player that loads nothing until played. --}}
<audio class="pronunciation-playback" controls preload="none" aria-label="{{ $label }}">
    <source src="{{ $url }}" type="{{ $type }}">
</audio>
