{{-- A drawing of a QR code for the "where to find it" pictures: the three corner squares and a scatter of dots. Not a real code. --}}
<svg viewBox="0 0 21 21" class="{{ $class ?? 'block size-full' }}" aria-hidden="true" shape-rendering="crispEdges">
    @foreach ([[0, 0], [14, 0], [0, 14]] as [$x, $y])
        <rect x="{{ $x }}" y="{{ $y }}" width="7" height="7" fill="currentColor"/>
        <rect x="{{ $x + 1 }}" y="{{ $y + 1 }}" width="5" height="5" fill="#fff"/>
        <rect x="{{ $x + 2 }}" y="{{ $y + 2 }}" width="3" height="3" fill="currentColor"/>
    @endforeach
    @foreach ([[8, 1], [10, 2], [9, 4], [11, 5], [8, 8], [10, 8], [12, 9], [9, 10], [14, 9], [16, 8], [18, 10], [15, 11], [19, 12], [8, 12], [10, 13], [12, 12], [9, 15], [11, 16], [8, 18], [10, 19], [13, 14], [15, 15], [17, 14], [19, 16], [14, 18], [16, 19], [18, 18], [20, 20], [12, 19], [1, 9], [3, 10], [5, 9], [2, 12], [4, 11]] as [$x, $y])
        <rect x="{{ $x }}" y="{{ $y }}" width="1" height="1" fill="currentColor"/>
    @endforeach
</svg>
