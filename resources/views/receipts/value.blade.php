@php
    $text = trim((string) ($value ?? ''));
    $large = ! empty($large);
    $parts = null;
    if (preg_match('/^(\d[\d,]*(?:\.\d+)?)\s+(\p{Arabic}+)$/u', $text, $match) === 1) {
        $parts = [$match[1], $match[2]];
    }
    $rtl = $parts === null && preg_match('/\p{Arabic}/u', $text) === 1 && preg_match('/\p{L}/u', $text) === 1;
@endphp
<td class="mid{{ ! empty($class) ? ' '.$class : '' }}" width="44%" align="center" dir="{{ $parts || ! $rtl ? 'ltr' : 'rtl' }}">
    @if ($parts)
        <table class="bits" cellspacing="0" cellpadding="0" dir="ltr" align="center" style="direction: ltr;">
            <tr>
                <td class="bit {{ $large ? 'bit-lg' : '' }}" dir="ltr">{{ $parts[0] }}</td>
                <td class="bit gap {{ $large ? 'bit-lg' : '' }}" dir="ltr">{{ $parts[1] }}</td>
            </tr>
        </table>
    @else
        {{ $text }}
    @endif
</td>
