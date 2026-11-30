{{-- Seasonal Santa hat (see $showSantaHat in the public layout): a clean,
     modern take — glossy red cap, puffy cloud brim, soft pompom and two gold
     sparkles. $id keeps the gradient ids unique if the hat appears more than once. --}}
@php $id = 'santa-hat-'.($id ?? 'a'); @endphp
<span class="santa-hat" aria-hidden="true">
    <svg viewBox="0 0 100 84" fill="none">
        <defs>
            {{-- Glossy red, bright at the top, deeper at the brim --}}
            <linearGradient id="{{ $id }}-red" x1="0.2" y1="0" x2="0.75" y2="1">
                <stop offset="0" stop-color="#ff5b5b"/>
                <stop offset="0.5" stop-color="#e5162b"/>
                <stop offset="1" stop-color="#b10d22"/>
            </linearGradient>
            {{-- Shade where the tip folds over --}}
            <linearGradient id="{{ $id }}-fold" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#7d0716" stop-opacity="0.7"/>
                <stop offset="1" stop-color="#7d0716" stop-opacity="0"/>
            </linearGradient>
            {{-- Soft white plush, cool grey underneath --}}
            <linearGradient id="{{ $id }}-plush" x1="0" y1="40" x2="0" y2="76" gradientUnits="userSpaceOnUse">
                <stop offset="0" stop-color="#ffffff"/>
                <stop offset="0.55" stop-color="#f3f6f9"/>
                <stop offset="1" stop-color="#d5dde6"/>
            </linearGradient>
            <radialGradient id="{{ $id }}-ball" cx="0.38" cy="0.32" r="0.75">
                <stop offset="0" stop-color="#ffffff"/>
                <stop offset="0.6" stop-color="#f1f4f8"/>
                <stop offset="1" stop-color="#cfd8e2"/>
            </radialGradient>
        </defs>

        {{-- Drawn flopping right, mirrored so the tip and pompom hang off the left --}}
        <g transform="translate(100 0) scale(-1 1)">
            {{-- Cap --}}
            <path d="M13 60C13 39 27 18 50 10c16-5 31 0 38 12 3 5 4 11 3 17-3-5-7-9-12-10-4-.7-7 .6-9 3 3 8 6 17 8 26Z" fill="url(#{{ $id }}-red)"/>
            {{-- Fold shading --}}
            <path d="M70 32c2-2.4 5-3.7 9-3 5 1 9 5 12 10-5-2-10-3-15-1.5-1.6.5-3.2-1.7-6-5.5Z" fill="#7d0716" opacity="0.45"/>
            <path d="M70 32c3 8 6 17 8 26l-14 2c1-10 2.4-19 6-28Z" fill="url(#{{ $id }}-fold)"/>
            {{-- Gloss --}}
            <path d="M25 47c2.5-12 10-23 22-30" stroke="#ffffff" stroke-width="4" stroke-linecap="round" opacity="0.32"/>
            <circle cx="52" cy="14.5" r="1.8" fill="#ffffff" opacity="0.5"/>
            {{-- Soft shadow the brim casts on the cap --}}
            <path d="M14 56c22-5 44-8.5 66-9.5" stroke="#7d0716" stroke-width="5" stroke-linecap="round" opacity="0.28"/>

            {{-- Puffy cloud brim: a soft band with rounded puffs along it --}}
            <g fill="url(#{{ $id }}-plush)">
                <path d="M5 66c-1.4-6 2.2-10.6 8-12 22-5 44-8.3 66-9.3 6-.3 10.2 3.4 10.5 8.6.3 5.2-3.4 9.1-9.3 9.7C58 65 36 68 16 73c-5.4 1.4-9.6-1.2-11-7Z"/>
                <circle cx="12" cy="63.5" r="8.5"/>
                <circle cx="26" cy="60.5" r="9"/>
                <circle cx="40.5" cy="58" r="9"/>
                <circle cx="55" cy="55.5" r="9"/>
                <circle cx="69" cy="53" r="9"/>
                <circle cx="81" cy="51" r="8.5"/>
            </g>
            {{-- Light catching the top of each puff --}}
            <path d="M8 59.5c2-2 4.5-3 7-3M22 56c2.2-2 5-2.9 7.6-2.8M36.5 53.4c2.2-1.9 5-2.8 7.6-2.6M51 50.9c2.2-1.8 5-2.6 7.6-2.4M65 48.4c2.2-1.7 5-2.5 7.6-2.3" stroke="#ffffff" stroke-width="1.8" stroke-linecap="round"/>

            {{-- Pompom, in front of the brim (swings on its own, see .santa-hat__pompom) --}}
            <g class="santa-hat__pompom">
                <circle cx="91" cy="40" r="9.5" fill="url(#{{ $id }}-ball)" stroke="#d5dde6" stroke-width="0.8"/>
                <circle cx="88" cy="36.5" r="2.6" fill="#ffffff" opacity="0.95"/>
            </g>
        </g>

        {{-- Gold sparkles that twinkle beside the hat --}}
        {{-- Placed low on the right: the hat's tilt lifts this corner, and higher up they'd leave the screen --}}
        <g transform="translate(94 38) scale(1.15)">
            <path class="santa-hat__sparkle" d="M0-7C.9-1.9 1.9-.9 7 0 1.9.9.9 1.9 0 7-.9 1.9-1.9.9-7 0-1.9-.9-.9-1.9 0-7Z" fill="#ffc83d"/>
        </g>
        <g transform="translate(101 57) scale(0.75)">
            <path class="santa-hat__sparkle santa-hat__sparkle--late" d="M0-7C.9-1.9 1.9-.9 7 0 1.9.9.9 1.9 0 7-.9 1.9-1.9.9-7 0-1.9-.9-.9-1.9 0-7Z" fill="#ffd96b"/>
        </g>
    </svg>
</span>
