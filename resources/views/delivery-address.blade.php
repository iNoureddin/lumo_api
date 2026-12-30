@php
    $deliveryAddress = $order->address;
    $mapUrl = null;
    if (preg_match('~ \| (https://www\.google\.com/maps/search/\?api=1&query=-?\d{1,3}\.\d{6},-?\d{1,3}\.\d{6})\z~', $deliveryAddress, $locationMatch)) {
        $mapUrl = $locationMatch[1];
        $deliveryAddress = substr($deliveryAddress, 0, -strlen($locationMatch[0]));
    }
@endphp
<address>{{ $deliveryAddress }}</address>
@if ($mapUrl)
    <a @class(['action' => $mapButton ?? false]) href="{{ $mapUrl }}" target="_blank" rel="noopener noreferrer">
        @if ($mapButton ?? false)
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/>
                <circle cx="12" cy="10" r="3"/>
            </svg>
        @endif
        Open delivery location
    </a>
@elseif ($showMissingMap ?? false)
    <p><small>No map pin was saved for this address.</small></p>
@endif
